<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/graph-fixture.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/extendedgraph.class.php';
$mx=new modX();
$origin=new modResource(['id'=>901,'pagetitle'=>'Local specialist'],['job'=>'Engineer']);
$other=new modResource(['id'=>911,'pagetitle'=>'Other specialist'],['job'=>'Designer']);
$child=new modResource(['id'=>902,'parent'=>901,'pagetitle'=>'Service A']);
$child2=new modResource(['id'=>903,'parent'=>901,'pagetitle'=>'Application A']);
$child3=new modResource(['id'=>904,'parent'=>901,'pagetitle'=>'Product A']);
$child4=new modResource(['id'=>905,'parent'=>901,'pagetitle'=>'Project A']);
$child5=new modResource(['id'=>906,'parent'=>901,'pagetitle'=>'Employee A']);
$child6=new modResource(['id'=>907,'parent'=>901,'pagetitle'=>'Photo A'],['image'=>'https://example.test/photo.jpg']);
$hidden=new modResource(['id'=>908,'parent'=>901,'pagetitle'=>'Hidden','privateweb'=>1]);
$mx->resources=[$origin,$other,$child,$child2,$child3,$child4,$child5,$child6,$hidden];
$helper=new SchemaStudioResourceHelper($mx);$url='https://example.test/901/';
$map=static function($s,$v){return ['enabled'=>true,'source'=>$s,'value'=>$v];};
$legacy=SchemaStudioTemplateConfig::emptyConfig();$legacy['enabled']=true;$legacy['mainEntity']='none';
foreach(['WebPage','ServicePage'] as $type){$legacy['blocks'][$type]=['enabled'=>true,'properties'=>[]];foreach(SchemaStudioTemplateConfig::manifest()[$type]['properties'] as $k=>$p)$legacy['blocks'][$type]['properties'][$k]=$p['default'];}
$legacy=SchemaStudioTemplateConfig::validate($legacy,true);
$global=SchemaStudioGlobalConfig::defaults();$global['enabled']=true;$global['base']=$url;$global['organization']['enabled']=true;$global['organization']['name']='Employer';$global['links']['provider']='organization';
$global=SchemaStudioGlobalEnvelope::withPerson($global,['enabled'=>true,'properties'=>['name'=>$map('manual','Global owner')]]);
$profile=['context'=>'web','config'=>$global,'settings'=>['site_url'=>$url,'site_name'=>'Company','cultureKey'=>'en']];
$makeList=static function($t,$id,$ids,$properties) {return ['id'=>'i-'.str_repeat($id,32),'type'=>'ItemList','enabled'=>true,'name'=>$t,'itemType'=>$t,'list'=>['source'=>'ids','value'=>$ids],'properties'=>$properties];};
$instances=[];
foreach(['Service'=>'902,908','SoftwareApplication'=>'903','Product'=>'904','CreativeWork'=>'905','Person'=>'906','ImageObject'=>'907'] as $type=>$ids){$instances[]=$makeList($type,(string)(count($instances)+1),$ids,$type==='ImageObject'?['contentUrl'=>$map('tv','image')]:['name'=>$map('field','pagetitle')]);}
$ext=SchemaStudioExtensionConfig::emptyConfig();
$ext['singletons']['Person']=['enabled'=>true,'properties'=>['name'=>$map('field','pagetitle'),'jobTitle'=>$map('tv','job')]];
$ext['singletons']['Product']=['enabled'=>true,'properties'=>['name'=>$map('manual','Main Product'),'image'=>$map('manual','https://example.test/existing.jpg')]];
$ext['singletons']['SoftwareApplication']=['enabled'=>true,'properties'=>['name'=>$map('manual','Main App')]];
$ext['singletons']['CreativeWork']=['enabled'=>true,'properties'=>['name'=>$map('manual','Main Project')]];
$ext['page']=['type'=>'ProfilePage','mainEntity'=>'PagePerson'];
$link=static function($i,$p,$to)use($instances){return ['from'=>'instance:'.$instances[$i]['id'],'property'=>'member.'.$p,'to'=>$to];};
$ext['relations']=[
 ['from'=>'PagePerson','property'=>'worksFor','to'=>'Organization'],
 ['from'=>'ServicePage','property'=>'provider','to'=>'PagePerson'],
 ['from'=>'SoftwareApplication','property'=>'creator','to'=>'PagePerson'],
 $link(0,'provider','PagePerson'),$link(0,'isRelatedTo','Product'),
 $link(1,'creator','PagePerson'),$link(1,'publisher','Organization'),
 $link(2,'manufacturer','Organization'),$link(2,'isRelatedTo','ServicePage'),
 $link(3,'about','ServicePage'),$link(3,'author','PagePerson'),
 $link(4,'worksFor','Organization'),$link(5,'image','Product'),$link(5,'creator','PagePerson')];
// Image-specific assertions also use a separate fixture.
$c=SchemaStudioConfigEnvelope::withExtension(SchemaStudioConfigEnvelope::addInstances($legacy,$instances),$ext);
$now=new DateTimeImmutable('2026-12-29T12:00:00Z');$zone=new DateTimeZone('UTC');
$build=static function($cfg,$r=null,$g=null)use($mx,$helper,$origin,$profile,$now,$zone){return SchemaStudioExtendedGraph::buildCandidate($mx,$helper,$r??$origin,$cfg,$now,$zone,$g??$profile);};
$find=static function($r,$id){foreach($r['graph'] as $n)if(($n['@id']??null)===$id)return $n;return [];};
$ref=static function($id){return ['@id'=>$id];};
$local=$url.'#page-person';$globalId=$url.'#person';$org=$url.'#organization';$svc=$url.'#service';$product=$url.'#product';
$member=static function($id,$t){return 'https://example.test/'.$id.'/#'.strtolower($t);};
$r=$build($c);
check($find($r,$local)['name']==='Local specialist'&&$find($r,$local)['jobTitle']==='Engineer','page Person resource field and TV');
check($find($r,$globalId)['name']==='Global owner','global Person retained at identical base URL');
check($find($r,$url.'#webpage')['mainEntity']===$ref($local)&&$find($r,$url.'#webpage')['@type']==='ProfilePage','explicit profile subject');
check($find($r,$local)['worksFor']===$ref($org),'local employer');
check($find($r,$svc)['provider']===$ref($local),'local service provider wins only over automatic global provider');
check($find($r,$member(902,'Service'))['provider']===$ref($local),'list service local provider');
check($find($r,$member(908,'Service'))===[],'private service excluded');
check($find($r,$product)['isRelatedTo']===[$ref($member(902,'Service'))],'product related service exact public members');
check($find($r,$member(903,'SoftwareApplication'))['creator']===$ref($local)&&$find($r,$member(903,'SoftwareApplication'))['publisher']===$ref($org),'application independent roles');
check($find($r,$url.'#softwareapplication')['creator']===$ref($local),'standalone application local creator');
check($find($r,$member(904,'Product'))['manufacturer']===$ref($org)&&$find($r,$svc)['isRelatedTo']===[$ref($member(904,'Product'))],'product manufacturer and related service');
check($find($r,$member(905,'CreativeWork'))['about']===$ref($svc)&&$find($r,$member(905,'CreativeWork'))['author']===$ref($local),'project about and author independent');
check($find($r,$member(906,'Person'))['worksFor']===$ref($org),'team member employer');
$x=$c;$x['instances']=[$instances[5]];$x['extension']['relations']=array_slice($ext['relations'],-2);$r=$build($x);
check($find($r,$product)['image']===['https://example.test/existing.jpg',$ref($member(907,'ImageObject'))],'image list append preserves existing URL');
check($find($r,$member(907,'ImageObject'))['creator']===$ref($local),'image creator local Person');
$x=$c;$x['extension']['singletons']['Person']['enabled']=false;$r=$build($x);
check($find($r,$local)===[]&&$find($r,$globalId)['name']==='Global owner','disable local does not disable global');
check(!isset($find($r,$member(902,'Service'))['provider'])&&!isset($find($r,$svc)['provider']),'missing local provider never substitutes global');
check(!isset($find($r,$member(903,'SoftwareApplication'))['creator'])&&$find($r,$member(903,'SoftwareApplication'))['publisher']===$ref($org),'unavailable role does not affect valid independent role');
check($find($r,$url.'#webpage')['@type']==='WebPage'&&!isset($find($r,$url.'#webpage')['mainEntity']),'missing profile subject diagnostic fallback');
$r=$build($c,$other);check($find($r,'https://example.test/911/#page-person')['name']==='Other specialist'&&$find($r,$local)===[],'second resource distinct local identity');
$x=$c;$x['extension']['relations'][]=$link(0,'provider','Person');$r=$build($x);check(!isset($find($r,$member(902,'Service'))['provider'])&&in_array('relation_conflict',array_column($r['issues'],'reason'),true),'competing explicit providers fail closed');
$x=$c;$x['instances'][0]['enabled']=false;$r=$build($x);check(!isset($find($r,$product)['isRelatedTo']),'disabled list no dangling related members');
$x=$c;$x['extension']['relations']=array_values(array_filter($ext['relations'],static function($r){return strpos($r['property'],'member.')!==0;}));$r=$build($x);check($find($r,$member(902,'Service'))['provider']===$ref($org),'legacy provider behavior unchanged without explicit member role');
$x=$c;$x['extension']['relations']=[['from'=>'instance:'.$instances[0]['id'],'property'=>'provider','to'=>'Person']];$r=$build($x);check($find($r,$member(902,'Service'))['provider']===$ref($org),'old imported list relation not silently activated');
foreach([['from'=>'instance:'.$instances[0]['id'],'property'=>'member.creator','to'=>'Person'],['from'=>'instance:'.$instances[2]['id'],'property'=>'member.manufacturer','to'=>'PagePerson'],['from'=>'Product','property'=>'member.provider','to'=>'PagePerson'],['from'=>'instance:'.$instances[0]['id'],'property'=>'member.provider','to'=>'https://example.test/#person']] as $bad){$x=$c;$x['extension']['relations'][]=$bad;$rejected=false;try{SchemaStudioConfigEnvelope::validate($x);}catch(InvalidArgumentException $e){$rejected=true;}check($rejected,'reject forged member role/target');}
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($c))===$c,'new contracts JSON round trip');
foreach(['resource','template'] as $scope)check(SchemaStudioConfigEnvelope::unpack(json_encode(SchemaStudioConfigEnvelope::pack($c,$scope)),$scope)===$c,'new contract transfer '.$scope);
$x=$c;$x['extension']['relations'][1]=['from'=>'ServicePage','property'=>'page.provider','to'=>'Person'];$r=$build($x);
check($find($r,$svc)['provider']===$ref($globalId),'explicit global Person overrides automatic organization provider');
echo "UI CONTEXTUAL RELATIONS PASS\n";
