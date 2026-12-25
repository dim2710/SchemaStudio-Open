<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/reviewsource.class.php';
$origin=new modResource(['id'=>801,'pagetitle'=>'Service'],['avg'=>'4.5','count'=>'20','low'=>'1','high'=>'5']);
$a=new modResource(['id'=>802,'parent'=>801,'pagetitle'=>'Alice','description'=>'First'],['score'=>'5','low'=>'1','high'=>'5']);
$b=new modResource(['id'=>803,'parent'=>801,'pagetitle'=>'Bob','description'=>'Second'],['score'=>'3','low'=>'1','high'=>'5']);
$p=new modResource(['id'=>804,'parent'=>801,'privateweb'=>1,'pagetitle'=>'PRIVATE_MARKER'],['score'=>'1','low'=>'1','high'=>'5']);
$mx=new modX();$mx->resources=[$origin,$a,$b,$p];$helper=new SchemaStudioResourceHelper($mx);
$subject='https://example.test/801/#service';$base=[['@type'=>'Service','@id'=>$subject,'name'=>'Service']];
$m=function($s,$v){return ['enabled'=>true,'source'=>$s,'value'=>$v];};
$c=['enabled'=>true,'list'=>['source'=>'ids','value'=>'802,803'],'properties'=>[
'authorName'=>$m('field','pagetitle'),'body'=>$m('field','description'),'ratingValue'=>$m('tv','score'),'worstRating'=>$m('tv','low'),'bestRating'=>$m('tv','high')],
'aggregate'=>['mode'=>'calculated','properties'=>[]]];
$e=function($config,$eligible=['resource-802','resource-803'],$visible=['resource-803'],$complete=true,$agg=true)use($subject){
return ['origin'=>801,'context'=>'web','subject'=>$subject,'digest'=>SchemaStudioReviewSource::digest($config),'eligible'=>$eligible,'visible'=>$visible,'complete'=>$complete,'aggregateVisible'=>$agg];};
$build=function($config,$ev=null)use($helper,$origin,$base,$subject){return SchemaStudioReviewSource::build($helper,$origin,$base,$subject,$config,$ev);};
check($build($c)['issues']===[['reason'=>'review_visibility_unconfirmed']],'SS028 absent evidence fails closed');
$r=$build($c,$e($c));check($r['generated']===1&&$r['graph'][1]['author']['name']==='Bob'&&$r['graph'][0]['aggregateRating']['ratingValue']===4.0,'SS028 visible subset complete real ratings');
$r=$build($c,$e($c,['resource-802','resource-803'],['resource-803','resource-802']));
check($r['graph'][1]['author']['name']==='Bob'&&$r['graph'][2]['author']['name']==='Alice','SS028 renderer order');
check(!$build($c,$e($c,['resource-803'],['resource-803']))['aggregateGenerated'],'SS028 incomplete membership not aggregate');
check(!$build($c,$e($c,['resource-802','resource-803'],['resource-803'],false))['aggregateGenerated'],'SS028 explicit incomplete population');
$r=$build($c,$e($c,['resource-802','resource-803'],['resource-803'],true,false));
check($r['generated']===1&&!$r['aggregateGenerated'],'SS028 hidden aggregate suppressed');
$x=$c;$x['list']['value']='802,803,804';$r=$build($x,$e($x,['resource-802','resource-803','resource-804'],['resource-804','resource-802']));
check($r['generated']===1&&!$r['aggregateGenerated']&&strpos(json_encode($r),'PRIVATE_MARKER')===false,'SS028 ACL overrides evidence');
$v=$e($c);$v['context']='other';check($build($c,$v)['graph']===$base,'SS028 evidence context binding');
$v=$e($c);$v['subject']='https://example.test/#other';check($build($c,$v)['graph']===$base,'SS028 evidence subject binding');
$v=$e($c);$v['digest']=str_repeat('0',64);check($build($c,$v)['graph']===$base,'SS028 evidence config binding');
$v=$e($c);$v['visible']=['resource-803','resource-803'];check($build($c,$v)['graph']===$base,'SS028 duplicate evidence rejected');
$x=$c;$x['properties']['body']=$m('manual','Shared');
try{$build($x);throw new RuntimeException('manual accepted');}catch(InvalidArgumentException $ex){check(true,'SS028 no shared manual review values');}
$x=$c;$x['properties']['authorName']=$m('field','password');
try{$build($x);throw new RuntimeException('field accepted');}catch(InvalidArgumentException $ex){check(true,'SS028 field allowlist');}
$x=$c;$x['list']=['source'=>'migx','value'=>'rows'];$x['properties']=['authorName'=>$m('row','author'),'body'=>$m('row','text'),'ratingValue'=>$m('row','score'),'worstRating'=>$m('row','low'),'bestRating'=>$m('row','high')];
$rows=[['MIGX_id'=>1,'author'=>'First','text'=>'A','score'=>'5','low'=>'1','high'=>'5'],['MIGX_id'=>2,'author'=>'Second','text'=>'B','score'=>'','low'=>'1','high'=>'5']];
$origin->tv['rows']=json_encode($rows);$k1=SchemaStudioReviewSource::rowKey($x['list'],'1');$k2=SchemaStudioReviewSource::rowKey($x['list'],'2');
$r=$build($x,$e($x,[$k1,$k2],[$k2,$k1]));
check($r['generated']===2&&$r['graph'][0]['aggregateRating']['reviewCount']===2&&$r['graph'][0]['aggregateRating']['ratingCount']===1&&!isset($r['graph'][1]['reviewRating']),'SS028 MIGX text-only and numeric reviews');
$rows[]=$rows[0];$origin->tv['rows']=json_encode($rows);
check(!$build($x,$e($x,[$k1,$k2],[$k2,$k1]))['aggregateGenerated'],'SS028 duplicate MIGX prevents complete aggregate');
$origin->tv['rows']='@CODE hidden';
check($build($x,$e($x,[$k1,$k2],[$k2,$k1]))['generated']===0,'SS028 denied literal TV');
$x=$c;$x['list']=null;$x['properties']=[];$x['aggregate']=['mode'=>'authoritative','properties'=>['ratingValue'=>$m('tv','avg'),'ratingCount'=>$m('tv','count'),'worstRating'=>$m('tv','low'),'bestRating'=>$m('tv','high')]];
$r=$build($x,$e($x,[],[]));check($r['aggregateGenerated']&&$r['graph'][0]['aggregateRating']['ratingCount']===20,'SS028 authoritative independent origin TV');
check(!$build($x,$e($x,[],[],true,false))['aggregateGenerated'],'SS028 authoritative visibility required');
$origin->tv['count']='';check(!$build($x,$e($x,[],[]))['aggregateGenerated'],'SS028 missing count not invented');
$x=$c;$x['list']=['source'=>'migx','value'=>'rows'];$x['properties']=['authorName'=>$m('row','author'),'body'=>$m('row','text'),'ratingValue'=>$m('row','score'),'worstRating'=>$m('row','low'),'bestRating'=>$m('row','high'),'datePublished'=>$m('row','date')];
$origin->tv['rows']=json_encode([['MIGX_id'=>1,'author'=>'First','text'=>'A','score'=>'5','low'=>'1','high'=>'5'],['MIGX_id'=>2,'author'=>'','text'=>'B','score'=>'5','low'=>'1','high'=>'5'],['MIGX_id'=>3,'author'=>'Third','text'=>'C','score'=>'4','low'=>'1','high'=>'5','date'=>'bad']]);
$k1=SchemaStudioReviewSource::rowKey($x['list'],'1');$k2=SchemaStudioReviewSource::rowKey($x['list'],'2');$k3=SchemaStudioReviewSource::rowKey($x['list'],'3');
$r=$build($x,$e($x,[$k1,$k2,$k3],[$k3,$k2,$k1]));$by=array_column($r['issues'],null,'reason');
check(($by['invalid_review_date']['diagnostic_member']['row']??null)===3&&($by['invalid_review_values']['diagnostic_member']['row']??null)===2,'SS028 001B review renderer order maps to actual rows');
$r=$build($x,$e($x,[$k1,$k2,$k3],[$k3]));$by=array_column($r['issues'],null,'reason');
check(isset($by['invalid_review_values'])&&!isset($by['invalid_review_values']['diagnostic_member']),'SS028 001B hidden aggregate member has no attributable identity');
check(($by['invalid_review_date']['diagnostic_member']['resource_id']??null)===801,'SS028 001B review parent exact');
check(!isset($build($x)['issues'][0]['diagnostic_member']),'SS028 001B absent evidence no member provenance');
$b->tv['score']='bad';$r=$build($c,$e($c));$by=array_column($r['issues'],null,'reason');
check(($by['invalid_review_values']['diagnostic_member']['resource_id']??null)===803,'SS028 001B actual visible resource review attribution');

$x=$c;$x['list']=null;$x['properties']=[];$x['aggregate']=['mode'=>'authoritative','properties'=>['ratingValue'=>$m('tv','avg'),'ratingCount'=>$m('tv','count'),'worstRating'=>$m('tv','low'),'bestRating'=>$m('tv','high')]];
$origin->tv['avg']='4.5';$origin->tv['count']='PRIVATE-AGGREGATE-MARKER';$origin->tv['low']='1';$origin->tv['high']='5';
$r=$build($x,$e($x,[],[]));$a=$r['issues'][0]??[];
check(!$r['aggregateGenerated']&&($a['property']??null)==='ratingCount'&&($a['diagnostic_member']??null)===['kind'=>'aggregate','resource_id'=>801]&&strpos(json_encode($r),'PRIVATE-AGGREGATE-MARKER')===false,'SS028 001C actual authoritative aggregate source provenance');
$r=$build($x,$e($x,[],[],true,false));
check($r['issues']===[['reason'=>'aggregate_visibility_unconfirmed']],'SS028 001C hidden aggregate no property or member attribution');
check($build($x)['issues']===[['reason'=>'review_visibility_unconfirmed']],'SS028 001C absent evidence no aggregate field disclosure');
$origin->tv['count']='20';$r=$build($x,$e($x,[],[]));check($r['aggregateGenerated']&&$r['issues']===[],'SS028 001C valid aggregate unchanged');

echo 'SS028 REVIEW SOURCE PASS'.PHP_EOL;
