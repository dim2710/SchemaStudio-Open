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

// Manager projection: use the same verified public/read policy and only configured mapping names.
$extended=$diagCfg;
$mp=function($source,$value){return ['enabled'=>true,'source'=>$source,'value'=>$value];};
$card=['mode'=>'fixed','properties'=>['price'=>$mp('row','cost'),'previousPrice'=>$mp('row','old')]];
$extended['extension']['servicePricing']=['mode'=>'tariffs','ordinary'=>null,'tariffs'=>['source'=>'migx','slots'=>[],'resources'=>null,'migx'=>['list'=>['source'=>'migx','value'=>'diagRows'],'card'=>$card]]];
$extended['extension']['reviews']=[['subject'=>'ServicePage','config'=>['enabled'=>true,'list'=>['source'=>'migx','value'=>'diagRows'],'properties'=>['datePublished'=>$mp('row','date')],'aggregate'=>['mode'=>'none','properties'=>[]]]]];
$p=new SchemaStudioManagerDiagnostics($dm,new SchemaStudioResourceHelper($dm,false),$origin,$extended);
$a=$p->issue(['stage'=>'Service','reason'=>'invalid_previous_price','tariff'=>'row-secret','diagnostic_member'=>['kind'=>'migx','resource_id'=>921,'row'=>3]]);
dgcheck(($a['row']??null)===3&&($a['property']??null)==='previousPrice'&&($a['effect']??null)==='property_omitted'&&($a['source_key']??null)==='old'&&($a['source_tv']??null)==='diagRows'&&!isset($a['tariff']),'001B tariff property omission with exact source and no raw key');
$a=$p->issue(['stage'=>'Service','reason'=>'invalid_price','diagnostic_member'=>['kind'=>'migx','resource_id'=>921,'row'=>3]]);
dgcheck(($a['effect']??null)==='item_omitted'&&($a['row']??null)===3&&!isset($a['property']),'001B composite price failure does not guess property');
$a=$p->issue(['stage'=>'Review','reason'=>'invalid_review_date','review_subject'=>'ServicePage','row'=>1,'diagnostic_member'=>['kind'=>'migx','resource_id'=>921,'row'=>3]]);
dgcheck(($a['row']??null)===3&&($a['property']??null)==='datePublished'&&($a['source_key']??null)==='date'&&($a['effect']??null)==='property_omitted','001B visible review exact row and date omission');
$a=$p->issue(['stage'=>'Review','reason'=>'invalid_review_values','review_subject'=>'ServicePage','row'=>2,'resource_id'=>922]);
dgcheck(!isset($a['row'])&&!isset($a['item']),'001B generic ordinal never identifies review');
$a=$p->issue(['stage'=>'Review','reason'=>'invalid_review_date','review_subject'=>'Product','diagnostic_member'=>['kind'=>'migx','resource_id'=>921,'row'=>3]]);
dgcheck(!isset($a['item'])&&!isset($a['row']),'001B wrong subject refused');
$a=$p->issue(['stage'=>'Service','reason'=>'invalid_price','diagnostic_member'=>['kind'=>'migx','resource_id'=>923,'row'=>3]]);
dgcheck(!isset($a['item'])&&!isset($a['row']),'001B wrong parent refused');
$extended['extension']['reviews'][0]['config']['list']=['source'=>'ids','value'=>'922,923,924'];
$p=new SchemaStudioManagerDiagnostics($dm,new SchemaStudioResourceHelper($dm,false),$origin,$extended);
foreach([923,924,999] as $id){$a=$p->issue(['stage'=>'Review','reason'=>'invalid_review_values','review_subject'=>'ServicePage','diagnostic_member'=>['kind'=>'resource','resource_id'=>$id]]);dgcheck(!isset($a['item'])&&!isset($a['resource_id']),'001B protected review identity refused '.$id);}
// Actual candidate processor: valid service offer remains, invalid tariff is independently excluded.
$actual=$diagCfg;$actual['instances']=[];
$actual['extension']['servicePricing']=['mode'=>'tariffs','ordinary'=>['mode'=>'fixed','properties'=>[]],
    'tariffs'=>['source'=>'migx','slots'=>[],'resources'=>null,'migx'=>['list'=>['source'=>'migx','value'=>'diagRows'],'card'=>$card]]];
$origin->tv['diagRows']=json_encode([['MIGX_id'=>1,'cost'=>'100 RUB','old'=>'PRIVATE-INVALID-OLD'],['MIGX_id'=>2,'cost'=>'PRIVATE-INVALID-COST','old'=>'200 RUB']]);
$_SERVER['REQUEST_METHOD']='POST';$r=pv($vm,$target,$actual);
$actualIssues=array_values(array_filter($r['object']['issues']??[],function($i){return ($i['stage']??null)==='Service';}));
$by=array_column($actualIssues,null,'reason');$node=pvfind($r,'https://example.test/921/#service');
dgcheck($r['success']&&count($node['offers']??[])===1&&($by['invalid_previous_price']['row']??null)===1&&($by['invalid_price']['row']??null)===2,'001B actual candidate processor distinguishes partial and excluded tariff');
dgcheck(($by['invalid_previous_price']['source_key']??null)==='old'&&strpos(json_encode($r),'PRIVATE-INVALID')===false,'001B actual candidate has mapping, no resolved price values');
// Trusted synthetic visibility is passed internally, never through the manager request.
$actual['extension']['reviews']=[['subject'=>'ServicePage','config'=>['enabled'=>true,'list'=>['source'=>'migx','value'=>'diagReview'],'properties'=>['authorName'=>$mp('row','author'),'body'=>$mp('row','body'),'datePublished'=>$mp('row','date')],'aggregate'=>['mode'=>'none','properties'=>[]]]]];
$origin->tv['diagReview']=json_encode([['MIGX_id'=>1,'author'=>'Hidden author','body'=>'Hidden body'],['MIGX_id'=>2,'author'=>'','body'=>'Invalid author'],['MIGX_id'=>3,'author'=>'Visible author','body'=>'Visible body','date'=>'bad']]);
$rc=$actual['extension']['reviews'][0]['config'];$keys=array_map(function($k)use($rc){return SchemaStudioReviewSource::rowKey($rc['list'],(string)$k);},[1,2,3]);
$helper=new SchemaStudioResourceHelper($vm,false);$subject=$helper->makeUrl(921).'#service';
$evidence=['origin'=>921,'context'=>'web','subject'=>$subject,'digest'=>SchemaStudioReviewSource::digest($rc),'eligible'=>$keys,'visible'=>[$keys[2],$keys[1]],'complete'=>true,'aggregateVisible'=>false];
$zone=new DateTimeZone('UTC');$now=new DateTimeImmutable('2026-12-25T10:00:00Z');
$candidate=SchemaStudioExtendedGraph::buildCandidate($vm,$helper,$origin,$actual,$now,$zone,null,['ServicePage'=>$evidence]);
$project=new SchemaStudioManagerDiagnostics($vm,$helper,$origin,$actual);
$reviewIssues=array_map([$project,'issue'],array_values(array_filter($candidate['issues'],function($i){return ($i['stage']??null)==='Review';})));
$by=array_column($reviewIssues,null,'reason');
dgcheck(($by['invalid_review_values']['row']??null)===2&&($by['invalid_review_date']['row']??null)===3&&($by['invalid_review_date']['review_subject']??null)==='ServicePage','001B actual composition preserves review subject and actual rows');
$blocked=pv($vm,$target+['reviewEvidence'=>json_encode(['ServicePage'=>$evidence])],$actual);
$reviewIssues=array_values(array_filter($blocked['object']['issues']??[],function($i){return ($i['stage']??null)==='Review';}));
dgcheck($blocked['success']&&count($reviewIssues)===1&&$reviewIssues[0]['reason']==='review_visibility_unconfirmed'&&!isset($reviewIssues[0]['item'])&&!isset($reviewIssues[0]['row']),'001B manager request cannot inject member evidence');

// Final list membership, rather than only local property validation, determines the effect.
$next=$diagCfg;$next['extension']['reviews']=[];$next['extension']['servicePricing']=null;
$l=$diagList;$l['list']['value']='922,923,924';$l['properties']=['name'=>$mp('field','pagetitle'),'description'=>$mp('tv','diagDesc')];
$m=$rowList;$m['properties']['description']=$mp('row','description');
$next['instances']=[$l,$m];$member->tv['diagDesc']='';
$origin->tv['diagRows']=json_encode([['MIGX_id'=>1,'description'=>'valid'],['MIGX_id'=>2,'title'=>'Good row'],['MIGX_id'=>3,'title'=>'Dup'],['MIGX_id'=>3,'title'=>'Dup2']]);
$_SERVER['REQUEST_METHOD']='POST';$r=pv($vm,$target,$next);$all=$r['object']['issues']??[];
$pick=function($issues,$instance,$property,$id=null,$row=null){foreach($issues as $i)if(($i['instance']??null)===$instance&&($i['property']??null)===$property&&($id===null||($i['resource_id']??null)===$id)&&($row===null||($i['row']??null)===$row))return $i;return [];};
$a=$pick($all,$l['id'],'description',922);$b=$pick($all,$m['id'],'description',null,2);$c=$pick($all,$m['id'],'name',null,1);
dgcheck($r['success']&&($a['effect']??null)==='property_omitted'&&($a['source_key']??null)==='diagDesc','001C resource included without missing optional property');
dgcheck(($b['effect']??null)==='property_omitted'&&($b['source_key']??null)==='description'&&($b['row']??null)===2,'001C actual MIGX included without optional property');
dgcheck(($c['effect']??null)==='item_omitted'&&($c['row']??null)===1,'001C missing required property excludes actual MIGX item');
$dups=array_values(array_filter($all,function($i){return ($i['reason']??null)==='duplicate_row_key';}));
dgcheck(count($dups)===2&&array_column($dups,'effect')===['item_omitted','item_omitted']&&array_column($dups,'row')===[3,4],'001C malformed duplicate source rows correctly omitted');
dgcheck(strpos(json_encode($all),'diagnostic_entity_id')===false&&strpos(json_encode($all),'DIAGNOSTIC-PROTECTED-MARKER')===false,'001C internal identity and protected titles not returned');
// Same member can be supplied by another list or omitted after conflicting definitions.
$second=$l;$second['id']='i-'.str_repeat('d',32);$second['properties']['description']=$mp('field','description');$member->data['description']='Second source';
$helper=new SchemaStudioResourceHelper($vm,false);
$ls=SchemaStudioItemListGraph::build($helper,$origin,[$l,$second]);
$a=$pick($ls['issues'],$l['id'],'description',922);
dgcheck(($a['effect']??null)==='mapping_omitted'&&$ls['stats'][$l['id']]['generated']===1,'001C property supplied by compatible second definition not called absent');
$second['properties']['name']=$mp('field','description');$ls=SchemaStudioItemListGraph::build($helper,$origin,[$l,$second]);
$a=$pick($ls['issues'],$l['id'],'description',922);
dgcheck(($a['effect']??null)==='item_omitted'&&$ls['stats'][$l['id']]['generated']===0&&$ls['stats'][$second['id']]['generated']===0,'001C late identity conflict cannot claim property-only omission');
// An authoritative aggregate uses only the configured origin fields and trusted aggregate visibility.
$next['instances']=[];$next['extension']['reviews']=[['subject'=>'ServicePage','config'=>['enabled'=>true,'list'=>null,'properties'=>[],'aggregate'=>['mode'=>'authoritative','properties'=>['ratingValue'=>$mp('tv','diagAvg'),'ratingCount'=>$mp('tv','diagCount'),'worstRating'=>$mp('tv','diagLow'),'bestRating'=>$mp('tv','diagHigh')]]]]];
$origin->tv['diagAvg']='4.5';$origin->tv['diagLow']='1';$origin->tv['diagHigh']='5';$origin->tv['diagCount']='PRIVATE-AGGREGATE-MARKER';
$rc=$next['extension']['reviews'][0]['config'];$ev=['origin'=>921,'context'=>'web','subject'=>$subject,'digest'=>SchemaStudioReviewSource::digest($rc),'eligible'=>[],'visible'=>[],'complete'=>true,'aggregateVisible'=>true];
$candidate=SchemaStudioExtendedGraph::buildCandidate($vm,$helper,$origin,$next,$now,$zone,null,['ServicePage'=>$ev]);
$project=new SchemaStudioManagerDiagnostics($vm,$helper,$origin,$next);$findings=array_map([$project,'issue'],$candidate['issues']);$a=array_values(array_filter($findings,function($i){return ($i['reason']??null)==='invalid_authoritative_aggregate';}))[0]??[];
dgcheck(($a['property']??null)==='ratingCount'&&($a['source_key']??null)==='diagCount'&&($a['item']['id']??null)===921&&($a['review_subject']??null)==='ServicePage'&&($a['effect']??null)==='aggregate_omitted'&&strpos(json_encode($findings),'PRIVATE-AGGREGATE-MARKER')===false,'001C aggregate exact field mapping through actual composition');
$fake=['stage'=>'Review','reason'=>'invalid_authoritative_aggregate','property'=>'ratingCount','review_subject'=>'ServicePage','diagnostic_member'=>['kind'=>'aggregate','resource_id'=>922]];
$a=$project->issue($fake);dgcheck(!isset($a['item'])&&!isset($a['property'])&&!isset($a['source_key']),'001C aggregate wrong origin refused');
$fake['diagnostic_member']['resource_id']=921;$fake['review_subject']='Product';$a=$project->issue($fake);dgcheck(!isset($a['item'])&&!isset($a['source_key']),'001C aggregate wrong subject refused');
$r=pv($vm,$target+['reviewEvidence'=>json_encode(['ServicePage'=>$ev])],$next);$issues=array_values(array_filter($r['object']['issues']??[],function($i){return ($i['stage']??null)==='Review';}));
dgcheck($r['success']&&count($issues)===1&&$issues[0]['reason']==='review_visibility_unconfirmed'&&!isset($issues[0]['item'])&&!isset($issues[0]['property']),'001C manager cannot supply aggregate visibility proof');

// Legacy list diagnostics: actual builder, both preview modes, and authorized projection.
$legacyModx=new DiagnosticPermissionModx();
$legacyOrigin=new modResource(['id'=>931,'pagetitle'=>'Origin'],['diagFaqLegacy'=>json_encode([
    ['q'=>'Same question','a'=>'First answer'],['q'=>'Same question','a'=>'Duplicate answer'],['q'=>'Incomplete'],42
])]);
$legacyOne=new modResource(['id'=>932,'pagetitle'=>'Same question'],['diagLegacyName'=>'First service','diagLegacyPrice'=>'100 RUB','diagLegacyCurrency'=>'EUR','diagLegacyAnswer'=>'First answer']);
$legacyTwo=new modResource(['id'=>933,'pagetitle'=>'Same question'],['diagLegacyName'=>'Second service','diagLegacyPrice'=>'200 RUB','diagLegacyCurrency'=>'','diagLegacyAnswer'=>'Second answer']);
$legacyThree=new modResource(['id'=>934,'pagetitle'=>'No service name']);
$legacyDenied=new modResource(['id'=>935,'pagetitle'=>'LEGACY-PROTECTED-TITLE','deny'=>true]);
$legacyModx->resources=[$legacyOrigin,$legacyOne,$legacyTwo,$legacyThree,$legacyDenied];$legacyModx->resource=$legacyOrigin;$legacyModx->user=versionUser(true,true);
$legacyHelper=new SchemaStudioResourceHelper($legacyModx,false);
$legacyMap=function($source,$value){return ['enabled'=>true,'source'=>$source,'value'=>$value];};
$legacyConfig=SchemaStudioTemplateConfig::emptyConfig();$legacyConfig['enabled']=true;
$legacyConfig['blocks']['RelatedServices']=['enabled'=>true,'list'=>['source'=>'ids','value'=>'932,933,934,935'],'properties'=>[
    'name'=>$legacyMap('tv','diagLegacyName'),'description'=>$legacyMap('tv','diagLegacyDescription'),
    'offers.price'=>$legacyMap('tv','diagLegacyPrice'),'offers.priceCurrency'=>$legacyMap('tv','diagLegacyCurrency')]];
$legacyConfig['blocks']['CompanyServices']=$legacyConfig['blocks']['RelatedServices'];
$legacyConfig['blocks']['FAQPage']=['enabled'=>true,'list'=>['source'=>'migx','value'=>'diagFaqLegacy','question'=>'q','answer'=>'a'],'properties'=>[
    'question'=>$legacyMap('field','pagetitle'),'answer'=>$legacyMap('field','content')]];
$legacyConfig=SchemaStudioTemplateConfig::validate($legacyConfig,true);
$legacyRun=function($cfg,$preview,$candidate=false)use($legacyModx,$legacyHelper,$legacyOrigin){
    $collector=new SchemaStudioDiagnostics();
    $built=(new SchemaStudioTemplateGraph($legacyModx,$legacyHelper,$collector,$preview,$candidate))->build($legacyOrigin,$cfg);
    $projector=new SchemaStudioManagerDiagnostics($legacyModx,$legacyHelper,$legacyOrigin,$cfg,$preview);
    return [$built['graph'],$collector->toArray(),array_map([$projector,'diagnostic'],$collector->toArray())];
};
list($legacyGraph,$legacyRaw,$legacyProjected)=$legacyRun($legacyConfig,true);
list($legacyPublic,$legacyPublicRaw)=$legacyRun($legacyConfig,false);
list($legacyCandidate,$legacyCandidateRaw,$legacyCandidateProjected)=$legacyRun($legacyConfig,false,true);
$legacyPick=function($findings,$block,$property,$id,$row=null){foreach($findings as $d)if(($d['block']??null)===$block&&($d['context']['property']??null)===$property&&($d['item']['id']??null)===$id&&($row===null||($d['row']??null)===$row))return $d;return [];};
$legacyFind=function($graph,$type){foreach($graph as $n)if(($n['@type']??null)===$type)return $n;return [];};
$legacyItems=$legacyFind($legacyGraph,'ItemList')['itemListElement']??[];
$legacyCatalog=$legacyFind($legacyGraph,'OfferCatalog')['itemListElement']??[];
dgcheck($legacyGraph===$legacyPublic&&$legacyGraph===$legacyCandidate&&count($legacyItems)===2&&count($legacyCatalog)===2,'001E legacy graph unchanged across public and diagnostic modes');
$a=$legacyPick($legacyProjected,'RelatedServices','description',932);
dgcheck(($a['effect']??null)==='property_omitted'&&($a['level']??null)==='info'&&($a['source_key']??null)==='diagLegacyDescription','001E enabled optional property classified without promoting severity');
$a=$legacyPick($legacyProjected,'RelatedServices','name',934);$b=$legacyPick($legacyProjected,'RelatedServices','description',934);
dgcheck(($a['effect']??null)==='item_omitted'&&($b['effect']??null)==='item_omitted','001E missing required name overrides optional property effect');
$a=$legacyPick($legacyProjected,'RelatedServices','offers.priceCurrency',933);
dgcheck(($a['effect']??null)==='mapping_omitted'&&($legacyItems[1]['item']['offers']['priceCurrency']??null)==='RUB','001E valid inline currency not reported absent');
$a=$legacyPick($legacyProjected,'RelatedServices','offers.price',932);
dgcheck(($a['effect']??null)==='property_omitted'&&!isset($a['source_key'])&&strpos($a['message']??'','конфликт валюты')!==false&&strpos(json_encode($legacyProjected),'100 RUB')===false&&strpos(json_encode($legacyProjected),'(EUR)')===false,'001E composite price conflict projected without resolved values');
$a=$legacyPick($legacyProjected,'CompanyServices','offers.price',932);
dgcheck(($a['effect']??null)==='property_omitted'&&isset($legacyCatalog[0]['itemOffered'])&&!isset($legacyCatalog[0]['price']),'001E catalog service survives invalid price');
$a=$legacyPick($legacyProjected,'FAQPage','question',931,2);$b=$legacyPick($legacyProjected,'FAQPage','answer',931,3);
dgcheck(($a['effect']??null)==='item_omitted'&&($a['source_key']??null)==='q'&&($b['effect']??null)==='item_omitted'&&($b['source_key']??null)==='a','001E actual duplicate and incomplete FAQ rows attributed');
$badRows=array_values(array_filter($legacyProjected,function($d){return ($d['block']??null)==='FAQPage'&&($d['row']??null)===4;}));
dgcheck(count($badRows)===1&&($badRows[0]['effect']??null)==='item_omitted','001E malformed FAQ row omitted');
$summary=array_values(array_filter($legacyProjected,function($d){return ($d['block']??null)==='RelatedServices'&&isset($d['context']['found']);}))[0]??[];
dgcheck(($summary['context']['found']??null)===4&&($summary['context']['accepted']??null)===3&&($summary['context']['excluded']??null)===1&&strpos($summary['message']??'','935')===false&&strpos(json_encode($legacyProjected),'LEGACY-PROTECTED-TITLE')===false,'001E legacy selection counts retained without raw configured IDs or protected title');
$dupe='Повторяющийся вопрос FAQ исключён.';
dgcheck(!in_array($dupe,array_column($legacyPublicRaw,'message'),true)&&in_array($dupe,array_column($legacyCandidateRaw,'message'),true)&&($legacyPick($legacyCandidateProjected,'FAQPage','question',931,2)['effect']??null)==='item_omitted','001E additional FAQ diagnostic manager only');
$resourceFaq=$legacyConfig;$resourceFaq['blocks']['FAQPage']['list']=['source'=>'ids','value'=>'932,933,934,935'];$resourceFaq['blocks']['FAQPage']['properties']['answer']=$legacyMap('tv','diagLegacyAnswer');
list($faqGraph,$faqRaw,$faqProjected)=$legacyRun($resourceFaq,true);
$a=$legacyPick($faqProjected,'FAQPage','question',933);$b=$legacyPick($faqProjected,'FAQPage','answer',934);
dgcheck(($a['effect']??null)==='item_omitted'&&($b['effect']??null)==='item_omitted'&&count($legacyFind($faqGraph,'FAQPage')['mainEntity']??[])===1,'001E resource FAQ duplicate identifies actual resource');
$projector=new SchemaStudioManagerDiagnostics($legacyModx,$legacyHelper,$legacyOrigin,$legacyConfig);
$a=$projector->diagnostic(['block'=>'RelatedServices','level'=>'warning','message'=>'PRIVATE-LEGACY-VALUE','context'=>['resource_id'=>935,'property'=>'description','effect'=>'property_omitted']]);
dgcheck(!isset($a['item'],$a['effect'],$a['context']['effect'])&&strpos(json_encode($a),'PRIVATE-LEGACY-VALUE')===false,'001E denied member has no effect or identity');
$a=$projector->diagnostic(['block'=>'RelatedServices','level'=>'info','message'=>'test','context'=>['resource_id'=>932,'property'=>'description','effect'=>'invented']]);
dgcheck(!isset($a['effect'],$a['context']['effect']),'001E unknown diagnostic effect not exposed');
// Actual extended candidate processor must use the diagnostic-only collection mode.
$legacyEnvelope=$diagCfg;$legacyEnvelope['blocks']=$legacyConfig['blocks'];$legacyEnvelope['instances']=[];$legacyEnvelope['mainEntity']='none';$legacyEnvelope['extension']=SchemaStudioExtensionConfig::emptyConfig();
$legacyVm=new VersionedProcessorModx();$legacyVm->versionDb=new VersionedDb();$legacyVm->resources=$legacyModx->resources;$legacyVm->resource=$legacyOrigin;$legacyVm->settings=$pv->settings;$legacyVm->user=versionUser(true,true);
$_SERVER['REQUEST_METHOD']='POST';$legacyReceipt=pv($legacyVm,['scope'=>'template','template_id'=>'7','resource_id'=>'931'],$legacyEnvelope);
$a=$legacyPick($legacyReceipt['object']['diagnostics']??[],'FAQPage','question',931,2);
dgcheck($legacyReceipt['success']&&($a['effect']??null)==='item_omitted','001E actual candidate processor includes duplicate FAQ diagnosis');

// A combined JSON budget rejection invalidates the apparent legacy inclusion counts.
$legacyLarge=$legacyEnvelope;$legacyLarge['blocks']=['RelatedServices'=>$legacyConfig['blocks']['RelatedServices']];
$legacyLarge['blocks']['RelatedServices']['properties']=['name'=>$legacyMap('field','pagetitle'),'description'=>$legacyMap('field','description'),'image'=>$legacyMap('tv','diagNoImage')];
$largeVm=new VersionedProcessorModx();$largeVm->versionDb=new VersionedDb();$largeVm->resources=[$legacyOrigin];$largeVm->resource=$legacyOrigin;$largeVm->settings=$pv->settings;$largeVm->user=versionUser(true,true);
$largeIds=[];$largeCount=(int)ceil(SchemaStudioExtendedGraph::MAX_JSON_BYTES/60000)+2;
dgcheck($largeCount<=SchemaStudioResourceHelper::MAX_CANDIDATES,'001E synthetic combined budget fixture within source bound');
for($j=0;$j<$largeCount;$j++) {$id=1000+$j;$largeIds[]=$id;$largeVm->resources[]=new modResource(['id'=>$id,'pagetitle'=>'Large '.$id,'description'=>str_repeat('x',60000)]);}
$legacyLarge['blocks']['RelatedServices']['list']['value']=implode(',',$largeIds);
$largeHelper=new SchemaStudioResourceHelper($largeVm,false);
$largeCandidate=SchemaStudioExtendedGraph::buildCandidate($largeVm,$largeHelper,$legacyOrigin,$legacyLarge,$now,$zone);
$largeFindings=array_values(array_filter($largeCandidate['diagnostics'],function($d){return ($d['block']??null)==='RelatedServices';}));
$largeFinal=array_values(array_filter($largeFindings,function($d){return isset($d['context']['status']);}));
$largeEffects=array_values(array_filter($largeFindings,function($d){return isset($d['context']['effect']);}));
dgcheck(!$largeCandidate['jsonBudgetOk']&&$largeCandidate['graph']===[]&&count($largeFinal)===1&&($largeFinal[0]['context']['status']??null)==='skipped'&&($largeFinal[0]['context']['count']??null)===0,'001E combined budget rejection resets legacy final count');
dgcheck(count($largeEffects)===$largeCount&&count(array_filter($largeEffects,function($d){return ($d['context']['effect']??null)==='item_omitted';}))===$largeCount,'001E combined budget rejection cannot claim property-only omission');
