<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/candidate-preview-test.php';
function ilcheck($ok,$msg) {check($ok,'SS028 ItemList '.$msg);}
// Check the actual init response, not an independent JavaScript registry.
$before=$pv->versionDb->rows;$writes=$pv->versionDb->writes;$admin=$pv->user;
$pv->user=null;ilcheck(!action($pv,'init')['success'],'metadata anonymous denied');
$pv->user=versionUser(false,true);ilcheck(!action($pv,'init')['success'],'metadata non-sudo denied');
$pv->user=versionUser(true,false);ilcheck(!action($pv,'init')['success'],'metadata missing mgr session denied');
$pv->user=$admin;
$r=action($pv,'init',['itemlist'=>['types'=>['Injected'=>['manual']]],'maxInstances'=>99999]);
$meta=$r['object']['itemlist']??null;
$expected=['version'=>1,'types'=>SchemaStudioPropertyRegistry::manifest(),'galleryFields'=>SchemaStudioInstanceConfig::galleryFields(),'maxInstances'=>SchemaStudioInstanceConfig::MAX_INSTANCES,'singletonTypes'=>SchemaStudioSingletonGraph::types(),'memberRoles'=>SchemaStudioExtensionConfig::memberRoles(),'pageListMentions'=>true];
ilcheck($r['success']&&$meta===$expected,'init emits exact trusted registry and limits');
ilcheck(isset($r['object']['templates'],$r['object']['manifest'],$r['object']['fields'],$r['object']['all_tvs']),'legacy initialization metadata retained');
$r=versionAction($pv,'read',$res+['relation_targets'=>1,'context_key'=>'other']);
ilcheck($r['success']&&$r['object']['globalTargets']===['Person'=>true,'Organization'=>true,'LocalBusiness'=>false,'WebSite'=>false],'global target flags from authorized resource context');
$r=versionAction($pv,'read',$res);ilcheck($r['success']&&!array_key_exists('globalTargets',$r['object']),'old resource read contract unchanged');
$pv->user=null;$r=versionAction($pv,'read',$res+['relation_targets'=>1]);ilcheck(!$r['success']&&!isset($r['object']['globalTargets']),'anonymous cannot read target flags');$pv->user=$admin;

ilcheck(count($meta['types'])===6&&!isset($meta['types']['Injected']),'only registered item types');
foreach ($meta['types'] as $type=>$properties) foreach ($properties as $p) if (in_array('manual',$p['sources'],true)) throw new RuntimeException('Unexpected manual source');
ilcheck(true,'no shared manual member mapping');
$mapping=function($source,$value,$enabled=true){return ['enabled'=>$enabled,'source'=>$source,'value'=>$value];};
$product=['id'=>'i-'.str_repeat('a',32),'type'=>'ItemList','enabled'=>true,'name'=>'Товары','itemType'=>'Product','list'=>['source'=>'ids','value'=>'922'],'properties'=>['name'=>$mapping('field','pagetitle'),'sku'=>$mapping('field','id')]];
$team=['id'=>'i-'.str_repeat('b',32),'type'=>'ItemList','enabled'=>true,'name'=>'Команда','itemType'=>'Person','list'=>['source'=>'migx','value'=>'team','rowKey'=>'uid'],'properties'=>['name'=>$mapping('row','full_name'),'jobTitle'=>$mapping('row','role',false)]];
$photo=['id'=>'i-'.str_repeat('c',32),'type'=>'ItemList','enabled'=>true,'name'=>'Фото','itemType'=>'ImageObject','list'=>['source'=>'gallery','value'=>'7'],'properties'=>['contentUrl'=>$mapping('gallery','image')]];
$editor=['version'=>'2.1','enabled'=>true,'blocks'=>[],'instances'=>[$product,$team,$photo]];
$cfg=SchemaStudioConfigEnvelope::decode(json_encode($editor));
ilcheck($cfg['instances']===$editor['instances'],'editor payload validates including disabled mapping');
$file=SchemaStudioConfigEnvelope::pack($cfg,'template');
ilcheck($file['format_version']===2&&SchemaStudioConfigEnvelope::unpack(json_encode($file),'template')===$cfg,'editor draft full transfer roundtrip');
$_SERVER['REQUEST_METHOD']='POST';
$r=pv($pv,$t,$editor);
$expectedId='https://example.test/921/#list-'.$product['id'];
ilcheck($r['success']&&$r['object']['previewOnly']&&pvfind($r,$expectedId)['numberOfItems']===1,'editor product list real candidate graph');
ilcheck($r['object']['listStats'][$product['id']]['generated']===1&&$r['object']['listStats'][$photo['id']]['generated']===0,'per-instance statistics and unverified Gallery omitted');
$r=versionAction($pv,'export',$t+['config_json'=>json_encode($editor)]);ilcheck($r['success']&&$r['object']['file']===$file,'manager exports extended ItemList draft');
$r=versionAction($pv,'import',$t+['config_json'=>json_encode($file)]);ilcheck($r['success']&&$r['object']['config']===$cfg&&!array_key_exists('revision',$r['object']),'manager imports ItemList draft without revision adoption');
ilcheck(versionActivationSave($pv,$t,json_encode($editor),'template',7),'extended persistence follows release capability in isolated fixture');
ilcheck($pv->versionDb->rows===$before&&$pv->versionDb->writes===$writes,'metadata and draft operations never write storage');
unset($_SERVER['REQUEST_METHOD']);
echo 'SS028 ITEMLIST MANAGER: PASS'.PHP_EOL;
