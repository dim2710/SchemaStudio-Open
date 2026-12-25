<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/global-processor-test.php';
require_once __DIR__.'/versioned-db-mock.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/versionedstorage.class.php';

final class VersionedProcessorModx extends modX {
    public $versionDb;
    function prepare($sql) {
        if (preg_match('/(?:FROM|INTO|UPDATE) `modx_schemastudio_(resource|template|global)_configs`/',$sql)
            &&strpos($sql,'SELECT enabled, config_json')!==0) return $this->versionDb->prepare($sql);
        $this->profiles=$this->versionDb->rows['global'];
        return parent::prepare($sql);
    }
    function getObject($class,$criteria) {
        if ($class==='modTemplate') return in_array($criteria,[7,8],true)?new modResource(['id'=>$criteria]):null;
        return parent::getObject($class,$criteria);
    }
    function log($level,$message) {}
}
function versionAction($m,$op,$params=[]) {return action($m,'versioned_'.$op,$params);}
function versionUser($sudo,$mgr) {return new class($sudo,$mgr) {
    private $sudo,$mgr;
    function __construct($s,$m) {$this->sudo=$s;$this->mgr=$m;}
    function get($key) {return $key==='sudo'?$this->sudo:1;}
    function hasSessionContext($c) {return $this->mgr&&$c==='mgr';}
};}
function vcheck($ok,$msg) {check($ok,'SS028 manager '.$msg);}
$x=new VersionedProcessorModx();$x->versionDb=new VersionedDb();$x->resources=$m->resources;$x->resource=$x->resources[1];$x->settings=$m->settings;
$x->resources[]=new modResource(['id'=>909,'template'=>7,'deny'=>true]);
$admin=versionUser(true,true);$x->user=$admin;
$t=['scope'=>'template','template_id'=>'7'];$resource=['scope'=>'resource','template_id'=>'7','resource_id'=>'21'];$global=['scope'=>'global','context_key'=>'web'];
$page=SchemaStudioTemplateConfig::emptyConfig();$page['enabled']=true;$page=SchemaStudioTemplateConfig::validate($page,true);
$gp=SchemaStudioGlobalConfig::validate(SchemaStudioGlobalConfig::defaults());
$list=['id'=>'i-'.str_repeat('a',32),'type'=>'ItemList','enabled'=>true,'name'=>'Team','itemType'=>'Person','list'=>['source'=>'children','value'=>''],'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
$extended=SchemaStudioConfigEnvelope::addInstances($page,[$list]);
$extendedGlobal=SchemaStudioGlobalEnvelope::withPerson($gp,['enabled'=>true,'properties'=>['name'=>['enabled'=>true,'source'=>'manual','value'=>'Demo Person']]]);
$ops=['read','import','export','save','reset'];
foreach (['anonymous'=>null,'manager'=>versionUser(false,true),'sudo_without_mgr'=>versionUser(true,false)] as $role=>$user) {
    $x->user=$user;
    foreach($ops as $op) vcheck(!versionAction($x,$op,$resource)['success'],'permission '.$role.' '.$op);
}
vcheck($x->versionDb->writes===0,'unauthorized calls no write');
$x->user=$admin;
$_SERVER['REQUEST_METHOD']='GET';
foreach(['save','reset'] as $op) {
    $r=versionAction($x,$op,$resource);
    vcheck(!$r['success']&&strpos($r['message'],'POST')!==false,'non-POST '.$op.' rejected');
}
$_SERVER['REQUEST_METHOD']='POST';
foreach ([['scope'=>'unknown'],['scope'=>'template','template_id'=>'7x'],['scope'=>'template','template_id'=>99],['scope'=>'resource','template_id'=>8,'resource_id'=>21],['scope'=>'resource','template_id'=>7,'resource_id'=>0],['scope'=>'resource','template_id'=>7,'resource_id'=>909],['scope'=>'global','context_key'=>'mgr'],['scope'=>'global','context_key'=>'WEB'],['scope'=>'global','context_key'=>'absent']] as $i=>$bad)
    vcheck(!versionAction($x,'read',$bad)['success'],'invalid target '.$i);
$r=versionAction($x,'read',['scope'=>'template','template_id'=>'0']);vcheck($r['success']&&$r['object']['key']===0,'template zero');
$r=versionAction($x,'read',$t);$a=$r['object'];vcheck($r['success']&&!$a['exists']&&$a['config']===null&&$a['scope']==='template'&&$a['key']===7,'read absent target and revision');
$r=versionAction($x,'save',$t+['config_json'=>json_encode($page)]);vcheck(!$r['success'],'missing revision rejected');
$r=versionAction($x,'save',$t+['config_json'=>json_encode($page),'revision'=>$a['revision']]);$b=$r['object'];vcheck($r['success']&&$b['exists']&&$b['config']===$page&&$b['revision']!==$a['revision'],'page save returns new revision');
$r=versionAction($x,'read',$t);vcheck($r['object']===$b || $r['object']===array_diff_key($b,['warnings'=>true]),'page readback revision');
$changed=$page;$changed['enabled']=false;
$r=versionAction($x,'save',$t+['config_json'=>json_encode($changed),'revision'=>$a['revision']]);vcheck(!$r['success'],'stale page save');
$r=versionAction($x,'save',$resource+['config_json'=>json_encode($page),'revision'=>$b['revision']]);vcheck(!$r['success'],'cross-scope token');
$r=versionAction($x,'read',$resource);$c=$r['object'];
$r=versionAction($x,'save',$resource+['config_json'=>json_encode($page),'revision'=>$c['revision']]);$saved=$r['object'];vcheck($r['success']&&$saved['exists'],'resource save');
vcheck(!versionAction($x,'reset',$resource+['revision'=>$c['revision']])['success'],'stale resource reset');
$r=versionAction($x,'reset',$resource+['revision'=>$saved['revision']]);vcheck($r['success']&&!$r['object']['exists'],'revision-aware resource reset');
vcheck(!versionAction($x,'reset',$t+['revision'=>$b['revision']])['success'],'template reset denied');
$r=versionAction($x,'read',$global);$ga=$r['object'];vcheck($r['success']&&!$ga['exists'],'global missing profile read');
$r=versionAction($x,'save',$global+['config_json'=>json_encode($gp),'revision'=>$ga['revision']]);$gb=$r['object'];vcheck($r['success']&&$gb['exists']&&$gb['config']===$gp,'global save');
$gp2=$gp;$gp2['enabled']=true;
vcheck(!versionAction($x,'save',$global+['config_json'=>json_encode($gp2),'revision'=>$ga['revision']])['success'],'stale global save');
vcheck(!versionAction($x,'save',['scope'=>'global','context_key'=>'other','config_json'=>json_encode($gp),'revision'=>$gb['revision']])['success'],'cross-context token');
$before=$x->versionDb->rows;$writes=$x->versionDb->writes;
foreach([[$t,$page,1],[$t,$extended,2],[$global,$gp,1],[$global,$extendedGlobal,2]] as $i=>$pair) {
    [$target,$draft,$format]=$pair;
    $r=versionAction($x,'export',$target+['config_json'=>json_encode($draft)]);
    vcheck($r['success']&&$r['object']['file']['format_version']===$format,'export format '.$i);
    $r=versionAction($x,'import',$target+['config_json'=>json_encode($r['object']['file'])]);
    vcheck($r['success']&&$r['object']['config']===$draft&&!isset($r['object']['revision']),'import draft '.$i);
}
vcheck(!versionAction($x,'save',$t+['config_json'=>json_encode($extended),'revision'=>$b['revision']])['success'],'extended page activation blocked');
vcheck(!versionAction($x,'save',$global+['config_json'=>json_encode($extendedGlobal),'revision'=>$gb['revision']])['success'],'extended global activation blocked');
vcheck(!versionAction($x,'import',$t+['config_json'=>'{broken'])['success'],'malformed draft denied');
vcheck($x->versionDb->rows===$before&&$x->versionDb->writes===$writes,'draft transfer and rejected saves no writes');
// Seed an extended row using the internal API, not a manager activation.
$z=SchemaStudioVersionedStorage::read($x,'resource',21);
$z=SchemaStudioVersionedStorage::save($x,'resource',21,$extended,$z['revision']);
$r=versionAction($x,'read',$resource);vcheck($r['success']&&$r['object']['config']===$extended,'extended stored row read');
$before=$x->versionDb->rows;$writes=$x->versionDb->writes;
vcheck(!versionAction($x,'reset',$resource+['revision'=>$z['revision']])['success'],'extended reset blocked before activation');
vcheck(!versionAction($x,'save',$resource+['revision'=>$z['revision'],'config_json'=>json_encode($page)])['success'],'extended downgrade blocked');
vcheck($x->versionDb->rows===$before&&$x->versionDb->writes===$writes,'extended row unchanged');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 VERSIONED MANAGER PASS'.PHP_EOL;
