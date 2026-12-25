<?php

// SchemaStudio: protect internal PHP files from direct HTTP access.
if (PHP_SAPI !== 'cli' && (
    !defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) &&
     realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__)
)) {
    http_response_code(403);
    exit;
}


/** Context-local profile. Storage and structural validation are independent of graph generation. */
final class SchemaStudioGlobalConfig {
    const MAX_BYTES = 262144;
    const FORMAT = 'schemastudio/global-config';
    public static function fields() {return [
        'organization'=>['name','legalName','alternateName','description','url','logo','image','telephone','email','taxID','areaServed'],
        'website'=>['name','url','alternateName','description','inLanguage'],
        'localbusiness'=>['name','description','url','logo','image','telephone','email','priceRange','areaServed'],
    ];}
    public static function addressFields() {return ['streetAddress','addressLocality','addressRegion','postalCode','addressCountry'];}
    public static function defaults() {
        $c=['version'=>'1.0','enabled'=>false,'base'=>'','mode'=>'organization','links'=>['publisher'=>'none','pagePublisher'=>false,'provider'=>'none','isPartOf'=>false,'nestedProvider'=>false]];
        foreach (self::fields() as $k=>$fields) {$b=['enabled'=>false];foreach ($fields as $f)$b[$f]='';if ($k!=='website') {$b['sameAs']=[];$b['address']=array_fill_keys(self::addressFields(),'');}if ($k==='localbusiness') {$b['latitude']='';$b['longitude']='';$b['hours']=[];}$c[$k]=$b;}
        $c['sources']=['website.inLanguage'=>'cultureKey','website.name'=>'site_name','website.url'=>'site_url'];return $c;
    }
    public static function sourceOptions() {return ['organization.name'=>['site_name'],'organization.url'=>['site_url'],'website.name'=>['site_name'],'website.url'=>['site_url'],'website.inLanguage'=>['cultureKey'],'localbusiness.name'=>['site_name'],'localbusiness.url'=>['site_url']];}
    private static function _invalid() {throw new InvalidArgumentException('Неверная структура глобальной конфигурации.');}
    private static function _text($v) {if (!is_string($v)||strlen($v)>8192||!preg_match('//u',$v))self::_invalid();return trim($v);}
    private static function _keys($v,$allowed) {if (!is_array($v)||array_diff(array_keys($v),$allowed))self::_invalid();}
    private static function _flag($v) {if (!is_bool($v))self::_invalid();return $v;}
    private static function _listOf($v,$max) {if (!is_array($v)||array_values($v)!==$v||count($v)>$max)self::_invalid();return $v;}
    public static function validate($raw) {
        $c=self::defaults();self::_keys($raw,array_keys($c));if (($raw['version']??null)!=='1.0')self::_invalid();
        foreach (['enabled','base','mode'] as $k)if (array_key_exists($k,$raw))$c[$k]=$k==='enabled'?self::_flag($raw[$k]):self::_text($raw[$k]);
        if (!in_array($c['mode'],['organization','single','branch'],true))self::_invalid();
        if (isset($raw['links'])) {self::_keys($raw['links'],array_keys($c['links']));foreach ($raw['links'] as $k=>$v) {if (in_array($k,['publisher','provider'],true)) {if (!in_array($v,['none','organization','localbusiness'],true))self::_invalid();$c['links'][$k]=$v;} else $c['links'][$k]=self::_flag($v);}}
        foreach (self::fields() as $k=>$fields) {if (!array_key_exists($k,$raw))continue;$b=$raw[$k];self::_keys($b,array_keys($c[$k]));foreach ($b as $f=>$v) {
            if ($f==='enabled')$c[$k][$f]=self::_flag($v);
            elseif ($f==='address') {self::_keys($v,self::addressFields());foreach ($v as $a=>$s)$c[$k][$f][$a]=self::_text($s);} elseif ($f==='sameAs') {$c[$k][$f]=array_values(array_unique(array_filter(array_map([self::class,'_text'],self::_listOf($v,100)),function($x) {return $x!=='';})));} elseif ($f==='hours') {$c[$k][$f]=[];foreach (self::_listOf($v,100) as $row) {self::_keys($row,['days','opens','closes','mode']);$days=array_map([self::class,'_text'],self::_listOf($row['days']??[],7));$mode=$row['mode']??'interval';if (!in_array($mode,['interval','allDay','closed'],true))self::_invalid();$c[$k][$f][]=['days'=>array_values(array_unique($days)),'opens'=>self::_text($row['opens']??''),'closes'=>self::_text($row['closes']??''),'mode'=>$mode];}} else $c[$k][$f]=self::_text($v);
        }}
        if (array_key_exists('sources',$raw)) {self::_keys($raw['sources'],array_keys(self::sourceOptions()));$c['sources']=[];foreach ($raw['sources'] as $k=>$v) {if (!in_array($v,self::sourceOptions()[$k],true))self::_invalid();$c['sources'][$k]=$v;}ksort($c['sources']);}
        // Null is never a valid typed field, even when omitted fields have defaults.
        if (array_key_exists('links',$raw)&&$raw['links']===null)self::_invalid();
        return $c;
    }
    public static function decode($raw) {if (!is_string($raw)||strlen($raw)>self::MAX_BYTES)throw new InvalidArgumentException('Слишком большой файл конфигурации.');return self::validate(json_decode($raw,true,32));}
    public static function pack($c) {return ['format'=>self::FORMAT,'format_version'=>1,'config'=>self::validate($c)];}
    public static function unpack($raw) {if (!is_string($raw)||strlen($raw)>self::MAX_BYTES)throw new InvalidArgumentException('Файл превышает 256 КиБ.');$x=json_decode($raw,true,32);if (json_last_error()!==JSON_ERROR_NONE)throw new InvalidArgumentException('Некорректный JSON: '.json_last_error_msg());self::_keys($x,['format','format_version','config']);if (($x['format']??null)!==self::FORMAT)throw new InvalidArgumentException('Файл не является глобальной конфигурацией SchemaStudio.');if (($x['format_version']??null)!==1)throw new InvalidArgumentException('Неподдерживаемая версия формата глобальной конфигурации.');return self::validate($x['config']??null);}
    public static function context($modx,$key) {if (!is_string($key)||$key===''||$key==='mgr'||strlen($key)>100)return null; $ctx=$modx->getObject(SchemaStudioModxCompat::model('modContext'),['key'=>$key]);return $ctx&&$ctx->get('key')===$key?$ctx:null;}
    /** Only persisted, public settings; never arbitrary keys or a request-derived site_url. */
    public static function setting($modx,$context,$key) {if (!in_array($key,['site_name','site_url','cultureKey'],true))return ''; $r=$modx->getObject(SchemaStudioModxCompat::model('modContextSetting'),['context_key'=>$context,'key'=>$key]);if (!$r&&($key!=='site_url'||$context==='web'))$r=$modx->getObject(SchemaStudioModxCompat::model('modSystemSetting'),['key'=>$key]);return $r?(string)$r->get('value'):'';}
    private static function _table($m) {$p=$m->getOption('table_prefix');if (!is_string($p)||!preg_match('/^[a-zA-Z0-9_]*$/D',$p))throw new RuntimeException('Invalid table prefix');return '`'.$p.'schemastudio_global_configs`';}
    private static function _execute($m,$sql,$args) {$s=$m->prepare($sql);if (!$s||!$s->execute($args))throw new RuntimeException('Global config database operation failed');return $s;}
    public static function load($m,$context) {$s=self::_execute($m,'SELECT enabled, config_json FROM '.self::_table($m).' WHERE context_key = ? LIMIT 1',[$context]);$r=$s->fetch(PDO::FETCH_ASSOC);if (!$r)return self::defaults();$c=self::decode($r['config_json']);$c['enabled']=$c['enabled']&&(bool)$r['enabled'];return $c;}
    private static function writeSnapshot($m,$context) {
        $r=self::_execute($m,'SELECT enabled, config_json FROM '.self::_table($m).' WHERE context_key = ? LIMIT 1',[$context])->fetch(PDO::FETCH_ASSOC);
        if ($r===false) return null;
        if (!is_array($r)||!isset($r['enabled'],$r['config_json'])||!is_string($r['config_json'])
            ||strlen($r['config_json'])>self::MAX_BYTES||!in_array($r['enabled'],[0,1,'0','1'],true))
            throw new InvalidArgumentException('SS028: stored global configuration is protected');
        return ['enabled'=>(int)$r['enabled'],'config_json'=>$r['config_json']];
    }
    public static function save($m,$context,$raw) {
        $c=self::validate($raw);
        $json=json_encode($c,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if (strlen($json)>self::MAX_BYTES) self::_invalid();
        $uid=(int)$m->user->get('id');$enabled=(int)$c['enabled'];
        $table=self::_table($m);$old=self::writeSnapshot($m,$context);
        if ($old===null) {
            self::_execute($m,'INSERT INTO '.$table.' (context_key,enabled,config_json,createdon,createdby,editedon,editedby) VALUES (?,?,?,NOW(),?,NOW(),?)',[$context,$enabled,$json,$uid,$uid]);
        } else {
            // Strict legacy decoding protects new or damaged profiles from an old client.
            self::decode($old['config_json']);
            if ($old['enabled']===$enabled&&$old['config_json']===$json) return $c;
            $s=self::_execute($m,'UPDATE '.$table.' SET enabled=?,config_json=?,editedon=NOW(),editedby=? WHERE context_key=? AND enabled=? AND BINARY config_json=BINARY ?',[$enabled,$json,$uid,$context,$old['enabled'],$old['config_json']]);
            if ($s->rowCount()!==1) throw new RuntimeException('SS028: global configuration changed concurrently');
        }
        if (self::writeSnapshot($m,$context)!==['enabled'=>$enabled,'config_json'=>$json])
            throw new RuntimeException('Global config readback mismatch');
        return $c;
    }
}
