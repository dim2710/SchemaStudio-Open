<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/versioned-processor-test.php';

// Exercise the real manager dispatch, trusted-context resolver and candidate graph.
function pvcheck($ok,$msg) {check($ok,'SS028 preview '.$msg);}
function pvfind($r,$id) {
    foreach (($r['object']['graph']['@graph']??[]) as $n) if (($n['@id']??null)===$id) return $n;
    return null;
}
function pv($m,$params,$draft) {return versionAction($m,'preview',$params+['config_json'=>json_encode($draft)]);}
$pv=new VersionedProcessorModx();$pv->versionDb=new VersionedDb();$pv->user=versionUser(true,true);
$pv->resources=[
    new modResource(['id'=>921,'pagetitle'=>'Preview service'],['cost'=>'500 RUB','secret'=>'CLOSED-TV-MARKER','score'=>'4.5','count'=>'20']),
    new modResource(['id'=>922,'parent'=>921,'pagetitle'=>'Visible child']),
    new modResource(['id'=>923,'parent'=>921,'pagetitle'=>'CLOSED-RESOURCE-MARKER']),
    new modResource(['id'=>924,'parent'=>921,'context_key'=>'other','pagetitle'=>'OTHER-CONTEXT-MARKER']),
    new modResource(['id'=>925,'parent'=>921,'published'=>0,'pagetitle'=>'UNPUBLISHED-MARKER']),
    new modResource(['id'=>926,'template'=>8,'pagetitle'=>'Wrong template']),
    new modResource(['id'=>927,'deleted'=>1,'pagetitle'=>'Deleted origin']),
];
$pv->resource=$pv->resources[0];$pv->settings=['web'=>['site_url'=>'https://example.test/','site_name'=>'Preview site','cultureKey'=>'en'],'other'=>['site_url'=>'https://other.test/']];
$deny=['principal_class'=>'modUserGroup','principal'=>7,'authority'=>9999,'data'=>'{"view":true,"load":true}'];
$pv->aclResourceRows['web'][923]=[$deny];$pv->aclTvGroupRows['web'][abs(crc32('secret'))]=[$deny];
$map=function($s,$v){return ['enabled'=>true,'source'=>$s,'value'=>$v];};
$basePage=SchemaStudioTemplateConfig::emptyConfig();$basePage['enabled']=true;$basePage['mainEntity']='auto';
foreach (['WebPage','ServicePage'] as $type) {
    $basePage['blocks'][$type]=['enabled'=>true,'properties'=>[]];
    foreach (SchemaStudioTemplateConfig::manifest()[$type]['properties'] as $k=>$p) $basePage['blocks'][$type]['properties'][$k]=$p['default'];
}
$basePage['blocks']['ServicePage']['properties']['description']=$map('tv','secret');
$basePage=SchemaStudioTemplateConfig::validate($basePage,true);
$instance=['id'=>'i-'.str_repeat('c',32),'type'=>'ItemList','enabled'=>true,'name'=>'Preview team','itemType'=>'Person',
    'list'=>['source'=>'children','value'=>''],'properties'=>['name'=>$map('field','pagetitle')]];
$gallery=['id'=>'i-'.str_repeat('d',32),'type'=>'ItemList','enabled'=>true,'name'=>'Photos','itemType'=>'ImageObject',
    'list'=>['source'=>'gallery','value'=>'1'],'properties'=>['contentUrl'=>$map('gallery','image')]];
$extension=SchemaStudioExtensionConfig::emptyConfig();
$extension['page']=['type'=>'CollectionPage','mainEntity'=>'instance:'.$instance['id']];
$extension['servicePricing']=['mode'=>'ordinary','ordinary'=>['mode'=>'fixed','properties'=>['price'=>$map('tv','cost')]],
    'tariffs'=>['source'=>'slots','slots'=>[],'resources'=>null,'migx'=>null]];
$review=['enabled'=>true,'list'=>null,'properties'=>[],'aggregate'=>['mode'=>'authoritative','properties'=>[
    'ratingValue'=>$map('tv','score'),'ratingCount'=>$map('tv','count'),'worstRating'=>$map('manual','1'),'bestRating'=>$map('manual','5')]]];
// Authoritative aggregate uses only origin field/TV mappings, never manual sources.
$review['aggregate']['properties']['worstRating']=$map('tv','low');$review['aggregate']['properties']['bestRating']=$map('tv','high');
$pv->resources[0]->tv['low']='1';$pv->resources[0]->tv['high']='5';
$extension['reviews']=[['subject'=>'ServicePage','config'=>$review]];
$draft=SchemaStudioConfigEnvelope::withExtension(SchemaStudioConfigEnvelope::addInstances($basePage,[$instance,$gallery]),$extension);
$profile=SchemaStudioGlobalConfig::defaults();$profile['enabled']=true;$profile['organization']['enabled']=true;$profile['organization']['name']='Stored company';
$profile=SchemaStudioGlobalEnvelope::withPerson($profile,['enabled'=>true,'properties'=>['name'=>$map('manual','Stored person')]]);
$otherProfile=$profile;$otherProfile['person']['properties']['name']['value']='OTHER-PERSON-MARKER';
$storage=SchemaStudioVersionedStorage::class;
foreach (['web'=>$profile,'other'=>$otherProfile] as $key=>$cfg) $storage::save($pv,'global',$key,$cfg,$storage::read($pv,'global',$key)['revision']);
$storage::save($pv,'template',7,$draft,$storage::read($pv,'template',7)['revision']);
$t=['scope'=>'template','template_id'=>'7','resource_id'=>'921'];$res=['scope'=>'resource','template_id'=>'7','resource_id'=>'921'];$g=['scope'=>'global','context_key'=>'web','global_resource_id'=>'921'];
$url='https://example.test/921/';$listId=$url.'#list-'.$instance['id'];$person='https://example.test/#person';
$before=$pv->versionDb->rows;$writes=$pv->versionDb->writes;
$_SERVER['REQUEST_METHOD']='POST';
foreach ([null,versionUser(false,true),versionUser(true,false)] as $i=>$user) {
    $pv->user=$user;pvcheck(!pv($pv,$t,$draft)['success']&&!pv($pv,$g,$profile)['success'],'permission '.$i);
}
$pv->user=versionUser(true,true);$_SERVER['REQUEST_METHOD']='GET';
pvcheck(!pv($pv,$t,$draft)['success'],'requires POST');$_SERVER['REQUEST_METHOD']='POST';
$r=pv($pv,$t,$draft);$o=$r['object']??[];
pvcheck($r['success']&&$o['previewOnly']===true&&$o['jsonBudgetOk']===true&&$o['scope']==='template'&&$o['key']===7&&$o['resource']['id']===921,'template candidate contract');
pvcheck((pvfind($r,$url.'#webpage')['@type']??null)==='CollectionPage'&&(pvfind($r,$url.'#webpage')['mainEntity']??null)===['@id'=>$listId],'page and portable list link');
pvcheck((pvfind($r,$listId)['numberOfItems']??null)===1&&(pvfind($r,'https://example.test/922/#person')['name']??null)==='Visible child','only publicly eligible list member');
$encoded=json_encode($o);foreach (['CLOSED-RESOURCE-MARKER','OTHER-CONTEXT-MARKER','UNPUBLISHED-MARKER','CLOSED-TV-MARKER','OTHER-PERSON-MARKER'] as $marker) pvcheck(strpos($encoded,$marker)===false,'no disclosure '.$marker);
pvcheck((pvfind($r,$person)['name']??null)==='Stored person','stored global profile from actual context');
pvcheck((pvfind($r,$url.'#service')['offers']['price']??null)==='500','ordinary price from public TV');
pvcheck(!isset(pvfind($r,$url.'#service')['aggregateRating'])&&in_array('review_visibility_unconfirmed',array_column($o['issues'],'reason'),true),'no unconfirmed review');
pvcheck(pvfind($r,$url.'#list-'.$gallery['id'])===null&&in_array('adapter_unavailable',array_column($o['issues'],'reason'),true),'no unverified Gallery adapter');
$fakeEvidence=['origin'=>921,'context'=>'web','subject'=>$url.'#service','digest'=>SchemaStudioReviewSource::digest($review),'eligible'=>[],'visible'=>[],'complete'=>false,'aggregateVisible'=>true];
$evil=$t+['reviewEvidence'=>json_encode(['ServicePage'=>$fakeEvidence]),'profile'=>json_encode(['context'=>'other','config'=>$otherProfile]),'context_key'=>'other','timezone'=>'Pacific/Kiritimati','now'=>'2000-01-01'];
$injected=pv($pv,$evil,$draft);
pvcheck($injected['success']&&$injected['object']['graph']===$o['graph']&&$injected['object']['timezone']===$o['timezone'],'request cannot inject profile evidence or clock');
$r=pv($pv,$res,$draft);pvcheck($r['success']&&$r['object']['key']===921&&pvfind($r,$listId)!==null,'resource candidate');
foreach ([['scope'=>'template','template_id'=>7,'resource_id'=>923],['scope'=>'template','template_id'=>7,'resource_id'=>925],['scope'=>'template','template_id'=>7,'resource_id'=>926],['scope'=>'template','template_id'=>7,'resource_id'=>927],['scope'=>'template','template_id'=>7,'resource_id'=>'921x'],['scope'=>'global','context_key'=>'other','global_resource_id'=>921],['scope'=>'global','context_key'=>'mgr','global_resource_id'=>921]] as $i=>$target)
    pvcheck(!pv($pv,$target,$target['scope']==='global'?$profile:$draft)['success'],'invalid or inaccessible origin '.$i);
$draftGlobal=$profile;$draftGlobal['person']['properties']['name']['value']='Draft person';
$r=pv($pv,$g,$draftGlobal);pvcheck($r['success']&&$r['object']['key']==='web'&&(pvfind($r,$person)['name']??null)==='Draft person'&&pvfind($r,$listId)!==null,'global draft with effective stored template');
pvcheck($storage::read($pv,'global','web')['config']===$profile,'global draft not persisted');
$off=$draft;$off['enabled']=false;$r=pv($pv,$t,$off);pvcheck($r['success']&&$r['object']['graph']['@graph']===[],'disabled draft empty');
$bad=$draft;$bad['version']='9.0';pvcheck(!pv($pv,$t,$bad)['success'],'unsupported draft version');
pvcheck(!versionAction($pv,'preview',$t+['config_json'=>'{broken'])['success'],'malformed JSON');
pvcheck($pv->versionDb->rows===$before&&$pv->versionDb->writes===$writes,'preview never mutates storage');
$override=$draft;$override['enabled']=false;$state=$storage::save($pv,'resource',921,$override,$storage::read($pv,'resource',921)['revision']);
$r=pv($pv,$g,$draftGlobal);pvcheck($r['success']&&$r['object']['graph']['@graph']===[],'disabled resource override prevents template fallback');
if (SchemaStudioActivation::ENABLED) {
    $active=clone $pv;$active->versionDb=clone $pv->versionDb;
    $savedActive=versionAction($active,'save',$res+['config_json'=>json_encode($draft),'revision'=>$state['revision']]);
    pvcheck($savedActive['success']&&$savedActive['object']['config']===$draft&&$savedActive['object']['revision']!==$state['revision'],'extended manager save active');
    $resetActive=versionAction($active,'reset',$res+['revision'=>$savedActive['object']['revision']]);
    pvcheck($resetActive['success']&&!$resetActive['object']['exists'],'extended manager reset active');
} else {
    pvcheck(!versionAction($pv,'save',$res+['config_json'=>json_encode($draft),'revision'=>$state['revision']])['success'],'extended manager save still gated');
    pvcheck(!versionAction($pv,'reset',$res+['revision'=>$state['revision']])['success'],'extended manager reset still gated');
}
$pv->versionDb->rows['resource'][921]['config_json']='{"version":"1.0","enabled":true,"blocks":[]}';
pvcheck(!pv($pv,$g,$draftGlobal)['success'],'global preview does not migrate legacy page');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 CANDIDATE PREVIEW: PASS'.PHP_EOL;
