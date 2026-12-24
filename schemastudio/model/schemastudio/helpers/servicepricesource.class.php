<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once dirname(__DIR__).'/config/servicepriceconfig.class.php';
require_once dirname(__DIR__).'/servicepricing.class.php';
require_once __DIR__.'/resourcelistsource.class.php';
require_once __DIR__.'/migxlistsource.class.php';

/** Internal source resolver; must only be integrated with trusted visible-data selection. */
final class SchemaStudioServicePriceSource {
    private static function emptyResult($reason=null) {
        return ['offers'=>[],'issues'=>$reason===null?[]:[['reason'=>$reason]],'nextTransition'=>null,'discounts'=>[]];
    }
    private static function card(SchemaStudioResourceHelper $helper,$item,array $card) {
        $pricing=['mode'=>$card['mode']];
        $values=[];
        // Resolve only the active price mode; never read retained inactive draft mappings.
        $read=function($p)use($helper,$item) {
            if ($p['source']==='manual') return $p['value'];
            if ($p['source']==='field') return $item->get($p['value']);
            if ($p['source']==='tv') return $helper->tvValue($item,$p['value']);
            if ($p['source']==='row') return property_exists($item,$p['value'])?$item->{$p['value']}:null;
            return null;
        };
        if ($pricing['mode']==='mapped') $pricing['mode']=$read($card['properties']['mode']);
        if (!in_array($pricing['mode'],['none','fixed','from','range'],true)) $pricing['mode']=null;
        $keys=[];
        if ($pricing['mode']==='fixed') $keys=['price','previousPrice'];
        elseif ($pricing['mode']==='from') $keys=['minPrice'];
        elseif ($pricing['mode']==='range') $keys=['minPrice','maxPrice'];
        if ($keys) $keys=array_merge($keys,['currency','unit','quantity','validFrom','validThrough','priceValidUntil','name','description']);
        foreach($keys as $key) {
            $p=$card['properties'][$key]??null;
            if ($p===null || !$p['enabled']) continue;
            $value=$read($p);
            if ($key==='name' || $key==='description') {
                // Use existing text cleaning but reject dynamic tags first and after decoding.
                if (is_string($value) && strlen($value)<=65536 && strpos($value,'[[')===false &&
                    strpos($value,']]')===false && !preg_match('/^\s*@[a-z]/i',$value)) {
                    $value=$helper->cleanText($value);
                }
                $values[$key]=$value;
            } else $pricing[$key]=$value;
        }
        return $values+['pricing'=>$pricing];
    }
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $config,DateTimeImmutable $now,DateTimeZone $zone,$allowManual=true) {
        $config=SchemaStudioServicePriceConfig::validate($config,$allowManual);
        if ($config['mode']==='none') return self::emptyResult();
        if (!$origin || !$helper->isPublic($origin)) return self::emptyResult('excluded_origin');
        if ($config['mode']==='ordinary') {
            $card=self::card($helper,$origin,$config['ordinary']);
            return SchemaStudioServicePricing::build(['mode'=>'ordinary','ordinary'=>$card['pricing']],$now,$zone);
        }
        $t=$config['tariffs'];$resolved=[];$issues=[];
        if ($t['source']==='slots') {
            foreach($t['slots'] as $slot) {
                if (!$slot['enabled']) continue;
                $resolved[]=['key'=>$slot['key'],'enabled'=>true]+self::card($helper,$origin,$slot['card']);
            }
        } elseif ($t['source']==='resources') {
            $draft=$t['resources'];$list=$draft['list'];
            $selected=SchemaStudioResourceListSource::select($helper,$origin,$list);
            if ($selected['truncated'] || count($selected['items'])>SchemaStudioServicePricing::MAX_TARIFFS)
                return self::emptyResult('tariff_source_budget');
            foreach($selected['items'] as $item) {
                if (!$helper->isPublic($item,$origin->get('context_key'))) continue;
                $resolved[]=['key'=>'resource-'.(int)$item->get('id'),'enabled'=>true]+self::card($helper,$item,$draft['card']);
            }
        } else {
            $draft=$t['migx'];$list=$draft['list'];
            $selected=SchemaStudioMigxListSource::readRows($helper,$origin,$list['value'],$list['rowKey']??'MIGX_id');
            if ($selected['truncated'] || $selected['found']>SchemaStudioServicePricing::MAX_TARIFFS)
                return self::emptyResult('tariff_source_budget');
            $issues=$selected['issues'];
            foreach($selected['rows'] as $row) {
                $key='row-'.hash('sha256',$list['value']."\0".($list['rowKey']??'MIGX_id')."\0".$row['key']);
                $resolved[]=['key'=>$key,'enabled'=>true]+self::card($helper,$row['row'],$draft['card']);
            }
        }
        $out=SchemaStudioServicePricing::build(['mode'=>'tariffs','tariffs'=>$resolved],$now,$zone);
        $out['issues']=array_merge($issues,$out['issues']);
        return $out;
    }
}
