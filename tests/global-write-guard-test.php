<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
class GlobalWriteDb extends modX {
    public $beforeGlobalWrite=null,$globalWrites=0;
}
function globalWriteRejected($fn,$message) {
    try {$fn();} catch (InvalidArgumentException|RuntimeException $e) {check(true,$message);return;}
    check(false,$message);
}
$db=new GlobalWriteDb();$db->user=$m->user;
$cfg=SchemaStudioGlobalConfig::defaults();$cfg['enabled']=true;$cfg['organization']['enabled']=true;$cfg['organization']['name']='Original';
$cfg=SchemaStudioGlobalConfig::validate($cfg);
check(SchemaStudioGlobalConfig::save($db,'web',$cfg)===$cfg&&SchemaStudioGlobalConfig::load($db,'web')===$cfg,'SS028 global insert/readback');
$writes=$db->globalWrites;
check(SchemaStudioGlobalConfig::save($db,'web',$cfg)===$cfg&&$db->globalWrites===$writes,'SS028 global unchanged no write');
$other=$cfg;$other['organization']['name']='Other';
SchemaStudioGlobalConfig::save($db,'other',$other);
$changed=$cfg;$changed['organization']['name']='Updated';
SchemaStudioGlobalConfig::save($db,'web',$changed);
check(SchemaStudioGlobalConfig::load($db,'web')===$changed,'SS028 global conditional update');
check(SchemaStudioGlobalConfig::load($db,'other')===$other,'SS028 global context isolated');
$future=$cfg;$future['version']='1.1';$future['person']=['enabled'=>true];
$protected=['enabled'=>1,'config_json'=>json_encode($future)];
$normal=$db->profiles['web'];
foreach ([$protected,['enabled'=>1,'config_json'=>'{broken'],['enabled'=>1,'config_json'=>null],['enabled'=>1,'config_json'=>'[]'],['enabled'=>1,'config_json'=>json_encode($cfg+['person'=>[]])],['enabled'=>2,'config_json'=>$normal['config_json']]] as $i=>$row) {
    $db->profiles['web']=$row;$writes=$db->globalWrites;
    globalWriteRejected(function()use($db,$cfg){SchemaStudioGlobalConfig::save($db,'web',$cfg);},'SS028 protected global save '.$i);
    check($db->profiles['web']===$row&&$db->globalWrites===$writes,'SS028 protected global row unchanged '.$i);
}
$db->profiles['web']=$normal;
$db->beforeGlobalWrite=function($db)use($protected){$db->profiles['web']=$protected;};
globalWriteRejected(function()use($db,$cfg){SchemaStudioGlobalConfig::save($db,'web',$cfg);},'SS028 concurrent global upgrade blocks update');
check($db->profiles['web']===$protected,'SS028 concurrent global upgrade retained');
unset($db->profiles['web']);
$db->beforeGlobalWrite=function($db)use($protected){$db->profiles['web']=$protected;};
globalWriteRejected(function()use($db,$cfg){SchemaStudioGlobalConfig::save($db,'web',$cfg);},'SS028 concurrent global insert not overwritten');
check($db->profiles['web']===$protected,'SS028 concurrent global insert retained');
$db->profiles['web']=$normal;
$raw=$normal;$raw['config_json'].=' ';
$db->beforeGlobalWrite=function($db)use($raw){$db->profiles['web']=$raw;};
globalWriteRejected(function()use($db,$cfg){SchemaStudioGlobalConfig::save($db,'web',$cfg);},'SS028 global raw byte conflict');
check($db->profiles['web']===$raw,'SS028 global raw bytes retained');
$db->profiles['web']=$normal;$disabled=$normal;$disabled['enabled']=0;
$db->beforeGlobalWrite=function($db)use($disabled){$db->profiles['web']=$disabled;};
globalWriteRejected(function()use($db,$cfg){SchemaStudioGlobalConfig::save($db,'web',$cfg);},'SS028 global enabled conflict');
check($db->profiles['web']===$disabled,'SS028 global enabled conflict retained');
check(SchemaStudioGlobalConfig::load($db,'other')===$other,'SS028 other context remains unchanged');
echo 'SS028 GLOBAL WRITE GUARD PASS'.PHP_EOL;
