<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/configenvelope.class.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/globalenvelope.class.php';
$n=0;
function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException('FAIL '.$msg);++$n;echo 'PASS '.$msg.PHP_EOL;}
function reject($f,$msg){try{$f();}catch(InvalidArgumentException $e){check(true,$msg);return;}throw new RuntimeException('FAIL accepted '.$msg);}
$m=function($s,$v,$e=true){return ['enabled'=>$e,'source'=>$s,'value'=>$v];};
$legacy=SchemaStudioTemplateConfig::emptyConfig();$legacy['enabled']=true;$legacy['mainEntity']='auto';
$legacy=SchemaStudioTemplateConfig::validate($legacy,true);
$i=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Team','itemType'=>'Person','list'=>['source'=>'children','value'=>''],'properties'=>['name'=>$m('field','pagetitle')]];
$c=SchemaStudioConfigEnvelope::addInstances($legacy,[$i]);
$e=SchemaStudioExtensionConfig::emptyConfig();
$e['singletons']['SoftwareApplication']=['enabled'=>true,'properties'=>['name'=>$m('field','pagetitle'),'offers.price'=>$m('tv','cost')]];
$e['page']=['type'=>'CollectionPage','mainEntity'=>'instance:'.$i['id']];
$e['servicePricing']=['mode'=>'tariffs','ordinary'=>['mode'=>'fixed','properties'=>['price'=>$m('manual','99 RUB')]],'tariffs'=>['source'=>'slots','slots'=>[['key'=>'first','enabled'=>true,'card'=>['mode'=>'range','properties'=>['minPrice'=>$m('tv','min'),'maxPrice'=>$m('tv','max'),'currency'=>$m('manual','RUB')]]]],'resources'=>null,'migx'=>null]];
$e['reviews']=[['subject'=>'SoftwareApplication','config'=>['enabled'=>true,'list'=>['source'=>'migx','value'=>'reviews'],'properties'=>['authorName'=>$m('row','name'),'body'=>$m('row','body')],'aggregate'=>['mode'=>'none','properties'=>[]]]]];
$e['relations']=[['from'=>'SoftwareApplication','property'=>'author','to'=>'Person']];
$c=SchemaStudioConfigEnvelope::withExtension($c,$e);
check($c['extension']===$e&&$c['instances']===[$i],'full extension retained');
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($c))===$c,'all settings JSON round trip');
foreach(['template','resource'] as $scope)check(SchemaStudioConfigEnvelope::unpack(json_encode(SchemaStudioConfigEnvelope::pack($c,$scope)),$scope)===$c,'all settings transfer '.$scope);
check(SchemaStudioConfigEnvelope::legacyPart($c)===$legacy,'legacy projection unchanged');
check(SchemaStudioConfigEnvelope::addInstances($c,[$i])===$c,'updating instances preserves extension');
reject(function()use($c){SchemaStudioConfigEnvelope::addInstances($c,[]);},'referenced list cannot silently disappear');
$x=$c;$x['extension']['page']['mainEntity']='https://example.test/#service';reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'absolute site target rejected');
$x=$c;$x['extension']['reviews'][0]['config']['complete']=true;reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'untrusted completeness flag rejected');
$x=$c;$x['extension']['reviews'][0]['config']['properties']['body']=$m('manual','Shared');reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'manual review mapping rejected');
$x=$c;$x['extension']['reviews'][]=$x['extension']['reviews'][0];reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'duplicate review subject rejected');
$x=$c;$x['extension']['servicePricing']['tariffs']['slots'][]=$x['extension']['servicePricing']['tariffs']['slots'][0];reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'duplicate tariff key rejected');
$x=$c;$x['extension']['relations'][0]['to']='instance:i-'.str_repeat('f',32);reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'dangling selector rejected');
$x=$c;$x['extension']['singletons']['Person']=['enabled'=>true,'properties'=>[]];$x['extension']['page']['mainEntity']='PagePerson';check(SchemaStudioConfigEnvelope::validate($x)===$x,'independent page Person accepted; legacy global Person selector unchanged');
$x=$legacy;$x['extension']=$e;reject(function()use($x){SchemaStudioConfigEnvelope::validate($x);},'legacy format cannot silently carry extension');
$g=SchemaStudioGlobalConfig::validate(SchemaStudioGlobalConfig::defaults());$g['enabled']=true;
$person=['enabled'=>true,'properties'=>['name'=>$m('manual','Person Example'),'sameAs'=>$m('manual',"https://example.test/profile\nhttps://example.test/other")]];
$new=SchemaStudioGlobalEnvelope::withPerson($g,$person);
check($new['version']==='1.1'&&$new['person']===$person,'explicit global extension');
check(SchemaStudioGlobalEnvelope::decode(SchemaStudioGlobalEnvelope::encode($new))===$new,'global profile JSON round trip');
check(SchemaStudioGlobalEnvelope::unpack(json_encode(SchemaStudioGlobalEnvelope::pack($new)))===$new,'global transfer round trip');
check(SchemaStudioGlobalEnvelope::legacyPart($new)===$g,'global legacy projection');
check(SchemaStudioGlobalEnvelope::pack($g)===SchemaStudioGlobalConfig::pack($g),'legacy global export unchanged');
check(SchemaStudioGlobalEnvelope::unpack(json_encode(SchemaStudioGlobalConfig::pack($g)))===$g,'legacy global import');
reject(function()use($new){SchemaStudioGlobalConfig::validate($new);},'legacy global validator rejects extension');
$x=$new;$x['person']['properties']['name']=$m('tv','secret');reject(function()use($x){SchemaStudioGlobalEnvelope::validate($x);},'global arbitrary TV rejected');
$x=$new;$x['context']='other';reject(function()use($x){SchemaStudioGlobalEnvelope::validate($x);},'global context not imported from config');
$x=SchemaStudioGlobalEnvelope::pack($new);$x['format_version']=1;reject(function()use($x){SchemaStudioGlobalEnvelope::unpack(json_encode($x));},'global transfer version mismatch');
echo 'FULL ENVELOPE CONTRACT: '.$n.' PASS'.PHP_EOL;
