<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
require __DIR__.'/global-processor-test.php';
$ops=['init','overview','directory','environment','settings_save','load','search_resources','resource','reset','export','import','save','preview','global_contexts','global_load','global_import','global_export','global_save','global_preview'];
foreach(['anonymous','manager_no_sudo','sudo_without_mgr'] as $role){
    $m->user=$role==='anonymous'?null:new class($role){private $role;function __construct($role){$this->role=$role;}function get($key){return $key==='sudo'&&$this->role==='sudo_without_mgr';}function hasSessionContext($c){return $this->role==='manager_no_sudo'&&$c==='mgr';}};
    foreach($ops as $op){$r=action($m,$op);check(!$r['success'],'permission matrix '.$role.' '.$op);}
}
$m->user=new class {function get($key){return $key==='sudo';}function hasSessionContext($c){return $c==='mgr';}};
$_SERVER['REQUEST_METHOD']='GET';
foreach(['save','reset','global_save','settings_save'] as $op){$result=action($m,$op);check(!$result['success']&&strpos($result['message'],'POST')!==false,'non-POST mutation refused '.$op);}
unset($_SERVER['REQUEST_METHOD']);
require_once __DIR__.'/../schemastudio/processors/mgr/resourceconfig/preview.class.php';
require_once __DIR__.'/../schemastudio/processors/mgr/resourceconfig/diagnose.class.php';
foreach(['SchemaStudioResourceConfigPreviewProcessor','SchemaStudioResourceConfigDiagnoseProcessor'] as $class){$p=new $class($m,['resource_id'=>21,'config_json'=>'{}']);check(!$p->process()['success'],'retired processor disabled '.$class);}
