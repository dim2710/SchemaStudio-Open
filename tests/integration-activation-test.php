<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/graph-fixture.php';
require_once __DIR__.'/versioned-db-mock.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/versionedstorage.class.php';
class modProcessor {
    protected $modx,$properties;
    function __construct($modx,$props){$this->modx=$modx;$this->properties=$props;}
    function getProperty($k,$d=null){return $this->properties[$k]??$d;}
    function success($msg='',$obj=[]){return ['success'=>true,'message'=>$msg,'object'=>$obj];}
    function failure($msg=''){return ['success'=>false,'message'=>$msg];}
}
require dirname(__DIR__).'/schemastudio/processors/mgr/studio/action.class.php';
class IntegratedModx extends modX {
    public $db,$refreshCalls=0,$refreshOk=true,$reads=[];
    function prepare($sql){if(strpos($sql,'SELECT id, enabled, config_json')===0&&strpos($sql,'`modx_schemastudio_')!==false){$this->reads[]=$sql;return $this->db->prepare($sql);}if(preg_match('/(?:INTO|UPDATE|DELETE FROM) `modx_schemastudio_(resource|template|global)_configs`/',$sql)) return $this->db->prepare($sql);return parent::prepare($sql);}
    function getObject($class,$criteria){if($class==='modTemplate')return in_array($criteria,[7,8],true)?new modResource(['id'=>$criteria]):null;return parent::getObject($class,$criteria);}
    function getCount($class,$criteria=[]){return count($this->getCollection($class,$criteria));}
    function log($level,$message){}
    function getCacheManager(){return new class($this){private $m;function __construct($m){$this->m=$m;}function refresh($a){++$this->m->refreshCalls;return $this->m->refreshOk&&isset($a['resource']);}};}
}
function act($x,$op,$params=[]){return (new SchemaStudioActionProcessor($x,['op'=>$op]+$params))->process();}
function readState($x,$scope,$key){return SchemaStudioVersionedStorage::read($x,$scope,$key);}
function saveAction($x,$target,$c,$revision){return act($x,'versioned_save',$target+['config_json'=>json_encode($c),'revision'=>$revision,'extended_enabled'=>true]);}
function ic($ok,$msg){check($ok,'SS028 integration '.$msg);}
function userMode($sudo,$mgr){return new class($sudo,$mgr){private $sudo,$mgr;function __construct($s,$m){$this->sudo=$s;$this->mgr=$m;}function get($key){return $key==='sudo'?$this->sudo:1;}function hasSessionContext($c){return $this->mgr&&$c==='mgr';}};}
$x=new IntegratedModx();$x->db=new VersionedDb();$x->resources=$m->resources;$x->resource=$x->resources[1];$x->settings=['web'=>['site_url'=>'https://example.test/','site_name'=>'Site','cultureKey'=>'en'],'other'=>['site_url'=>'https://other.example/']];$admin=userMode(true,true);$x->user=$admin;
$x->resources[]=new modResource(['id'=>30,'parent'=>21,'context_key'=>'other','pagetitle'=>'FOREIGN_ONLY']);
$x->resources[]=new modResource(['id'=>31,'parent'=>21,'deny'=>true,'pagetitle'=>'DENIED_ONLY']);
$page=$config;$page['blocks']=array_intersect_key($page['blocks'],['WebPage'=>true,'ServicePage'=>true]);$page=SchemaStudioConfigEnvelope::validate($page);
$list=['id'=>'i-'.str_repeat('a',32),'type'=>'ItemList','enabled'=>true,'name'=>'Integrated team','itemType'=>'Person','list'=>['source'=>'ids','value'=>'23,24,25,30,31'],'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
$ext=SchemaStudioConfigEnvelope::addInstances($page,[$list]);
$global=SchemaStudioGlobalConfig::defaults();$global['enabled']=true;$global['base']='https://example.test/';$global['organization']['enabled']=true;$global['organization']['name']='Public Company';
$global=SchemaStudioGlobalEnvelope::withPerson($global,['enabled'=>true,'properties'=>['name'=>['enabled'=>true,'source'=>'manual','value'=>'Public Person']]]);
$targets=['template'=>['scope'=>'template','template_id'=>'7'],'resource'=>['scope'=>'resource','template_id'=>'7','resource_id'=>'21'],'global'=>['scope'=>'global','context_key'=>'web']];
$_SERVER['REQUEST_METHOD']='POST';
$init=act($x,'init',['extended_enabled'=>true]);ic($init['success']&&$init['object']['extended_enabled']===SchemaStudioActivation::ENABLED,'server capability is compile-time only');
// Compare unchanged legacy bytes across gate modes in separate processes.
$oldGlobal=SchemaStudioGlobalEnvelope::legacyPart($global);
if (SchemaStudioActivation::ENABLED) {
    $x->db->rows['template'][7]=['id'=>'1','enabled'=>1,'config_json'=>SchemaStudioConfigEnvelope::encode($page)];
    $x->db->rows['global']['web']=['id'=>'2','enabled'=>1,'config_json'=>SchemaStudioGlobalEnvelope::encode($oldGlobal)];
} else {
    $x->stored['template'][7]=stored($page);$x->profiles['web']=stored($oldGlobal);
}
$oldOutput=(new SchemaStudio($x))->render();
ic(strpos($oldOutput,'Монтаж')!==false&&strpos($oldOutput,'Public Company')!==false&&strpos($oldOutput,'Public Person')===false,'legacy page and global graph present');
echo 'LEGACY_PARITY_SHA256 '.hash('sha256',$oldOutput).PHP_EOL;
$x->db->rows['template']=[];$x->db->rows['global']=[];$x->stored=[];$x->profiles=[];
$tr=readState($x,'template',7);$gr=readState($x,'global','web');
if (!SchemaStudioActivation::ENABLED) {
    ic(!saveAction($x,$targets['template'],$ext,$tr['revision'])['success']&&!saveAction($x,$targets['global'],$global,$gr['revision'])['success'],'disabled gate rejects forged capability and writes nothing');
    ic($x->db->writes===0,'disabled gate zero writes');
    // Legacy renderer must still refuse extended stored rows, including a direct seeded test row.
    $x->stored['template'][7]=stored($ext);
    ic((new SchemaStudio($x))->render()==='','disabled public renderer withholds extended stored format');
    exit(0);
}
$t=saveAction($x,$targets['template'],$ext,$tr['revision']);ic($t['success']&&$t['object']['config']===$ext&&$t['object']['revision']!==$tr['revision'],'actual manager saves 2.1 with new revision');
$g=saveAction($x,$targets['global'],$global,$gr['revision']);ic($g['success']&&$g['object']['config']===$global,'actual manager saves 1.1');
ic($x->refreshCalls===2,'successful page/global write each refreshes resource cache');
$lt=act($x,'load',['template_id'=>'7','resource_id'=>'21','revision_api'=>1]);$lg=act($x,'global_load',['context_key'=>'web','revision_api'=>1]);
ic($lt['success']&&$lt['object']['config']===$ext&&$lt['object']['revision']===$t['object']['revision'],'editor loads saved 2.1 and same revision');
ic($lg['success']&&$lg['object']['config']===$global&&$lg['object']['revision']===$g['object']['revision'],'editor loads saved 1.1 and same revision');
$studio=new SchemaStudio($x);$x->reads=[];$html=$studio->render();
ic(strpos($html,'Integrated team')!==false&&strpos($html,'Public Person')!==false&&strpos($html,'Public Company')!==false&&strpos($html,'Услуга 2')!==false,'runtime renders saved template plus global person and public member');
ic(strpos($html,'Скрытый')===false&&strpos($html,'Черновик')===false&&strpos($html,'FOREIGN_ONLY')===false&&strpos($html,'DENIED_ONLY')===false,'runtime excludes restricted/draft/foreign members');
ic(count($x->reads)===3,'runtime reads resource/template/global once each');
$before=$x->db->writes;$candidate=act($x,'versioned_preview',$targets['template']+['resource_id'=>'21','config_json'=>json_encode($ext)]);
ic($candidate['success']&&$candidate['object']['previewOnly']===true&&$candidate['object']['graph']['@graph']===$studio->buildGraph()['graph']&&$x->db->writes===$before,'candidate preview matches stored public graph and never writes');
$x->user=userMode(false,false);ic($studio->render()===$html,'public graph guest and sudo equal');$x->user=$admin;
ic((new SchemaStudio($x,['resourceId'=>30]))->render()==='','manual render rejects foreign context target');
$rr=readState($x,'resource',21);$off=$ext;$off['enabled']=false;$r=saveAction($x,$targets['resource'],$off,$rr['revision']);ic($r['success']&&$studio->render()==='','disabled override prevents template fallback');
ic(!act($x,'versioned_reset',$targets['resource']+['revision'=>$rr['revision']])['success'],'stale reset denied');
$reset=act($x,'versioned_reset',$targets['resource']+['revision'=>$r['object']['revision']]);ic($reset['success']&&!$reset['object']['exists']&&$studio->render()===$html,'explicit reset restores inheritance');
$writes=$x->db->writes;ic(!saveAction($x,$targets['template'],$page,$t['object']['revision'])['success']&&!saveAction($x,$targets['global'],SchemaStudioGlobalEnvelope::legacyPart($global),$g['object']['revision'])['success']&&$x->db->writes===$writes,'modern API refuses 2.1/1.1 downgrade');
ic(!saveAction($x,$targets['template'],$ext,$tr['revision'])['success'],'stale save denied');
$_SERVER['REQUEST_METHOD']='GET';ic(!saveAction($x,$targets['template'],$ext,$t['object']['revision'])['success'],'GET cannot mutate');$_SERVER['REQUEST_METHOD']='POST';
$x->user=userMode(false,true);ic(!saveAction($x,$targets['template'],$ext,$t['object']['revision'])['success'],'non-sudo manager denied');$x->user=$admin;
$x->refreshOk=false;$empty=$ext;$empty['instances']=[];$saved=saveAction($x,$targets['template'],$empty,$t['object']['revision']);ic($saved['success']&&$saved['object']['config']['version']==='2.1'&&count($saved['object']['warnings'])>0,'empty extended config saved without downgrade; cache failure warning');
ic(strpos($studio->render(),'Integrated team')===false&&strpos($studio->render(),'Public Person')!==false,'removal appears on next runtime render');
$removed=$global;$removed['person']=['enabled'=>false,'properties'=>[]];$gg=saveAction($x,$targets['global'],$removed,$g['object']['revision']);ic($gg['success']&&$gg['object']['config']['version']==='1.1'&&strpos($studio->render(),'Public Person')===false,'Person removal preserves envelope and removes graph node');
// A corrupt resource row must not fall through to a valid template.
$x->db->rows['resource'][21]=['id'=>(string)$x->db->nextId++,'enabled'=>1,'config_json'=>'{broken'];ic($studio->render()==='','damaged override fails closed');unset($x->db->rows['resource'][21]);
$x->db->rows['global']['web']['config_json']='{broken';ic(strpos($studio->render(),'Public Company')===false&&strpos($studio->render(),'Монтаж')!==false,'damaged global profile does not erase page or leak old profile');
// Explicitly seed legacy 2.0 page with 1.1 global to test both versions independently.
$x->db->rows['template'][7]['config_json']=SchemaStudioConfigEnvelope::encode($page);$x->db->rows['global']['web']['config_json']=SchemaStudioGlobalEnvelope::encode($global);
$legacyHtml=$studio->render();ic(strpos($legacyHtml,'Public Person')!==false&&strpos($legacyHtml,'Integrated team')===false,'legacy 2.0 page can use 1.1 global profile without migration');
// Check existing direct manager override never becomes public, even if caller supplies managerPreview property.
$preview=new SchemaStudio($x,['managerPreview'=>true]);ic($preview->render()===$legacyHtml,'render ignores managerPreview property');
