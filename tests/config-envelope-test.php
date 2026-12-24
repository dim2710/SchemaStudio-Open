<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/configenvelope.class.php';
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);++$n;echo 'PASS '.$label.PHP_EOL;}
function reject($f,$label){try{$f();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException('FAIL accepted '.$label);}
$legacy=SchemaStudioTemplateConfig::emptyConfig();
$legacy['enabled']=true;
$legacy['mainEntity']='auto';
$legacy['blocks']['ServicePage']=['enabled'=>true,'properties'=>[]];
foreach(SchemaStudioTemplateConfig::manifest()['ServicePage']['properties'] as $k=>$p)$legacy['blocks']['ServicePage']['properties'][$k]=$p['default'];
$legacy=SchemaStudioTemplateConfig::validate($legacy,true);
check(SchemaStudioConfigEnvelope::validate($legacy)===$legacy,'legacy validation unchanged');
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($legacy))===$legacy,'legacy JSON round trip');
check(SchemaStudioConfigEnvelope::pack($legacy,'template')===SchemaStudioConfigTransfer::pack($legacy,'template'),'legacy export exactly unchanged');
check(SchemaStudioConfigEnvelope::unpack(json_encode(SchemaStudioConfigTransfer::pack($legacy,'resource')),'resource')===$legacy,'legacy resource import');
$registry=SchemaStudioPropertyRegistry::manifest();
check(count($registry)===6,'six initial entity contracts');
foreach($registry as $type=>$props){
    foreach($props as $key=>$p){
        if(!is_string($p['kind'])||!$p['labels']['ru']||!$p['labels']['en']||in_array('manual',$p['sources'],true))throw new RuntimeException('Invalid registry');
        foreach($p['requires'] as $dep)if(!isset($props[$dep]))throw new RuntimeException('Missing dependency');
    }
}
check(true,'registry bilingual labels and dependency keys');
check(!isset($registry['Person']['offers.price']),'no invented Person offer');
check(in_array('gallery',$registry['ImageObject']['contentUrl']['sources'],true),'Gallery content URL');
$a=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Services','itemType'=>'Service','list'=>['source'=>'children','value'=>''],'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
$b=$a;$b['id']=SchemaStudioInstanceConfig::newId();$b['name']='Products';$b['itemType']='Product';
$new=SchemaStudioConfigEnvelope::addInstances($legacy,[$a,$b]);
check($new['version']==='2.1'&&$new['instances']===[$a,$b],'explicit versioned extension');
check(SchemaStudioConfigEnvelope::legacyPart($new)===$legacy,'legacy blocks and mainEntity preserved');
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($new))===$new,'extended JSON round trip');
foreach(['template','resource'] as $scope){
    $file=SchemaStudioConfigEnvelope::pack($new,$scope);
    check($file['format_version']===2&&SchemaStudioConfigEnvelope::unpack(json_encode($file),$scope)===$new,'extended transfer '.$scope);
}
$file=SchemaStudioConfigEnvelope::pack($new,'template');
reject(function()use($file){SchemaStudioConfigEnvelope::unpack(json_encode($file),'resource');},'scope mismatch');
reject(function()use($new){SchemaStudioTemplateConfig::validate($new,true);},'legacy save validator rejects extension until integration');
reject(function()use($new){SchemaStudioConfigTransfer::pack($new,'template');},'legacy export rejects extension');
reject(function()use($file){SchemaStudioConfigTransfer::unpack(json_encode($file),'template');},'legacy import rejects extended file');
$c=$file;$c['format_version']=1;reject(function()use($c){SchemaStudioConfigEnvelope::unpack(json_encode($c),'template');},'format 1 cannot carry 2.1');
$c=$file;$c['config']=$legacy;reject(function()use($c){SchemaStudioConfigEnvelope::unpack(json_encode($c),'template');},'format 2 requires 2.1');
$c=$new;$c['extra']='x';reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'unknown envelope field');
$c=$new;unset($c['instances']);reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'missing instances');
$c=$legacy;$c['instances']=[];reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'2.0 cannot silently discard instances');
$c=$new;$c['version']='9.0';reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'unknown version rejected');
$c=$new;$c['instances'][0]['properties']['name']['source']='manual';reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'manual list item rejected');
$c=$new;$c['instances'][0]['properties']['notInRegistry']=$a['properties']['name'];reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'unknown property rejected by trusted registry');
$c=$new;$c['instances'][0]['itemType']='Person';$c['instances'][0]['properties']['offers.price']=['enabled'=>true,'source'=>'tv','value'=>'price'];reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'cross-type property rejected');
$c=SchemaStudioConfigEnvelope::addInstances($new,[$b,$a]);check($c['instances']===[$b,$a]&&SchemaStudioConfigEnvelope::legacyPart($c)===$legacy,'reorder and replace explicitly');
reject(function(){SchemaStudioConfigEnvelope::decode('{bad');},'invalid JSON');
reject(function(){SchemaStudioConfigEnvelope::decode(str_repeat('x',262145));},'oversize input');
$c=$new;$c['blocks']['ServicePage']['properties']['description']['value']=str_repeat('x',10001);reject(function()use($c){SchemaStudioConfigEnvelope::validate($c);},'legacy validation still applied');
check($registry['Product']['brand']['kind']==='brand-name','brand requires nested entity output');
check(SchemaStudioConfigEnvelope::addInstances($legacy,[])['instances']===[],'explicit empty extension retained');
reject(function()use($new){SchemaStudioConfigEnvelope::pack($new,'global');},'unsupported transfer scope');
$large=SchemaStudioTemplateConfig::emptyConfig();
foreach(SchemaStudioTemplateConfig::manifest() as $key=>$def){
    $block=['enabled'=>false,'properties'=>[]];
    foreach($def['properties'] as $k=>$prop)if(in_array('manual',$prop['sources'],true))$block['properties'][$k]=['enabled'=>false,'source'=>'manual','value'=>str_repeat('x',10000)];
    $large['blocks'][$key]=$block;
}
$large=SchemaStudioTemplateConfig::validate($large,true);
$largeInstances=[];
for($i=0;$i<64;$i++){
    $item=$a;
    $item['id']=SchemaStudioInstanceConfig::newId();
    $item['name']=str_repeat('n',512);
    $item['itemType']='SoftwareApplication';
    $item['properties']=[];
    foreach($registry['SoftwareApplication'] as $key=>$prop)if(in_array('tv',$prop['sources'],true))$item['properties'][$key]=['enabled'=>true,'source'=>'tv','value'=>str_repeat('v',100)];
    $largeInstances[]=$item;
}
$largeInstances=SchemaStudioInstanceConfig::validate($largeInstances,SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
check(strlen(json_encode($large))<=262144&&strlen(json_encode($largeInstances))<=262144,'individual fixture components within bound');
$large['version']='2.1';
$large['instances']=$largeInstances;
check(strlen(json_encode($large))>262144,'fixture exceeds combined JSON bound');
reject(function()use($large){SchemaStudioConfigEnvelope::encode($large);},'combined config size bounded');
echo 'ENVELOPE CONTRACT: '.$n.' PASS'.PHP_EOL;
