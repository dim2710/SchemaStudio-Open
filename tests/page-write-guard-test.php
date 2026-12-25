<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';

// A deterministic statement double tests the production API and conflict predicates.
// Real MySQL/MariaDB execution is a later native integration gate.
final class PageWriteDb {
    public $rows=['resource'=>[],'template'=>[]];
    public $beforeWrite=null,$writes=0;
    function getOption($name) {return 'modx_';}
    function prepare($sql) {return new PageWriteStatement($this,$sql);}
}
final class PageWriteStatement {
    private $db,$sql,$row=false,$count=0;
    function __construct($db,$sql) {$this->db=$db;$this->sql=$sql;}
    function execute($a) {
        if (!preg_match('/(?:FROM|INTO|UPDATE) `modx_schemastudio_(resource|template)_configs`/',$this->sql,$m))
            throw new LogicException('Unexpected table');
        $kind=$m[1];$op=strtok($this->sql,' ');$rows=&$this->db->rows[$kind];
        if ($op==='SELECT') {$this->row=$rows[$a[0]]??false;return true;}
        if ($this->db->beforeWrite!==null) {$fn=$this->db->beforeWrite;$this->db->beforeWrite=null;$fn($this->db);}
        ++$this->db->writes;
        if ($op==='INSERT') {
            if (strpos($this->sql,'ON DUPLICATE')!==false||count($a)!==3) throw new LogicException('Unexpected INSERT');
            if (isset($rows[$a[0]])) return false;
            $rows[$a[0]]=['enabled'=>$a[1],'config_json'=>$a[2]];$this->count=1;return true;
        }
        if (strpos($this->sql,'AND enabled=? AND BINARY config_json=BINARY ?')===false) throw new LogicException('Missing CAS predicate');
        if ($op==='UPDATE') {[$enabled,$json,$id,$oldEnabled,$oldJson]=$a;}
        elseif ($op==='DELETE') {[$id,$oldEnabled,$oldJson]=$a;}
        else throw new LogicException('Unexpected operation');
        if (!isset($rows[$id])||$rows[$id]['enabled']!==$oldEnabled||$rows[$id]['config_json']!==$oldJson) return true;
        if ($op==='UPDATE') $rows[$id]=['enabled'=>$enabled,'config_json'=>$json];
        else unset($rows[$id]);
        $this->count=1;return true;
    }
    function fetch($mode) {return $this->row;}
    function rowCount() {return $this->count;}
}
function pageWriteRejected($fn,$message) {
    try {$fn();} catch (InvalidArgumentException $e) {check(true,$message);return;}
    catch (RuntimeException $e) {check(true,$message);return;}
    check(false,$message);
}
$db=new PageWriteDb();$off=SchemaStudioTemplateConfig::emptyConfig();$on=$off;$on['enabled']=true;
$save=function($c)use($db) {return SchemaStudioTemplateConfig::save($db,'resource',21,$c);};
$reset=function()use($db) {SchemaStudioTemplateConfig::resetLegacy($db,21);};
$raw=function($c) {return ['enabled'=>1,'config_json'=>json_encode($c)];};
check($save($off)===$off&&$db->rows['resource'][21]['enabled']===0,'SS028 page insert/readback');
$n=$db->writes;check($save($off)===$off&&$db->writes===$n,'SS028 page unchanged no write');
check($save($on)===$on&&$db->rows['resource'][21]['enabled']===1,'SS028 page conditional update');
SchemaStudioTemplateConfig::save($db,'template',0,$off);
check(isset($db->rows['template'][0]),'SS028 template zero ID retained');
foreach (['1.0',null] as $v) {
    $old=['enabled'=>true,'blocks'=>[]];if($v!==null)$old['version']=$v;
    $db->rows['resource'][21]=$raw($old);
    check($save($on)===$on,'SS028 legacy conversion '.($v??'unversioned'));
}
$protected=[
    $raw(['version'=>'2.1','enabled'=>true,'blocks'=>[],'instances'=>[]]),
    $raw(['version'=>'3.0','blocks'=>[]]),$raw(['version'=>null,'blocks'=>[]]),
    $raw(['version'=>'2.0','blocks'=>[],'extension'=>[]]),
    $raw(['version'=>'2.0','blocks'=>[],'unknown'=>'retain']),
    ['enabled'=>1,'config_json'=>'{broken'],['enabled'=>1,'config_json'=>null],
    ['enabled'=>1,'config_json'=>'[]'],['enabled'=>1,'config_json'=>str_repeat('x',262145)]
];
foreach($protected as $i=>$row) {
    $db->rows['resource'][21]=$row;$n=$db->writes;
    pageWriteRejected(function()use($save,$off){$save($off);},'SS028 protected save '.$i);
    pageWriteRejected($reset,'SS028 protected reset '.$i);
    check($db->rows['resource'][21]===$row&&$db->writes===$n,'SS028 protected row unchanged '.$i);
}
$future=$protected[0];
$db->rows['resource'][21]=$raw($off);
$db->beforeWrite=function($db)use($future){$db->rows['resource'][21]=$future;};
pageWriteRejected(function()use($save,$on){$save($on);},'SS028 concurrent upgrade blocks update');
check($db->rows['resource'][21]===$future,'SS028 concurrent upgrade retained');
$db->rows['resource'][21]=$raw($on);
$db->beforeWrite=function($db)use($future){$db->rows['resource'][21]=$future;};
pageWriteRejected($reset,'SS028 concurrent upgrade blocks reset');
check($db->rows['resource'][21]===$future,'SS028 concurrent reset target retained');
unset($db->rows['resource'][21]);
$db->beforeWrite=function($db)use($future){$db->rows['resource'][21]=$future;};
pageWriteRejected(function()use($save,$on){$save($on);},'SS028 concurrent insert not overwritten');
check($db->rows['resource'][21]===$future,'SS028 concurrent insert retained');
$db->rows['resource'][21]=$raw($on);
$db->beforeWrite=function($db){$db->rows['resource'][21]['config_json'].=' ';};
pageWriteRejected($reset,'SS028 raw byte conflict blocks delete');
check(substr($db->rows['resource'][21]['config_json'],-1)===' ','SS028 changed raw bytes retained');
$db->rows['resource'][21]=$raw($on);
$db->beforeWrite=function($db){$db->rows['resource'][21]['enabled']=0;};
pageWriteRejected($reset,'SS028 concurrent enabled change blocks delete');
check($db->rows['resource'][21]['enabled']===0,'SS028 changed enabled retained');
$reset();check(!isset($db->rows['resource'][21]),'SS028 supported legacy reset');
$n=$db->writes;$reset();check($db->writes===$n,'SS028 absent reset idempotent');
check(isset($db->rows['template'][0]),'SS028 reset isolated to resource');
echo 'SS028 PAGE WRITE GUARD PASS'.PHP_EOL;
