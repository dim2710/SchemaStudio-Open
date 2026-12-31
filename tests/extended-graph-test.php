<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/extendedgraph.class.php';

$origin=new modResource(['id'=>901,'pagetitle'=>'Service'],['price'=>'100 RUB','rows'=>'[]','score'=>'4.5','count'=>'20','low'=>'1','high'=>'5']);
$child=new modResource(['id'=>902,'parent'=>901,'pagetitle'=>'Product']);
$mx=new modX();$mx->resources=[$origin,$child];
class SS028OrchestratorHelper extends SchemaStudioResourceHelper {
    public $reads=[];
    public function tvValue(SchemaStudioResourceBase $r,$name,bool $asUrl=false) {
        $this->reads[]=[(int)$r->get('id'),$name];
        return parent::tvValue($r,$name,$asUrl);
    }
}
$helper=new SS028OrchestratorHelper($mx);
$url='https://example.test/901/';$service=$url.'#service';$person='https://example.test/#person';
$map=function($s,$v){return ['enabled'=>true,'source'=>$s,'value'=>$v];};
$legacy=SchemaStudioTemplateConfig::emptyConfig();$legacy['enabled']=true;$legacy['mainEntity']='auto';
foreach(['WebPage','ServicePage'] as $type){
    $legacy['blocks'][$type]=['enabled'=>true,'properties'=>[]];
    foreach(SchemaStudioTemplateConfig::manifest()[$type]['properties'] as $k=>$p)$legacy['blocks'][$type]['properties'][$k]=$p['default'];
}
$legacy['blocks']['ServicePage']['properties']['offers.price']=$map('tv','price');
$legacy=SchemaStudioTemplateConfig::validate($legacy,true);
$global=SchemaStudioGlobalConfig::defaults();$global['enabled']=true;$global['organization']['enabled']=true;$global['organization']['name']='Company';
$profile=['context'=>'web','config'=>$global,'settings'=>['site_url'=>'https://example.test/','site_name'=>'Company','cultureKey'=>'en']];
$now=new DateTimeImmutable('2026-12-24T12:00:00Z');$zone=new DateTimeZone('UTC');
$build=function($config,$g=null,$evidence=[])use($mx,$helper,$origin,$now,$zone){
    return SchemaStudioExtendedGraph::buildCandidate($mx,$helper,$origin,$config,$now,$zone,$g,$evidence);
};
$find=function($r,$id){foreach($r['graph'] as $n)if($n['@id']===$id)return $n;return null;};
$d=new SchemaStudioDiagnostics();
$old=(new SchemaStudioTemplateGraph($mx,$helper,$d,false))->build($origin,$legacy)['graph'];
$old=(new SchemaStudioGlobalGraph($d))->enrich($old,SchemaStudioGlobalConfig::validate($global),$profile['settings']);
check($build($legacy,$profile)['graph']===$old,'SS028 legacy composition exact');
$i=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Products','itemType'=>'Product',
    'list'=>['source'=>'children','value'=>''],'properties'=>['name'=>$map('field','pagetitle')]];
$listId=$url.'#list-'.$i['id'];
$ext=SchemaStudioExtensionConfig::emptyConfig();
$ext['singletons']['SoftwareApplication']=['enabled'=>true,'properties'=>['name'=>$map('manual','App')]];
$ext['page']=['type'=>'CollectionPage','mainEntity'=>'instance:'.$i['id']];
$ext['servicePricing']=['mode'=>'tariffs','ordinary'=>['mode'=>'fixed','properties'=>['price'=>$map('tv','price')]],
    'tariffs'=>['source'=>'slots','slots'=>[['key'=>'first','enabled'=>true,'card'=>['mode'=>'range','properties'=>[
        'name'=>$map('manual','Basic'),'minPrice'=>$map('manual','200 RUB'),'maxPrice'=>$map('manual','300 RUB'),'validThrough'=>$map('manual','2026-12-24')
    ]]]],'resources'=>null,'migx'=>null]];
$ext['relations']=[['from'=>'SoftwareApplication','property'=>'author','to'=>'Person']];
$review=['enabled'=>true,'list'=>null,'properties'=>[],'aggregate'=>['mode'=>'authoritative','properties'=>[
    'ratingValue'=>$map('tv','score'),'ratingCount'=>$map('tv','count'),'worstRating'=>$map('tv','low'),'bestRating'=>$map('tv','high')]]];
$ext['reviews']=[['subject'=>'ServicePage','config'=>$review]];
$c=SchemaStudioConfigEnvelope::withExtension(SchemaStudioConfigEnvelope::addInstances($legacy,[$i]),$ext);
$profile['config']=SchemaStudioGlobalEnvelope::withPerson($global,['enabled'=>true,'properties'=>['name'=>$map('manual','Author')]]);
$ev=['origin'=>901,'context'=>'web','subject'=>$service,'digest'=>SchemaStudioReviewSource::digest($review),'eligible'=>[],'visible'=>[],'complete'=>false,'aggregateVisible'=>true];
$helper->reads=[];$r=$build($c,$profile,['ServicePage'=>$ev]);
check($r['previewOnly']===true&&$r['jsonBudgetOk']===true,'SS028 explicitly candidate only');
check($find($r,$url.'#webpage')['@type']==='CollectionPage'&&$find($r,$url.'#webpage')['mainEntity']===['@id'=>$listId],'SS028 portable list mainEntity');
check($find($r,$listId)['numberOfItems']===1&&$find($r,'https://example.test/902/#product')['name']==='Product','SS028 list and member composed');
check($find($r,$url.'#softwareapplication')['author']===['@id'=>$person]&&$find($r,$person)['name']==='Author','SS028 portable global Person author link');
check(count($find($r,$service)['offers'])===1&&$find($r,$service)['offers'][0]['priceSpecification']['minPrice']===200.0,'SS028 tariff replaces legacy ordinary Offer');
check(!in_array([901,'price'],$helper->reads,true),'SS028 old pricing mappings never read in new mode');
check($r['nextTransition']===(new DateTimeImmutable('2026-12-25T00:00:00Z'))->getTimestamp(),'SS028 pricing cache transition propagated');
check($find($r,$service)['aggregateRating']['ratingValue']===4.5,'SS028 review source attached to actual service');
check(($find($build($c,$profile),$service)['aggregateRating']??null)===null,'SS028 no review evidence no aggregate');
$x=$c;$x['extension']['servicePricing']['mode']='none';check(!isset($find($build($x,$profile),$service)['offers']),'SS028 price disabled no legacy fallback');
$x=$c;$x['extension']['servicePricing']['mode']='ordinary';check($find($build($x,$profile),$service)['offers']['price']==='100','SS028 ordinary draft restored');
$x=$c;$x['instances'][0]['enabled']=false;$r=$build($x,$profile);
check(!isset($find($r,$url.'#webpage')['mainEntity'])&&in_array('main_entity_unavailable',array_column($r['issues'],'reason'),true),'SS028 disabled list no dangling mainEntity');
$x=$profile;$x['context']='other';$r=$build($c,$x);
check($find($r,$person)===null&&!isset($find($r,$url.'#softwareapplication')['author']),'SS028 global context mismatch no leaked profile');
$x=$c;$x['enabled']=false;check($build($x,$profile)['graph']===[],'SS028 disabled page no globals or extensions');
$x=$c;$x['extension']['page']=['type'=>'ProfilePage','mainEntity'=>'Person'];$r=$build($x,$profile);
check($find($r,$url.'#webpage')['@type']==='ProfilePage'&&$find($r,$url.'#webpage')['mainEntity']===['@id'=>$person],'SS028 profile subject resolved after global composition');
$x=$profile;$x['config']['enabled']=false;$r=$build($c,$x);
check($find($r,$person)===null&&$find($r,'https://example.test/#organization')===null,'SS028 disabled global profile respected');
$x=$profile;$x['config']['mode']='single';$x['config']['localbusiness']['enabled']=true;$x['config']['localbusiness']['name']='Branch';
$x['config']['localbusiness']['address']=['streetAddress'=>'Street 1','addressLocality'=>'City','addressCountry'=>'FR'];
$cfg=$c;$cfg['extension']['page']=['type'=>'ProfilePage','mainEntity'=>'LocalBusiness'];
$r=$build($cfg,$x);
check($find($r,$url.'#webpage')['mainEntity']===['@id'=>'https://example.test/#organization']&&$find($r,'https://example.test/#organization')['@type']==='LocalBusiness','SS028 legacy single-business alias resolved by type');
$private=new modResource(['id'=>903,'privateweb'=>1]);
check(SchemaStudioExtendedGraph::buildCandidate($mx,$helper,$private,$c,$now,$zone,$profile)['graph']===[],'SS028 private origin rejected');
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($c))===$c,'SS028 composer never changes persisted drafts');
$budget=new ReflectionMethod('SchemaStudioExtendedGraph','jsonFits');
$budget->setAccessible(true);
check($budget->invoke(null,[['name'=>str_repeat('x',2000000)]])===true,'SS028 normal combined JSON size');
check($budget->invoke(null,[['name'=>str_repeat('x',2100000)]])===false,'SS028 combined JSON size limit');
check($budget->invoke(null,[['name'=>str_repeat('[',400000)]])===false,'SS028 escaped JSON size limit');
echo 'SS028 EXTENDED GRAPH PASS'.PHP_EOL;
