<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/singletongraph.class.php';
$origin=new modResource(['id'=>601,'pagetitle'=>'Application'],['price'=>'0 RUB','version'=>'2.8']);
$mx=new modX();$mx->resources=[$origin];$helper=new SchemaStudioResourceHelper($mx);
$url='https://example.test/601/';$pageId=$url.'#webpage';$personId='https://example.test/#person';
$org='https://example.test/#organization';$appId=$url.'#softwareapplication';$serviceId=$url.'#service';
$legacy=[['@type'=>'WebPage','@id'=>$pageId,'name'=>'Page','mainEntity'=>['@id'=>$serviceId],'isPartOf'=>['@id'=>'https://example.test/#website']],
    ['@type'=>'Service','@id'=>$serviceId,'name'=>'Service'],['@type'=>'Organization','@id'=>$org,'name'=>'Company']];
$map=function($s,$v,$e=true){return ['enabled'=>$e,'source'=>$s,'value'=>$v];};
$app=['enabled'=>true,'properties'=>['name'=>$map('field','pagetitle'),'softwareVersion'=>$map('tv','version'),'offers.price'=>$map('tv','price'),'url'=>$map('url',''),'operatingSystem'=>$map('manual','Linux')]];
$person=['context'=>'web','base'=>'https://example.test/','block'=>['enabled'=>true,'properties'=>['name'=>$map('manual','Alex Example'),'sameAs'=>$map('manual',"https://example.test/profile\nhttps://example.test/other"),'jobTitle'=>$map('manual','',false)]]];
$build=function($blocks=[],$page=null,$profile=null,$rel=[],$base=null)use($helper,$origin,$legacy){return SchemaStudioSingletonGraph::build($helper,$origin,$base??$legacy,$blocks,$page,$profile,$rel);};
$find=function($r,$id){foreach($r['graph'] as $n)if($n['@id']===$id)return $n;return null;};
check($build()['graph']===$legacy,'SS028 no extension leaves legacy graph identical');
$r=$build(['SoftwareApplication'=>$app]);
check($find($r,$appId)['name']==='Application'&&$find($r,$appId)['softwareVersion']==='2.8','SS028 singleton mapped values');
check($find($r,$appId)['offers']['price']==='0'&&!isset($find($r,$appId)['aggregateRating']),'SS028 actual free app no fake ratings');
check($find($r,$pageId)===$legacy[0],'SS028 no automatic application priority');
$paid=$app;$paid['properties']['offers.price']=$map('manual','500 RUB');
check($find($build(['SoftwareApplication'=>$paid]),$appId)['offers']['price']==='500','SS028 paid application');
$missing=$app;$missing['properties']['offers.price']=$map('tv','missing');
check(!isset($find($build(['SoftwareApplication'=>$missing]),$appId)['offers']),'SS028 absent price not zero');
$disabled=$app;$disabled['enabled']=false;check($build(['SoftwareApplication'=>$disabled])['graph']===$legacy,'SS028 disabled singleton');
foreach(['Product','CreativeWork'] as $type){
    $b=['enabled'=>true,'properties'=>['name'=>$map('manual',$type)]];
    check($find($build([$type=>$b]),$url.'#'.strtolower($type))['@type']===$type,'SS028 reuse singleton '.$type);
}
$r=$build([],null,$person);$p=$find($r,$personId);
check($p['name']==='Alex Example'&&count($p['sameAs'])===2&&!isset($p['jobTitle']),'SS028 global person without invented employer');
check($find($r,$pageId)===$legacy[0]&&!isset($find($r,$serviceId)['provider']),'SS028 global person no automatic links');
$x=$person;$x['context']='other';check($find($build([],null,$x),$personId)===null,'SS028 global context isolation');
$x=$person;$x['block']['properties']['name']=$map('tv','private');
try{$build([],null,$x);throw new RuntimeException('TV accepted');}catch(InvalidArgumentException $e){check(true,'SS028 no arbitrary resource TV in global Person');}
$x=$person;$x['block']['properties']['image']=$map('manual','relative.jpg');
check(!isset($find($build([],null,$x),$personId)['image']),'SS028 no context-dependent global URL');
foreach(['WebPage','AboutPage','ContactPage','CollectionPage','ItemPage'] as $type) {
    $r=$build([],['type'=>$type,'mainEntity'=>null]);$n=$find($r,$pageId);
    check($n['@type']===$type&&$n['mainEntity']===$legacy[0]['mainEntity']&&$n['isPartOf']===$legacy[0]['isPartOf'],'SS028 page subtype '.$type.' same identity');
}
$r=$build(['SoftwareApplication'=>$app],['type'=>'ItemPage','mainEntity'=>$appId]);
check($find($r,$pageId)['mainEntity']===['@id'=>$appId],'SS028 explicit application mainEntity');
$r=$build([],['type'=>'ProfilePage','mainEntity'=>$personId],$person);
check($find($r,$pageId)['@type']==='ProfilePage'&&$find($r,$pageId)['mainEntity']===['@id'=>$personId],'SS028 profile subject Person');
$r=$build([],['type'=>'ProfilePage','mainEntity'=>$org]);
check($find($r,$pageId)['@type']==='ProfilePage','SS028 organization profile');
$r=$build([],['type'=>'ProfilePage','mainEntity'=>$serviceId]);
check($find($r,$pageId)['@type']==='WebPage'&&in_array('profile_subject_required',array_column($r['issues'],'reason'),true),'SS028 invalid profile fallback');
$r=$build([],['type'=>'ContactPage','mainEntity'=>'none']);
check(!isset($find($r,$pageId)['mainEntity']),'SS028 explicit no mainEntity');
$r=$build([],['type'=>'AboutPage','mainEntity'=>$appId]);
check(!isset($find($r,$pageId)['mainEntity']),'SS028 missing target no dangling reference');
$r=$build([],['type'=>'AboutPage','mainEntity'=>null],null,[],[$legacy[1]]);
check(count($r['graph'])===1&&$r['issues'][0]['reason']==='page_unavailable','SS028 no fabricated page');
$rel=[['from'=>$appId,'property'=>'author','to'=>$personId],['from'=>$personId,'property'=>'worksFor','to'=>$org],
    ['from'=>$serviceId,'property'=>'provider','to'=>$personId]];
$r=$build(['SoftwareApplication'=>$app],null,$person,$rel);
check($find($r,$appId)['author']===['@id'=>$personId]&&$find($r,$personId)['worksFor']===['@id'=>$org]&&$find($r,$serviceId)['provider']===['@id'=>$personId],'SS028 explicit typed relationships');
$r=$build(['SoftwareApplication'=>$app],null,$person,[['from'=>$personId,'property'=>'worksFor','to'=>$appId]]);
check(!isset($find($r,$personId)['worksFor']),'SS028 reject incompatible employer');
$r=$build(['SoftwareApplication'=>$app],null,$person,[['from'=>$appId,'property'=>'author','to'=>$org],['from'=>$appId,'property'=>'author','to'=>$personId]]);
check(!isset($find($r,$appId)['author'])&&$r['issues'][0]['reason']==='relation_conflict','SS028 competing relations not order dependent');
$base=$legacy;$base[1]['provider']=['@id'=>$org];
$r=$build([],null,$person,[['from'=>$serviceId,'property'=>'provider','to'=>$personId]],$base);
check($find($r,$serviceId)['provider']===['@id'=>$org]&&in_array('existing_relation_conflict',array_column($r['issues'],'reason'),true),'SS028 legacy relation not silently overwritten');
$base=$legacy;$base[]=['@type'=>'SoftwareApplication','@id'=>$appId,'name'=>'Existing'];
$r=$build(['SoftwareApplication'=>$app],null,null,[],$base);
check($r['graph']===$base&&in_array('identity_collision',array_column($r['issues'],'reason'),true),'SS028 singleton collision no duplication');
$x=$app;$x['properties']['name']=$map('field','password');
try{$build(['SoftwareApplication'=>$x]);throw new RuntimeException('field accepted');}catch(InvalidArgumentException $e){check(true,'SS028 field allowlist');}
$private=new modResource(['id'=>602,'privateweb'=>1]);
check(SchemaStudioSingletonGraph::build($helper,$private,$legacy,['SoftwareApplication'=>$app])['graph']===[],'SS028 private origin rejected');
echo 'SS028 SINGLETON GRAPH PASS'.PHP_EOL;
