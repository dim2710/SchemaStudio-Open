<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/entitybuilder.class.php';

$origin=new modResource(['id'=>100,'pagetitle'=>'Parent'],['cost'=>'9999 EUR']);
$first=new modResource(['id'=>101,'pagetitle'=>'First','description'=>'<p>A</p><p>B</p>'],['cost'=>'0','currency'=>'RUB','image'=>'<img src="/a.png">']);
$second=new modResource(['id'=>102,'pagetitle'=>'Second'],['cost'=>'1500 RUB/м²','currency'=>'RUB']);
$private=new modResource(['id'=>103,'pagetitle'=>'PRIVATE_MARKER','privateweb'=>1]);
$other=new modResource(['id'=>104,'pagetitle'=>'OTHER_MARKER','context_key'=>'other']);
$missing=new modResource(['id'=>105,'pagetitle'=>'No price']);
$mx=new modX();$mx->resources=[$origin,$first,$second,$private,$other,$missing];
$helper=new SchemaStudioResourceHelper($mx);
$instance=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Services','itemType'=>'Service','list'=>['source'=>'ids','value'=>'101,102'],'properties'=>[
    'name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle'],
    'description'=>['enabled'=>true,'source'=>'field','value'=>'description'],
    'url'=>['enabled'=>true,'source'=>'url','value'=>''],
    'image'=>['enabled'=>true,'source'=>'tv','value'=>'image'],
    'offers.price'=>['enabled'=>true,'source'=>'tv','value'=>'cost'],
    'offers.priceCurrency'=>['enabled'=>true,'source'=>'tv','value'=>'currency']
]];
$build=function($item,$cfg=null)use($helper,$origin,$instance){return SchemaStudioEntityBuilder::fromResource($helper,$origin,$item,$cfg??$instance);};
$a=$build($first);$b=$build($second);
check($a['node']['name']==='First'&&$b['node']['name']==='Second','SS028 individual field values');
check($a['node']['offers']['price']==='0'&&$a['node']['offers']['priceCurrency']==='RUB','SS028 zero retained');
check($b['node']['offers']['priceSpecification']['referenceQuantity']['unitCode']==='MTK','SS028 existing unit parser');
check($a['node']['description']==='A B','SS028 reuse HTML text normalization');
check($a['node']['image']==='https://example.test/a.png','SS028 image URL');
check($a['node']['@id']==='https://example.test/101/#service'&&$a['node']['url']==='https://example.test/101/','SS028 legacy service identity');
$renamed=$instance;$renamed['name']='Changed';$renamed['id']=SchemaStudioInstanceConfig::newId();
check($build($first,$renamed)['node']===$a['node'],'SS028 entity identity independent of list name and instance');
check($build($private)['node']===null&&$build($other)['node']===null&&$build($origin)['node']===null,'SS028 excluded resources never built');
check(strpos(json_encode($build($private)),'PRIVATE_MARKER')===false,'SS028 excluded name not disclosed');
$x=$build($missing);check($x['node']['name']==='No price'&&!isset($x['node']['offers']),'SS028 no inherited price or invented zero');
$first->tv['currency']='EUR';$first->tv['cost']='100 RUB';
check(!isset($build($first)['node']['offers']),'SS028 conflicting currency suppresses offer');
$first->tv['currency']='';$first->tv['cost']='100';
check(!isset($build($first)['node']['offers']),'SS028 missing currency suppresses offer');
$x=$instance;$x['enabled']=false;check($build($first,$x)['node']===null,'SS028 disabled instance');
$x=$instance;$x['properties']['name']['enabled']=false;check($build($first,$x)['node']===null,'SS028 missing required name');
$x=$instance;$x['properties']['name']['source']='manual';
try{$build($first,$x);throw new RuntimeException('manual accepted');}catch(InvalidArgumentException $e){check(true,'SS028 manual source rejected');}
$x=$instance;$x['properties']['name']['value']='password';
try{$build($first,$x);throw new RuntimeException('field accepted');}catch(InvalidArgumentException $e){check(true,'SS028 field allowlist retained');}
$values=function($type,$raw)use($helper){return SchemaStudioEntityBuilder::fromValues($helper,$type,'https://example.test/entity/#'.strtolower($type),$raw);};
$p=$values('Product',['name'=>'Widget','brand'=>'Maker','gtin'=>'4006381333931']);
check($p['node']['brand']===['@type'=>'Brand','name'=>'Maker']&&$p['node']['gtin']==='4006381333931','SS028 nested Brand and GTIN');
check(!isset($values('Product',['name'=>'Widget','gtin'=>'4006381333932'])['node']['gtin']),'SS028 invalid GTIN omitted');
$p=$values('Person',['name'=>'Ada','sameAs'=>"https://example.test/profile\njavascript:bad\nhttps://example.test/profile",'knowsAbout'=>"PHP\nMODX",'email'=>'bad']);
check($p['node']['sameAs']===['https://example.test/profile']&&$p['node']['knowsAbout']===['PHP','MODX']&&!isset($p['node']['email']),'SS028 lists validated individually');
check(in_array(['property'=>'sameAs','reason'=>'partial'],$p['issues'],true),'SS028 partial list diagnostic');
check($values('Person',['alternateName'=>'A'])['node']===null,'SS028 Person name requirement');
check($values('ImageObject',['contentUrl'=>'/photo.jpg'])['node']['contentUrl']==='https://example.test/photo.jpg','SS028 image object without name');
check($values('ImageObject',['name'=>'Photo'])['node']===null,'SS028 required content URL');
$s=$values('SoftwareApplication',['name'=>'Addon','offers.price'=>'0','offers.priceCurrency'=>'RUB']);
check($s['node']['offers']['price']==='0'&&!isset($s['node']['aggregateRating'],$s['node']['review']),'SS028 free app without invented ratings');
$c=$values('CreativeWork',['name'=>'Project','datePublished'=>'2024-02-29','dateModified'=>'2025-02-29']);
check($c['node']['datePublished']==='2024-02-29'&&!isset($c['node']['dateModified']),'SS028 real calendar dates');
check($values('CreativeWork',['name'=>'Project','datePublished'=>'2024-05-01T10:20:30+02:00'])['node']['datePublished']==='2024-05-01T10:20:30+02:00','SS028 explicit timezone');
check(!isset($values('CreativeWork',['name'=>'Project','datePublished'=>'2024-05-01T25:00:00Z'])['node']['datePublished']),'SS028 invalid hour');
check($values('Service',['name'=>'&#91;&#91;secret&#93;&#93;'])['node']===null,'SS028 decoded MODX tag rejected');
check(!isset($values('Service',['name'=>'S','url'=>'javascript:alert(1)'])['node']['url']),'SS028 non HTTP scheme omitted');
check(!isset($values('Person',['name'=>'P','sameAs'=>array_fill(0,33,'https://example.test/')])['node']['sameAs']),'SS028 bounded multi-value input');
try{$values('Person',['name'=>'P','offers.price'=>'1']);throw new RuntimeException('wrong type accepted');}catch(InvalidArgumentException $e){check(true,'SS028 unknown cross-type property rejected');}
$p=$values('Product',['name'=>'Widget','offers.price'=>'100 RUB','offers.availability'=>'InStock']);
check(($p['node']['offers']['availability']??null)==='https://schema.org/InStock','SS028 Product availability valid enum');
$p=$values('Product',['name'=>'Widget','offers.price'=>'100 RUB','offers.availability'=>'https://example.test/invalid']);
check(isset($p['node']['offers'])&&!isset($p['node']['offers']['availability']),'SS028 invalid availability does not invent or suppress valid price');
check(!isset($values('Product',['name'=>'Widget','offers.availability'=>'InStock'])['node']['offers']),'SS028 availability alone does not invent Offer');
echo 'SS028 ENTITY BUILDER PASS' .PHP_EOL;
