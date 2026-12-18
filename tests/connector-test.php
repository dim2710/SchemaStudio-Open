<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
// Exercise the actual connector in separate PHP processes with a mock bootstrap.
$dir=sys_get_temp_dir().'/ss-connector-'.bin2hex(random_bytes(6));
function put($path,$body){if(!is_dir(dirname($path)))mkdir(dirname($path),0700,true);file_put_contents($path,$body);}
function cleanup($path){if(is_dir($path)){foreach(scandir($path) as $f)if($f!=='.'&&$f!=='..')cleanup($path.'/'.$f);rmdir($path);}else unlink($path);}
try {
    $connector=$dir.'/assets/components/schemastudio/connector.php';put($connector,file_get_contents(dirname(__DIR__).'/assets/components/schemastudio/connector.php'));
    put($dir.'/config.core.php','<?php define("MODX_CORE_PATH",'.var_export($dir.'/core/',true).');define("MODX_CONNECTORS_PATH",'.var_export($dir.'/connectors/',true).');define("MODX_CONFIG_KEY","config");');
    put($dir.'/core/config/config.inc.php','<?php');
    put($dir.'/core/components/schemastudio/compatibility.php','<?php class SchemaStudioModxCompat {static function corePath($modx){return __DIR__;}}');
    put($dir.'/connectors/index.php','<?php $modx=(object)["lexicon"=>new class {function load($n){}},"request"=>new class {function handleRequest($p){$mode=getenv("SS_TEST_MODE");if($mode==="warning")trigger_error("test warning",E_USER_WARNING);if($mode==="broken")echo "<html>private details</html>";if($mode==="throw")throw new Exception("private details");echo json_encode(["success"=>true,"object"=>["ok"=>true]]);}}];');
    foreach(['ok','warning','broken','throw'] as $mode){
        $cmd='SS_TEST_MODE='.escapeshellarg($mode).' '.escapeshellarg(PHP_BINARY).' -d display_errors=1 -d error_reporting=32767 '.escapeshellarg($connector);
        $p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);proc_close($p);
        $data=json_decode($out,true);$success=in_array($mode,['ok','warning'],true);
        if(!is_array($data)||$data['success']!==$success||strpos($out,'private details')!==false||($mode==='warning'&&strpos($err,'test warning')===false))throw new RuntimeException('Connector test failed: '.$mode.' '.$out.' '.$err);
        echo 'PASS connector '.$mode.' (JSON, no raw error leak)'.PHP_EOL;
    }
} finally {cleanup($dir);}
