<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__.'/../_build/build.config.php';
function ssCheck($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
$signature=PKG_VERSION.'-'.PKG_RELEASE;
ssCheck(preg_match('/^\d+\.\d+\.\d+$/D',PKG_VERSION)===1,'valid package version');
ssCheck(PKG_RELEASE === 'pl', 'valid public package release');
ssCheck(version_compare($signature, '0.2.6-pl15', '>'), 'signature newer than published legacy PL15');
ssCheck(version_compare('0.2.6-pl', '0.2.6-pl15', '<'), 'removing legacy suffix alone is not an upgrade');
$dir=sys_get_temp_dir().'/ss-build-guard-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
function cmdRun($cmd){exec($cmd.' 2>&1',$out,$code);return [$code,implode("\n",$out)];}
try {
    [$code,$out]=cmdRun('SCHEMASTUDIO_MODX_ROOT='.escapeshellarg($dir).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../build_schemastudio.php'));
    ssCheck($code!==0&&strpos($out,'not found')!==false,'missing MODX root fails with nonzero exit');
    mkdir($dir.'/core/model/modx',0700,true);mkdir($dir.'/core/packages',0700,true);
    file_put_contents($dir.'/config.core.php','<?php define("MODX_CORE_PATH",'.var_export($dir.'/core/',true).');');
    file_put_contents($dir.'/core/model/modx/modx.class.php','<?php class modX {const LOG_LEVEL_INFO=1;function initialize($c){}function setLogLevel($v){}function setLogTarget($v){}function loadClass(...$args){}} class modPackageBuilder {function __construct($m){throw new RuntimeException("Must not construct builder for collision");}}');
    $zip=$dir.'/core/packages/schemastudio-'.$signature.'.transport.zip';file_put_contents($zip,'old package');
    [$code,$out]=cmdRun('SCHEMASTUDIO_MODX_ROOT='.escapeshellarg($dir).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../build_schemastudio.php'));
    ssCheck($code!==0&&strpos($out,'Build refused')!==false&&file_get_contents($zip)==='old package','existing ZIP never overwritten');
    unlink($zip);mkdir($dir.'/core/packages/schemastudio-'.$signature.'');
    [$code,$out]=cmdRun('SCHEMASTUDIO_MODX_ROOT='.escapeshellarg($dir).' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../build_schemastudio.php'));
    ssCheck($code!==0&&strpos($out,'Build refused')!==false,'existing staging directory refused');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($dir);
}
