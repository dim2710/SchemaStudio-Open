<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/service-manager-test.php';
function encheck($ok,$msg) {check($ok,'SS028 Entities CMP '.$msg);}
// Payloads captured from actual browser scenarios, with only random list ID normalized.
$pageFile=<<<'JSON'
{"format":"schemastudio/config","format_version":2,"scope":"template","config":{"version":"2.1","enabled":true,"blocks":{"WebPage":{"enabled":true,"properties":{"name":{"source":"field","value":"pagetitle","enabled":true},"description":{"source":"field","value":"description","enabled":true},"url":{"source":"url","value":"","enabled":true},"inLanguage":{"source":"field","value":"","enabled":false},"primaryImageOfPage":{"source":"field","value":"","enabled":false},"datePublished":{"source":"field","value":"","enabled":false},"dateModified":{"source":"field","value":"","enabled":false}}},"ServicePage":{"enabled":true,"properties":{"name":{"source":"field","value":"pagetitle","enabled":true},"description":{"source":"field","value":"description","enabled":true},"image":{"source":"field","value":"","enabled":false},"url":{"source":"url","value":"","enabled":true},"serviceType":{"source":"field","value":"","enabled":false},"category":{"source":"field","value":"","enabled":false},"areaServed":{"source":"field","value":"","enabled":false},"offers.price":{"source":"field","value":"","enabled":false},"offers.priceCurrency":{"source":"manual","value":"RUB","enabled":true},"offers.unitCode":{"source":"field","value":"","enabled":false},"offers.quantity":{"source":"field","value":"","enabled":false}}}},"mainEntity":"none","instances":[{"id":"i-eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee","type":"ItemList","enabled":true,"name":"Список товаров","itemType":"Service","list":{"source":"children","value":""},"properties":{"name":{"enabled":true,"source":"field","value":"pagetitle"}}}],"extension":{"singletons":{"SoftwareApplication":{"enabled":true,"properties":{"name":{"enabled":true,"source":"field","value":"pagetitle"},"softwareVersion":{"enabled":true,"source":"manual","value":"1.2"},"offers.price":{"enabled":true,"source":"manual","value":"0 RUB"},"operatingSystem":{"enabled":false,"source":"manual","value":"Linux"}}},"Product":{"enabled":true,"properties":{"name":{"enabled":true,"source":"field","value":"pagetitle"},"sku":{"enabled":true,"source":"manual","value":"SKU-1"},"brand":{"enabled":true,"source":"manual","value":"Demo Brand"}}},"CreativeWork":{"enabled":true,"properties":{"name":{"enabled":true,"source":"field","value":"pagetitle"},"description":{"enabled":true,"source":"manual","value":"Case study"}}}},"page":{"type":"ItemPage","mainEntity":"Product"},"servicePricing":{"mode":"ordinary","ordinary":{"mode":"fixed","properties":{"currency":{"source":"manual","value":"RUB","enabled":true},"price":{"enabled":true,"source":"manual","value":"500 RUB"}}},"tariffs":{"source":"slots","slots":[],"resources":null,"migx":null}},"reviews":[],"relations":[{"from":"SoftwareApplication","property":"author","to":"Person"}]}}}
JSON;
$personFile=<<<'JSON'
{"format":"schemastudio/global-config","format_version":2,"config":{"version":"1.1","enabled":true,"base":"","mode":"organization","links":{"publisher":"none","pagePublisher":false,"provider":"none","isPartOf":false,"nestedProvider":false},"organization":{"enabled":false,"name":"","legalName":"","alternateName":"","description":"","url":"","logo":"","image":"","telephone":"","email":"","taxID":"","areaServed":"","sameAs":[],"address":{"streetAddress":"","addressLocality":"","addressRegion":"","postalCode":"","addressCountry":""}},"website":{"enabled":false,"name":"","url":"","alternateName":"","description":"","inLanguage":""},"localbusiness":{"enabled":false,"name":"","description":"","url":"","logo":"","image":"","telephone":"","email":"","priceRange":"","areaServed":"","sameAs":[],"address":{"streetAddress":"","addressLocality":"","addressRegion":"","postalCode":"","addressCountry":""},"latitude":"","longitude":"","hours":[]},"sources":{"website.inLanguage":"cultureKey","website.name":"site_name","website.url":"site_url"},"person":{"enabled":true,"properties":{"name":{"enabled":true,"source":"manual","value":"Demo Person"},"jobTitle":{"enabled":true,"source":"manual","value":"Developer"},"sameAs":{"enabled":true,"source":"manual","value":"https://example.test/person"}}}}}
JSON;
$pageEditor=json_decode($pageFile,true,32,JSON_THROW_ON_ERROR)['config'];
$personEditor=json_decode($personFile,true,32,JSON_THROW_ON_ERROR)['config'];
$pageCfg=SchemaStudioConfigEnvelope::unpack($pageFile,'template');
$personCfg=SchemaStudioGlobalEnvelope::unpack($personFile);
encheck($pageCfg['extension']===$pageEditor['extension']&&$pageCfg['instances']===$pageEditor['instances'],'browser page payload accepted by real envelope');
encheck($personCfg['person']===$personEditor['person']&&$personCfg['version']==='1.1','browser Person payload accepted by real envelope');
$before=$pv->versionDb->rows;$writes=$pv->versionDb->writes;
$_SERVER['REQUEST_METHOD']='POST';
$u='https://example.test/921/';$personId='https://example.test/#person';
$r=pv($pv,$t,$pageCfg);
$appNode=pvfind($r,$u.'#softwareapplication');$productNode=pvfind($r,$u.'#product');$workNode=pvfind($r,$u.'#creativework');$webNode=pvfind($r,$u.'#webpage');
encheck($r['success']&&($appNode['softwareVersion']??null)==='1.2'&&(string)($appNode['offers']['price']??'')==='0'&&!isset($appNode['operatingSystem']),'SoftwareApplication zero price and disabled mapping');
encheck(($productNode['sku']??null)==='SKU-1'&&($productNode['brand']['name']??null)==='Demo Brand','Product typed nested brand');
encheck(($workNode['description']??null)==='Case study','CreativeWork standalone');
encheck(($webNode['@type']??null)==='ItemPage'&&($webNode['mainEntity']??null)===['@id'=>$u.'#product'],'stable WebPage identity and explicit mainEntity');
encheck(($appNode['author']??null)===['@id'=>$personId]&&(pvfind($r,$personId)['name']??null)==='Stored person','explicit author uses stored context Person');
encheck((pvfind($r,$u.'#service')['offers']['price']??null)==='500'&&pvfind($r,$u.'#list-'.$pageCfg['instances'][0]['id'])!==null,'coexists with Service and ItemList');
$d=$pageCfg;$d['extension']['page']['type']='ProfilePage';$d['extension']['page']['mainEntity']='Person';$r=pv($pv,$t,$d);
encheck((pvfind($r,$u.'#webpage')['@type']??null)==='ProfilePage'&&(pvfind($r,$u.'#webpage')['mainEntity']??null)===['@id'=>$personId],'ProfilePage explicit Person subject');
$d['extension']['page']['mainEntity']='Product';$r=pv($pv,$t,$d);
encheck((pvfind($r,$u.'#webpage')['@type']??null)==='WebPage'&&in_array('profile_subject_required',array_column($r['object']['issues']??[],'reason'),true),'incompatible ProfilePage diagnosed');
$d=$pageCfg;unset($d['extension']['singletons']['Product']);$d['extension']['page']['mainEntity']='none';$r=pv($pv,$t,$d);
encheck($r['success']&&pvfind($r,$u.'#product')===null&&!isset(pvfind($r,$u.'#webpage')['mainEntity']),'explicit removal leaves no mainEntity reference');
$d=$personCfg;$d['person']['properties']['name']=$map('tv','secret');encheck(!pv($pv,$g,$d)['success'],'global Person TV mapping rejected');
$r=versionAction($pv,'export',$t+['config_json'=>json_encode($pageCfg)]);encheck($r['success']&&SchemaStudioConfigEnvelope::unpack(json_encode($r['object']['file']),'template')===$pageCfg,'page transfer preserves combined draft');
$r=versionAction($pv,'import',$t+['config_json'=>$pageFile]);encheck($r['success']&&$r['object']['config']===$pageCfg&&!array_key_exists('revision',$r['object']),'page import never adopts revision');
encheck(!versionAction($pv,'save',$t+['config_json'=>json_encode($pageCfg),'revision'=>SchemaStudioVersionedStorage::read($pv,'template',7)['revision']])['success'],'extended page persistence still gated');
encheck($pv->versionDb->rows===$before&&$pv->versionDb->writes===$writes,'page candidate and transfer do not write');
// Fresh isolated fake storage with an effective modern page for global candidate preview.
$entityModx=new VersionedProcessorModx();$entityModx->versionDb=new VersionedDb();$entityModx->resources=$pv->resources;$entityModx->resource=$pv->resources[0];$entityModx->settings=$pv->settings;$entityModx->user=versionUser(true,true);
$entityModx->aclResourceRows=$pv->aclResourceRows;$entityModx->aclTvGroupRows=$pv->aclTvGroupRows;
SchemaStudioVersionedStorage::save($entityModx,'template',7,$pageCfg,SchemaStudioVersionedStorage::read($entityModx,'template',7)['revision']);
$before=$entityModx->versionDb->rows;$writes=$entityModx->versionDb->writes;
$r=pv($entityModx,$g,$personCfg);$n=pvfind($r,$personId);
encheck($r['success']&&($n['name']??null)==='Demo Person'&&($n['jobTitle']??null)==='Developer'&&in_array('https://example.test/person',$n['sameAs']??[],true),'global Person draft graph from effective stored page');
encheck((pvfind($r,$u.'#softwareapplication')['author']??null)===['@id'=>$personId],'stored page relation resolves global draft Person');
$bad=$g;$bad['context_key']='other';encheck(!pv($entityModx,$bad,$personCfg)['success'],'cross-context Person preview rejected');
$r=versionAction($entityModx,'export',$g+['config_json'=>json_encode($personCfg)]);encheck($r['success']&&SchemaStudioGlobalEnvelope::unpack(json_encode($r['object']['file']))===$personCfg,'Person draft export');
$r=versionAction($entityModx,'import',$g+['config_json'=>$personFile]);encheck($r['success']&&$r['object']['config']===$personCfg&&!array_key_exists('revision',$r['object']),'Person draft import without revision');
encheck(!versionAction($entityModx,'save',$g+['config_json'=>json_encode($personCfg),'revision'=>SchemaStudioVersionedStorage::read($entityModx,'global','web')['revision']])['success'],'extended global persistence still gated');
encheck($entityModx->versionDb->rows===$before&&$entityModx->versionDb->writes===$writes,'global candidate and transfer do not write');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 ENTITIES CMP MANAGER: PASS'.PHP_EOL;
