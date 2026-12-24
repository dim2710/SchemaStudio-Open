<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/globalconfig.class.php';
require_once __DIR__.'/singletongraph.class.php';

/** Versioned global profile contract. No database writes or legacy migration. */
final class SchemaStudioGlobalEnvelope {
    const VERSION='1.1';
    private static function fail() {throw new InvalidArgumentException('SS028_INVALID_GLOBAL_ENVELOPE');}
    private static function size($v) {
        $json=json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($json===false || strlen($json)>SchemaStudioGlobalConfig::MAX_BYTES) self::fail();
        return $json;
    }
    public static function validate($raw) {
        if (!is_array($raw)) self::fail();
        if (($raw['version']??null)==='1.0') {
            $out=SchemaStudioGlobalConfig::validate($raw);self::size($out);return $out;
        }
        if (($raw['version']??null)!==self::VERSION || !array_key_exists('person',$raw)) self::fail();
        $person=SchemaStudioSingletonGraph::validateBlock('Person',$raw['person'],true);
        unset($raw['person']);$raw['version']='1.0';
        $out=SchemaStudioGlobalConfig::validate($raw);
        $out['version']=self::VERSION;$out['person']=$person;self::size($out);
        return $out;
    }
    public static function withPerson($raw,$person) {
        $out=self::validate($raw);$out['version']=self::VERSION;$out['person']=$person;
        return self::validate($out);
    }
    public static function legacyPart($raw) {
        $out=self::validate($raw);unset($out['person']);$out['version']='1.0';return $out;
    }
    public static function encode($raw) {return self::size(self::validate($raw));}
    public static function decode($json) {
        if (!is_string($json)||strlen($json)>SchemaStudioGlobalConfig::MAX_BYTES) self::fail();
        $v=json_decode($json,true,32);
        if (json_last_error()!==JSON_ERROR_NONE) self::fail();
        return self::validate($v);
    }
    public static function pack($raw) {
        $out=self::validate($raw);
        if ($out['version']==='1.0') $file=SchemaStudioGlobalConfig::pack($out);
        else $file=['format'=>SchemaStudioGlobalConfig::FORMAT,'format_version'=>2,'config'=>$out];
        self::size($file);return $file;
    }
    public static function unpack($json) {
        if (!is_string($json)||strlen($json)>SchemaStudioGlobalConfig::MAX_BYTES) self::fail();
        $v=json_decode($json,true,32);
        if (json_last_error()!==JSON_ERROR_NONE || !is_array($v) ||
            array_diff(array_keys($v),['format','format_version','config']) ||
            ($v['format']??null)!==SchemaStudioGlobalConfig::FORMAT || !is_array($v['config']??null)) self::fail();
        if (($v['format_version']??null)===1 && ($v['config']['version']??null)==='1.0')
            return self::validate(SchemaStudioGlobalConfig::unpack($json));
        if (($v['format_version']??null)!==2 || ($v['config']['version']??null)!==self::VERSION) self::fail();
        return self::validate($v['config']);
    }
}
