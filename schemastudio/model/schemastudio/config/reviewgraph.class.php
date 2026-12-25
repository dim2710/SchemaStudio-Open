<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/entitybuilder.class.php';

/** Internal review/aggregate builder. Inputs must be resolved from eligible, actual data.
 * Completeness and display membership are trusted runtime evidence, not saved config flags. */
final class SchemaStudioReviewGraph {
    const MAX_ROWS=200;
    const MAX_BYTES=1048576;
    public static function subjects() {
        return ['Service','Product','Organization','LocalBusiness','SoftwareApplication','CreativeWork'];
    }
    private static function number($v) {
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        $s=(string)$v;
        if (!preg_match('/^(?:0|[1-9][0-9]{0,3})(?:[.,][0-9]{1,6})?$/D',$s)) return null;
        return (float)str_replace(',','.',$s);
    }
    private static function rating($raw,$type='Rating') {
        if (!is_array($raw)) return null;
        $v=self::number($raw['ratingValue']??null);
        $lo=self::number($raw['worstRating']??null);
        $hi=self::number($raw['bestRating']??null);
        if ($v===null || $lo===null || $hi===null || $lo>=$hi || $v<$lo || $v>$hi) return null;
        return ['@type'=>$type,'ratingValue'=>$v,'worstRating'=>$lo,'bestRating'=>$hi];
    }
    private static function countValue($v) {
        if (!is_string($v) && !is_int($v)) return null;
        $s=(string)$v;
        return preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$s) &&
            (float)$s<=min(4294967295,PHP_INT_MAX)?(int)$s:null;
    }
    private static function text($helper,$v) {
        if (!is_string($v) || strlen($v)>10000 || preg_match('//u',$v)!==1 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\[\[|\]\]/',$v) ||
            preg_match('/^\s*@[a-z]/i',$v)) return null;
        $s=$helper->cleanText($v);
        if (!is_string($s) || $s==='' || preg_match('/\[\[|\]\]|[\x00-\x1F\x7F]/',$s) ||
            preg_match('/^\s*@[a-z]/i',$s)) return null;
        return $s;
    }
    private static function date($v) {
        return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m) &&
            checkdate((int)$m[2],(int)$m[3],(int)$m[1])?$v:null;
    }
    private static function key($v) {
        return is_string($v) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D',$v);
    }
    private static function scale($r) {return [$r['worstRating'],$r['bestRating']];}
    private static function definitions($v,array &$ids,$depth=0) {
        if (!is_array($v)) return;
        if ($depth>32) throw new InvalidArgumentException('SS028_REVIEW_GRAPH_DEPTH');
        if (isset($v['@id'],$v['@type']) && is_string($v['@id'])) $ids[$v['@id']]=true;
        foreach($v as $x) if (is_array($x)) self::definitions($x,$ids,$depth+1);
    }
    /** $rows: individual key, explicit subject, visible, authorName/type, body, optional rating/date.
     * $aggregate: mode none/calculated/authoritative, authoritative values explicitly mapped.
     * $complete: true only for the full eligible population of this exact subject. */
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $graph,$subject,array $rows,
        array $aggregate,$complete=false) {
        if (!is_bool($complete) || !in_array($aggregate['mode']??null,['none','calculated','authoritative'],true) ||
            array_keys($rows)!==array_keys(array_values($rows))) throw new InvalidArgumentException('SS028_INVALID_REVIEW_INPUT');
        $out=['graph'=>$graph,'issues'=>[],'generated'=>0,'aggregateGenerated'=>false];
        if (!$origin || !$helper->isPublic($origin)) {
            return ['graph'=>[],'issues'=>[['reason'=>'excluded_origin']],'generated'=>0,'aggregateGenerated'=>false];
        }
        $url=$helper->makeUrl($origin->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null ||
            SchemaStudioGlobalGraph::url($subject)===null || !parse_url($subject,PHP_URL_FRAGMENT)) {
            $out['issues'][]=['reason'=>'invalid_identity'];return $out;
        }
        $targets=[];
        foreach($graph as $i=>$node) if (($node['@id']??null)===$subject) $targets[]=$i;
        if (count($targets)!==1 || !in_array($graph[$targets[0]]['@type']??null,self::subjects(),true)) {
            $out['issues'][]=['reason'=>'review_subject_unavailable'];return $out;
        }
        $idx=$targets[0];$ids=[];self::definitions($graph,$ids);
        if (count($rows)>self::MAX_ROWS) {$out['issues'][]=['reason'=>'review_source_budget'];return $out;}
        $counts=[];
        foreach($rows as $row) {
            if (is_array($row) && self::key($row['key']??null)) $counts[$row['key']]=($counts[$row['key']]??0)+1;
        }
        $nodes=[];$rated=[];$reviewCount=0;$validPopulation=$complete;$bytes=0;$scale=null;$mixedScale=false;
        foreach($rows as $i=>$row) {
            if (!is_array($row) || !self::key($row['key']??null) || $counts[$row['key']]!==1 ||
                ($row['subject']??null)!==$subject || !is_bool($row['visible']??null)) {
                $out['issues'][]=['row'=>$i+1,'reason'=>'invalid_or_duplicate_review'];$validPopulation=false;continue;
            }
            $author=self::text($helper,$row['authorName']??null);
            $authorType=$row['authorType']??'Person';
            $body=self::text($helper,$row['body']??null);
            $rating=array_key_exists('rating',$row)&&$row['rating']!==null?self::rating($row['rating']):null;
            $hasRating=array_key_exists('rating',$row)&&$row['rating']!==null;
            if ($author===null || !in_array($authorType,['Person','Organization'],true) ||
                ($body===null && $rating===null) || ($hasRating && $rating===null)) {
                $out['issues'][]=['row'=>$i+1,'reason'=>'invalid_review_values'];$validPopulation=false;continue;
            }
            $id=$url.'#review-'.hash('sha256',$subject."\0".$row['key']);
            if (isset($ids[$id])) {
                $out['issues'][]=['row'=>$i+1,'reason'=>'review_identity_collision'];$validPopulation=false;continue;
            }
            $ids[$id]=true;++$reviewCount;
            if ($rating!==null) {
                if ($scale!==null && $scale!==self::scale($rating)) $mixedScale=true;
                $scale=$scale??self::scale($rating);$rated[]=$rating['ratingValue'];
            }
            if (!$row['visible']) continue;
            $node=['@type'=>'Review','@id'=>$id,'itemReviewed'=>['@id'=>$subject],
                'author'=>['@type'=>$authorType,'name'=>$author]];
            if ($body!==null) $node['reviewBody']=$body;
            if ($rating!==null) {$node['reviewRating']=$rating;}
            if (isset($row['datePublished'])) {
                $date=self::date($row['datePublished']);
                if ($date!==null) $node['datePublished']=$date;
                else $out['issues'][]=['row'=>$i+1,'reason'=>'invalid_review_date'];
            }
            $json=json_encode($node,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $bytes+=$json===false?self::MAX_BYTES+1:strlen($json);
            if ($bytes>self::MAX_BYTES) {
                $out['issues'][]=['reason'=>'review_graph_budget'];return $out;
            }
            $nodes[]=$node;
        }
        $agg=null;$mode=$aggregate['mode'];
        if ($mode==='calculated') {
            if (!$validPopulation || $mixedScale || !$rated) {
                $out['issues'][]=['reason'=>'aggregate_population_incomplete_or_incompatible'];
            } else {
                $mean=array_sum($rated)/count($rated);
                $rounded=round($mean,2);
                // Preserve the actual scale for narrow non-integer rating ranges.
                if ($rounded<$scale[0] || $rounded>$scale[1]) $rounded=round($mean,6);
                $agg=['@type'=>'AggregateRating','ratingValue'=>$rounded,
                    'worstRating'=>$scale[0],'bestRating'=>$scale[1],'ratingCount'=>count($rated),'reviewCount'=>$reviewCount];
            }
        } elseif ($mode==='authoritative') {
            $v=$aggregate['values']??null;
            $agg=self::rating($v,'AggregateRating');
            $ratings=is_array($v)?self::countValue($v['ratingCount']??null):null;
            $reviews=is_array($v)&&array_key_exists('reviewCount',$v)?self::countValue($v['reviewCount']):null;
            if ($agg===null || $ratings===null || $ratings===0 || $ratings<count($rated) ||
                (is_array($v)&&array_key_exists('reviewCount',$v)&&($reviews===null||$reviews<$reviewCount)) ||
                $mixedScale || ($scale!==null&&self::scale($agg)!==$scale)) {
                $ratingFields=[];$fields=[];
                foreach(['ratingValue','worstRating','bestRating'] as $field)
                    if (!is_array($v)||self::number($v[$field]??null)===null) $ratingFields[]=$field;
                $fields=$ratingFields;
                if ($ratings===null||$ratings===0||$ratings<count($rated)) $fields[]='ratingCount';
                if (is_array($v)&&array_key_exists('reviewCount',$v)&&($reviews===null||$reviews<$reviewCount)) $fields[]='reviewCount';
                foreach($fields as $field) $out['issues'][]=['reason'=>'invalid_authoritative_aggregate','property'=>$field];
                // A scale or cross-field inconsistency is not proof of a particular wrong property.
                if (!$fields||($agg===null&&!$ratingFields)||$mixedScale||($agg!==null&&$scale!==null&&self::scale($agg)!==$scale))
                    $out['issues'][]=['reason'=>'invalid_authoritative_aggregate'];
                $agg=null;
            } else {
                $agg['ratingCount']=$ratings;
                if ($reviews!==null) $agg['reviewCount']=$reviews;
            }
        }
        if ($nodes) {
            if (array_key_exists('review',$graph[$idx])) {
                $out['issues'][]=['reason'=>'existing_review_conflict'];
                // Do not attach a calculated aggregate to an incompatible existing review collection.
                $agg=null;
            } else {
                $refs=array_map(function($n){return ['@id'=>$n['@id']];},$nodes);
                $out['graph'][$idx]['review']=$refs;
                foreach($nodes as $node) $out['graph'][]=$node;
                $out['generated']=count($nodes);
            }
        }
        if ($agg!==null && array_key_exists('review',$graph[$idx])) {
            $agg=null;$out['issues'][]=['reason'=>'existing_review_conflict'];
        }
        if ($agg!==null) {
            if (array_key_exists('aggregateRating',$graph[$idx])) $out['issues'][]=['reason'=>'existing_aggregate_conflict'];
            else {$out['graph'][$idx]['aggregateRating']=$agg;$out['aggregateGenerated']=true;}
        }
        return $out;
    }
}
