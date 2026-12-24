<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/migxlistsource.class.php';
$origin=new modResource(['id'=>201,'pagetitle'=>'Parent'],['cost'=>'9999 EUR']);
$private=new modResource(['id'=>202,'pagetitle'=>'Secret','privateweb'=>1],['rows'=>'[{"MIGX_id":1,"title":"PRIVATE_MARKER"}]']);
$mx=new modX();$mx->resources=[$origin,$private];
$helper=new SchemaStudioResourceHelper($mx);
$instance=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Rows','itemType'=>'Product',
    'list'=>['source'=>'migx','value'=>'rows'],'properties'=>[
        'name'=>['enabled'=>true,'source'=>'row','value'=>'title'],
        'offers.price'=>['enabled'=>true,'source'=>'row','value'=>'price'],
        'offers.priceCurrency'=>['enabled'=>true,'source'=>'row','value'=>'currency']
    ]];
$set=function($rows)use($origin){$origin->tv['rows']=json_encode($rows,JSON_UNESCAPED_UNICODE);};
$build=function($cfg=null,$resource=null)use($helper,$origin,$instance){return SchemaStudioMigxListSource::build($helper,$resource??$origin,$cfg??$instance);};
$rows=[['MIGX_id'=>'3','title'=>'A','price'=>'0','currency'=>'RUB','secret'=>'NOT_SELECTED'],['MIGX_id'=>7,'title'=>'B','price'=>'5 USD','currency'=>'USD']];
$set($rows);$a=$build();
check($a['found']===2&&$a['accepted']===2&&$a['excluded']===0,'SS028 MIGX counters');
check(array_column($a['items'],'name')===['A','B'],'SS028 MIGX source order');
check($a['items'][0]['offers']['price']==='0'&&$a['items'][1]['offers']['priceCurrency']==='USD','SS028 individual row prices and zero');
check(strpos(json_encode($a),'NOT_SELECTED')===false,'SS028 unmapped field not disclosed');
$set(array_reverse($rows));$b=$build();
check($b['items'][0]['@id']===$a['items'][1]['@id']&&$b['items'][1]['@id']===$a['items'][0]['@id'],'SS028 MIGX identity survives reorder');
$rows[0]['title']='Renamed';$set($rows);
check($build()['items'][0]['@id']===$a['items'][0]['@id'],'SS028 identity survives content edit');
$cfg=$instance;$cfg['id']=SchemaStudioInstanceConfig::newId();$cfg['name']='Other list';
check($build($cfg)['items'][0]['@id']===$a['items'][0]['@id'],'SS028 same row identity across list instances');
$cfg['list']['value']='rows2';$origin->tv['rows2']=$origin->tv['rows'];
check($build($cfg)['items'][0]['@id']!==$a['items'][0]['@id'],'SS028 TV identity namespace');
$set([['MIGX_id'=>1,'title'=>'X'],['MIGX_id'=>'1','title'=>'Y'],['MIGX_id'=>2,'title'=>'Z']]);$r=$build();
check(array_column($r['items'],'name')===['Z']&&$r['excluded']===2,'SS028 all colliding row IDs excluded');
check(count(array_filter($r['issues'],function($v){return $v['reason']==='duplicate_row_key';}))===2,'SS028 duplicate diagnostic');
$set([['title'=>'No ID'],['MIGX_id'=>0,'title'=>'Zero ID'],['MIGX_id'=>1.5,'title'=>'Float ID'],['MIGX_id'=>2,'title'=>'Good'],false,[]]);$r=$build();
check($r['accepted']===1&&$r['excluded']===5,'SS028 invalid row keys and row shapes');
check(!isset($r['items'][0]['offers']),'SS028 no price fallback to origin');
$cfg=$instance;$cfg['list']['rowKey']='uuid';$set([['uuid'=>'case-A','title'=>'Custom'],['uuid'=>'case-B','title'=>'Custom 2']]);$r=$build($cfg);
check($r['accepted']===2&&$r['items'][0]['@id']!==$r['items'][1]['@id'],'SS028 explicit JSON stable key');
$set([['uuid'=>'case-B','title'=>'Custom 2'],['uuid'=>'case-A','title'=>'Custom']]);
check($build($cfg)['items'][1]['@id']===$r['items'][0]['@id'],'SS028 generic key reorder');
$cfg['list']['rowKey']='bad key';
try{$build($cfg);throw new RuntimeException('invalid key accepted');}catch(InvalidArgumentException $e){check(true,'SS028 invalid row key mapping rejected');}
$cfg=$instance;$cfg['list']=['source'=>'children','value'=>'','rowKey'=>'uuid'];$cfg['properties']=[];
try{SchemaStudioInstanceConfig::validate([$cfg],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());throw new RuntimeException('resource row key accepted');}catch(InvalidArgumentException $e){check(true,'SS028 row key limited to MIGX');}
$origin->tv['rows']='{"MIGX_id":1,"title":"Not a list"}';
check($build()['issues']===[['reason'=>'invalid_json']],'SS028 object root rejected');
$origin->tv['rows']='[broken';
check($build()['issues']===[['reason'=>'invalid_json']],'SS028 malformed JSON rejected');
$origin->tv['rows']='@CODE hidden';
check($build()['issues']===[['reason'=>'unavailable_tv']],'SS028 existing literal TV guard');
$origin->tv['rows']='';
check($build()['found']===0&&$build()['issues']===[],'SS028 empty TV accepted');
$set(array_map(function($i){return ['MIGX_id'=>$i,'title'=>'Row'];},range(1,201)));$r=$build();
check($r['found']===201&&$r['items']===[]&&$r['truncated']===true&&$r['excluded']===201,'SS028 candidate bound fails closed');
$set(array_map(function($i){return ['MIGX_id'=>$i,'title'=>'Row'];},range(1,200)));
check($build()['accepted']===200,'SS028 exact candidate bound');
$r=$build(null,$private);
check($r['items']===[]&&$r['issues']===[['reason'=>'excluded_origin']]&&strpos(json_encode($r),'PRIVATE_MARKER')===false,'SS028 private origin rejected');
$cfg=$instance;$cfg['enabled']=false;
check($build($cfg)['items']===[]&&$build($cfg)['issues']===[],'SS028 disabled instance');
$set([['MIGX_id'=>1,'title'=>'','price'=>'5 RUB','currency'=>'RUB']]);
check($build()['accepted']===0&&$build()['excluded']===1,'SS028 required row property');
$cfg=$instance;$cfg['properties']['name']=['enabled'=>true,'source'=>'manual','value'=>'Shared'];
try{$build($cfg);throw new RuntimeException('manual accepted');}catch(InvalidArgumentException $e){check(true,'SS028 row manual source forbidden');}
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/configenvelope.class.php';
$cfg=$instance;$cfg['list']['rowKey']='uuid';
$packed=SchemaStudioConfigEnvelope::pack(SchemaStudioConfigEnvelope::addInstances(SchemaStudioTemplateConfig::emptyConfig(),[$cfg]),'template');
check(SchemaStudioConfigEnvelope::unpack(json_encode($packed),'template')['instances']===[$cfg],'SS028 MIGX row key survives transfer');
echo 'SS028 MIGX ADAPTER PASS'.PHP_EOL;
