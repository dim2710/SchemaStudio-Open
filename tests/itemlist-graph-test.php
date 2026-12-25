<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/itemlistgraph.class.php';

$origin=new modResource(['id'=>301,'pagetitle'=>'Parent'],['rows'=>'[{"MIGX_id":1,"title":"Row"}]']);
$r1=new modResource(['id'=>302,'parent'=>301,'pagetitle'=>'One','longtitle'=>'Other One','description'=>'First']);
$r2=new modResource(['id'=>303,'parent'=>301,'pagetitle'=>'Two','longtitle'=>'Other Two','description'=>'Second']);
$hidden=new modResource(['id'=>304,'parent'=>301,'pagetitle'=>'Hidden','privateweb'=>1]);
$mx=new modX();$mx->resources=[$origin,$r1,$r2,$hidden];
$helper=new SchemaStudioResourceHelper($mx);
$a=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'A','itemType'=>'Service',
    'list'=>['source'=>'ids','value'=>'302,303,304'],'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
$b=$a;$b['id']=SchemaStudioInstanceConfig::newId();$b['name']='B';
$b['list']['value']='303,302';
$b['properties']['description']=['enabled'=>true,'source'=>'field','value'=>'description'];
$build=function($instances,$base=[])use($helper,$origin){return SchemaStudioItemListGraph::build($helper,$origin,$instances,$base);};
$find=function($result,$type){return array_values(array_filter($result['graph'],function($node)use($type){return $node['@type']===$type;}));};
$result=$build([$a,$b]);$lists=$find($result,'ItemList');$entities=$find($result,'Service');
check(count($lists)===2&&count($entities)===2,'SS028 graph deduplicates members across lists');
check($entities[0]['description']==='First'&&$entities[1]['description']==='Second','SS028 compatible fields merged');
check($lists[0]['itemListElement'][0]['item']['@id']===$entities[0]['@id']&&$lists[1]['itemListElement'][0]['item']['@id']===$entities[1]['@id'],'SS028 independent list order');
check($lists[0]['numberOfItems']===2&&array_column($lists[0]['itemListElement'],'position')===[1,2],'SS028 consecutive positions');
check($result['stats'][$a['id']]['found']===3&&$result['stats'][$a['id']]['generated']===2&&$result['stats'][$a['id']]['excluded']===1,'SS028 exclusion counters');
check(strpos(json_encode($result),'Hidden')===false,'SS028 hidden resource not disclosed');
$c=$a;$c['name']='Renamed';$renamed=$build([$b,$c]);
check($find($renamed,'ItemList')[1]['@id']===$lists[0]['@id'],'SS028 list identity stable under reorder and rename');
$c=$b;$c['properties']['name']['value']='longtitle';$conflict=$build([$a,$c]);
check($conflict['graph']===[],'SS028 conflicting definitions fail closed in all lists');
check(count(array_filter($conflict['issues'],function($v){return $v['reason']==='entity_identity_conflict';}))===4,'SS028 conflicts explained');
$base=[['@type'=>'Service','@id'=>'https://example.test/302/#service','name'=>'One','description'=>'First']];
$copy=$base;$res=$build([$a],$base);
check(count($find($res,'Service'))===1&&$base===$copy,'SS028 compatible existing identity reused without mutation');
check($find($res,'ItemList')[0]['itemListElement'][0]['item']['@id']===$base[0]['@id'],'SS028 existing member reference');
$base[0]['name']='Conflicting';
$res=$build([$a],$base);
check($find($res,'ItemList')[0]['numberOfItems']===1&&$find($res,'ItemList')[0]['itemListElement'][0]['position']===1,'SS028 legacy conflict omitted without dangling reference');
check(in_array('legacy_identity_conflict',array_column($res['issues'],'reason'),true),'SS028 legacy conflict diagnostic');
$base=[['@type'=>'ItemList','@id'=>$lists[0]['@id']]];
check($build([$a],$base)['graph']===[],'SS028 existing list ID collision rejected');
$c=$a;$c['enabled']=false;
check($build([$c])['graph']===[],'SS028 disabled list');
$c=$a;$c['name']='[[bad]]';
check(!isset($find($build([$c]),'ItemList')[0]['name']),'SS028 invalid list name omitted');
$c=$a;$c['id']=SchemaStudioInstanceConfig::newId();$c['itemType']='Person';
$c['list']=['source'=>'migx','value'=>'rows'];$c['properties']['name']=['enabled'=>true,'source'=>'row','value'=>'title'];
$res=$build([$a,$c]);check(count($find($res,'ItemList'))===2&&$find($res,'Person')[0]['name']==='Row','SS028 resource and MIGX composition');
$c=$a;$c['itemType']='ImageObject';$c['list']=['source'=>'gallery','value'=>'3'];$c['properties']=[];
$res=$build([$c]);check($res['graph']===[]&&in_array('adapter_unavailable',array_column($res['issues'],'reason'),true),'SS028 unavailable Gallery not treated as resources');
$private=new modResource(['id'=>400,'privateweb'=>1]);
check(SchemaStudioItemListGraph::build($helper,$private,[$a])['graph']===[],'SS028 private origin rejected');
$many=[];$children=[];
for($i=0;$i<200;$i++) $children[]=new modResource(['id'=>1000+$i,'parent'=>301,'pagetitle'=>'Child '.$i]);
$mx->resources=array_merge([$origin],$children);
for($i=0;$i<6;$i++) {$c=$a;$c['id']=SchemaStudioInstanceConfig::newId();$c['list']=['source'=>'children','value'=>''];$many[]=$c;}
$bounded=SchemaStudioItemListGraph::build(new SchemaStudioResourceHelper($mx),$origin,$many);
check($bounded['examined']===1000&&count($find($bounded,'ItemList'))===5&&count($find($bounded,'Service'))===200,'SS028 global candidate budget');
check($bounded['stats'][$many[5]['id']]['truncated']===true,'SS028 total budget diagnostic');
$big=[];for($i=0;$i<20;$i++) $big[]=new modResource(['id'=>2000+$i,'parent'=>301,'pagetitle'=>'Large '.$i,'description'=>str_repeat('x',60000)]);
$mx->resources=array_merge([$origin],$big);
$c=$b;$c['list']=['source'=>'children','value'=>''];
$large=SchemaStudioItemListGraph::build(new SchemaStudioResourceHelper($mx),$origin,[$c]);
check($large['graph']===[]&&in_array('total_entity_bytes',array_column($large['issues'],'reason'),true),'SS028 total graph staging size bounded');
// Late graph failures must identify the actual member even when every mapped field was valid.
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/managerdiagnostics.class.php';
$mx->resources=[$origin,$r1,$r2,$hidden];
$lateFind=function($r,$reason,$id=null){return array_values(array_filter($r['issues'],function($i)use($reason,$id){return ($i['reason']??null)===$reason&&($id===null||($i['instance']??null)===$id);}));};
$c=$b;$c['properties']['name']['value']='longtitle';$late=$build([$a,$c]);
$first=$lateFind($late,'entity_identity_conflict',$a['id']);$second=$lateFind($late,'entity_identity_conflict',$c['id']);
check(array_column($first,'resource_id')===[302,303]&&array_column($second,'resource_id')===[303,302]&&array_column(array_merge($first,$second),'effect')===array_fill(0,4,'item_omitted'),'SS028 001F late resource conflicts identify each actual source member in list order');
$project=new SchemaStudioManagerDiagnostics($mx,$helper,$origin,['instances'=>[$a,$c]]);
$safe=array_map(function($i)use($project){return $project->issue(['stage'=>'ItemList']+$i);},array_merge($first,$second));
check(array_column($safe,'resource_id')===[302,303,303,302]&&($safe[0]['item']['id']??null)===302&&($safe[0]['source_type']??null)==='ids'&&!isset($safe[0]['property'])&&!isset($safe[0]['source_key'])&&strpos(json_encode($safe),'Hidden')===false,'SS028 001F manager late conflict uses configured source without guessing property or disclosing excluded member');
$late=$build([$a],[['@type'=>'Service','@id'=>'https://example.test/302/#service','name'=>'Conflict']]);
$issues=$lateFind($late,'legacy_identity_conflict');
check(count($issues)===1&&($issues[0]['resource_id']??null)===302&&($issues[0]['effect']??null)==='item_omitted'&&$late['stats'][$a['id']]['generated']===1,'SS028 001F legacy definition conflict identifies resource without dangling reference');
// A non-injective URL provider must not collapse provenance to an arbitrary resource.
$aliasMx=new class extends modX {public function makeUrl($id,$a='',$b='',$c=''){return in_array((int)$id,[302,303],true)?'https://example.test/shared/':parent::makeUrl($id,$a,$b,$c);}};
$aliasMx->resources=[$origin,$r1,$r2,$hidden];
$late=SchemaStudioItemListGraph::build(new SchemaStudioResourceHelper($aliasMx),$origin,[$a]);
$issues=$lateFind($late,'entity_identity_conflict');
check($late['graph']===[]&&array_column($issues,'resource_id')===[302,303],'SS028 001F distinct resources sharing one identity retain both origins');
// Size rejection occurs after successful scalar validation, not because a property is missing.
$save=$r1->data;$r1->data['pagetitle']=str_repeat('n',1000);$r1->data['description']=str_repeat('x',65000);
$c=$b;$c['list']['value']='302';$late=$build([$c]);$issues=$lateFind($late,'entity_size');
check(count($issues)===1&&($issues[0]['resource_id']??null)===302&&($issues[0]['effect']??null)==='item_omitted'&&$late['graph']===[],'SS028 001F oversized valid resource node attributed');
$r1->data=$save;
// Two individually valid definitions can exceed the entity byte limit after compatible merge.
$r1->data['description']=str_repeat('d',35000);
$c=$b;$c['list']['value']='302';$d=$a;$d['list']['value']='302';$d['properties']['category']=['enabled'=>true,'source'=>'field','value'=>'description'];
$left=$build([$c]);$right=$build([$d]);$late=$build([$c,$d]);$issues=$lateFind($late,'merged_entity_size');
check($left['stats'][$c['id']]['generated']===1&&$right['stats'][$d['id']]['generated']===1&&$late['graph']===[]&&array_column($issues,'resource_id')===[302,302]&&array_column($issues,'effect')===['item_omitted','item_omitted'],'SS028 001F compatible merge size rejection distinguished from incompatible fields');
$r1->data=$save;
// Duplicate source rows before valid rows must not shift later diagnostic row numbers.
$origin->tv['rows']=json_encode([['MIGX_id'=>1,'title'=>'dup','other'=>'dup'],['MIGX_id'=>1,'title'=>'dup2','other'=>'dup2'],['MIGX_id'=>2,'title'=>'First','other'=>'Changed first'],['MIGX_id'=>3,'title'=>'Second','other'=>'Changed second']]);
$c=$a;$c['list']=['source'=>'migx','value'=>'rows'];$c['properties']['name']=['enabled'=>true,'source'=>'row','value'=>'title'];$d=$c;$d['id']=$b['id'];$d['properties']['name']['value']='other';
$late=$build([$c,$d]);$issues=$lateFind($late,'entity_identity_conflict');
check($late['graph']===[]&&array_column($issues,'row')===[3,4,3,4]&&array_column($issues,'effect')===array_fill(0,4,'item_omitted'),'SS028 001F late MIGX conflicts retain actual rows after duplicate filtering');
$project=new SchemaStudioManagerDiagnostics($mx,$helper,$origin,['instances'=>[$c,$d]]);
$safe=$project->issue(['stage'=>'ItemList']+$issues[0]);
check(($safe['item']['id']??null)===301&&($safe['row']??null)===3&&($safe['source_key']??null)==='rows'&&($safe['source_tv']??null)==='rows'&&!isset($safe['diagnostic_entity_id'])&&!isset($safe['property']),'SS028 001F late MIGX conflict projects actual parent and TV without internal identity');
$origin->tv['rows']=json_encode([['MIGX_id'=>1],['MIGX_id'=>2,'title'=>str_repeat('n',1000),'description'=>str_repeat('x',65000)]]);
$c['properties']['description']=['enabled'=>true,'source'=>'row','value'=>'description'];$late=$build([$c]);$issues=$lateFind($late,'entity_size');
check(count($issues)===1&&($issues[0]['row']??null)===2&&($issues[0]['effect']??null)==='item_omitted','SS028 001F oversized MIGX member retains actual row after required-field rejection');
// Per-member provenance remains bounded by the existing issue cap.
foreach($children as $child) $child->data['longtitle']='Alternate '.$child->get('id');
$mx->resources=array_merge([$origin],$children);$many[1]['properties']['name']['value']='longtitle';
$late=$build(array_slice($many,0,5));
check($late['graph']===[]&&$late['issueCount']===1000&&count($late['issues'])===500&&$late['issuesTruncated'],'SS028 001F late conflicts retain existing bounded diagnostic budget');
// Opt-in adapter output never modifies the return contract, and cannot retain stale rows.
$mx->resources=[$origin,$r1,$r2,$hidden];
$origin->tv['rows']='[{"MIGX_id":1},{"MIGX_id":2,"title":"Good"}]';$c=$a;$c['list']=['source'=>'migx','value'=>'rows'];$c['properties']['name']=['enabled'=>true,'source'=>'row','value'=>'title'];
$members=[];$before=SchemaStudioMigxListSource::build($helper,$origin,$c);$after=SchemaStudioMigxListSource::build($helper,$origin,$c,$members);
check($before===$after&&$members===[['row'=>2]],'SS028 001F MIGX side channel exact accepted row and return compatibility');
$c['enabled']=false;$after=SchemaStudioMigxListSource::build($helper,$origin,$c,$members);
check($members===[]&&$after['issues']===[],'SS028 001F disabled MIGX clears side channel');

echo 'SS028 ITEMLIST GRAPH PASS'.PHP_EOL;
