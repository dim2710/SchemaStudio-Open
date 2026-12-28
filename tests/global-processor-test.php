<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
// Exercise the real action processor against the graph-test MODX/database fake.
require __DIR__.'/graph-test.php';
class modProcessor {
    protected $modx,$properties;
    function __construct($modx,$props){$this->modx=$modx;$this->properties=$props;}
    function getProperty($k,$d=null){return $this->properties[$k]??$d;}
    function success($msg='',$obj=[]){return ['success'=>true,'message'=>$msg,'object'=>$obj];}
    function failure($msg){return ['success'=>false,'message'=>$msg];}
}
require __DIR__.'/../schemastudio/processors/mgr/studio/action.class.php';
function action($m,$op,$params=[]){return (new SchemaStudioActionProcessor($m,['op'=>$op]+$params))->process();}
$profile=SchemaStudioGlobalConfig::defaults();$profile['enabled']=true;$profile['organization']['enabled']=true;$profile['organization']['name']='Processor demo';$profile['base']='https://example.test/';$raw=json_encode($profile);
$r=action($m,'global_save',['context_key'=>'mgr','config_json'=>$raw]);check(!$r['success'],'processor rejects mgr profile');
$r=action($m,'global_preview',['context_key'=>'web','global_resource_id'=>30,'config_json'=>$raw]);check(!$r['success'],'processor rejects cross-context preview resource');
$r=action($m,'global_preview',['context_key'=>'web','global_resource_id'=>24,'config_json'=>$raw]);check(!$r['success'],'processor rejects private preview resource');
$r=action($m,'global_preview',['context_key'=>'web','global_resource_id'=>21,'config_json'=>$raw]);check($r['success']&&count($r['object']['graph']['@graph'])===7&&!SchemaStudioGlobalConfig::load($m,'web')['enabled'],'processor global preview does not persist');
$r=action($m,'global_save',['context_key'=>'web','config_json'=>$raw]);check($r['success']&&SchemaStudioGlobalConfig::load($m,'web')['organization']['name']==='Processor demo','processor global save uses requested context');
$r=action($m,'global_export',['context_key'=>'web','config_json'=>$raw]);check($r['success']&&$r['object']['file']['format']==='schemastudio/global-config','processor global export envelope');
$changed=$profile;$changed['organization']['name']='Imported draft';$r=action($m,'global_import',['context_key'=>'web','config_json'=>json_encode(SchemaStudioGlobalConfig::pack($changed))]);check($r['success']&&$r['object']['config']['organization']['name']==='Imported draft'&&SchemaStudioGlobalConfig::load($m,'web')['organization']['name']==='Processor demo','processor global import does not write');
$r=action($m,'global_save',['context_key'=>'web','config_json'=>'{broken']);check(!$r['success']&&SchemaStudioGlobalConfig::load($m,'web')['organization']['name']==='Processor demo','invalid JSON cannot overwrite saved profile');
$other=$profile;SchemaStudioGlobalConfig::save($m,'other',$other);$r=action($m,'global_preview',['context_key'=>'web','global_resource_id'=>21,'config_json'=>$raw]);check($r['success']&&strpos(implode(' ',$r['object']['warnings']),'collision')!==false,'processor warns about identical canonical base across contexts');
$m->user=new class {function get($key){return false;}function hasSessionContext($c){return true;}};
$r=action($m,'global_save',['context_key'=>'web','config_json'=>json_encode($changed)]);check(!$r['success']&&SchemaStudioGlobalConfig::load($m,'web')['organization']['name']==='Processor demo','non-sudo manager cannot save global config');
