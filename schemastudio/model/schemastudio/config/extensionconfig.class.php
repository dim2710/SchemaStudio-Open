<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/singletongraph.class.php';
require_once __DIR__.'/servicepriceconfig.class.php';
require_once dirname(__DIR__).'/helpers/reviewsource.class.php';

/** Portable page extension: references are symbolic, never site-specific URLs. */
final class SchemaStudioExtensionConfig {
    private static function fail() {throw new InvalidArgumentException('SS028_INVALID_EXTENSION');}
    private static function keys($v,array $keys) {
        if (!is_array($v) || array_diff(array_keys($v),$keys) || array_diff($keys,array_keys($v))) self::fail();
    }
    private static function target($v,array $instances) {
        if (in_array($v,['WebPage','ServicePage','SoftwareApplication','Product','CreativeWork',
            'Person','PagePerson','Organization','LocalBusiness','WebSite','RelatedServices','CompanyServices','FAQPage'],true)) return;
        if (is_string($v) && strpos($v,'instance:')===0 && in_array(substr($v,9),array_column($instances,'id'),true)) return;
        self::fail();
    }
    /** New member.* roles deliberately use new property names: older imported
     * instance-level relations must not acquire new semantics on upgrade. */
    public static function memberRoles() {
        $people=['PagePerson','Person','Organization','LocalBusiness'];
        $org=['Organization','LocalBusiness'];
        $related=['ServicePage','Product'];
        $subject=array_merge($people,['ServicePage','Product','SoftwareApplication','CreativeWork']);
        return [
            'Service'=>['member.isRelatedTo'=>$related,'member.provider'=>$people],
            'Product'=>['member.isRelatedTo'=>$related,'member.manufacturer'=>$org],
            'SoftwareApplication'=>['member.creator'=>$people,'member.publisher'=>$people],
            'CreativeWork'=>['member.about'=>$subject,'member.author'=>$people],
            'Person'=>['member.worksFor'=>$org],
            'ImageObject'=>['member.image'=>$subject,'member.creator'=>$people],
        ];
    }
    public static function selectorType($selector) {
        return ['PagePerson'=>'Person','ServicePage'=>'Service'][$selector]??$selector;
    }
    private static function listArray($v,$max) {
        if (!is_array($v) || count($v)>$max || array_keys($v)!==array_keys(array_values($v))) self::fail();
    }
    public static function validate($extension,array $instances) {
        self::keys($extension,['singletons','page','servicePricing','reviews','relations']);
        if (!is_array($extension['singletons']) ||
            array_diff(array_keys($extension['singletons']),SchemaStudioSingletonGraph::types())) self::fail();
        foreach($extension['singletons'] as $type=>$block) SchemaStudioSingletonGraph::validateBlock($type,$block);
        $page=$extension['page'];
        if ($page!==null) {
            self::keys($page,['type','mainEntity']);
            if (!in_array($page['type'],SchemaStudioSingletonGraph::pageTypes(),true)) self::fail();
            if ($page['mainEntity']!==null && $page['mainEntity']!=='none') self::target($page['mainEntity'],$instances);
            if ($page['mainEntity']==='WebPage') self::fail();
        }
        if ($extension['servicePricing']!==null) SchemaStudioServicePriceConfig::validate($extension['servicePricing']);
        self::listArray($extension['reviews'],16);
        $seen=[];
        foreach($extension['reviews'] as $r) {
            self::keys($r,['subject','config']);
            $s=$r['subject'];
            if (!in_array($s,['ServicePage','Product','Organization','LocalBusiness','SoftwareApplication','CreativeWork'],true) ||
                isset($seen[$s])) self::fail();
            $seen[$s]=true;SchemaStudioReviewSource::validate($r['config']);
        }
        self::listArray($extension['relations'],64);
        foreach($extension['relations'] as $r) {
            self::keys($r,['from','property','to']);
            self::target($r['from'],$instances);self::target($r['to'],$instances);
            if ($r['from']===$r['to'] || !is_string($r['property'])) self::fail();
            $p=$r['property'];
            if (strpos($p,'member.')===0) {
                $byId=array_column($instances,'itemType','id');
                $type=strpos($r['from'],'instance:')===0?($byId[substr($r['from'],9)]??null):null;
                if (!in_array($r['to'],self::memberRoles()[$type][$p]??[],true)) self::fail();
            } elseif ($p==='mentions') {
                if ($r['from']!=='WebPage'||strpos($r['to'],'instance:')!==0) self::fail();
            } elseif ($p==='page.provider') {
                if ($r['from']!=='ServicePage'||!in_array($r['to'],self::memberRoles()['Service']['member.provider'],true)) self::fail();
            } elseif ($p==='manufacturer') {
                if ($r['from']!=='Product'||!in_array($r['to'],['Organization','LocalBusiness'],true)) self::fail();
            } elseif ($p==='about') {
                if (!in_array($r['from'],['CreativeWork','FAQPage'],true)||
                    !in_array($r['to'],self::memberRoles()['CreativeWork']['member.about'],true)) self::fail();
            } elseif (!in_array($p,['worksFor','provider','author','creator','publisher'],true)) self::fail();
        }
        return $extension;
    }
    public static function emptyConfig() {
        return ['singletons'=>[],'page'=>null,'servicePricing'=>null,'reviews'=>[],'relations'=>[]];
    }
}
