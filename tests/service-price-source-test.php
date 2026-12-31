<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/servicepricesource.class.php';
$zone=new DateTimeZone('Europe/Berlin');$now=new DateTimeImmutable('2026-12-24T12:00:00+01:00');
$origin=new modResource(['id'=>501,'pagetitle'=>'Service'],['first'=>'100 RUB','second'=>'200 EUR','hidden'=>'SHOULD_NOT_READ','rows'=>'[]']);
$a=new modResource(['id'=>502,'parent'=>501,'pagetitle'=>'Basic'],['cost'=>'100 RUB','mode'=>'fixed']);
$b=new modResource(['id'=>503,'parent'=>501,'pagetitle'=>'Premium'],['low'=>'200 RUB','high'=>'400 RUB','mode'=>'range']);
$private=new modResource(['id'=>504,'parent'=>501,'privateweb'=>1,'pagetitle'=>'PRIVATE_MARKER'],['cost'=>'1 RUB']);
$mx=new modX();$mx->resources=[$origin,$a,$b,$private];
class SS028PricingHelper extends SchemaStudioResourceHelper {
    public $reads=[];
    public function tvValue(SchemaStudioResourceBase $r,$name,bool $asUrl=false) {
        $this->reads[]=[(int)$r->get('id'),$name];
        return parent::tvValue($r,$name,$asUrl);
    }
}
$helper=new SS028PricingHelper($mx);
$map=function($source,$value,$enabled=true){return ['enabled'=>$enabled,'source'=>$source,'value'=>$value];};
$card=function($mode,$props){return ['mode'=>$mode,'properties'=>$props];};
$ordinary=$card('fixed',['price'=>$map('tv','first'),'minPrice'=>$map('tv','hidden')]);
$s1=['key'=>'a','enabled'=>true,'card'=>$card('fixed',['price'=>$map('tv','first'),'name'=>$map('manual','Basic')])];
$s2=['key'=>'b','enabled'=>true,'card'=>$card('fixed',['price'=>$map('tv','second'),'name'=>$map('manual','Premium')])];
$resources=['list'=>['source'=>'children','value'=>''],'card'=>$card('mapped',['mode'=>$map('tv','mode'),'name'=>$map('field','pagetitle'),'price'=>$map('tv','cost'),'minPrice'=>$map('tv','low'),'maxPrice'=>$map('tv','high')])];
$migx=['list'=>['source'=>'migx','value'=>'rows'],'card'=>$card('mapped',['mode'=>$map('row','mode'),'name'=>$map('row','title'),'price'=>$map('row','price'),'minPrice'=>$map('row','min'),'maxPrice'=>$map('row','max'),'currency'=>$map('row','currency')])];
$config=['mode'=>'ordinary','ordinary'=>$ordinary,'tariffs'=>['source'=>'slots','slots'=>[$s1,$s2],'resources'=>$resources,'migx'=>$migx]];
$build=function($c,$manual=true,$r=null)use($helper,$origin,$zone,$now){return SchemaStudioServicePriceSource::build($helper,$r??$origin,$c,$now,$zone,$manual);};
check(SchemaStudioServicePriceConfig::validate($config)===$config,'SS028 pricing drafts round trip unchanged');
$r=$build($config);check(count($r['offers'])===1&&$r['offers'][0]['price']==='100'&&$helper->reads===[[501,'first']],'SS028 ordinary reads only active mappings');
$c=$config;$c['mode']='none';$helper->reads=[];check($build($c)['offers']===[]&&$helper->reads===[],'SS028 no price mode no data reads');
$c['mode']='tariffs';$helper->reads=[];$r=$build($c);
check(array_column($r['offers'],'price')===['100','200']&&array_column($r['offers'],'name')===['Basic','Premium']&&$helper->reads===[[501,'first'],[501,'second']],'SS028 separate slots same service independent data');
$c['tariffs']['slots'][0]['enabled']=false;$helper->reads=[];check(count($build($c)['offers'])===1&&$helper->reads===[[501,'second']],'SS028 disabled slot no reads');
$c=$config;$c['mode']='tariffs';$c['tariffs']['source']='resources';$helper->reads=[];$r=$build($c);
check(count($r['offers'])===2&&array_column($r['offers'],'name')===['Basic','Premium'],'SS028 resource tariff individual names and ACL');
check($r['offers'][0]['price']==='100'&&$r['offers'][1]['priceSpecification']['minPrice']===200.0,'SS028 resource tariff modes independently resolved');
check(!in_array([502,'low'],$helper->reads,true)&&!in_array([503,'cost'],$helper->reads,true)&&!in_array([504,'cost'],$helper->reads,true),'SS028 inactive/private source values not read');
check(strpos(json_encode($r),'PRIVATE_MARKER')===false,'SS028 private resource not disclosed');
$c['tariffs']['resources']['list']=['source'=>'ids','value'=>'503,502'];
check(array_column($build($c)['offers'],'name')===['Premium','Basic'],'SS028 explicit resource tariff order');
$c=$config;$c['mode']='tariffs';$c['tariffs']['source']='migx';
$rows=[['MIGX_id'=>1,'title'=>'Row A','mode'=>'fixed','price'=>'0','currency'=>'RUB'],['MIGX_id'=>2,'title'=>'Row B','mode'=>'range','min'=>'20','max'=>'40','currency'=>'EUR']];
$origin->tv['rows']=json_encode($rows);$r=$build($c);
check(count($r['offers'])===2&&$r['offers'][0]['price']==='0'&&$r['offers'][1]['priceSpecification']['maxPrice']===40.0,'SS028 MIGX tariff values');
$origin->tv['rows']=json_encode(array_reverse($rows));check(array_column($build($c)['offers'],'name')===['Row B','Row A'],'SS028 MIGX order');
$rows[]=$rows[0];$origin->tv['rows']=json_encode($rows);$r=$build($c);
check(count($r['offers'])===1&&$r['offers'][0]['name']==='Row B','SS028 duplicate row key exclusion');
$origin->tv['rows']='@CODE hidden';check($build($c)['issues']===[['reason'=>'unavailable_tv']],'SS028 literal TV guard');
$origin->tv['rows']=json_encode(array_map(function($i){return ['MIGX_id'=>$i,'title'=>'Row','mode'=>'fixed','price'=>'1 RUB'];},range(1,65)));
check($build($c)['issues']===[['reason'=>'tariff_source_budget']],'SS028 tariff source size fail closed');
check($build($config,true,$private)['issues']===[['reason'=>'excluded_origin']],'SS028 private service origin refused');
$x=$config;$x['tariffs']['resources']['card']['properties']['price']=$map('manual','100');
try{$build($x);throw new RuntimeException('manual resource mapping accepted');}catch(InvalidArgumentException $e){check(true,'SS028 manual cyclic resource mapping rejected even in inactive draft');}
$x=$config;$x['tariffs']['migx']['card']['properties']['currency']=$map('manual','RUB');
try{$build($x);throw new RuntimeException('manual row mapping accepted');}catch(InvalidArgumentException $e){check(true,'SS028 manual MIGX mapping rejected');}
try{$build($config,false);throw new RuntimeException('manual cyclic service slot accepted');}catch(InvalidArgumentException $e){check(true,'SS028 cyclic service cannot share manual slot values');}
$x=$config;$x['ordinary']['properties']['price']=$map('field','password');
try{$build($x);throw new RuntimeException('field accepted');}catch(InvalidArgumentException $e){check(true,'SS028 field allowlist enforced');}
$x=$config;$x['tariffs']['slots'][]=$x['tariffs']['slots'][0];
try{$build($x);throw new RuntimeException('duplicate slot accepted');}catch(InvalidArgumentException $e){check(true,'SS028 duplicate slot identity rejected');}
$x=$config;$x['tariffs']['resources']['list']=['source'=>'ids','value'=>'4294967296'];
try{$build($x);throw new RuntimeException('ID overflow accepted');}catch(InvalidArgumentException $e){check(true,'SS028 source ID bounds');}
$x=$config;$x['mode']='tariffs';$x['tariffs']['source']='migx';$x['tariffs']['migx']=null;
try{$build($x);throw new RuntimeException('missing active source accepted');}catch(InvalidArgumentException $e){check(true,'SS028 active source required');}
$x=$config;$x['ordinary']['properties']['price']=$map('manual','0 RUB');
check($build($x)['offers'][0]['price']==='0','SS028 ordinary manual true zero');
// Actual adapter provenance, without using resolved values or a filtered ordinal.
$c=$config;$c['mode']='tariffs';$c['tariffs']['source']='migx';
$origin->tv['rows']=json_encode([['MIGX_id'=>7,'mode'=>'fixed','price'=>'bad','currency'=>'RUB'],['MIGX_id'=>8,'mode'=>'fixed','price'=>'12','currency'=>'RUB'],['MIGX_id'=>9,'mode'=>'fixed','price'=>'bad','currency'=>'RUB']]);
$r=$build($c);$find=array_values(array_filter($r['issues'],function($i){return ($i['reason']??null)==='invalid_price';}));
check(count($r['offers'])===1&&array_column(array_column($find,'diagnostic_member'),'row')===[1,3],'SS028 001B actual tariff rows survive filtering');
check(($find[1]['diagnostic_member']['resource_id']??null)===501,'SS028 001B tariff row parent');
$origin->tv['rows']=json_encode([['MIGX_id'=>7,'mode'=>'fixed','price'=>'12','currency'=>'RUB'],['MIGX_id'=>7,'mode'=>'fixed','price'=>'12','currency'=>'RUB'],['MIGX_id'=>8,'mode'=>'fixed','price'=>'bad','currency'=>'RUB']]);
$r=$build($c);$find=array_values(array_filter($r['issues'],function($i){return ($i['reason']??null)==='invalid_price';}));
check(count($find)===1&&($find[0]['diagnostic_member']['row']??null)===3,'SS028 001B tariff after duplicate rows retains source index');
$c=$config;$c['mode']='tariffs';$c['tariffs']['source']='slots';$c['tariffs']['slots'][0]['card']['properties']['price']=$map('manual','bad');
$r=$build($c);check(($r['issues'][0]['diagnostic_member']['slot']??null)==='a'&&count($r['offers'])===1,'SS028 001B stable slot identity');
$c=$config;$c['mode']='tariffs';$c['tariffs']['source']='resources';$a->tv['cost']='bad';
$r=$build($c);$find=array_values(array_filter($r['issues'],function($i){return ($i['reason']??null)==='invalid_price';}));
check(count($r['offers'])===1&&count($find)===1&&($find[0]['diagnostic_member']['resource_id']??null)===502,'SS028 001B actual resource tariff attribution with private member excluded');

echo 'SS028 SERVICE PRICE SOURCES PASS'.PHP_EOL;
