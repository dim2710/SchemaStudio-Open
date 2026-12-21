<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

$root = realpath(sys_get_temp_dir()).'/ss-component-path-'.bin2hex(random_bytes(6));
$core = $root.'/core/components/schemastudio';
if (!mkdir($core.'/processors', 0700, true)) throw new RuntimeException('Cannot write test fixture');
$normalize = static function ($path) { return str_replace(DIRECTORY_SEPARATOR, '/', $path); };
define('MODX_CORE_PATH', $normalize(realpath($root.'/core')).'/');
$core = $normalize(realpath($core));
try {
    copy(dirname(__DIR__).'/schemastudio/compatibility.php', $core.'/compatibility.php');
    require $core.'/compatibility.php';
    $modx = new class {
        public $value;
        function getOption($name, $unused, $default) { return $this->value ?? $default; }
    };
    foreach ([null, '{core_path}components/schemastudio/', $core] as $setting) {
        $modx->value = $setting;
        $path = SchemaStudioModxCompat::corePath($modx);
        if (SchemaStudioModxCompat::coreDirectory($path, 'processors') !== $core.'/processors/'
            || SchemaStudioModxCompat::coreFile($path, 'compatibility.php') !== $core.'/compatibility.php') {
            throw new RuntimeException('Standard setting did not resolve to the installed entries');
        }
    }
    $refuse = static function ($call) {
        try { $call(); } catch (RuntimeException $e) { return; }
        throw new RuntimeException('Invalid component path was accepted');
    };
    foreach (['', 7, $root.'/wrong', MODX_CORE_PATH.'components', $core.'/missing'] as $setting) {
        $modx->value = $setting;
        $refuse(static function () use ($modx) { SchemaStudioModxCompat::corePath($modx); });
    }
    $refuse(static function () use ($core) { SchemaStudioModxCompat::coreFile($core.'/', 'missing.php'); });
    $refuse(static function () use ($core) { SchemaStudioModxCompat::coreFile($core.'/', 'processors'); });
    echo "PASS standard and portable core paths, invalid settings and missing entries\n";
} finally {
    unlink($core.'/compatibility.php');
    rmdir($core.'/processors');
    rmdir($core);
    rmdir(dirname($core));
    rmdir($root.'/core');
    rmdir($root);
}
