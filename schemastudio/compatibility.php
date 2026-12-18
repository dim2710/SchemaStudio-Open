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


/** Internal compatibility names, not aliases in MODX's global namespace. */
final class SchemaStudioModxCompat {
    public static function is3(){return class_exists('MODX\\Revolution\\modX');}
    public static function model($name){return self::is3()?'MODX\\Revolution\\'.$name:$name;}
    public static function bind($alias,$legacy,$modern){
        if(!class_exists($alias,false))class_alias(self::is3()?$modern:$legacy,$alias);
    }
    public static function corePath($modx){
        $default=MODX_CORE_PATH.'components/schemastudio/';
        $value=str_replace('{core_path}',MODX_CORE_PATH,(string)$modx->getOption('schemastudio.core_path',null,$default));
        $value=rtrim($value,'/\\').'/';
        return is_file($value.'model/schemastudio/schemastudio.class.php')?$value:$default;
    }
    public static function assetsUrl($modx){
        $default=MODX_ASSETS_URL.'components/schemastudio/';
        $value=str_replace('{assets_url}',MODX_ASSETS_URL,(string)$modx->getOption('schemastudio.assets_url',null,$default));
        return $value!==''?rtrim($value,'/').'/':$default;
    }
}
