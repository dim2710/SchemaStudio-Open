<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
require dirname(__DIR__).'/schemastudio/compatibility.php';
require dirname(__DIR__).'/schemastudio/model/schemastudio/config/templateconfig.class.php';
require dirname(__DIR__).'/schemastudio/model/schemastudio/config/transfer.class.php';
function expect($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
function reject($f,$msg){try{$f();}catch(InvalidArgumentException $e){expect(true,$msg);return;}throw new RuntimeException($msg);}
$cfg=SchemaStudioTemplateConfig::emptyConfig();$cfg['enabled']=true;
$def=SchemaStudioTemplateConfig::manifest()['RelatedServices'];$b=['enabled'=>true,'properties'=>[],'list'=>['source'=>'ids','value'=>'5,6']];foreach($def['properties'] as $k=>$p)$b['properties'][$k]=$p['default'];$b['properties']['image']=['enabled'=>true,'source'=>'tv','value'=>'other_image'];$cfg['blocks']['RelatedServices']=$b;
$pack=SchemaStudioConfigTransfer::pack($cfg,'template');$json=json_encode($pack);
expect(SchemaStudioConfigTransfer::unpack($json,'template')===$pack['config'],'config export/import round trip');
reject(function()use($json){SchemaStudioConfigTransfer::unpack($json,'resource');},'scope mismatch rejected');
reject(function(){SchemaStudioConfigTransfer::unpack('invalid','template');},'malformed import rejected');
reject(function(){SchemaStudioConfigTransfer::unpack(str_repeat('x',262145),'template');},'oversize import rejected');
$pack['config']['blocks']['RelatedServices']['properties']['name']['source']='exec';reject(function()use($pack){SchemaStudioConfigTransfer::unpack(json_encode($pack),'template');},'invalid property source rejected');
$m=new class {function getObject($class,$criteria){return null;}};
$warnings=SchemaStudioConfigTransfer::warnings($m,$cfg);expect(count($warnings)===2&&strpos(implode(' ',$warnings),'other_image')!==false,'warn about site-specific IDs and missing TV');
