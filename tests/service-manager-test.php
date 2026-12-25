<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/itemlist-manager-test.php';
function spcheck($ok,$msg) {check($ok,'SS028 Service CMP '.$msg);}
// Payload captured from the actual browser test; only random identities normalized.
$raw=<<<'JSON'
{"version":"2.1","enabled":true,"blocks":{"ServicePage":{"enabled":true,"properties":{"name":{"source":"field","value":"pagetitle","enabled":true},"description":{"source":"field","value":"description","enabled":true},"image":{"source":"field","value":"","enabled":false},"url":{"source":"url","value":"","enabled":true},"serviceType":{"source":"field","value":"","enabled":false},"category":{"source":"field","value":"","enabled":false},"areaServed":{"source":"field","value":"","enabled":false},"offers.price":{"source":"field","value":"","enabled":false},"offers.priceCurrency":{"source":"manual","value":"RUB","enabled":true},"offers.unitCode":{"source":"field","value":"","enabled":false},"offers.quantity":{"source":"field","value":"","enabled":false}}}},"mainEntity":"none","instances":[{"id":"i-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","type":"ItemList","enabled":true,"name":"Связанные услуги","itemType":"Service","list":{"source":"children","value":""},"properties":{"name":{"enabled":true,"source":"field","value":"pagetitle"}}}],"extension":{"singletons":{},"page":null,"servicePricing":{"mode":"tariffs","ordinary":{"mode":"fixed","properties":{"currency":{"source":"manual","value":"RUB","enabled":true},"price":{"enabled":true,"source":"manual","value":"1500 RUB"},"unit":{"enabled":true,"source":"manual","value":"м²"},"quantity":{"enabled":true,"source":"manual","value":"2"},"previousPrice":{"enabled":true,"source":"manual","value":"2000 RUB"},"validThrough":{"enabled":true,"source":"manual","value":"2027-12-31"},"minPrice":{"enabled":true,"source":"manual","value":"100 RUB"},"maxPrice":{"enabled":true,"source":"manual","value":"300 RUB"}}},"tariffs":{"source":"slots","slots":[{"key":"i-bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb","enabled":true,"card":{"mode":"range","properties":{"price":{"enabled":true,"source":"manual","value":""},"name":{"enabled":true,"source":"manual","value":"Премиум"},"minPrice":{"enabled":true,"source":"manual","value":"1000 RUB"},"maxPrice":{"enabled":true,"source":"manual","value":"2000 RUB"}}}}],"resources":{"list":{"source":"children","value":""},"card":{"mode":"mapped","properties":{"mode":{"enabled":true,"source":"tv","value":"price"},"price":{"enabled":true,"source":"field","value":"pagetitle"}}}},"migx":{"list":{"source":"migx","value":"team","rowKey":"uid"},"card":{"mode":"range","properties":{"minPrice":{"enabled":true,"source":"row","value":"low"},"maxPrice":{"enabled":true,"source":"row","value":"high"},"name":{"enabled":true,"source":"row","value":"title"}}}}}},"reviews":[],"relations":[]}}
JSON;
$editor=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
$c=SchemaStudioConfigEnvelope::decode($raw);
$pricing=$c['extension']['servicePricing'];
spcheck($pricing===$editor['extension']['servicePricing']&&$c['instances']===$editor['instances'],'browser payload accepted by real envelope and pricing validator');
$file=SchemaStudioConfigEnvelope::pack($c,'template');
spcheck($file['format_version']===2&&SchemaStudioConfigEnvelope::unpack(json_encode($file),'template')===$c,'full draft transfer roundtrip');
$before=$pv->versionDb->rows;$writes=$pv->versionDb->writes;
$_SERVER['REQUEST_METHOD']='POST';
$service='https://example.test/921/#service';
// Use a deterministic expiry beyond any expected test runtime, without changing production clock.
$c['extension']['servicePricing']['ordinary']['properties']['validThrough']['value']='2099-12-31';
$set=function($mode,$cardMode=null)use($c){$d=$c;$d['extension']['servicePricing']['mode']=$mode;if($cardMode!==null)$d['extension']['servicePricing']['ordinary']['mode']=$cardMode;return $d;};
$d=$set('none');$d['blocks']['ServicePage']['properties']['offers.price']=$map('manual','99 RUB');$r=pv($pv,$t,$d);spcheck($r['success']&&pvfind($r,$service)!==null&&!isset(pvfind($r,$service)['offers']),'none mode omits Offer despite retained legacy and extended drafts');
$r=pv($pv,$t,$set('ordinary','fixed'));$offer=pvfind($r,$service)['offers']??[];$spec=$offer['priceSpecification']??[];
spcheck($r['success']&&count($spec)===2&&($spec[0]['price']??null)==='1500'&&($spec[0]['referenceQuantity']['unitCode']??null)==='MTK'&&(float)($spec[0]['referenceQuantity']['value']??0)===2.0,'ordinary fixed unit and quantity');
spcheck(($spec[1]['priceType']??null)==='https://schema.org/StrikethroughPrice'&&($spec[1]['price']??null)==='2000'&&($offer['validThrough']??null)==='2099-12-31','prior price and validity');
$r=pv($pv,$t,$set('ordinary','from'));$offer=pvfind($r,$service)['offers']??[];$spec=$offer['priceSpecification']??[];spcheck($r['success']&&(float)($spec['minPrice']??0)===100.0&&!isset($spec['maxPrice'])&&!isset($spec['priceType'])&&!isset($offer['price']),'lower bound without false fixed price');
$r=pv($pv,$t,$set('ordinary','range'));$spec=pvfind($r,$service)['offers']['priceSpecification']??[];spcheck($r['success']&&(float)($spec['minPrice']??0)===100.0&&(float)($spec['maxPrice']??0)===300.0,'range ignores retained fixed and previous price');
$r=pv($pv,$t,$c);$offers=pvfind($r,$service)['offers']??[];spcheck($r['success']&&count($offers)===1&&($offers[0]['name']??null)==='Премиум'&&(float)($offers[0]['priceSpecification']['minPrice']??0)===1000.0,'slot tariff only, inactive ordinary and other sources excluded');
$d=$c;$d['extension']['servicePricing']['tariffs']['slots'][0]['enabled']=false;$r=pv($pv,$t,$d);spcheck($r['success']&&!isset(pvfind($r,$service)['offers']),'disabled tariff never replaced by ordinary price');
// Public resource source: explicit per-resource mappings, protected child still excluded.
$pv->resources[1]->tv['price_mode']='fixed';$pv->resources[1]->tv['price_value']='700 RUB';
$pv->resources[2]->tv['price_mode']='fixed';$pv->resources[2]->tv['price_value']='999 RUB';
$d=$c;$d['extension']['servicePricing']['tariffs']['source']='resources';$card=&$d['extension']['servicePricing']['tariffs']['resources']['card'];$card['properties']['mode']=$map('tv','price_mode');$card['properties']['price']=$map('tv','price_value');unset($card);
$r=pv($pv,$t,$d);$offers=pvfind($r,$service)['offers']??[];spcheck($r['success']&&count($offers)===1&&($offers[0]['price']??null)==='700','resource tariffs use public per-resource values only');
$pv->resources[0]->tv['team']='[{"uid":"one","title":"MIGX one","low":"100 RUB","high":"200 RUB"},{"uid":"two","title":"MIGX two","low":"300 RUB","high":"400 RUB"}]';
$d=$c;$d['extension']['servicePricing']['tariffs']['source']='migx';$r=pv($pv,$t,$d);$offers=pvfind($r,$service)['offers']??[];spcheck($r['success']&&count($offers)===2&&($offers[1]['name']??null)==='MIGX two'&&(float)($offers[1]['priceSpecification']['maxPrice']??0)===400.0,'MIGX per-row tariffs and stable custom key');
$d=$c;$d['extension']['servicePricing']['tariffs']['source']='resources';$d['extension']['servicePricing']['tariffs']['resources']['card']['properties']['price']=$map('manual','123 RUB');spcheck(!pv($pv,$t,$d)['success'],'cyclic tariff manual value rejected');
$r=versionAction($pv,'export',$t+['config_json'=>$raw]);spcheck($r['success']&&$r['object']['file']===$file,'manager exports combined Service and ItemList draft');
$r=versionAction($pv,'import',$t+['config_json'=>json_encode($file)]);spcheck($r['success']&&$r['object']['config']===SchemaStudioConfigEnvelope::decode($raw)&&!array_key_exists('revision',$r['object']),'manager imports combined draft without token adoption');
spcheck(!versionAction($pv,'save',$t+['config_json'=>$raw,'revision'=>SchemaStudioVersionedStorage::read($pv,'template',7)['revision']])['success'],'extended persistence still gated');
spcheck($pv->versionDb->rows===$before&&$pv->versionDb->writes===$writes,'preview and draft transfer never write storage');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 SERVICE CMP MANAGER: PASS'.PHP_EOL;
