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
    public static function fields(){return [
        'organization'=>['name','legalName','alternateName','description','url','logo','image','telephone','email','taxID','areaServed'],
        'website'=>['name','url','alternateName','description','inLanguage'],
        'localbusiness'=>['name','description','url','logo','image','telephone','email','priceRange','areaServed'],
    ];}
    public static function addressFields(){return ['streetAddress','addressLocality','addressRegion','postalCode','addressCountry'];}
    public static function defaults(){
        $c=['version'=>'1.0','enabled'=>false,'base'=>'','mode'=>'organization','links'=>['publisher'=>'none','pagePublisher'=>false,'provider'=>'none','isPartOf'=>false,'nestedProvider'=>false]];
        foreach(self::fields() as $k=>$fields){$b=['enabled'=>false];foreach($fields as $f)$b[$f]='';if($k!=='website'){$b['sameAs']=[];$b['address']=array_fill_keys(self::addressFields(),'');}if($k==='localbusiness'){$b['latitude']='';$b['longitude']='';$b['hours']=[];}$c[$k]=$b;}
        $c['sources']=['website.inLanguage'=>'cultureKey','website.name'=>'site_name','website.url'=>'site_url'];return $c;
    }
    public static function sourceOptions(){return ['organization.name'=>['site_name'],'organization.url'=>['site_url'],'website.name'=>['site_name'],'website.url'=>['site_url'],'website.inLanguage'=>['cultureKey'],'localbusiness.name'=>['site_name'],'localbusiness.url'=>['site_url']];}
    private static function invalid(){throw new InvalidArgumentException('Неверная структура глобальной конфигурации.');}
    private static function text($v){if(!is_string($v)||strlen($v)>8192||!preg_match('//u',$v))self::invalid();return trim($v);}
    private static function keys($v,$allowed){if(!is_array($v)||array_diff(array_keys($v),$allowed))self::invalid();}
    private static function flag($v){if(!is_bool($v))self::invalid();return $v;}
    private static function listOf($v,$max){if(!is_array($v)||array_values($v)!==$v||count($v)>$max)self::invalid();return $v;}
    public static function validate($raw){
        $c=self::defaults();self::keys($raw,array_keys($c));if(($raw['version']??null)!=='1.0')self::invalid();
        foreach(['enabled','base','mode'] as $k)if(array_key_exists($k,$raw))$c[$k]=$k==='enabled'?self::flag($raw[$k]):self::text($raw[$k]);
        if(!in_array($c['mode'],['organization','single','branch'],true))self::invalid();
        if(isset($raw['links'])){self::keys($raw['links'],array_keys($c['links']));foreach($raw['links'] as $k=>$v){if(in_array($k,['publisher','provider'],true)){if(!in_array($v,['none','organization','localbusiness'],true))self::invalid();$c['links'][$k]=$v;}else $c['links'][$k]=self::flag($v);}}
        foreach(self::fields() as $k=>$fields){if(!array_key_exists($k,$raw))continue;$b=$raw[$k];self::keys($b,array_keys($c[$k]));foreach($b as $f=>$v){
            if($f==='enabled')$c[$k][$f]=self::flag($v);
            elseif($f==='address'){self::keys($v,self::addressFields());foreach($v as $a=>$s)$c[$k][$f][$a]=self::text($s);}
            elseif($f==='sameAs'){$c[$k][$f]=array_values(array_unique(array_filter(array_map([self::class,'text'],self::listOf($v,100)),function($x){return $x!=='';})));}
            elseif($f==='hours'){$c[$k][$f]=[];foreach(self::listOf($v,100) as $row){self::keys($row,['days','opens','closes','mode']);$days=array_map([self::class,'text'],self::listOf($row['days']??[],7));$mode=$row['mode']??'interval';if(!in_array($mode,['interval','allDay','closed'],true))self::invalid();$c[$k][$f][]=['days'=>array_values(array_unique($days)),'opens'=>self::text($row['opens']??''),'closes'=>self::text($row['closes']??''),'mode'=>$mode];}}
            else $c[$k][$f]=self::text($v);
        }}
        if(array_key_exists('sources',$raw)){self::keys($raw['sources'],array_keys(self::sourceOptions()));$c['sources']=[];foreach($raw['sources'] as $k=>$v){if(!in_array($v,self::sourceOptions()[$k],true))self::invalid();$c['sources'][$k]=$v;}ksort($c['sources']);}
        // Null is never a valid typed field, even when omitted fields have defaults.
        if(array_key_exists('links',$raw)&&$raw['links']===null)self::invalid();
        return $c;
    }
    public static function decode($raw){if(!is_string($raw)||strlen($raw)>self::MAX_BYTES)throw new InvalidArgumentException('Слишком большой файл конфигурации.');return self::validate(json_decode($raw,true,32));}
    public static function pack($c){return ['format'=>self::FORMAT,'format_version'=>1,'config'=>self::validate($c)];}
    public static function unpack($raw){if(!is_string($raw)||strlen($raw)>self::MAX_BYTES)throw new InvalidArgumentException('Файл превышает 256 КиБ.');$x=json_decode($raw,true,32);if(json_last_error()!==JSON_ERROR_NONE)throw new InvalidArgumentException('Некорректный JSON: '.json_last_error_msg());self::keys($x,['format','format_version','config']);if(($x['format']??null)!==self::FORMAT)throw new InvalidArgumentException('Файл не является глобальной конфигурацией SchemaStudio.');if(($x['format_version']??null)!==1)throw new InvalidArgumentException('Неподдерживаемая версия формата глобальной конфигурации.');return self::validate($x['config']??null);}
    public static function context($modx,$key){if(!is_string($key)||$key===''||$key==='mgr'||strlen($key)>100)return null; $ctx=$modx->getObject(SchemaStudioModxCompat::model('modContext'),['key'=>$key]);return $ctx&&$ctx->get('key')===$key?$ctx:null;}
    /** Only persisted, public settings; never arbitrary keys or a request-derived site_url. */
    public static function setting($modx,$context,$key){if(!in_array($key,['site_name','site_url','cultureKey'],true))return ''; $r=$modx->getObject(SchemaStudioModxCompat::model('modContextSetting'),['context_key'=>$context,'key'=>$key]);if(!$r&&($key!=='site_url'||$context==='web'))$r=$modx->getObject(SchemaStudioModxCompat::model('modSystemSetting'),['key'=>$key]);return $r?(string)$r->get('value'):'';}
    private static function table($m){$p=$m->getOption('table_prefix');if(!is_string($p)||!preg_match('/^[a-zA-Z0-9_]*$/D',$p))throw new RuntimeException('Invalid table prefix');return '`'.$p.'schemastudio_global_configs`';}
    private static function execute($m,$sql,$args){$s=$m->prepare($sql);if(!$s||!$s->execute($args))throw new RuntimeException('Global config database operation failed');return $s;}
    public static function load($m,$context){$s=self::execute($m,'SELECT enabled, config_json FROM '.self::table($m).' WHERE context_key = ? LIMIT 1',[$context]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)return self::defaults();$c=self::decode($r['config_json']);$c['enabled']=$c['enabled']&&(bool)$r['enabled'];return $c;}
    public static function save($m,$context,$raw){$c=self::validate($raw);$json=json_encode($c,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(strlen($json)>self::MAX_BYTES)self::invalid();$uid=(int)$m->user->get('id');self::execute($m,'INSERT INTO '.self::table($m).' (context_key,enabled,config_json,createdon,createdby,editedon,editedby) VALUES (?,?,?,NOW(),?,NOW(),?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),config_json=VALUES(config_json),editedon=NOW(),editedby=VALUES(editedby)',[$context,(int)$c['enabled'],$json,$uid,$uid]);$stored=self::load($m,$context);if($stored!==$c)throw new RuntimeException('Global config readback mismatch');return $stored;}
}
