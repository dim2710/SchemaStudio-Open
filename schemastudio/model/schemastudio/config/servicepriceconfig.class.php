<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/templateconfig.class.php';

/** Internal strict mapping contract. Does not migrate or write stored configuration. */
final class SchemaStudioServicePriceConfig {
    const MAX_TARIFFS=64;
    const MAX_BYTES=262144;

    private static function fail($field) {
        throw new InvalidArgumentException('SS028_INVALID_PRICE_CONFIG: '.$field);
    }
    private static function keys($v,array $expected,$path) {
        if (!is_array($v) || array_diff(array_keys($v),$expected) || array_diff($expected,array_keys($v))) self::fail($path);
    }
    private static function listArray($v,$max,$path) {
        if (!is_array($v) || count($v)>$max || array_keys($v)!==array_keys(array_values($v))) self::fail($path);
    }
    private static function key($v,$path) {
        if (!is_string($v) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D',$v)) self::fail($path);
    }
    private static function mapping($p,array $allowed,$path,$key) {
        self::keys($p,['enabled','source','value'],$path);
        if (!is_bool($p['enabled']) || !in_array($p['source'],$allowed,true) || !is_string($p['value']) ||
            strlen($p['value'])>4096 || preg_match('//u',$p['value'])!==1 ||
            preg_match('/[\x00-\x1f\x7f]/',$p['value'])) self::fail($path);
        if (!$p['enabled'] && $p['value']==='') return;
        if ($p['source']==='field') {
            if (!in_array($p['value'],SchemaStudioTemplateConfig::fields(),true)) self::fail($path.'.field');
        } elseif ($p['source']!=='manual') self::key($p['value'],$path.'.key');
    }
    private static function card($card,array $allowed,$path,$tariff,$mapped) {
        self::keys($card,['mode','properties'],$path);
        $modes=['none','fixed','from','range'];
        if ($mapped) $modes[]='mapped';
        if (!in_array($card['mode'],$modes,true) || !is_array($card['properties'])) self::fail($path);
        $keys=['price','minPrice','maxPrice','currency','unit','quantity','validFrom','validThrough','priceValidUntil','previousPrice'];
        if ($tariff) $keys=array_merge($keys,['name','description']);
        if ($mapped) $keys[]='mode';
        foreach($card['properties'] as $key=>$p) {
            if (!in_array($key,$keys,true)) self::fail($path.'.properties');
            self::mapping($p,$allowed,$path.'.properties',$key);
        }
        if ($card['mode']==='mapped' && empty($card['properties']['mode']['enabled'])) self::fail($path.'.mode');
    }
    private static function listSource($list,$kind) {
        if ($kind==='migx') {
            $keys=['source','value'];if (is_array($list)&&array_key_exists('rowKey',$list))$keys[]='rowKey';
            self::keys($list,$keys,'tariffs.list');
            if ($list['source']!=='migx') self::fail('tariffs.list.source');
            self::key($list['value'],'tariffs.list.value');
            if (isset($list['rowKey'])) self::key($list['rowKey'],'tariffs.list.rowKey');
            elseif (array_key_exists('rowKey',$list)) self::fail('tariffs.list.rowKey');
            return;
        }
        self::keys($list,['source','value'],'tariffs.list');
        $v=$list['value'];
        if (!is_string($v) || strlen($v)>4000) self::fail('tariffs.list.value');
        switch($list['source']) {
            case 'children': if ($v!=='') self::fail('tariffs.list.value');break;
            case 'tv': self::key($v,'tariffs.list.value');break;
            case 'ids':case 'parents':
                if (!preg_match('/^[1-9][0-9]{0,9}(?:[ ,]+[1-9][0-9]{0,9})*$/D',$v)) self::fail('tariffs.list.value');
                foreach(preg_split('/[ ,]+/',$v) as $id) if ((float)$id>min(4294967295,PHP_INT_MAX)) self::fail('tariffs.list.value');
                break;
            default:self::fail('tariffs.list.source');
        }
    }
    /** allowManual is trusted context: false for a cyclic Service member, true for a singleton. */
    public static function validate($config,$allowManual=true) {
        self::keys($config,['mode','ordinary','tariffs'],'pricing');
        if (!in_array($config['mode'],['none','ordinary','tariffs'],true)) self::fail('pricing.mode');
        $allowed=$allowManual?['manual','field','tv']:['field','tv'];
        self::card($config['ordinary'],$allowed,'ordinary',false,false);
        $t=$config['tariffs'];
        self::keys($t,['source','slots','resources','migx'],'tariffs');
        if (!in_array($t['source'],['slots','resources','migx'],true)) self::fail('tariffs.source');
        self::listArray($t['slots'],self::MAX_TARIFFS,'tariffs.slots');
        $seen=[];
        foreach($t['slots'] as $slot) {
            self::keys($slot,['key','enabled','card'],'tariffs.slot');
            self::key($slot['key'],'tariffs.slot.key');
            if (!is_bool($slot['enabled']) || isset($seen[$slot['key']])) self::fail('tariffs.slot');
            $seen[$slot['key']]=true;
            self::card($slot['card'],$allowed,'tariffs.slot.card',true,false);
        }
        foreach(['resources','migx'] as $kind) {
            $draft=$t[$kind];
            if ($draft===null) continue;
            self::keys($draft,['list','card'],'tariffs.'.$kind);
            self::listSource($draft['list'],$kind);
            self::card($draft['card'],$kind==='migx'?['row']:['field','tv'],'tariffs.'.$kind.'.card',true,true);
        }
        if ($config['mode']==='tariffs' && $t['source']!=='slots' && $t[$t['source']]===null) self::fail('tariffs.active_source');
        $encoded=json_encode($config,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($encoded===false || strlen($encoded)>self::MAX_BYTES) self::fail('pricing.size');
        return $config;
    }
}
