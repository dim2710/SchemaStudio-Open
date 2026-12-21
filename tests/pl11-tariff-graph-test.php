<?php
require_once __DIR__.'/../schemastudio/model/schemastudio/config/templateconfig.class.php';
require_once __DIR__.'/../schemastudio/model/schemastudio/config/templategraph.class.php';

class Pl11Resource {
    public $tv=array(); private $data;
    public function __construct($id){$this->data=['id'=>$id,'pagetitle'=>'Service '.$id,'description'=>'description','context_key'=>'web','published'=>1,'deleted'=>0];}
    public function get($key){return $this->data[$key]??null;}
}
class Pl11Helper {
    private $child;
    public function __construct($child){$this->child=$child;}
    public function makeUrl($id){return 'https://example.test/'.$id;}
    public function tvValue($r,$name){return $r->tv[$name]??null;}
    public function cleanText($v){return trim((string)$v);}
    public function normalizeUrl($v){return $v;}
    public function candidateResources($ids,$parents,$context,&$truncated){return [[2,$this->child]];}
    public function isPublic($r,$context=null){return true;}
}
class Pl11Diagnostics {
    public $rows=[];
    public function __call($method,$args){$this->rows[]=[$method,$args[0],$args[1]];}
}
function ck($ok,$msg){if(!$ok){fwrite(STDERR,"FAIL ".$msg.PHP_EOL);exit(1);}echo "PASS ".$msg.PHP_EOL;}
function prop11($source,$value,$enabled=true){return ['source'=>$source,'value'=>$value,'enabled'=>$enabled];}
function reject11($config){try{SchemaStudioTemplateConfig::validate($config,true);return false;}catch(InvalidArgumentException $e){return true;}}
function graph11($cfg,$r,$h,&$d=null,$preview=false){$d=new Pl11Diagnostics();$g=(new SchemaStudioTemplateGraph(null,$h,$d,$preview))->build($r,$cfg);$out=[];foreach($g['graph'] as $n)$out[$n['@type']]=$n;return $out;}
$defs=SchemaStudioTemplateConfig::manifest();
foreach(['Breadcrumbs','FAQPage','RelatedServices','CompanyServices'] as $block)foreach($defs[$block]['properties'] as $key=>$prop)if($key!=='listName')ck(!in_array('manual',$prop['sources'],true),'no item manual '.$block.'.'.$key);
foreach(['offers.price','offers.priceCurrency','offers.unitCode','offers.quantity'] as $key)ck(in_array('manual',$defs['ServicePage']['properties'][$key]['sources'],true),'singleton manual '.$key);
$cfg=['version'=>'2.0','enabled'=>true,'blocks'=>[]];
foreach(['WebPage','ServicePage','RelatedServices','CompanyServices'] as $name){
    $block=['enabled'=>true,'properties'=>[]];
    foreach($defs[$name]['properties'] as $key=>$prop)$block['properties'][$key]=$prop['default'];
    if($defs[$name]['list']===true)$block['list']=['source'=>'children','value'=>''];
    if($name!=='WebPage'){
        $block['properties']['offers.price']=prop11('tv','price');
        $block['properties']['offers.priceCurrency']['enabled']=false;
    }
    $cfg['blocks'][$name]=$block;
}
ck(SchemaStudioTemplateConfig::validate($cfg,true)['enabled'],'strict config with compound sources');
$r=new Pl11Resource(1);$child=new Pl11Resource(2);$h=new Pl11Helper($child);
$r->tv=['price'=>'1500 руб./м²'];$child->tv=['price'=>'3000 руб. за 10 шт.'];
$g=graph11($cfg,$r,$h);
$p=$g['Service']['offers']['priceSpecification']??[];
ck(($p['price']??null)==='1500'&&($p['referenceQuantity']['unitCode']??null)==='MTK'&&!isset($g['Service']['offers']['price']),'singleton unit tariff, no misleading Offer.price');
$p=$g['OfferCatalog']['itemListElement'][0]??[];
ck(($p['priceSpecification']['referenceQuantity']['value']??null)===10.0&&($p['priceSpecification']['price']??null)==='3000'&&!isset($p['price'],$p['itemOffered']['offers']),'catalog amount for ten items');
$p=$g['ItemList']['itemListElement'][0]['item']['offers']['priceSpecification']??[];
ck(($p['referenceQuantity']['unitCode']??null)==='H87'&&($p['price']??null)==='3000','related list tariff');
$zero=$cfg;$zero['blocks']['ServicePage']['properties']['offers.priceCurrency']=prop11('tv','currency');
$zero['blocks']['ServicePage']['properties']['offers.unitCode']=prop11('tv','unit');
$r->tv=['price'=>'0','currency'=>'RUB','unit'=>''];
$g=graph11($zero,$r,$h);ck(($g['Service']['offers']['price']??null)==='0','fixed zero with intentionally empty optional unit');
foreach([str_repeat('x',257),null,[],chr(255),'invalid'] as $bad){
    $r->tv['unit']=$bad;$g=graph11($zero,$r,$h,$d);
    ck(isset($g['Service'],$g['WebPage'])&&!isset($g['Service']['offers']),'invalid/unavailable configured unit suppresses only Offer');
}
$r->tv=['price'=>'1500 руб./м²','currency'=>'USD','unit'=>'MTK'];
$g=graph11($zero,$r,$h);ck(!isset($g['Service']['offers']),'conflicting currency omitted');
$bad=$cfg;$bad['blocks']['RelatedServices']['properties']['offers.priceCurrency']=prop11('manual','RUB');
ck(reject11($bad),'strict rejects legacy list manual');
$g=graph11($bad,$r,$h);ck(!isset($g['ItemList'])&&isset($g['WebPage'],$g['Service'],$g['OfferCatalog']),'invalid stored block isolated');
$manual=$cfg;$manual['blocks']['ServicePage']['properties']['offers.price']=prop11('manual','1500 руб./м²');
ck(!reject11($manual),'manual compound standalone accepted');
foreach(['USD','','XXX','ABC'] as $currency){$bad=$manual;$bad['blocks']['ServicePage']['properties']['offers.priceCurrency']=prop11('manual',$currency);ck(reject11($bad),'invalid or conflicting manual currency rejected');}
$bad=$manual;$bad['blocks']['ServicePage']['properties']['offers.unitCode']=prop11('manual','MTQ');ck(reject11($bad),'manual unit conflict rejected');
$bad=$manual;$bad['blocks']['ServicePage']['properties']['offers.quantity']=prop11('manual','2');ck(reject11($bad),'implicit one unit conflicts with separate quantity');
$bad=$manual;$bad['blocks']['ServicePage']['properties']['offers.price']=prop11('manual','1500');ck(reject11($bad),'manual fixed price without currency rejected');
$bad['blocks']['ServicePage']['properties']['offers.priceCurrency']=prop11('tv','currency');ck(!reject11($bad),'manual price with dynamic currency accepted for runtime validation');
$bad['blocks']['ServicePage']['properties']['offers.quantity']=prop11('manual','2');$bad['blocks']['ServicePage']['properties']['offers.unitCode']=prop11('tv','unit');ck(!reject11($bad),'manual quantity with dynamic unit accepted');

foreach(['currency'=>['USD','RUB','offers.priceCurrency'],'unit'=>['MTQ','MTK','offers.unitCode'],'quantity'=>['2','1','offers.quantity']] as $kind=>$case){
    $c=$cfg;
    foreach(['ServicePage','RelatedServices','CompanyServices'] as $block)$c['blocks'][$block]['properties'][$case[2]]=prop11('tv','conflict_source');
    $r->tv=$child->tv=['price'=>'1500 руб./м²','conflict_source'=>$case[0]];
    $g=graph11($c,$r,$h,$d,true);
    foreach(['ServicePage','RelatedServices','CompanyServices'] as $block){$found=false;foreach($d->rows as $row)if($row[0]==='warning'&&$row[1]===$block&&strpos($row[2],'tv conflict_source')!==false&&strpos($row[2],'('.$case[0].')')!==false&&strpos($row[2],'('.$case[1].')')!==false)$found=true;ck($found,'preview conflict '.$kind.' '.$block);}
    $public=graph11($c,$r,$h,$d,false);ck($public===$g,'preview/public graph parity '.$kind);ck(strpos(json_encode($d->rows),'conflict_source')===false,'public diagnostics do not disclose sources '.$kind);
}
