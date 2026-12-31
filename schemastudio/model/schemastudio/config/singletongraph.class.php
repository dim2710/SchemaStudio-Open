<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/entitybuilder.class.php';

/** Internal singleton contract. Global profile and page configuration remain separate. */
final class SchemaStudioSingletonGraph {
    private static function fail($field) {
        throw new InvalidArgumentException('SS028_INVALID_SINGLETON: '.$field);
    }
    private static function keys($value,array $keys,$field) {
        if (!is_array($value) || array_diff(array_keys($value),$keys) || array_diff($keys,array_keys($value))) self::fail($field);
    }
    public static function pageTypes() {
        return ['WebPage','AboutPage','ContactPage','CollectionPage','ItemPage','ProfilePage'];
    }
    public static function types() {
        return ['SoftwareApplication','Product','CreativeWork','Person'];
    }
    private static function id($id) {
        return SchemaStudioGlobalGraph::url($id)!==null && (bool)parse_url($id,PHP_URL_FRAGMENT);
    }
    public static function validateBlock($type,$block,$global=false) {
        if ($global?$type!=='Person':!in_array($type,self::types(),true)) self::fail('type');
        self::keys($block,['enabled','properties'],'block');
        if (!is_bool($block['enabled']) || !is_array($block['properties'])) self::fail('block');
        $registry=SchemaStudioPropertyRegistry::manifest()[$type];
        foreach($block['properties'] as $name=>$p) {
            if (!isset($registry[$name])) self::fail('property');
            self::keys($p,['enabled','source','value'],'mapping');
            if (!is_bool($p['enabled']) || !is_string($p['value']) || strlen($p['value'])>10000 ||
                preg_match('//u',$p['value'])!==1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$p['value'])) self::fail('mapping');
            $allowed=$global?['manual']:array_merge(['manual'],array_intersect(['field','tv','url'],$registry[$name]['sources']));
            if (!in_array($p['source'],$allowed,true)) self::fail('source');
            if (!$p['enabled'] && $p['value']==='') continue;
            if ($p['source']==='field' && !in_array($p['value'],SchemaStudioPropertyRegistry::resourceFields(),true)) self::fail('field');
            if ($p['source']==='tv' && !preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$p['value'])) self::fail('tv');
            if ($p['source']==='url' && $p['value']!=='') self::fail('url mapping');
        }
        return $block;
    }
    public static function validatePage($page) {
        self::keys($page,['type','mainEntity'],'page');
        if (!in_array($page['type'],self::pageTypes(),true)) self::fail('page.type');
        if ($page['mainEntity']!==null && $page['mainEntity']!=='none' && !self::id($page['mainEntity'])) self::fail('page.mainEntity');
        return $page;
    }
    private static function values($helper,$origin,array $block,$url,$type) {
        $registry=SchemaStudioPropertyRegistry::manifest()[$type];
        $raw=[];
        foreach($block['properties'] as $key=>$p) {
            if (!$p['enabled']) continue;
            if ($p['source']==='manual') $raw[$key]=$p['value'];
            elseif ($p['source']==='field') $raw[$key]=$origin->get($p['value']);
            elseif ($p['source']==='tv') $raw[$key]=$helper->tvValue($origin,$p['value'],$registry[$key]['kind']==='url');
            elseif ($p['source']==='url') $raw[$key]=$url;
        }
        return $raw;
    }
    /** The caller must pass the selected public context's trusted canonical base and profile. */
    public static function person(SchemaStudioResourceHelper $helper,$base,array $block) {
        self::validateBlock('Person',$block,true);
        if (!$block['enabled']) return ['node'=>null,'issues'=>[]];
        if (SchemaStudioGlobalGraph::url($base)===null || parse_url($base,PHP_URL_FRAGMENT)!==null)
            return ['node'=>null,'issues'=>[['reason'=>'invalid_global_base']]];
        $base=SchemaStudioGlobalGraph::base($base);
        $raw=self::values($helper,null,$block,$base,'Person');
        // Do not resolve a global profile's relative URL against the current resource/site context.
        foreach(['url','image'] as $key) if (isset($raw[$key]) && SchemaStudioGlobalGraph::url($raw[$key])===null) $raw[$key]=null;
        return SchemaStudioEntityBuilder::fromValues($helper,'Person',$base.'#person',$raw);
    }
    private static function index(array $graph) {
        $idx=[];
        foreach($graph as $i=>$n) {
            if (!is_array($n) || !isset($n['@id'],$n['@type']) || !is_string($n['@id']) || !is_string($n['@type'])) continue;
            $id=$n['@id'];
            $idx[$id]=array_key_exists($id,$idx)?null:$i;
        }
        return $idx;
    }
    private static function definitions($v,array &$ids,$depth=0) {
        if (!is_array($v)) return;
        if ($depth>32) self::fail('graph depth');
        if (isset($v['@id'],$v['@type']) && is_string($v['@id'])) $ids[$v['@id']]=true;
        foreach($v as $x) if (is_array($x)) self::definitions($x,$ids,$depth+1);
    }
    private static function allowedRelation($from,$property,$to) {
        $people=['Person','Organization','LocalBusiness'];
        if ($property==='mentions') return in_array($from,self::pageTypes(),true) && $to==='ItemList';
        if ($property==='worksFor') return $from==='Person' && in_array($to,['Organization','LocalBusiness'],true);
        if ($property==='provider') return $from==='Service' && in_array($to,$people,true);
        if ($property==='manufacturer') return $from==='Product' && in_array($to,['Organization','LocalBusiness'],true);
        if ($property==='about') return in_array($from,['CreativeWork','FAQPage'],true) &&
            in_array($to,array_merge($people,['Service','Product','SoftwareApplication','CreativeWork']),true);
        if (in_array($property,['author','creator','publisher'],true)) {
            return in_array($from,array_merge(self::pageTypes(),['WebSite','SoftwareApplication','CreativeWork']),true) &&
                in_array($to,$people,true);
        }
        return false;
    }
    /** Explicit append/retag/link composition. No implicit priority, no DB writes.
     * $personProfile is separately loaded from the selected context by the future caller. */
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $legacy,array $blocks,
        $page=null,$personProfile=null,array $relations=[]) {
        if (array_diff(array_keys($blocks),self::types()) || count($relations)>64 ||
            array_keys($relations)!==array_keys(array_values($relations))) self::fail('composition');
        foreach($blocks as $type=>$block) self::validateBlock($type,$block);
        if ($page!==null) self::validatePage($page);
        if ($personProfile!==null) {
            self::keys($personProfile,['context','base','block'],'profile');
            if (!is_string($personProfile['context']) || !is_string($personProfile['base'])) self::fail('profile');
            self::validateBlock('Person',$personProfile['block'],true);
        }
        foreach($relations as $r) {
            self::keys($r,['from','property','to'],'relation');
            if (!self::id($r['from']) || !self::id($r['to']) ||
                !in_array($r['property'],['worksFor','provider','author','creator','publisher','manufacturer','about','mentions'],true)) self::fail('relation');
        }
        $out=['graph'=>$legacy,'issues'=>[]];
        if (!$origin || !$helper->isPublic($origin)) return ['graph'=>[],'issues'=>[['reason'=>'excluded_origin']]];
        $url=$helper->makeUrl($origin->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null)
            return ['graph'=>$legacy,'issues'=>[['reason'=>'invalid_identity']]];
        $ids=[];self::definitions($legacy,$ids);
        $append=function($built,$type)use(&$out,&$ids) {
            foreach($built['issues'] as $issue) $out['issues'][]=['block'=>$type]+$issue;
            if ($built['node']===null) return;
            $n=$built['node'];$id=$n['@id'];
            if (isset($ids[$id])) {$out['issues'][]=['block'=>$type,'reason'=>'identity_collision'];return;}
            $ids[$id]=true;$out['graph'][]=$n;
        };
        foreach($blocks as $type=>$block) {
            if (!$block['enabled']) continue;
            $append(SchemaStudioEntityBuilder::fromValues($helper,$type,$url.'#'.($type==='Person'?'page-person':strtolower($type)),
                self::values($helper,$origin,$block,$url,$type)),$type);
        }
        if ($personProfile!==null && $personProfile['block']['enabled']) {
            if ($personProfile['context']!==$origin->get('context_key')) $out['issues'][]=['block'=>'Person','reason'=>'context_mismatch'];
            else $append(self::person($helper,$personProfile['base'],$personProfile['block']),'Person');
        }
        $idx=self::index($out['graph']);$pageId=$url.'#webpage';
        if ($page!==null) {
            if (!isset($idx[$pageId]) || !in_array($out['graph'][$idx[$pageId]]['@type'],self::pageTypes(),true)) {
                $out['issues'][]=['block'=>'WebPage','reason'=>'page_unavailable'];
            } else {
                $n=&$out['graph'][$idx[$pageId]];
                $target=$page['mainEntity'];
                if ($target!==null) {
                    unset($n['mainEntity']);
                    if ($target!=='none') {
                        if (isset($idx[$target]) && $target!==$pageId) $n['mainEntity']=['@id'=>$target];
                        else $out['issues'][]=['block'=>'WebPage','reason'=>'main_entity_unavailable'];
                    }
                }
                $type=$page['type'];
                if ($type==='ProfilePage') {
                    $ref=$n['mainEntity']['@id']??null;
                    if ($ref===null || !isset($idx[$ref]) || !in_array($out['graph'][$idx[$ref]]['@type'],['Person','Organization','LocalBusiness'],true)) {
                        $out['issues'][]=['block'=>'WebPage','reason'=>'profile_subject_required'];$type='WebPage';
                    }
                }
                $n['@type']=$type;unset($n);
            }
        }
        // Reject competing explicit targets rather than select by ordering.
        $groups=[];
        foreach($relations as $r) {
            $k=$r['from']."\0".$r['property'];
            $groups[$k][$r['to']]=$r;
        }
        foreach($groups as $group) {
            // mentions is multi-valued. All other explicit roles remain single-target.
            $first=reset($group);
            if ($first['property']==='mentions') {
                foreach($group as $r) {
                    $from=$r['from'];$to=$r['to'];
                    if ($from===$to || !isset($idx[$from],$idx[$to]) ||
                        !self::allowedRelation($out['graph'][$idx[$from]]['@type'],'mentions',$out['graph'][$idx[$to]]['@type'])) {
                        $out['issues'][]=['reason'=>'relation_target_unavailable_or_incompatible'];continue;
                    }
                    $n=&$out['graph'][$idx[$from]];
                    $old=$n['mentions']??[];
                    $values=is_array($old)&&array_keys($old)===array_keys(array_values($old))?$old:[$old];
                    $present=false;
                    foreach($values as $v) if(is_array($v)&&($v['@id']??null)===$to) {$present=true;break;}
                    if(!$present) {$values[]=['@id'=>$to];$n['mentions']=$values;}
                    unset($n);
                }
                continue;
            }
            if (count($group)!==1) {$out['issues'][]=['reason'=>'relation_conflict'];continue;}
            $r=reset($group);$from=$r['from'];$to=$r['to'];$p=$r['property'];
            if ($from===$to || !isset($idx[$from],$idx[$to]) ||
                !self::allowedRelation($out['graph'][$idx[$from]]['@type'],$p,$out['graph'][$idx[$to]]['@type'])) {
                $out['issues'][]=['reason'=>'relation_target_unavailable_or_incompatible'];continue;
            }
            $n=&$out['graph'][$idx[$from]];
            if (array_key_exists($p,$n) && $n[$p]!==['@id'=>$to]) $out['issues'][]=['reason'=>'existing_relation_conflict'];
            else $n[$p]=['@id'=>$to];
            unset($n);
        }
        return $out;
    }
}
