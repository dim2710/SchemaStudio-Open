<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
// PERF-01, based on PR #2 by rumata-estor. Exact order and query budgets.
require __DIR__.'/graph-test.php';
class PerfCountingModx extends modX {
    public $single=0,$batch=0,$parents=[],$batchSizes=[];
    function getObject($class,$criteria){if($class==='modResource')++$this->single;return parent::getObject($class,$criteria);}
    function getCollection($class,$criteria=[]){$rows=parent::getCollection($class,$criteria);if($class==='modResource'){if($criteria instanceof GraphQueryDouble)$this->parents[]=$criteria->max;else {++$this->batch;$this->batchSizes[]=count($criteria['id:IN']??[]);return array_reverse($rows);}}return $rows;}
}
$db=new PerfCountingModx();
foreach(range(1,205) as $id)$db->resources[]=new modResource(['id'=>$id,'parent'=>$id>=199?500:0]);
$h=new SchemaStudioResourceHelper($db);
$t=false;$rows=$h->candidateResources([],[],'web',$t);
check(!$rows&&!$t&&$db->single===0&&$db->batch===0&&!$db->parents,'PERF empty selection no query');
$t=false;$rows=$h->candidateResources(range(1,198),[500,501],'web',$t);
check(count($rows)===200 && $t && array_column($rows,0)===range(1,200) && $db->parents===[3],'PERF mixed shared cap and sentinel');
check($db->single===0&&$db->batch===1&&$db->batchSizes===[198],'PERF mixed exact batch budget');
check(count(array_filter($rows,static function($row){return $row[1]&&$row[0]===$row[1]->get('id');}))===200,'PERF correct identities despite reversed result order');
$db->parents=[];$t=false;$rows=$h->candidateResources(range(1,200),[500],'web',$t);
check(count($rows)===200 && $t && !$db->parents&&$db->single===0&&$db->batch===2&&$db->batchSizes===[198,200],'PERF exhausted budget skips parents');
$db->parents=[];$t=false;$rows=$h->candidateResources([199,999,199],[500],'web',$t);
check(array_column($rows,0)===[199,999,199,199,200,201,202,203,204,205] && $rows[1][1]===null && !$t,'PERF duplicates missing and parent overlap');
check($db->batch===3&&$db->batchSizes===[198,200,2]&&$db->single===0,'PERF unique query ids, duplicate result retained');
$t=false;$rows=$h->candidateResources(range(205,1),[],'web',$t);
check($t&&array_column($rows,0)===range(205,6)&&$db->batchSizes===[198,200,2,200],'PERF cap before query and reverse input order');
$m=new modX();$m->resources=[new modResource(['id'=>21,'pagetitle'=>'Origin']),new modResource(['id'=>22,'pagetitle'=>'PublicMarker']),new modResource(['id'=>23,'pagetitle'=>'DeniedMarker','deny'=>true]),new modResource(['id'=>24,'pagetitle'=>'DeletedMarker','deleted'=>1]),new modResource(['id'=>25,'pagetitle'=>'DraftMarker','published'=>0]),new modResource(['id'=>26,'pagetitle'=>'PrivateMarker','privateweb'=>1]),new modResource(['id'=>27,'pagetitle'=>'OtherMarker','context_key'=>'other'])];$m->resource=$m->resources[0];
$cfg=$config;$cfg['blocks']=['RelatedServices'=>$config['blocks']['RelatedServices']];$cfg['blocks']['RelatedServices']['list']=['source'=>'ids','value'=>'26,25,24,23,22,999,22,27'];$m->stored['resource'][21]=stored($cfg);
$s=new SchemaStudio($m);$html=$s->render();
check(strpos($html,'PublicMarker')!==false,'PERF public item emitted');
foreach(['DeniedMarker','DeletedMarker','DraftMarker','PrivateMarker','OtherMarker'] as $marker)check(strpos($html,$marker)===false,'PERF excludes '.$marker);
echo 'PERF JSONLD '.hash('sha256',$html).PHP_EOL;
