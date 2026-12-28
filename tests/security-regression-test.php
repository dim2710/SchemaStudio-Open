<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
// Synthetic data only, no real database or HTTP requests.
require __DIR__.'/graph-test.php';
$m->user=null;
$m->resources[]=new modResource(['id'=>901,'pagetitle'=>'SS_PRIVATE_PARENT_MARKER','privateweb'=>1]);
$m->resources[]=new modResource(['id'=>902,'pagetitle'=>'Public child','parent'=>901]);
$m->resources[]=new modResource(['id'=>903,'pagetitle'=>'Other context','context_key'=>'other','internal_marker'=>'SS_PRIVATE_FIELD_MARKER']);
$m->resources[]=new modResource(['id'=>904,'pagetitle'=>'Public same context','internal_marker'=>'SS_PRIVATE_FIELD_MARKER']);
$legacyBreadcrumb=['version'=>'1.0','enabled'=>true,'blocks'=>['Breadcrumbs'=>['enabled'=>true]]];
$m->stored['resource'][902]=stored($legacyBreadcrumb);
check(!isset(byType($studio->buildGraph(902))['BreadcrumbList']),'SEC-F01 legacy private parent omitted');
foreach (['published'=>0,'deleted'=>1,'deny'=>true,'context_key'=>'other'] as $key=>$value) {
    $parent=$m->resources[count($m->resources)-4];$original=$parent->data;$parent->data['privateweb']=0;$parent->data[$key]=$value;
    check(!isset(byType($studio->buildGraph(902))['BreadcrumbList']),'SEC-F01 legacy invalid ancestor: '.$key);$parent->data=$original;
}
$legacyList=['version'=>'1.0','enabled'=>true,'blocks'=>['RelatedServices'=>['enabled'=>true,'ids'=>'903','nameField'=>'pagetitle']]];
$m->stored['resource'][902]=stored($legacyList);
check(!isset(byType($studio->buildGraph(902))['ItemList']),'SEC-F02 legacy cross-context list refused');
$legacyList['blocks']['RelatedServices']['ids']='904';$legacyList['blocks']['RelatedServices']['nameField']='internal_marker';
$m->stored['resource'][902]=stored($legacyList);
check(!isset(byType($studio->buildGraph(902))['ItemList']),'SEC-F02 legacy non-allowlisted field refused in same context');
$legacyList['blocks']['RelatedServices']['nameField']='internal_marker,pagetitle';$m->stored['resource'][902]=stored($legacyList);
check((byType($studio->buildGraph(902))['ItemList']['itemListElement'][0]['item']['name']??'')==='Public same context','SEC-F02 allowed fallback still works');
class SecurityCountingModx extends modX {
    public $lookups=0,$queryLimits=[],$loaded=0;
    function getObject($class,$criteria){if($class==='modResource')$this->lookups++;return parent::getObject($class,$criteria);}
    function getCollection($class,$criteria=[]){$rows=parent::getCollection($class,$criteria);if($class==='modResource'){$this->queryLimits[]=$criteria instanceof GraphQueryDouble?$criteria->max:0;$this->loaded+=count($rows);}return $rows;}
}
$cm=new SecurityCountingModx();$ids=range(1000,1299);$cm->resources=[new modResource(['id'=>999,'pagetitle'=>'Test'],['audit_ids'=>implode(',',$ids)])];foreach($ids as $id)$cm->resources[]=new modResource(['id'=>$id,'parent'=>999,'pagetitle'=>'Item '.$id]);$cm->resource=$cm->resources[0];$s=new SchemaStudio($cm);
$c=$config;$c['blocks']=['RelatedServices'=>$config['blocks']['RelatedServices']];$c['blocks']['RelatedServices']['list']=['source'=>'tv','value'=>'audit_ids'];$result=$s->buildGraph(999,$c);$g=byType($result);
check($cm->lookups===1&&$cm->queryLimits===[0]&&$cm->loaded===200&&count($g['ItemList']['itemListElement'])===200,'SEC-F03 ID lookup cap before database access');
check(count(array_filter($result['diagnostics'],function($d){return $d['level']==='warning'&&strpos($d['message'],'200 кандидатов')!==false;}))===1,'SEC-F03 truncation explicitly diagnosed');
echo 'METRIC ID lookups='.$cm->lookups.PHP_EOL;
$c['blocks']['RelatedServices']['list']=['source'=>'children','value'=>''];$g=byType($s->buildGraph(999,$c));
check($cm->queryLimits===[0,201]&&$cm->loaded===401&&count($g['ItemList']['itemListElement'])===200,'SEC-F03 parent query limit before collection, sentinel row');
echo 'METRIC parent mock loaded='.$cm->loaded.PHP_EOL;
$cm->resource->tv['audit_ids']=str_repeat('1000,',4000);$c['blocks']['RelatedServices']['list']=['source'=>'tv','value'=>'audit_ids'];$before=$cm->lookups;$result=$s->buildGraph(999,$c);
check(!isset(byType($result)['ItemList'])&&$cm->lookups===$before+1,'SEC-F03 oversized ID input refused before candidates');
$legacyList['blocks']['RelatedServices']['ids']=implode(',',$ids);$cm->stored['resource'][999]=stored($legacyList);$before=$cm->lookups;
check(count(byType($s->buildGraph(999))['ItemList']['itemListElement'])===200&&$cm->lookups===$before+1&&$cm->queryLimits===[0,201,0]&&$cm->loaded===601,'SEC-F03 legacy candidate cap');
$c=$config;$c['blocks']=['FAQPage'=>$config['blocks']['FAQPage']];$cm->resource->tv['faqs']='['.str_repeat(' ',262144).']';
check(!isset(byType($s->buildGraph(999,$c))['FAQPage']),'SEC-F03 oversized FAQ TV rejected');
$d=new SchemaStudioDiagnostics();$d->info('Probe','[[!SS_AUDIT_INERT_MARKER]] --->');$comment=$d->toHtmlComment();
check(strpos($comment,'[[')===false&&substr_count($comment,'-->')===1,'SEC-F04 comment delimiters escaped');
$debug=new SchemaStudio($cm,['debug'=>true]);check(strpos($debug->render(),'<!--')===false,'SEC-F04 public debug comment suppressed');
require_once __DIR__.'/../schemastudio/model/schemastudio/config/transfer.class.php';
function rejectedConfig($c){try{SchemaStudioTemplateConfig::validate($c,true);}catch(InvalidArgumentException $e){return true;}return false;}
$c=$config;$c['unknown_audit_key']='marker';check(rejectedConfig($c),'SEC-F05 unknown root field rejected');
$c=$config;$c['blocks']['WebPage']['unexpected']='marker';check(rejectedConfig($c),'SEC-F05 unknown block field rejected');
$c=$config;$c['blocks']['WebPage']['properties']['name']['unexpected']='marker';check(rejectedConfig($c),'SEC-F05 unknown property field rejected');
$c=$config;$c['blocks']['FAQPage']['list']['unexpected']='marker';check(rejectedConfig($c),'SEC-F05 unknown list field rejected');
$file=SchemaStudioConfigTransfer::pack($config,'template');$file['unexpected']='marker';$bad=false;try{SchemaStudioConfigTransfer::unpack(json_encode($file),'template');}catch(InvalidArgumentException $e){$bad=true;}check($bad,'SEC-F05 unknown envelope field rejected');
$c=$config;$c['blocks']=['WebPage'=>$config['blocks']['WebPage']];
foreach (['https://audit-user:audit-marker@example.test/image.jpg','https://audit-user@example.test/a','javascript:inert','https://example.test/[[inert]]','https://example.test/a\\b'] as $url){$c['blocks']['WebPage']['properties']['primaryImageOfPage']=['enabled'=>true,'source'=>'manual','value'=>$url];$g=byType($studio->buildGraph(902,$c));check(!isset($g['WebPage']['primaryImageOfPage']),'SEC-F06 rejects invalid URL fixture');}
$c['blocks']['WebPage']['properties']['primaryImageOfPage']['value']='/image.jpg';check((byType($studio->buildGraph(902,$c))['WebPage']['primaryImageOfPage']??'')==='https://example.test/image.jpg','SEC-F06 relative image still supported');
$legacy=['version'=>'1.0','enabled'=>true,'blocks'=>['ServicePage'=>['enabled'=>true,'nameField'=>'pagetitle','image'=>'https://audit-user:audit-marker@example.test/image.jpg']]];$m->stored['resource'][902]=stored($legacy);check(!isset(byType($studio->buildGraph(902))['Service']['image']),'SEC-F06 legacy credentials refused');
$cm=new SecurityCountingModx();$cm->resources=[new modResource(['id'=>801,'pagetitle'=>'A','parent'=>802]),new modResource(['id'=>802,'pagetitle'=>'B','parent'=>801])];$cm->resource=$cm->resources[0];$cm->stored['resource'][801]=stored($legacyBreadcrumb);$s=new SchemaStudio($cm);
check(!isset(byType($s->buildGraph(801))['BreadcrumbList'])&&$cm->lookups<=4,'SEC-F07 legacy cycle stops without emitting chain');
$c=$config;$c['blocks']=['Breadcrumbs'=>$config['blocks']['Breadcrumbs']];check(!isset(byType($s->buildGraph(801,$c))['BreadcrumbList']),'SEC-F07 v2 cycle stops');
$cm->resources=[];for($i=1;$i<=105;$i++)$cm->resources[]=new modResource(['id'=>$i,'parent'=>$i===105?0:$i+1,'pagetitle'=>'Item '.$i]);$cm->resource=$cm->resources[0];$cm->stored['resource'][1]=stored($legacyBreadcrumb);$before=$cm->lookups;check(!isset(byType($s->buildGraph(1))['BreadcrumbList'])&&$cm->lookups-$before<=101,'SEC-F07 legacy depth bounded');
echo "SECURITY REGRESSION PASS\n";
$m->resource=$m->resources[1];
check((new SchemaStudio($m,['resourceId'=>903]))->render()==='','SEC-R02 cross-context explicit public render refused');
$large = new class($m) extends SchemaStudio {
    public function buildGraph($resourceId=null,?array $configOverride=null,?array $globalOverride=null) {return ['graph'=>[['@type'=>'WebPage','name'=>str_repeat('[',400000)]],'diagnostics'=>[]];}
};
check($large->render()==='','SEC-F03 serialized output above 2 MiB after escaping omitted');
