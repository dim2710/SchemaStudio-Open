<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/entitybuilder.class.php';
require_once dirname(__DIR__).'/helpers/resourcelistsource.class.php';
require_once dirname(__DIR__).'/helpers/migxlistsource.class.php';
require_once dirname(__DIR__).'/helpers/gallerylistsource.class.php';

/** Compose additional list nodes and member entities; never mutate the legacy graph. */
final class SchemaStudioItemListGraph {
    const MAX_TOTAL_CANDIDATES=1000;
    const MAX_STAGED_BYTES=1048576;
    const MAX_ENTITY_BYTES=65536;
    const MAX_ISSUES=500;

    private static function issue(array &$out,$instance,array $issue) {
        ++$out['issueCount'];
        if(count($out['issues'])<self::MAX_ISSUES) $out['issues'][]=['instance'=>$instance]+$issue;
    }
    /** Resolve omission effects against actual list membership after all composition gates. */
    private static function finishEffects(array &$out,array $generated) {
        foreach($out['issues'] as &$issue) {
            $id=$issue['diagnostic_entity_id']??null;
            unset($issue['diagnostic_entity_id']);
            if (!is_string($id)) continue;
            $node=$generated[$issue['instance']][$id]??null;
            if ($node===null) $issue['effect']='item_omitted';
            elseif (($issue['reason']??null)==='partial') $issue['effect']='property_partial';
            else {
                // A compatible definition from another list or the legacy graph can supply the property.
                $property=explode('.',(string)($issue['property']??''),2)[0];
                $issue['effect']=array_key_exists($property,$node)?'mapping_omitted':'property_omitted';
            }
        }
        unset($issue);
    }

    private static function merge(array $a,array $b) {
        foreach($b as $key=>$v) {
            if(array_key_exists($key,$a) && $a[$key]!==$v) return null;
            $a[$key]=$v;
        }
        return $a;
    }
    private static function indexLegacy($value,array &$index,$depth=0) {
        if(!is_array($value)) return;
        if($depth>32) throw new InvalidArgumentException('SS028_LEGACY_GRAPH_DEPTH');
        if(isset($value['@id'],$value['@type']) && is_string($value['@id'])) {
            $id=$value['@id'];
            if(!array_key_exists($id,$index)) $index[$id]=$value;
            elseif($index[$id]!==null) $index[$id]=self::merge($index[$id],$value);
        }
        foreach($value as $v) if(is_array($v)) self::indexLegacy($v,$index,$depth+1);
    }
    private static function size($value) {
        $json=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        return $json===false?PHP_INT_MAX:strlen($json);
    }
    private static function listName($helper,$name) {
        $name=$helper->cleanText($name);
        return is_string($name) && $name!=='' && strpos($name,'[[')===false &&
            strpos($name,']]')===false && !preg_match('/^\s*@[a-z]/i',$name)?$name:null;
    }
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $instances,array $legacyGraph=[],?SchemaStudioGalleryReader $gallery=null,?SchemaStudioModxBase $configuredModx=null,bool $managerPreview=false) {
        $instances=SchemaStudioInstanceConfig::validate($instances,SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
        $out=['graph'=>[],'stats'=>[],'issues'=>[],'issueCount'=>0,'issuesTruncated'=>false,'examined'=>0];
        if(!$origin || !$helper->isPublic($origin)) {
            self::issue($out,null,['reason'=>'excluded_origin']);
            return $out;
        }
        $url=$helper->makeUrl($origin->get('id'));
        if(SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null) {
            self::issue($out,null,['reason'=>'invalid_identity']);
            return $out;
        }
        $legacy=[];self::indexLegacy($legacyGraph,$legacy);
        $nodes=[];$lists=[];$sizeConflicts=[];$stagedBytes=0;$overBudget=false;
        foreach($instances as $instance) {
            $key=$instance['id'];
            $out['stats'][$key]=['found'=>0,'accepted'=>0,'generated'=>0,'excluded'=>0,'truncated'=>false];
            if(!$instance['enabled']) continue;
            $source=$instance['list']['source'];
            $listId=$url.'#list-'.$key;
            if(array_key_exists($listId,$legacy)) {
                self::issue($out,$key,['reason'=>'list_identity_collision']);continue;
            }
            if(in_array($source,['gallery','gallery-tv'],true) && $gallery===null && ($configuredModx===null||!isset($instance['list']['selection']))) {
                self::issue($out,$key,['reason'=>'adapter_unavailable']);continue;
            }
            // Reserve a complete per-list candidate budget; never weaken the existing 200 limit.
            if($out['examined']+SchemaStudioResourceHelper::MAX_CANDIDATES>self::MAX_TOTAL_CANDIDATES) {
                $out['stats'][$key]['truncated']=true;
                self::issue($out,$key,['reason'=>'total_candidate_budget']);continue;
            }
            $candidates=[];$members=[];
            if($source==='migx') {
                $selection=SchemaStudioMigxListSource::build($helper,$origin,$instance,$members);
                $candidates=$selection['items'];
                foreach($selection['issues'] as $issue) self::issue($out,$key,$issue);
            } elseif(in_array($source,['gallery','gallery-tv'],true)) {
                $reader=$gallery;
                if ($reader===null&&$configuredModx!==null) {
                    $probe=null;$reader=SchemaStudioGalleryReader::configured($configuredModx,$helper,$origin,$instance['list'],$probe,$managerPreview);
                }
                $selection=SchemaStudioGalleryListSource::build($helper,$origin,$instance,$reader,$members);
                // Configured selection may scan up to 200 membership rows even if display limit is small.
                if ($gallery===null&&$configuredModx!==null) $out['examined']+=SchemaStudioResourceHelper::MAX_CANDIDATES-min(SchemaStudioResourceHelper::MAX_CANDIDATES,$selection['found']);
                $candidates=$selection['items'];
                foreach($selection['issues'] as $issue) self::issue($out,$key,$issue);
            } else {
                $selection=SchemaStudioResourceListSource::select($helper,$origin,$instance['list']);
                // Stream entity construction so the staging bound is enforced before collecting a whole list.
                $candidates=(function()use($helper,$origin,$instance,$selection,$key,&$out){
                    foreach($selection['items'] as $item) {
                        $built=SchemaStudioEntityBuilder::fromResource($helper,$origin,$item,$instance);
                        foreach($built['issues'] as $issue) self::issue($out,$key,['resource_id'=>(int)$item->get('id')]+$issue+
                            ($built['node']===null?['effect'=>'item_omitted']:['diagnostic_entity_id'=>$built['node']['@id']]));
                        if($built['node']!==null) yield (int)$item->get('id')=>$built['node'];
                    }
                })();
            }
            $out['examined']+=min(SchemaStudioResourceHelper::MAX_CANDIDATES,$selection['found']);
            $out['stats'][$key]=['found'=>$selection['found'],'accepted'=>$selection['accepted'],'generated'=>0,
                'excluded'=>$selection['found'],'truncated'=>$selection['truncated']];
            if($selection['truncated']) self::issue($out,$key,['reason'=>'source_candidate_budget']);
            $list=['@type'=>'ItemList','@id'=>$listId];
            $name=self::listName($helper,$instance['name']);
            if($name!==null) $list['name']=$name;
            elseif($instance['name']!=='') self::issue($out,$key,['reason'=>'invalid_list_name']);
            $ids=[];
            foreach($candidates as $index=>$node) {
                // Resource generator keys are actual resource IDs. Adapter offsets refer only to
                // successfully built nodes, never to the original unfiltered row ordinal.
                $member=in_array($source,['migx','gallery','gallery-tv'],true)?($members[$index]??[]):['resource_id'=>$index];
                $id=$node['@id'];$bytes=self::size($node);
                if($bytes>self::MAX_ENTITY_BYTES) {
                    self::issue($out,$key,['reason'=>'entity_size','effect'=>'item_omitted']+$member);continue;
                }
                $stagedBytes+=$bytes;
                if($stagedBytes>self::MAX_STAGED_BYTES) {
                    $overBudget=true;break 2;
                }
                if(!array_key_exists($id,$nodes)) $nodes[$id]=$node;
                elseif($nodes[$id]!==null) {
                    $nodes[$id]=self::merge($nodes[$id],$node);
                    if($nodes[$id]!==null && self::size($nodes[$id])>self::MAX_ENTITY_BYTES) {$nodes[$id]=null;$sizeConflicts[$id]=true;}
                }
                // Different actual members can resolve to the same entity URL. Retain all of
                // their bounded provenance, without choosing one arbitrarily or rescanning.
                $ids[$id][]=$member;
            }
            $lists[$key]=['node'=>$list,'members'=>$ids];
        }
        if($overBudget) {
            self::issue($out,null,['reason'=>'total_entity_bytes']);
            self::finishEffects($out,[]);
            $out['issuesTruncated']=$out['issueCount']>count($out['issues']);
            return $out;
        }
        $resolved=[];$append=[];$conflicts=[];
        foreach($nodes as $id=>$node) {
            if($node===null) {$conflicts[$id]=isset($sizeConflicts[$id])?'merged_entity_size':'entity_identity_conflict';continue;}
            if(array_key_exists($id,$legacy)) {
                // Existing graphs are never overwritten or enriched silently. Only reuse compatible subsets.
                if($legacy[$id]===null || self::merge($legacy[$id],$node)!==$legacy[$id]) {
                    $conflicts[$id]='legacy_identity_conflict';continue;
                }
                $resolved[$id]=true;
            } else {
                $resolved[$id]=true;$append[$id]=$node;
            }
        }
        $used=[];$generatedMembers=[];
        foreach($lists as $key=>$list) {
            $items=[];
            foreach($list['members'] as $id=>$sources) {
                if(!isset($resolved[$id])) {
                    foreach($sources as $member) self::issue($out,$key,['reason'=>$conflicts[$id]??'unresolved_identity','effect'=>'item_omitted']+$member);
                    continue;
                }
                $used[$id]=true;$generatedMembers[$key][$id]=$legacy[$id]??$nodes[$id];
                $items[]=['@type'=>'ListItem','position'=>count($items)+1,'item'=>['@id'=>$id]];
            }
            $n=count($items);
            $out['stats'][$key]['generated']=$n;
            $out['stats'][$key]['excluded']=$out['stats'][$key]['found']-$n;
            if($n) $out['graph'][]=$list['node']+['numberOfItems'=>$n,'itemListElement'=>$items];
        }
        foreach($append as $id=>$node) if(isset($used[$id])) $out['graph'][]=$node;
        if(self::size($out['graph'])>self::MAX_STAGED_BYTES) {
            $out['graph']=[];$generatedMembers=[];
            foreach($out['stats'] as &$stats) {$stats['generated']=0;$stats['excluded']=$stats['found'];}unset($stats);
            self::issue($out,null,['reason'=>'total_graph_bytes']);
        }
        self::finishEffects($out,$generatedMembers);
        $out['issuesTruncated']=$out['issueCount']>count($out['issues']);
        return $out;
    }
}
