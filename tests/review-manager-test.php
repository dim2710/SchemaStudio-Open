<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/entities-manager-test.php';
function rvcheck($ok,$msg) {check($ok,'SS028 Review CMP '.$msg);}
// Captured from the Chromium editor, not reconstructed configuration.
$reviewFile=<<<'JSON'
{"format":"schemastudio/config","format_version":2,"scope":"template","config":{"version":"2.1","enabled":true,"blocks":{"WebPage":{"enabled":true,"properties":{"name":{"source":"field","value":"pagetitle","enabled":true},"description":{"source":"field","value":"description","enabled":true},"url":{"source":"url","value":"","enabled":true},"inLanguage":{"source":"field","value":"","enabled":false},"primaryImageOfPage":{"source":"field","value":"","enabled":false},"datePublished":{"source":"field","value":"","enabled":false},"dateModified":{"source":"field","value":"","enabled":false}}},"ServicePage":{"enabled":true,"properties":{"name":{"source":"field","value":"pagetitle","enabled":true},"description":{"source":"field","value":"description","enabled":true},"image":{"source":"field","value":"","enabled":false},"url":{"source":"url","value":"","enabled":true},"serviceType":{"source":"field","value":"","enabled":false},"category":{"source":"field","value":"","enabled":false},"areaServed":{"source":"field","value":"","enabled":false},"offers.price":{"source":"field","value":"","enabled":false},"offers.priceCurrency":{"source":"manual","value":"RUB","enabled":true},"offers.unitCode":{"source":"field","value":"","enabled":false},"offers.quantity":{"source":"field","value":"","enabled":false}}}},"mainEntity":"none","instances":[],"extension":{"singletons":{},"page":null,"servicePricing":null,"reviews":[{"subject":"ServicePage","config":{"enabled":true,"list":{"source":"migx","value":"reviews","rowKey":"uid"},"properties":{"authorName":{"enabled":true,"source":"row","value":"author"},"body":{"enabled":true,"source":"row","value":"text"},"ratingValue":{"enabled":true,"source":"row","value":"stars"},"worstRating":{"enabled":true,"source":"row","value":"low"},"bestRating":{"enabled":true,"source":"row","value":"high"},"authorType":{"enabled":true,"source":"row","value":"authorType"}},"aggregate":{"mode":"calculated","properties":{}}}},{"subject":"Organization","config":{"enabled":true,"list":null,"properties":[],"aggregate":{"mode":"authoritative","properties":{"ratingValue":{"enabled":true,"source":"tv","value":"score"},"worstRating":{"enabled":true,"source":"tv","value":"low"},"bestRating":{"enabled":true,"source":"tv","value":"high"},"ratingCount":{"enabled":true,"source":"tv","value":"count"}}}}}],"relations":[]}}}
JSON;
$browserDraft=json_decode($reviewFile,true,32,JSON_THROW_ON_ERROR)['config'];
$reviewCfg=SchemaStudioConfigEnvelope::unpack($reviewFile,'template');
rvcheck($reviewCfg['extension']===$browserDraft['extension']&&$reviewCfg['instances']===[],'browser payload passes strict envelope');
$reviews=$reviewCfg['extension']['reviews'];
rvcheck(count($reviews)===2&&$reviews[0]['subject']==='ServicePage'&&$reviews[1]['subject']==='Organization','separate subjects and aggregate sources');
rvcheck($reviews[0]['config']['list']['rowKey']==='uid'&&$reviews[0]['config']['aggregate']['mode']==='calculated','MIGX custom stable key and calculated mode');
rvcheck($reviews[1]['config']['list']===null&&$reviews[1]['config']['properties']===[],'authoritative aggregate without review list');
$rv=new VersionedProcessorModx();$rv->versionDb=new VersionedDb();$rv->resources=$pv->resources;$rv->resource=$rv->resources[0];$rv->settings=$pv->settings;$rv->user=versionUser(true,true);
$rv->aclResourceRows=$pv->aclResourceRows;$rv->aclTvGroupRows=$pv->aclTvGroupRows;
$rv->resource->tv['reviews']=json_encode([['uid'=>'A','author'=>'REVIEW-VISIBILITY-MARKER','authorType'=>'Person','text'=>'Text','stars'=>'4.5','low'=>'1','high'=>'5']]);
$rv->resource->tv['score']='4.5';$rv->resource->tv['count']='20';$rv->resource->tv['low']='1';$rv->resource->tv['high']='5';
$gp=SchemaStudioGlobalConfig::defaults();$gp['enabled']=true;$gp['organization']['enabled']=true;$gp['organization']['name']='Review company';
SchemaStudioVersionedStorage::save($rv,'global','web',$gp,SchemaStudioVersionedStorage::read($rv,'global','web')['revision']);
$target=['scope'=>'template','template_id'=>'7','resource_id'=>'921'];$before=$rv->versionDb->rows;$writes=$rv->versionDb->writes;
$_SERVER['REQUEST_METHOD']='POST';
$r=pv($rv,$target,$reviewCfg);$serviceId='https://example.test/921/#service';$companyId='https://example.test/#organization';$nodes=$r['object']['graph']['@graph']??[];$sn=pvfind($r,$serviceId);$cn=pvfind($r,$companyId);
rvcheck($r['success']&&$sn!==null&&$cn!==null&&!isset($sn['review'])&&!isset($sn['aggregateRating'])&&!isset($cn['review'])&&!isset($cn['aggregateRating'])&&count(array_filter($nodes,function($n){return ($n['@type']??null)==='Review';}))===0,'candidate does not emit unconfirmed reviews or aggregate');
rvcheck(count(array_filter($r['object']['issues']??[],function($i){return ($i['reason']??null)==='review_visibility_unconfirmed';}))===2&&strpos(json_encode($r),'REVIEW-VISIBILITY-MARKER')===false,'visibility diagnostics without exposing review data');
$ev=['origin'=>921,'context'=>'web','subject'=>$companyId,'digest'=>SchemaStudioReviewSource::digest($reviews[1]['config']),'eligible'=>[],'visible'=>[],'complete'=>false,'aggregateVisible'=>true];
$injected=pv($rv,$target+['reviewEvidence'=>json_encode(['Organization'=>$ev])],$reviewCfg);
rvcheck($injected['success']&&$injected['object']['graph']===$r['object']['graph'],'request cannot supply trusted evidence');
// Only internal synthetic evidence is supplied here; this is not native visibility proof.
$built=SchemaStudioReviewSource::build(new SchemaStudioResourceHelper($rv),$rv->resource,$nodes,$companyId,$reviews[1]['config'],$ev);
$company=null;foreach($built['graph'] as $n)if(($n['@id']??null)===$companyId)$company=$n;
rvcheck(($company['aggregateRating']['ratingValue']??null)===4.5&&(int)($company['aggregateRating']['ratingCount']??0)===20,'trusted internal evidence resolves authoritative aggregate');
$bad=$reviewCfg;$bad['extension']['reviews'][0]['config']['properties']['ratingValue']['source']='manual';
rvcheck(!pv($rv,$target,$bad)['success'],'cyclic manual rating rejected');
$bad=$reviewCfg;$bad['extension']['reviews'][1]['config']['aggregate']['properties']['ratingValue']['source']='manual';
rvcheck(!pv($rv,$target,$bad)['success'],'manual aggregate rejected');
$bad=$reviewCfg;$bad['extension']['reviews'][1]['subject']='ServicePage';rvcheck(!pv($rv,$target,$bad)['success'],'duplicate subject rejected');
$bad=$reviewCfg;$bad['extension']['reviews'][1]['config']['aggregate']['mode']='calculated';rvcheck(!pv($rv,$target,$bad)['success'],'calculated aggregate requires list');
$text=$reviewCfg;foreach(['ratingValue','worstRating','bestRating'] as $k)unset($text['extension']['reviews'][0]['config']['properties'][$k]);$text['extension']['reviews'][0]['config']['aggregate']['mode']='none';
rvcheck(pv($rv,$target,$text)['success'],'text-only review draft accepted');
$bad=$reviewCfg;$bad['extension']['reviews'][0]['config']['complete']=true;rvcheck(!pv($rv,$target,$bad)['success'],'saved visibility evidence rejected');
$r=versionAction($rv,'export',$target+['config_json'=>json_encode($reviewCfg)]);rvcheck($r['success']&&SchemaStudioConfigEnvelope::unpack(json_encode($r['object']['file']),'template')===$reviewCfg,'full review export roundtrip');
$r=versionAction($rv,'import',$target+['config_json'=>$reviewFile]);rvcheck($r['success']&&$r['object']['config']===$reviewCfg&&!array_key_exists('revision',$r['object']),'import remains unsaved without revision');
rvcheck(!versionAction($rv,'save',$target+['config_json'=>json_encode($reviewCfg),'revision'=>SchemaStudioVersionedStorage::read($rv,'template',7)['revision']])['success'],'extended persistence still gated');
rvcheck($rv->versionDb->rows===$before&&$rv->versionDb->writes===$writes,'preview and draft transfer never write');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 REVIEW CMP MANAGER: PASS'.PHP_EOL;
