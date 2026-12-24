<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/propertyregistry.class.php';
require_once __DIR__.'/instanceconfig.class.php';
require_once __DIR__.'/transfer.class.php';
require_once __DIR__.'/extensionconfig.class.php';

/**
 * Versioned configuration contract. Explicit opt-in during development.
 * Existing TemplateConfig::save, graph and manager paths intentionally do not accept 2.1 yet.
 */
final class SchemaStudioConfigEnvelope {
    const VERSION = '2.1';
    const MAX_BYTES = 262144;

    private static function fail($key) {
        throw new InvalidArgumentException('SS028_INVALID_CONFIG: '.$key);
    }
    private static function checkSize($value) {
        $json=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($json===false || strlen($json)>self::MAX_BYTES) self::fail('size');
        return $json;
    }
    private static function scope($scope) {
        if (!in_array($scope,['template','resource'],true)) self::fail('scope');
    }
    public static function validate($config) {
        if (!is_array($config)) self::fail('format');
        $version=$config['version']??null;
        if ($version==='2.0') {
            $out=SchemaStudioTemplateConfig::validate($config,true);
            self::checkSize($out);
            return $out;
        }
        if ($version!==self::VERSION ||
            array_diff(array_keys($config),['version','enabled','blocks','mainEntity','instances','extension']) ||
            !array_key_exists('instances',$config)) self::fail('format');
        $legacy=$config;
        unset($legacy['instances'],$legacy['extension']);
        $legacy['version']='2.0';
        $out=SchemaStudioTemplateConfig::validate($legacy,true);
        $out['version']=self::VERSION;
        $out['instances']=SchemaStudioInstanceConfig::validate(
            $config['instances'],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields()
        );
        if (array_key_exists('extension',$config)) $out['extension']=SchemaStudioExtensionConfig::validate($config['extension'],$out['instances']);
        self::checkSize($out);
        return $out;
    }
    /** Explicit conversion only; loading an existing 2.0 configuration does not migrate it. */
    public static function addInstances($config,$instances) {
        $out=self::validate($config);
        $out['version']=self::VERSION;
        $out['instances']=$instances;
        return self::validate($out);
    }
    /** Explicit extension update, preserving existing list instances. */
    public static function withExtension($config,$extension) {
        $out=self::validate($config);
        $out['version']=self::VERSION;
        if (!array_key_exists('instances',$out)) $out['instances']=[];
        $out['extension']=$extension;
        return self::validate($out);
    }
    /** Return a validated legacy subset for graph composition, never for a silent downgrade/save. */
    public static function legacyPart($config) {
        $out=self::validate($config);
        unset($out['instances'],$out['extension']);
        $out['version']='2.0';
        return $out;
    }
    public static function encode($config) {
        return self::checkSize(self::validate($config));
    }
    public static function decode($json) {
        if (!is_string($json)||strlen($json)>self::MAX_BYTES) self::fail('size');
        $data=json_decode($json,true,32);
        if (json_last_error()!==JSON_ERROR_NONE) self::fail('json');
        return self::validate($data);
    }
    public static function pack($config,$scope) {
        self::scope($scope);
        $config=self::validate($config);
        if ($config['version']==='2.0') return SchemaStudioConfigTransfer::pack($config,$scope);
        $file=['format'=>SchemaStudioConfigTransfer::FORMAT,'format_version'=>2,'scope'=>$scope,'config'=>$config];
        self::checkSize($file);
        return $file;
    }
    public static function unpack($json,$scope) {
        self::scope($scope);
        if (!is_string($json)||strlen($json)>self::MAX_BYTES) self::fail('size');
        $file=json_decode($json,true,32);
        if (!is_array($file)||json_last_error()!==JSON_ERROR_NONE ||
            array_diff(array_keys($file),['format','format_version','scope','config']) ||
            ($file['format']??null)!==SchemaStudioConfigTransfer::FORMAT ||
            ($file['scope']??null)!==$scope) self::fail('transfer');
        if (($file['format_version']??null)===1) {
            $out=SchemaStudioConfigTransfer::unpack($json,$scope);
            self::checkSize($out);
            return $out;
        }
        if (($file['format_version']??null)!==2 || !is_array($file['config']??null) ||
            ($file['config']['version']??null)!==self::VERSION) self::fail('transfer.version');
        return self::validate($file['config']);
    }
}
