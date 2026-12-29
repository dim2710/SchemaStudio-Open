<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once dirname(__DIR__).'/config/reviewgraph.class.php';
require_once __DIR__.'/resourcelistsource.class.php';
require_once __DIR__.'/migxlistsource.class.php';

/** Internal source adapter. Evidence must be produced by trusted public-render integration,
 * never by config import, manager input or a request parameter. */
final class SchemaStudioReviewSource {
    private static function fail() {throw new InvalidArgumentException('SS028_INVALID_REVIEW_CONFIG');}
    private static function keys($v,array $keys) {
        if (!is_array($v) || array_diff(array_keys($v),$keys) || array_diff($keys,array_keys($v))) self::fail();
    }
    private static function fields() {
        return ['authorName','authorType','body','datePublished','ratingValue','worstRating','bestRating'];
    }
    private static function aggregateFields() {
        return ['ratingValue','worstRating','bestRating','ratingCount','reviewCount'];
    }
    public static function validate($config) {
        self::keys($config,['enabled','list','properties','aggregate']);
        if (!is_bool($config['enabled']) || !is_array($config['properties'])) self::fail();
        if ($config['list']!==null) {
            // Reuse strict cyclic source/mapping validator with a private trusted registry.
            $registry=['Review'=>array_fill_keys(self::fields(),['field','tv','row'])];
            SchemaStudioInstanceConfig::validate([['id'=>'i-'.str_repeat('0',32),'type'=>'ItemList',
                'enabled'=>$config['enabled'],'name'=>'','itemType'=>'Review','list'=>$config['list'],
                'properties'=>$config['properties']]],$registry,SchemaStudioPropertyRegistry::resourceFields());
        } elseif ($config['properties']!==[]) self::fail();
        $a=$config['aggregate'];
        $keys=['mode','properties'];
        foreach(['displayed','complete'] as $flag) if (is_array($a)&&array_key_exists($flag,$a)) {
            if (!is_bool($a[$flag])) self::fail();$keys[]=$flag;
        }
        self::keys($a,$keys);
        if (($a['complete']??false)&&($a['mode']!=='calculated'||!($a['displayed']??false))) self::fail();
        if (!in_array($a['mode'],['none','calculated','authoritative'],true) || !is_array($a['properties'])) self::fail();
        if ($a['mode']==='calculated' && $config['list']===null) self::fail();
        foreach($a['properties'] as $name=>$p) {
            if (!in_array($name,self::aggregateFields(),true)) self::fail();
            self::keys($p,['enabled','source','value']);
            if (!is_bool($p['enabled']) || !in_array($p['source'],['field','tv'],true) ||
                !is_string($p['value']) || strlen($p['value'])>100) self::fail();
            if (!$p['enabled'] && $p['value']==='') continue;
            if ($p['source']==='field' && !in_array($p['value'],SchemaStudioPropertyRegistry::resourceFields(),true)) self::fail();
            if ($p['source']==='tv' && !preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$p['value'])) self::fail();
        }
        return $config;
    }
    public static function digest(array $config) {
        return hash('sha256',json_encode(self::validate($config),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }
    public static function resourceKey($id) {return 'resource-'.(int)$id;}
    public static function rowKey(array $list,$key) {
        return 'row-'.hash('sha256',$list['value']."\0".($list['rowKey']??'MIGX_id')."\0".$key);
    }
    private static function evidenceKeys($v) {
        if (!is_array($v) || count($v)>SchemaStudioReviewGraph::MAX_ROWS || array_keys($v)!==array_keys(array_values($v))) return false;
        foreach($v as $k) if (!is_string($k) || !preg_match('/^(?:resource-[1-9][0-9]{0,9}|row-[a-f0-9]{64})$/D',$k)) return false;
        return count(array_unique($v))===count($v);
    }
    private static function read($helper,$item,array $p) {
        if ($p['source']==='field') return $item->get($p['value']);
        if ($p['source']==='tv') return $helper->tvValue($item,$p['value']);
        if ($p['source']==='row') return property_exists($item,$p['value'])?$item->{$p['value']}:null;
        return null;
    }
    private static function values($helper,$item,array $props) {
        $raw=[];
        foreach($props as $key=>$p) if ($p['enabled']) $raw[$key]=self::read($helper,$item,$p);
        return $raw;
    }
    private static function mappedRow($helper,$item,$key,$subject,$visible,array $props) {
        $raw=self::values($helper,$item,$props);
        $row=['key'=>$key,'subject'=>$subject,'visible'=>$visible];
        foreach(['authorName','authorType','body','datePublished'] as $field)
            if (array_key_exists($field,$raw)) $row[$field]=$raw[$field];
        // An explicitly empty rating is a text-only review; a failed/denied read is not.
        if (array_key_exists('ratingValue',$raw) && $raw['ratingValue']!=='') {
            $row['rating']=array_intersect_key($raw,array_fill_keys(['ratingValue','worstRating','bestRating'],true));
        }
        return $row;
    }
    private static function emptyResult(array $graph,$reason=null) {
        return ['graph'=>$graph,'issues'=>$reason===null?[]:[['reason'=>$reason]],'generated'=>0,'aggregateGenerated'=>false];
    }
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $graph,$subject,array $config,$evidence=null,bool $configured=false) {
        self::validate($config);
        if (!$config['enabled']) return self::emptyResult($graph);
        if (!$origin || !$helper->isPublic($origin)) return self::emptyResult([],'excluded_origin');
        $matches=0;
        foreach($graph as $node) if (($node['@id']??null)===$subject &&
            in_array($node['@type']??null,SchemaStudioReviewGraph::subjects(),true)) ++$matches;
        if ($matches!==1) return self::emptyResult($graph,'review_subject_unavailable');
        // Only a trusted caller opts into configured selections. Existing unconfirmed drafts
        // remain suppressed; a saved selection is an administrator declaration, not renderer proof.
        $declared=$configured&&$evidence===null;
        $display=$config['list']['selection']??null;
        $aggregateDisplay=($config['aggregate']['displayed']??false)===true;
        if ($declared&&$display===null&&!$aggregateDisplay) return self::emptyResult($graph,'review_visibility_unconfirmed');
        if (!$declared && (!is_array($evidence) || ($evidence['origin']??null)!==(int)$origin->get('id') ||
            ($evidence['context']??null)!==$origin->get('context_key') ||
            ($evidence['subject']??null)!==$subject || ($evidence['digest']??null)!==self::digest($config) ||
            !is_bool($evidence['complete']??null) || !is_bool($evidence['aggregateVisible']??null) ||
            !self::evidenceKeys($evidence['eligible']??null) || !self::evidenceKeys($evidence['visible']??null) ||
            array_diff($evidence['visible'],$evidence['eligible']))) return self::emptyResult($graph,'review_visibility_unconfirmed');
        $list=$config['list'];$items=[];$members=[];$rawKeys=[];$issues=[];$complete=$declared?($config['aggregate']['complete']??false):$evidence['complete'];
        // Calculated aggregate needs the full selected population; authoritative mode can
        // read its own public origin fields without reading a hidden review list.
        if ($list!==null&&(!$declared||$display!==null||($aggregateDisplay&&$config['aggregate']['mode']==='calculated'&&$complete))) {
            if ($list['source']==='migx') {
                $selected=SchemaStudioMigxListSource::readRows($helper,$origin,$list['value'],$list['rowKey']??'MIGX_id');
                foreach($selected['rows'] as $entry) {
                    $key=self::rowKey($list,$entry['key']);$items[$key]=$entry['row'];$rawKeys[$key]=$entry['key'];
                    $members[$key]=['kind'=>'migx','resource_id'=>(int)$origin->get('id'),'row'=>$entry['index']];
                }
                $issues=$selected['issues'];
            } else {
                $selected=SchemaStudioResourceListSource::select($helper,$origin,$list);
                foreach($selected['items'] as $item) {
                    if ($helper->isPublic($item,$origin->get('context_key'))) {
                        $key=self::resourceKey($item->get('id'));$items[$key]=$item;
                        $members[$key]=['kind'=>'resource','resource_id'=>(int)$item->get('id')];
                    }
                }
            }
            if ($selected['truncated'] || count($items)!==$selected['found'] || $issues) $complete=false;
            // A truncated selection cannot establish correct order/offset. Do not silently fill it.
            if ($declared&&($selected['truncated']||($list['source']==='migx'&&$issues))) {
                $items=[];$members=[];$rawKeys=[];$complete=false;
            }
        }
        if ($declared) {
            $visible=[];
            try {
                if ($display!==null) $visible=SchemaStudioConfiguredSelection::keys($items,$display,
                    static function($item,$order){return $item->get($order);},$rawKeys);
            } catch (Throwable $e) {$items=[];$visible=[];$members=[];$complete=false;$issues[]=['reason'=>'review_visibility_unconfirmed'];}
            // Explicit row filtering is a display subset, not proof of a complete rating population.
            if (isset($display['keys'])) $complete=false;
            $evidence=['eligible'=>array_keys($items),'visible'=>$visible,'complete'=>$complete,
                'aggregateVisible'=>$aggregateDisplay];
        }
        // Never treat arbitrary extra source rows as eligible for this subject.
        if (array_diff($evidence['eligible'],array_keys($items)) || array_diff(array_keys($items),$evidence['eligible'])) $complete=false;
        $mode=$config['aggregate']['mode'];
        $keys=$evidence['visible'];
        if ($mode==='calculated' && $complete && $evidence['aggregateVisible'])
            $keys=array_merge($keys,array_values(array_diff($evidence['eligible'],$keys)));
        $rows=[];$visible=array_fill_keys($evidence['visible'],true);
        foreach($keys as $key) {
            if (!isset($items[$key])) {$issues[]=['reason'=>'review_member_unavailable'];$complete=false;continue;}
            $rows[]=self::mappedRow($helper,$items[$key],$key,$subject,isset($visible[$key]),$config['properties']);
        }
        $aggregate=['mode'=>$evidence['aggregateVisible']?$mode:'none'];
        if ($aggregate['mode']==='authoritative') $aggregate['values']=self::values($helper,$origin,$config['aggregate']['properties']);
        if (!$evidence['aggregateVisible'] && $mode!=='none') $issues[]=['reason'=>'aggregate_visibility_unconfirmed'];
        $out=SchemaStudioReviewGraph::build($helper,$origin,$graph,$subject,$rows,$aggregate,$complete);
        // Graph row numbers index the actual resolved array, not the source TV.
        // Only individually visible members can be identified in manager findings.
        foreach($out['issues'] as &$issue) {
            if ($aggregate['mode']==='authoritative'&&($issue['reason']??null)==='invalid_authoritative_aggregate') {
                $issue['diagnostic_member']=['kind'=>'aggregate','resource_id'=>(int)$origin->get('id')];
                continue;
            }
            $index=$issue['row']??null;
            if(!is_int($index)||$index<1||!isset($rows[$index-1])) continue;
            $entry=$rows[$index-1];$key=$entry['key'];
            if($entry['visible']===true&&isset($members[$key])) $issue['diagnostic_member']=$members[$key];
        }
        unset($issue);
        $out['issues']=array_merge($issues,$out['issues']);
        return $out;
    }
}
