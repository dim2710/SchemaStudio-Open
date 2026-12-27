<?php
require __DIR__.'/graph-test.php';
class PerfCountingModx extends modX {
    public $single=0,$batch=0,$parents=[];
    function getObject($class,$criteria){if($class==='modResource')++$this->single;return parent::getObject($class,$criteria);}
    function getCollection($class,$criteria=[]){if($class==='modResource'){if($criteria instanceof GraphQueryDouble)$this->parents[]=$criteria->max;else ++$this->batch;}return parent::getCollection($class,$criteria);}
}
$db=new PerfCountingModx();
foreach(range(1,205) as $id)$db->resources[]=new modResource(['id'=>$id,'parent'=>$id>=199?500:0]);
$h=new SchemaStudioResourceHelper($db);
$t=false;$rows=$h->candidateResources(range(1,198),[500,501],'web',$t);
check(count($rows)===200 && $t && array_column($rows,0)===range(1,200) && $db->parents===[3],'PERF mixed shared cap and sentinel');
echo "PERF calls single={$db->single} batch={$db->batch} parent=".count($db->parents).PHP_EOL;
$db->parents=[];$t=false;$rows=$h->candidateResources(range(1,200),[500],'web',$t);
check(count($rows)===200 && $t && !$db->parents,'PERF exhausted budget skips parents');
$db->parents=[];$t=false;$rows=$h->candidateResources([199,999,199],[500],'web',$t);
check(array_column($rows,0)===[199,999,199,199,200,201,202,203,204,205] && $rows[1][1]===null && !$t,'PERF duplicates missing and parent overlap');
$m=new modX();$m->resources=[new modResource(['id'=>21,'pagetitle'=>'Origin']),new modResource(['id'=>22,'pagetitle'=>'PublicMarker']),new modResource(['id'=>23,'pagetitle'=>'DeniedMarker','deny'=>true]),new modResource(['id'=>24,'pagetitle'=>'DeletedMarker','deleted'=>1]),new modResource(['id'=>25,'pagetitle'=>'DraftMarker','published'=>0]),new modResource(['id'=>26,'pagetitle'=>'PrivateMarker','privateweb'=>1])];$m->resource=$m->resources[0];
$cfg=$config;$cfg['blocks']=['RelatedServices'=>$config['blocks']['RelatedServices']];$cfg['blocks']['RelatedServices']['list']=['source'=>'ids','value'=>'26,25,24,23,22,999,22'];$m->stored['resource'][21]=stored($cfg);
$s=new SchemaStudio($m);$html=$s->render();
check(strpos($html,'PublicMarker')!==false,'PERF public item emitted');
foreach(['DeniedMarker','DeletedMarker','DraftMarker','PrivateMarker'] as $marker)check(strpos($html,$marker)===false,'PERF excludes '.$marker);
echo 'PERF JSONLD '.hash('sha256',$html).PHP_EOL;
