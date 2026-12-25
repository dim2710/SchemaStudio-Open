<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/full-envelope-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/versionedstorage.class.php';

// Test production API against a deterministic, isolated SQL statement double.
// This does not substitute for native InnoDB execution.
final class VersionedDb {
    public $rows=['template'=>[],'resource'=>[],'global'=>[]],$beforeWrite=null,$nextId=1,$writes=0,$user;
    function __construct() {$this->user=new class {function get($key){return 1;}};}
    function getOption($name) {return 'modx_';}
    function prepare($sql) {return new VersionedStatement($this,$sql);}
}
final class VersionedStatement {
    private $db,$sql,$row=false,$count=0;
    function __construct($db,$sql) {$this->db=$db;$this->sql=$sql;}
    function execute($a) {
        if (!preg_match('/(?:FROM|INTO|UPDATE) `modx_schemastudio_(resource|template|global)_configs`/',$this->sql,$m))
            throw new LogicException('Unexpected SQL table');
        $scope=$m[1];$global=$scope==='global';$rows=&$this->db->rows[$scope];$op=strtok($this->sql,' ');
        if ($global&&$op!=='INSERT'&&strpos($this->sql,'context_key=? AND BINARY context_key=BINARY ?')===false)
            throw new LogicException('Missing exact context predicate');
        if ($op==='SELECT') {
            if (count($a)!==($global?2:1)||($global&&$a[0]!==$a[1])) throw new LogicException('Invalid SELECT arguments');
            $this->row=$rows[$a[0]]??false;return true;
        }
        if ($this->db->beforeWrite!==null) {$fn=$this->db->beforeWrite;$this->db->beforeWrite=null;$fn($this->db);}
        ++$this->db->writes;
        if ($op==='INSERT') {
            if (strpos($this->sql,'ON DUPLICATE')!==false||count($a)!==($global?5:3)) throw new LogicException('Unexpected INSERT');
            if (isset($rows[$a[0]])) return false;
            $rows[$a[0]]=['id'=>(string)$this->db->nextId++,'enabled'=>$a[1],'config_json'=>$a[2]];$this->count=1;return true;
        }
        if (strpos($this->sql,'AND id=? AND enabled=? AND BINARY config_json=BINARY ?')===false)
            throw new LogicException('Missing CAS predicate');
        if ($op==='UPDATE') {
            if ($global) {[$enabled,$json,$uid,$key,$key2,$id,$oldEnabled,$oldJson]=$a;if($key!==$key2)throw new LogicException('Context mismatch');}
            else {[$enabled,$json,$key,$id,$oldEnabled,$oldJson]=$a;}
        } elseif ($op==='DELETE'&&!$global) {[$key,$id,$oldEnabled,$oldJson]=$a;}
        else throw new LogicException('Unexpected operation');
        if (!isset($rows[$key])||$rows[$key]!==['id'=>$id,'enabled'=>$oldEnabled,'config_json'=>$oldJson]) return true;
        if ($op==='UPDATE') $rows[$key]=['id'=>$id,'enabled'=>$enabled,'config_json'=>$json];
        else unset($rows[$key]);
        $this->count=1;return true;
    }
    function fetch($mode) {return $this->row;}
    function rowCount() {return $this->count;}
}
function storageRejected($f,$msg) {
    try {$f();} catch (InvalidArgumentException|RuntimeException $e) {check(true,$msg);return;}
    throw new RuntimeException('FAIL accepted '.$msg);
}
$db=new VersionedDb();$cls=SchemaStudioVersionedStorage::class;
$r=$cls::read($db,'template',0);$empty=$r['revision'];
check(!$r['exists']&&$r['config']===null,'SS028 storage missing template zero');
check($empty!==$cls::read($db,'template',1)['revision'],'SS028 storage absence token bound to ID');
check($cls::read($db,'resource',1)['revision']!==$cls::read($db,'template',1)['revision'],'SS028 storage token bound to scope');
$r=$cls::save($db,'template',0,$legacy,$empty);
check($r['exists']&&$r['config']===$legacy&&$r['revision']!==$empty,'SS028 storage old format insert');
check($cls::read($db,'template',0)===$r,'SS028 storage old format readback');
$writes=$db->writes;
check($cls::save($db,'template',0,$legacy,$r['revision'])===$r&&$db->writes===$writes,'SS028 storage unchanged no write');
$oldToken=$r['revision'];$r=$cls::save($db,'template',0,$c,$oldToken);
check($r['config']===$c&&$r['revision']!==$oldToken,'SS028 storage explicit page upgrade full extension');
$changed=$c;$changed['enabled']=false;$writes=$db->writes;
storageRejected(function()use($cls,$db,$changed,$oldToken){$cls::save($db,'template',0,$changed,$oldToken);},'SS028 storage stale page revision');
storageRejected(function()use($cls,$db,$legacy,$r){$cls::save($db,'template',0,$legacy,$r['revision']);},'SS028 storage page downgrade refused');
check($db->writes===$writes&&$cls::read($db,'template',0)===$r,'SS028 storage rejected writes preserve page');
$other=$cls::read($db,'resource',21);
storageRejected(function()use($cls,$db,$c,$r){$cls::save($db,'resource',21,$c,$r['revision']);},'SS028 storage cross-scope revision refused');
$o=$cls::save($db,'resource',21,$c,$other['revision']);
check($o['config']===$c,'SS028 storage full resource roundtrip');
$db->rows['resource'][21]['enabled']=0;$masked=$cls::read($db,'resource',21);
check(!$masked['config']['enabled']&&$masked['revision']!==$o['revision'],'SS028 storage enabled mask included in revision');
storageRejected(function()use($cls,$db,$o){$cls::resetResource($db,21,$o['revision']);},'SS028 storage stale reset blocked');
$oldRow=$db->rows['resource'][21];$db->beforeWrite=function($db){$db->rows['resource'][21]['config_json'].=' ';};
storageRejected(function()use($cls,$db,$masked){$cls::resetResource($db,21,$masked['revision']);},'SS028 storage concurrent raw change blocks reset');
check($db->rows['resource'][21]['config_json']===$oldRow['config_json'].' ','SS028 storage concurrent row retained');
$o=$cls::read($db,'resource',21);$reset=$cls::resetResource($db,21,$o['revision']);
check(!$reset['exists']&&$reset['config']===null,'SS028 storage explicit extended reset');
check($cls::resetResource($db,21,$reset['revision'])===$reset,'SS028 storage absent reset idempotent');
$o2=$cls::save($db,'resource',21,$c,$reset['revision']);
check($o2['revision']!==$o['revision'],'SS028 storage recreated row different revision');
$original=$db->rows['resource'][21];$db->beforeWrite=function($db){$db->rows['resource'][21]['id']=(string)$db->nextId++;};
storageRejected(function()use($cls,$db,$changed,$o2){$cls::save($db,'resource',21,$changed,$o2['revision']);},'SS028 storage concurrent row replacement blocked');
check($db->rows['resource'][21]['config_json']===$original['config_json'],'SS028 storage replacement data retained');
$a=$cls::read($db,'resource',22);$db->beforeWrite=function($db)use($original){$db->rows['resource'][22]=$original;};
storageRejected(function()use($cls,$db,$c,$a){$cls::save($db,'resource',22,$c,$a['revision']);},'SS028 storage duplicate insert blocked');
check($db->rows['resource'][22]===$original,'SS028 storage concurrent insert retained');
$oldLegacy=['version'=>'1.0','enabled'=>true,'blocks'=>['ServicePage'=>['enabled'=>true,'nameField'=>'pagetitle']]];
$db->rows['resource'][23]=['id'=>'100','enabled'=>1,'config_json'=>json_encode($oldLegacy)];
$l=$cls::read($db,'resource',23);
check($l['legacy']&&$l['config']===$oldLegacy,'SS028 storage legacy row read intact');
storageRejected(function()use($cls,$db,$c,$l){$cls::save($db,'resource',23,$c,$l['revision']);},'SS028 storage implicit legacy migration refused');
unset($oldLegacy['version']);$db->rows['resource'][23]['config_json']=json_encode($oldLegacy);
check($cls::read($db,'resource',23)['legacy'],'SS028 storage unversioned legacy retained');
$db->rows['resource'][23]['config_json']='{"version":"9.0","enabled":true,"blocks":[]}';
storageRejected(function()use($cls,$db){$cls::read($db,'resource',23);},'SS028 storage unknown version rejected');
$db->rows['resource'][23]['config_json']='{broken';
storageRejected(function()use($cls,$db){$cls::read($db,'resource',23);},'SS028 storage damaged row rejected');
$w=$cls::read($db,'global','web');$other=$cls::read($db,'global','other');
check(!$w['exists']&&$w['config']===SchemaStudioGlobalConfig::defaults(),'SS028 storage missing global defaults');
check($w['revision']!==$other['revision'],'SS028 storage global revision context-bound');
$w=$cls::save($db,'global','web',$g,$w['revision']);
check($w['config']===$g,'SS028 storage global legacy insert');
$prev=$w;$w=$cls::save($db,'global','web',$new,$w['revision']);
check($w['config']===$new&&$w['revision']!==$prev['revision'],'SS028 storage full global upgrade');
storageRejected(function()use($cls,$db,$new,$prev){$cls::save($db,'global','web',$new,$prev['revision']);},'SS028 storage stale global revision');
storageRejected(function()use($cls,$db,$g,$w){$cls::save($db,'global','web',$g,$w['revision']);},'SS028 storage global downgrade refused');
storageRejected(function()use($cls,$db,$new,$w){$cls::save($db,'global','other',$new,$w['revision']);},'SS028 storage cross-context revision refused');
$other=$cls::save($db,'global','other',$g,$other['revision']);
check($cls::read($db,'global','web')===$w&&$cls::read($db,'global','other')===$other,'SS028 storage context isolation');
$globalChanged=$new;$globalChanged['enabled']=false;$db->beforeWrite=function($db){$db->rows['global']['web']['enabled']=0;};
storageRejected(function()use($cls,$db,$globalChanged,$w){$cls::save($db,'global','web',$globalChanged,$w['revision']);},'SS028 storage concurrent global change blocked');
check(!$cls::read($db,'global','web')['config']['enabled']&&$cls::read($db,'global','other')===$other,'SS028 storage concurrent global flag and other context retained');
foreach ([['resource',0],['template',-1],['global','mgr'],['unknown',1]] as $target) {
    storageRejected(function()use($cls,$db,$target){$cls::read($db,$target[0],$target[1]);},'SS028 storage invalid target '.$target[0]);
}
check($cls::read($db,'template',0)===$r,'SS028 storage template remains unchanged');
echo 'SS028 VERSIONED STORAGE PASS'.PHP_EOL;
