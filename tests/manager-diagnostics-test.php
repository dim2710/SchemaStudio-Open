<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/review-manager-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/managerdiagnostics.class.php';
function dgcheck($ok,$msg) {check($ok,'SS028 Diagnostics '.$msg);}
class DiagnosticPermissionModx extends modX {
    public $canEdit=true;
    function hasPermission($permission) {return $this->canEdit;}
}
class DiagnosticReadOnlyResource extends modResource {
    function checkPolicy($name) {return $name==='save'?false:parent::checkPolicy($name);}
}
$dm=new DiagnosticPermissionModx();
$origin=new modResource(['id'=>921,'template'=>7,'pagetitle'=>'Diagnostic origin']);
$member=new modResource(['id'=>922,'template'=>7,'pagetitle'=>'Diagnostic member']);
$denied=new modResource(['id'=>923,'template'=>7,'pagetitle'=>'DIAGNOSTIC-PROTECTED-MARKER','deny'=>true]);
$foreign=new modResource(['id'=>924,'template'=>7,'context_key'=>'other','pagetitle'=>'DIAGNOSTIC-FOREIGN-MARKER']);
$readonly=new DiagnosticReadOnlyResource(['id'=>925,'template'=>7,'pagetitle'=>'Diagnostic readonly']);
$dm->resources=[$origin,$member,$denied,$foreign,$readonly];$dm->resource=$origin;
$dm->user=versionUser(true,true);
$diagCfg=$reviewCfg;$diagCfg['extension']['reviews']=[];
$diagList=['id'=>'i-'.str_repeat('f',32),'type'=>'ItemList','enabled'=>true,'name'=>'Diagnostics','itemType'=>'Product','list'=>['source'=>'ids','value'=>'922,923,924,925'],'properties'=>['name'=>['enabled'=>true,'source'=>'tv','value'=>'missingDiag']]];
$rowList=$diagList;$rowList['id']='i-'.str_repeat('e',32);$rowList['list']=['source'=>'migx','value'=>'diagRows'];$rowList['properties']['name']=['enabled'=>true,'source'=>'row','value'=>'title'];
$diagCfg['instances']=[$diagList,$rowList];
$projection=new SchemaStudioManagerDiagnostics($dm,new SchemaStudioResourceHelper($dm,false),$origin,$diagCfg);
$issue=['stage'=>'ItemList','instance'=>$diagList['id'],'reason'=>'required_missing','property'=>'name','resource_id'=>922];
$a=$projection->issue($issue);
dgcheck(($a['item']['id']??null)===922&&($a['item']['name']??null)==='Diagnostic member'&&($a['item']['edit_resource_id']??null)===922,'eligible member and authorized target');
dgcheck(($a['source_type']??null)==='tv'&&($a['source_key']??null)==='missingDiag','configured TV not resolved value');
foreach ([923,924,999] as $id) {$a=$projection->issue(array_replace($issue,['resource_id'=>$id]));dgcheck(!isset($a['item'])&&!isset($a['resource_id']),'excluded identity not returned '.$id);}
$a=$projection->issue(array_replace($issue,['resource_id'=>925]));
dgcheck(($a['item']['id']??null)===925&&!isset($a['item']['edit_resource_id']),'resource save policy required for link');
$dm->canEdit=false;$noEdit=new SchemaStudioManagerDiagnostics($dm,new SchemaStudioResourceHelper($dm,false),$origin,$diagCfg);
$a=$noEdit->issue($issue);dgcheck(isset($a['item'])&&!isset($a['item']['edit_resource_id']),'manager permission required for link');
$a=$projection->issue(['stage'=>'ItemList','instance'=>$rowList['id'],'reason'=>'required_missing','row'=>3,'property'=>'name']);
dgcheck(($a['item']['id']??null)===921&&($a['row']??null)===3&&($a['source_type']??null)==='row'&&($a['source_key']??null)==='title'&&($a['source_tv']??null)==='diagRows','MIGX exact parent row and mapping');
$a=$projection->issue(['stage'=>'Review','row'=>2,'reason'=>'invalid_review_values','resource_id'=>922]);
dgcheck(!isset($a['item'])&&!isset($a['row'])&&!isset($a['resource_id']),'unverified review ordinal not attributed');
$a=$projection->diagnostic(['level'=>'info','block'=>'RelatedServices','message'=>'Resource #923 DIAGNOSTIC-PROTECTED-MARKER','context'=>['resource_id'=>923,'reason'=>'denied']]);
dgcheck(!isset($a['context']['resource_id'])&&!isset($a['item'])&&strpos(json_encode($a),'DIAGNOSTIC-PROTECTED-MARKER')===false,'legacy exclusion redacted');
// Actual versioned processor and candidate graph, with existing synthetic MODX/SQL fixture.
$vm=new VersionedProcessorModx();$vm->versionDb=new VersionedDb();$vm->resources=$dm->resources;$vm->resource=$origin;$vm->settings=$pv->settings;$vm->user=versionUser(true,true);
$origin->tv['diagRows']=json_encode([['MIGX_id'=>1],['MIGX_id'=>2,'title'=>'Good row']]);
$target=['scope'=>'template','template_id'=>'7','resource_id'=>'921'];$_SERVER['REQUEST_METHOD']='POST';
$before=$vm->versionDb->rows;$writes=$vm->versionDb->writes;$r=pv($vm,$target,$diagCfg);
dgcheck($r['success'],'actual candidate accepts strict list configuration');
$issues=$r['object']['issues']??[];$matches=array_values(array_filter($issues,function($i)use($diagList){return ($i['instance']??null)===$diagList['id']&&($i['resource_id']??null)===922&&($i['property']??null)==='name';}));
dgcheck(count($matches)>0&&($matches[0]['item']['name']??null)==='Diagnostic member'&&($matches[0]['source_key']??null)==='missingDiag','actual candidate attributes missing property to correct resource');
$matches=array_values(array_filter($issues,function($i)use($rowList){return ($i['instance']??null)===$rowList['id']&&($i['row']??null)===1&&($i['property']??null)==='name';}));
dgcheck(count($matches)>0&&($matches[0]['item']['id']??null)===921&&($matches[0]['source_tv']??null)==='diagRows','actual candidate attributes invalid MIGX row to parent');
$encoded=json_encode($r);dgcheck(strpos($encoded,'DIAGNOSTIC-PROTECTED-MARKER')===false&&strpos($encoded,'DIAGNOSTIC-FOREIGN-MARKER')===false,'actual candidate contains no protected titles');
dgcheck($vm->versionDb->rows===$before&&$vm->versionDb->writes===$writes,'preview remains non-mutating');
// Actual legacy generator still emits the same FAQ entities; row provenance is diagnostic only.
$legacy=SchemaStudioConfigEnvelope::legacyPart($diagCfg);
$legacy['blocks']['WebPage']['properties']['name']=['enabled'=>true,'source'=>'tv','value'=>'missingDiag'];
$legacy['blocks']['FAQPage']=['enabled'=>true,'properties'=>[
    'question'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle'],
    'answer'=>['enabled'=>true,'source'=>'field','value'=>'content']],
    'list'=>['source'=>'migx','value'=>'diagFaq','question'=>'q','answer'=>'a']];
$origin->tv['diagFaq']=json_encode([['q'=>'Good question','a'=>'Good answer'],['q'=>'Missing answer'],42]);
$legacy=SchemaStudioTemplateConfig::validate($legacy,true);
$collector=new SchemaStudioDiagnostics();$helper=new SchemaStudioResourceHelper($vm,false);
$built=(new SchemaStudioTemplateGraph($vm,$helper,$collector,false))->build($origin,$legacy);
$diagnostics=$collector->toArray();
$found=array_filter($diagnostics,function($d){return ($d['block']??null)==='WebPage'&&($d['level']??null)==='error'&&($d['context']['resource_id']??null)===921&&($d['context']['property']??null)==='name';});
dgcheck(count($found)>0,'actual legacy required-property issue has resource and property');
$projector=new SchemaStudioManagerDiagnostics($vm,$helper,$origin,$legacy);
$faqIssues=array_values(array_filter(array_map([$projector,'diagnostic'],$diagnostics),function($d){return ($d['block']??null)==='FAQPage'&&($d['row']??null)===2&&($d['context']['property']??null)==='answer';}));
dgcheck(count($faqIssues)>0&&($faqIssues[0]['item']['id']??null)===921&&($faqIssues[0]['source_key']??null)==='a'&&($faqIssues[0]['source_tv']??null)==='diagFaq','actual legacy FAQ row has correct source mapping');
$faqNodes=array_values(array_filter($built['graph'],function($n){return ($n['@type']??null)==='FAQPage';}));
dgcheck(count($faqNodes)===1&&count($faqNodes[0]['mainEntity'])===1&&$faqNodes[0]['mainEntity'][0]['name']==='Good question','invalid FAQ rows still excluded, valid graph retained');
