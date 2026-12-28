<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
require __DIR__.'/graph-fixture.php';
$acl = clone $m;
$grant = ['principal_class'=>'modUserGroup','principal'=>0, 'authority'=>9999, 'data'=>'{"load":true,"view":true}'];
$acl->aclContextRows['web'] = [$grant];
$acl->aclResourceRows['web'][21] = [$grant];
check(count((new SchemaStudio($acl))->buildGraph(21,$config)['graph'])===6,'MODX2 anonymous ACL permits the graph');
$acl->aclContextRows['web'][0]['principal'] = 1;
check((new SchemaStudio($acl))->buildGraph(21,$config)['graph']===[],'MODX2 context ACL denies anonymous graph');
$acl->aclContextRows['web'] = [$grant];
$acl->aclReadFailed = true;
check((new SchemaStudio($acl))->buildGraph(21,$config)['graph']===[],'MODX2 ACL fetch error denies anonymous graph');
$m->stored['template'][7]=stored($config);$g=byType($studio->buildGraph(21));check(count($g)===6,'all six configured generators');check($g['Service']['offers']['price']==='0','zero price preserved');check($g['Service']['image']==='https://example.test/image.jpg','image HTML parsed');check(count($g['FAQPage']['mainEntity'])===1,'MIGX empty question skipped');check(count($g['OfferCatalog']['itemListElement'])===1&&$g['OfferCatalog']['itemListElement'][0]['@type']==='Offer','catalog offers, private and unpublished excluded');check($g['WebPage']['mainEntity']['@id']===$g['Service']['@id'],'graph linking');
$g=byType($studio->buildGraph(22));check(!isset($g['Service']['offers'],$g['Service']['image'],$g['FAQPage']),'missing fields and non-fixed price omitted');$cfg=$config;$cfg['blocks']['ServicePage']['properties']['name']['enabled']=false;$g=byType($studio->buildGraph(21,$cfg));check(!isset($g['Service'])&&!isset($g['WebPage']['mainEntity']),'missing required property skips entity and reference');$cfg=$config;$cfg['enabled']=false;$m->stored['resource'][21]=stored($cfg);check(count($studio->buildGraph(21)['graph'])===0,'resource override off has priority');unset($m->stored['resource'][21]);check(count($studio->buildGraph(21)['graph'])===6,'reset inherits template');$legacy=array('version'=>'1.0','enabled'=>true,'blocks'=>array('ServicePage'=>array('enabled'=>true,'nameField'=>'pagetitle')));$m->stored['resource'][21]=stored($legacy);check(count($studio->buildGraph(21)['graph'])===1,'legacy resource configuration retained');unset($m->stored['resource'][21]);check(count($studio->buildGraph(24)['graph'])===0,'private current resource omitted');$cfg=$config;$cfg['blocks']['ServicePage']['properties']['name']['source']='exec';try{SchemaStudioTemplateConfig::validate($cfg);check(false,'invalid source rejected');}catch(InvalidArgumentException $e){check(true,'invalid source rejected');}
$cfg=$config;$cfg['blocks']['WebPage']['properties']['description']=array('enabled'=>true,'source'=>'manual','value'=>'&lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;');$m->stored['template'][7]=stored($cfg);$html=$studio->render();check(substr_count($html,'</script>')===1&&strpos($html,'<script>alert')===false,'script-safe serialization');

// 0.2.1: validation for new configurations, tolerant runtime for existing rows.
function rejectsConfig($cfg,$message){try{SchemaStudioTemplateConfig::validate($cfg,true);check(false,$message);}catch(InvalidArgumentException $e){check(strpos($e->getMessage(),'обязательн')!==false||strpos($e->getMessage(),'валют')!==false,$message);}}
check(SchemaStudioTemplateConfig::validate($config,true)['enabled']===true,'valid config passes strict checks');
foreach(array('WebPage'=>'name','Breadcrumbs'=>'item','ServicePage'=>'name','RelatedServices'=>'name','CompanyServices'=>'name','FAQPage'=>'answer') as $block=>$field){$cfg=$config;$cfg['blocks'][$block]['properties'][$field]['enabled']=false;rejectsConfig($cfg,'required setting rejected: '.$block.'.'.$field);}
$cfg=$config;$cfg['blocks']['ServicePage']['properties']['offers.priceCurrency']['enabled']=false;check(SchemaStudioTemplateConfig::validate($cfg,true)['enabled'],'compound price may supply currency');$g=byType($studio->buildGraph(21,$cfg));check(isset($g['Service'])&&!isset($g['Service']['offers']),'old config without currency omits only Offer');
$cfg=$config;$cfg['blocks']['ServicePage']['properties']['offers.priceCurrency']['value']='';try{SchemaStudioTemplateConfig::validate($cfg,true);check(false,'blank enabled manual currency rejected');}catch(InvalidArgumentException $e){check(true,'blank enabled manual currency rejected');}
$cfg=$config;$cfg['blocks']['ServicePage']['properties']['name']['enabled']=false;$cfg['blocks']['ServicePage']['enabled']=false;check(SchemaStudioTemplateConfig::validate($cfg,true)['blocks']['ServicePage']['enabled']===false,'disabled block does not require active required property');
$cfg=SchemaStudioTemplateConfig::emptyConfig();$cfg['enabled']=true;$res=$studio->buildGraph(21,$cfg);check(!$res['graph']&&count($res['diagnostics'])===1&&strpos($res['diagnostics'][0]['message'],'Граф пуст')!==false,'empty enabled graph gives diagnostic, without stale messages');
$cfg['enabled']=false;$res=$studio->buildGraph(21,$cfg);check(!$res['graph']&&strpos($res['diagnostics'][0]['message'],'отключена')!==false,'disabled config gives diagnostic');
$cfg=$config;$cfg['blocks']['WebPage']['properties']['name']=array('enabled'=>true,'source'=>'tv','value'=>'empty');$res=$studio->buildGraph(21,$cfg);$g=byType($res);check(!isset($g['WebPage'])&&isset($g['Service'])&&count(array_filter($res['diagnostics'],function($d){return $d['block']==='WebPage'&&strpos($d['message'],'обязательное')!==false;}))===1,'missing required resource data skips just its block and explains why');

// 0.2.2 graph targeting, list diagnostics and value levels.
$cfg=$config;$cfg['mainEntity']='CompanyServices';$res=$studio->buildGraph(21,$cfg);$g=byType($res);check($g['WebPage']['mainEntity']['@id']===$g['OfferCatalog']['@id'],'explicit catalog as mainEntity');
$cfg['blocks']['CompanyServices']['enabled']=false;$res=$studio->buildGraph(21,$cfg);$g=byType($res);check(!isset($g['WebPage']['mainEntity'])&&count(array_filter($res['diagnostics'],function($d){return strpos($d['message'],'Основная сущность не сформирована')!==false;}))===1,'missing selected target omits reference and explains why');
$cfg=$config;$cfg['mainEntity']='none';$g=byType($studio->buildGraph(21,$cfg));check(!isset($g['WebPage']['mainEntity']),'explicit no mainEntity');
$cfg['mainEntity']='invalid';try{SchemaStudioTemplateConfig::validate($cfg);check(false,'invalid mainEntity rejected');}catch(InvalidArgumentException $e){check(true,'invalid mainEntity rejected');}
$m->user=new class {function get($key){return $key==='sudo';}function hasSessionContext($c){return $c==='mgr';}};
$previewStudio=new SchemaStudio($m,array('managerPreview'=>true));$cfg=$config;$cfg['blocks']['RelatedServices']['list']=array('source'=>'ids','value'=>'23,24,25,999,21');$res=$previewStudio->buildGraph(21,$cfg);$g=byType($res);$reasons=array();foreach($res['diagnostics'] as $d)if($d['block']==='RelatedServices'&&isset($d['context']['reason']))$reasons[$d['context']['resource_id']]=$d['context']['reason'];check(count($g['ItemList']['itemListElement'])===1&&isset($reasons[24],$reasons[25],$reasons[999],$reasons[21]),'manager list diagnostics identify excluded IDs');
$stats=array_values(array_filter($res['diagnostics'],function($d){return $d['block']==='RelatedServices'&&isset($d['context']['found']);}));check(count($stats)===1&&$stats[0]['context']['found']===5&&$stats[0]['context']['accepted']===1&&$stats[0]['context']['excluded']===4,'list source counters');
$res=$studio->buildGraph(21,$cfg);check(!count(array_filter($res['diagnostics'],function($d){return isset($d['context']['reason']);})),'excluded resource IDs not logged in public mode');
$res=$studio->buildGraph(22,$config);check(count(array_filter($res['diagnostics'],function($d){return $d['block']==='ServicePage'&&$d['level']==='warning'&&strpos($d['message'],'offers.price:')===0;}))===1,'invalid price differs from missing data');
check(count(array_filter($res['diagnostics'],function($d){return $d['block']==='FAQPage'&&$d['level']==='info'&&($d['context']['status']??'')==='skipped';}))===1,'empty JSON list skipped as information');
$old=$m->resources[1]->tv['faqs'];$m->resources[1]->tv['faqs']='{"q":"x","a":"y"}';$res=$studio->buildGraph(21,$config);check(!isset(byType($res)['FAQPage'])&&count(array_filter($res['diagnostics'],function($d){return $d['block']==='FAQPage'&&$d['level']==='warning'&&strpos($d['message'],'JSON-массив')!==false;}))===1,'malformed FAQ source warned');$m->resources[1]->tv['faqs']=$old;
$cfg=$config;$cfg['blocks']['ServicePage']['properties']['offers.price']['enabled']=false;$res=$studio->buildGraph(21,$cfg);check(!isset(byType($res)['Service']['offers'])&&!isset($res['values']['ServicePage']['offers.priceCurrency']),'currency inactive when price disabled');

// 0.2.5 integrated buildGraph with context-specific mock storage.
$m->stored['template'][7]=stored($config);$m->settings=['web'=>['site_url'=>'https://example.test/','site_name'=>'Demo','cultureKey'=>'ru'],'other'=>['site_url'=>'https://other.test/','site_name'=>'Other','cultureKey'=>'en']];$before=$studio->buildGraph(21)['graph'];
$p=SchemaStudioGlobalConfig::defaults();$p['enabled']=true;$p['organization']['enabled']=true;$p['organization']['name']='Demo company';$p['website']['enabled']=true;$p['links']['provider']='organization';$p['links']['isPartOf']=true;$m->user=new class {function get($key){return $key==='sudo'?true:1;}function hasSessionContext($c){return $c==='mgr';}};
SchemaStudioGlobalConfig::save($m,'web',$p);$result=$studio->buildGraph(21);$g=byType($result);check(count($g)===count($before)+2&&$g['Service']['provider']['@id']==='https://example.test/#organization','integrated global storage and graph enrichment');
$m->resources[]=new modResource(['id'=>30,'context_key'=>'other','pagetitle'=>'Other resource']);$g=byType($studio->buildGraph(30));check(!isset($g['Organization'],$g['WebSite']),'no web profile leakage into other context');$p['organization']['name']='Other company';SchemaStudioGlobalConfig::save($m,'other',$p);$g=byType($studio->buildGraph(30));check($g['Organization']['@id']==='https://other.test/#organization'&&$g['Organization']['name']==='Other company','different context, different global IDs');
$g=byType($studio->buildGraph(21));check($g['Organization']['name']==='Demo company','saving other context does not alter web profile');
$draft=$p;$draft['organization']['name']='Preview only';$g=byType($previewStudio->buildGraph(21,null,$draft));check($g['Organization']['name']==='Preview only'&&SchemaStudioGlobalConfig::load($m,'web')['organization']['name']==='Demo company','manager global preview without write');$g=byType($studio->buildGraph(21,null,$draft));check($g['Organization']['name']==='Demo company','public invocation cannot override global profile');
$m->globalFailure=true;$r=$studio->buildGraph(21);check($r['graph']===$before&&count(array_filter($r['diagnostics'],function($x){return $x['block']==='Global';}))===1,'unavailable global table leaves base graph and diagnostic');$m->globalFailure=false;
$m->stored['resource'][21]=stored(['version'=>'2.0','enabled'=>false,'blocks'=>[]]);check($studio->buildGraph(21)['graph']===[],'disabled resource does not get global-only graph');unset($m->stored['resource'][21]);
check($studio->buildGraph(24)['graph']===[]&&$studio->buildGraph(25)['graph']===[],'private and unpublished public resources do not get global graph');
$m->stored['resource'][21]=stored($legacy);$g=byType($studio->buildGraph(21));check(isset($g['Service'],$g['Organization'],$g['WebSite']),'legacy graph enriched');unset($m->stored['resource'][21]);
$p['enabled']=false;SchemaStudioGlobalConfig::save($m,'web',$p);check($studio->buildGraph(21)['graph']===$before,'disabled global profile restores exact base graph');

$cfg=$config;$cfg['blocks']['WebPage']['properties']['description']=['enabled'=>true,'source'=>'manual','value'=>'[[!example]]'];$m->stored['template'][7]=stored($cfg);$html=$studio->render();preg_match('~<script[^>]*>(.*?)</script>~s',$html,$matches);$decoded=json_decode($matches[1]??'',true);check(strpos($html,'[[!example]]')===false&&($decoded['@graph'][0]['description']??'')==='[[!example]]','MODX tag brackets escaped in rendered JSON, value roundtrip preserved');

// Keep the shared fixtures unchanged for suites that include this file.
$textModx = clone $m;
$textModx->resource = $textModx->resources[1] = clone $m->resources[1];
$textModx->stored['template'][7] = stored($config);
unset($textModx->stored['resource'][21]);
foreach ([
    '<p>Доставка</p><p>Монтаж<br>Гарантия</p>' => 'Доставка Монтаж Гарантия',
    '<ul><li>Замер</li><li>Монтаж</li></ul>' => 'Замер Монтаж',
    '<table><tr><th>Цена</th><td>1500</td></tr></table>' => 'Цена 1500',
    'One<BR/>Two<br />Three' => 'One Two Three',
    'A<div title="1 > 0">B</div>C' => 'A B C',
    'Сверх<strong>прочный</strong>' => 'Сверхпрочный',
    'A<br-icon>B</br-icon>C' => 'ABC',
    'Цена&nbsp;за метр' => 'Цена за метр',
    'A&lt;br&gt;B' => 'A<br>B',
] as $markup => $expectedText) {
    $textModx->resource->data['description'] = $markup;
    $output = (new SchemaStudio($textModx))->render();
    preg_match('~<script[^>]*>(.*?)</script>~s', $output, $script);
    $document = json_decode($script[1] ?? '', true);
    $nodes = byType(['graph' => $document['@graph'] ?? []]);
    foreach (['WebPage', 'Service'] as $nodeType) {
        check(($nodes[$nodeType]['description'] ?? null) === $expectedText,
            $nodeType . ' description from ' . $markup);
    }
}
