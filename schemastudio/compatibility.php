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
    public static function is3() {return class_exists('MODX\\Revolution\\modX');}
    public static function model($name) {return self::is3()?'MODX\\Revolution\\'.$name:$name;}
    public static function bind($alias,$legacy,$modern) {
        if (!class_exists($alias,false))class_alias(self::is3()?$modern:$legacy,$alias);
    }
    public static function corePath($modx) {
        $trusted = self::_pathForm(__DIR__);
        $default = rtrim(MODX_CORE_PATH, '/\\').'/components/schemastudio/';
        $configured = $modx->getOption('schemastudio.core_path', null, $default);
        if (!is_string($configured) || strpos($configured, "\0") !== false) {
            throw new RuntimeException('Invalid SchemaStudio core path configuration.');
        }
        $value = str_replace('{core_path}', rtrim(MODX_CORE_PATH, '/\\').'/', $configured);
        if (self::_pathForm($value) !== $trusted || self::_pathForm(realpath(__DIR__) ?: '') !== $trusted) {
            throw new RuntimeException('SchemaStudio core path must identify the installed component directory.');
        }
        return $trusted.'/';
    }

    private static function _pathForm(string $path): string {
        return rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $path), '/');
    }

    private static function _coreEntry(string $core, string $relative, bool $directory): string {
        if ($core !== self::_pathForm(__DIR__).'/'
            || !preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*(?:\.[A-Za-z0-9_-]+)*\z~D', $relative)) {
            throw new RuntimeException('Invalid SchemaStudio core entry.');
        }
        $path = $core.$relative;
        $canonical = realpath($path);
        if ($canonical === false || self::_pathForm($canonical) !== self::_pathForm($path)
            || is_link($path) || !($directory ? is_dir($path) : is_file($path))) {
            throw new RuntimeException('SchemaStudio core entry is unavailable or outside its installed path.');
        }
        return self::_pathForm($canonical).($directory ? '/' : '');
    }

    public static function coreFile(string $core, string $relative): string {
        return self::_coreEntry($core, $relative, false);
    }

    public static function coreDirectory(string $core, string $relative): string {
        return self::_coreEntry($core, $relative, true);
    }
    public static function assetsUrl($modx) {
        $default=MODX_ASSETS_URL.'components/schemastudio/';
        $value=str_replace('{assets_url}',MODX_ASSETS_URL,(string)$modx->getOption('schemastudio.assets_url',null,$default));
        return $value!==''?rtrim($value,'/').'/':$default;
    }
}
