<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/extendedgraph.class.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/gallerylistsource.class.php';
function rejectDisplay($fn,$name){try{$fn();}catch(InvalidArgumentException $e){check(true,$name);return;}check(false,$name);}
$selection=['limit'=>1,'offset'=>0,'order'=>'source','direction'=>'DESC'];
check(SchemaStudioConfiguredSelection::validate($selection,'ids')===$selection,'SS028 display contract roundtrip');
foreach(['limit'=>201,'offset'=>200,'order'=>'id DESC;SELECT','direction'=>'random'] as $k=>$v)rejectDisplay(function()use($selection,$k,$v){SchemaStudioConfiguredSelection::validate(array_replace($selection,[$k=>$v]),'ids');},'SS028 rejects invalid '.$k);
rejectDisplay(function()use($selection){SchemaStudioConfiguredSelection::validate($selection+['keys'=>['1']],'ids');},'SS028 row keys only for MIGX');
rejectDisplay(function()use($selection){SchemaStudioConfiguredSelection::validate($selection+['keys'=>['1','1']],'migx');},'SS028 duplicate row key filter');
$sort=static function($item,$order){return $item[$order];};
check(SchemaStudioConfiguredSelection::keys(['a'=>['id'=>4],'b'=>['id'=>1],'c'=>['id'=>2]],['limit'=>1,'offset'=>1,'order'=>'id','direction'=>'ASC'],$sort)===['c'],'SS028 numeric order and offset');
check(SchemaStudioConfiguredSelection::keys(['a'=>1,'b'=>2,'c'=>3],$selection,$sort)===['c'],'SS028 reverse source order');
$origin=new modResource(['id'=>801,'pagetitle'=>'Service'],['avg'=>'4.5','count'=>'2','low'=>'1','high'=>'5']);
$a=new modResource(['id'=>802,'parent'=>801,'pagetitle'=>'Alice','description'=>'First','menuindex'=>2,'publishedon'=>20],['score'=>'5','low'=>'1','high'=>'5']);
$b=new modResource(['id'=>803,'parent'=>801,'pagetitle'=>'Bob','description'=>'Second','menuindex'=>1,'publishedon'=>10],['score'=>'3','low'=>'1','high'=>'5']);
$denied=new modResource(['id'=>804,'parent'=>801,'privateweb'=>1,'pagetitle'=>'PRIVATE_MARKER'],['score'=>'1','low'=>'1','high'=>'5']);
$mx=new modX();$mx->resources=[$origin,$a,$b,$denied];$helper=new SchemaStudioResourceHelper($mx);
$subject='https://example.test/801/#service';$base=[['@type'=>'Service','@id'=>$subject,'name'=>'Service']];
$m=function($s,$v){return ['enabled'=>true,'source'=>$s,'value'=>$v];};
$c=['enabled'=>true,'list'=>['source'=>'ids','value'=>'802,803'],'properties'=>['authorName'=>$m('field','pagetitle'),'body'=>$m('field','description'),'ratingValue'=>$m('tv','score'),'worstRating'=>$m('tv','low'),'bestRating'=>$m('tv','high')],'aggregate'=>['mode'=>'calculated','properties'=>[]]];
$build=function($config,$flag=true,$evidence=null)use($helper,$origin,$base,$subject){return SchemaStudioReviewSource::build($helper,$origin,$base,$subject,$config,$evidence,$flag);};
check($build($c)['generated']===0,'SS028 old draft remains unconfirmed');
$c['list']['selection']=$selection;
check($build($c,false)['generated']===0,'SS028 declared selection requires internal caller');
$r=$build($c);check($r['generated']===1&&$r['graph'][1]['author']['name']==='Bob'&&!$r['aggregateGenerated'],'SS028 configured subset and hidden aggregate');
$c['aggregate']['displayed']=true;check(!$build($c)['aggregateGenerated'],'SS028 calculated requires complete declaration');
$c['aggregate']['complete']=true;$r=$build($c);check($r['generated']===1&&$r['graph'][0]['aggregateRating']['ratingValue']===4.0&&$r['graph'][0]['aggregateRating']['ratingCount']===2,'SS028 calculated population independent of display limit');
$x=$c;$x['list']['source']='parents';$x['list']['value']='801';$x['list']['selection']=['limit'=>2,'offset'=>0,'order'=>'menuindex','direction'=>'ASC'];$r=$build($x);check($r['generated']===2&&$r['graph'][1]['author']['name']==='Bob'&&!$r['aggregateGenerated']&&strpos(json_encode($r),'PRIVATE_MARKER')===false,'SS028 parent selection preserves anonymous ACL');
$x=$c;$x['list']['value']='802,803,804';$r=$build($x);check(!$r['aggregateGenerated']&&strpos(json_encode($r),'PRIVATE_MARKER')===false,'SS028 excluded candidate prevents complete aggregate');
$x=$c;$x['list']['selection']['offset']=1;$r=$build($x);check($r['graph'][1]['author']['name']==='Alice','SS028 display offset');
$x=$c;$x['list']['selection']['order']='publishedon';$x['list']['selection']['direction']='ASC';$r=$build($x);check($r['graph'][1]['author']['name']==='Bob','SS028 explicit resource field order');
$x=$c;$x['list']=['source'=>'migx','value'=>'rows','selection'=>['limit'=>1,'offset'=>0,'order'=>'source','direction'=>'DESC','keys'=>['1','3']]];$x['properties']=['authorName'=>$m('row','author'),'body'=>$m('row','body'),'ratingValue'=>$m('row','score'),'worstRating'=>$m('row','low'),'bestRating'=>$m('row','high')];
$origin->tv['rows']=json_encode([['MIGX_id'=>'1','author'=>'A','body'=>'First','score'=>'5','low'=>'1','high'=>'5'],['MIGX_id'=>'2','author'=>'HIDDEN','body'=>'Hidden','score'=>'1','low'=>'1','high'=>'5'],['MIGX_id'=>'3','author'=>'C','body'=>'Third','score'=>'3','low'=>'1','high'=>'5']]);
$r=$build($x);check($r['generated']===1&&$r['graph'][1]['author']['name']==='C'&&!$r['aggregateGenerated']&&strpos(json_encode($r),'HIDDEN')===false,'SS028 MIGX explicit filter suppresses aggregate and hidden rows');
$x['aggregate']=['mode'=>'authoritative','properties'=>['ratingValue'=>$m('tv','avg'),'ratingCount'=>$m('tv','count'),'worstRating'=>$m('tv','low'),'bestRating'=>$m('tv','high')],'displayed'=>true];$r=$build($x);check($r['aggregateGenerated']&&$r['graph'][0]['aggregateRating']['ratingCount']===2,'SS028 authoritative independent aggregate');
$x['aggregate']['displayed']=false;check(!$build($x)['aggregateGenerated'],'SS028 undisplayed authoritative aggregate not published');
$x['list']=null;$x['properties']=[];$x['aggregate']['displayed']=true;check($build($x)['aggregateGenerated'],'SS028 aggregate without individual reviews');
$x['aggregate']['complete']=true;rejectDisplay(function()use($x){SchemaStudioReviewSource::validate($x);},'SS028 authoritative mode cannot claim calculated completeness');
$mediaCheck=new ReflectionMethod('SchemaStudioGalleryReader','rootMedia');$mediaCheck->setAccessible(true);
foreach([false,true] as $modern){$class=$modern?'MODX\\Revolution\\Sources\\modFileMediaSource':'sources.modFileMediaSource';$media=['class_key'=>$class,'properties'=>null];check($mediaCheck->invoke(null,$media,$modern),'SS028 default public media root');foreach(['basePath'=>'private/','baseUrl'=>'https://remote.test/','visibility'=>'private','baseUrlRelative'=>false] as $k=>$v){$bad=$media;$bad['properties']=json_encode([$k=>['value'=>$v]]);check(!$mediaCheck->invoke(null,$bad,$modern),'SS028 deny media '.$k);}$bad=$media;$bad['class_key']='custom';check(!$mediaCheck->invoke(null,$bad,$modern),'SS028 custom source denied');}
// Real xPDO phptype=array encoding, in addition to the prior JSON/NULL fixtures.
foreach([false,true] as $modern){
    $class=$modern?'MODX\Revolution\Sources\modFileMediaSource':'sources.modFileMediaSource';
    $media=['class_key'=>$class,'properties'=>serialize([])];
    check($mediaCheck->invoke(null,$media,$modern),'SS028 native serialized empty media map');
    $defaults=['basePath'=>['value'=>''],'baseUrl'=>['value'=>''],'basePathRelative'=>['value'=>true],'baseUrlRelative'=>['value'=>'1'],'visibility'=>['value'=>'public'],'thumbnailQuality'=>['value'=>90],'thumbnailType'=>['value'=>'png','options'=>[['name'=>'PNG','value'=>'png']]],'description'=>['value'=>'Картинки "a:0:{}";']];
    $media['properties']=serialize($defaults);check($mediaCheck->invoke(null,$media,$modern),'SS028 native serialized default property map');
    foreach(['basePath'=>'private/','baseUrl'=>'https://remote.test/','visibility'=>'private','baseUrlRelative'=>false,'basePathRelative'=>'0'] as $k=>$v){$bad=$media;$bad['properties']=serialize(array_replace($defaults,[$k=>['value'=>$v]]));check(!$mediaCheck->invoke(null,$bad,$modern),'SS028 serialized deny media '.$k);}
    $bad=$media;$bad['class_key']='custom';check(!$mediaCheck->invoke(null,$bad,$modern),'SS028 serialized custom source denied');
    $nested=[];for($i=0;$i<18;$i++)$nested=['nested'=>$nested];
    $ref=[];$ref['cycle']=&$ref;
    foreach(['a:0:{}trailing','a:1:{s:1:"x";O:8:"stdClass":0:{}}','a:1:{s:1:"x";R:1;}','a:2:{s:1:"x";i:1;s:1:"x";i:2;}','a:1:{s:1:"0";b:1;}','a:1:{s:1:"x";s:99999:"";}','a:999:{}','a:1:{s:1:"x";i:9999999999999999999;}','a:1:{s:1:"x";b:2;}','a:1:{s:1:"x";N;}junk',serialize($nested),serialize($ref),serialize(array_fill_keys(range(1,513),[])),serialize(['x'=>str_repeat('x',65536)]),serialize(['basePath'=>[]])] as $idx=>$raw){$bad=$media;$bad['properties']=$raw;check(!$mediaCheck->invoke(null,$bad,$modern),'SS028 rejects invalid serialized media '.$idx);}
}
// xPDO does not quote sort expressions; exercise the actual bounded membership helper.
class SS028GalleryCountStatement {
    private $m;
    function __construct($m){$this->m=$m;}
    function execute($a){$this->m->params=$a;return $this->m->executeOK;}
    function fetchColumn(){return $this->m->countResult;}
    function errorCode(){return $this->m->state;}
}
class SS028GalleryOrderQuery {
    public $sort=[],$max=0;
    function sortby($a,$b){$this->sort[]=[$a,$b];}
    function limit($n){$this->max=$n;}
}
class SS028GalleryCountModx extends modX {
    public $table='`modx_gallery_album_items`',$countResult=3,$state='00000',$executeOK=true,$prepareOK=true,$queryOK=true,$collectionOK=true,$rows=[1,2,3],$params=[],$sql='',$queryCount=0,$q=null,$criteria=[];
    function getTableName($class){return $this->table;}
    function prepare($sql){$this->sql=$sql;return $this->prepareOK?new SS028GalleryCountStatement($this):false;}
    function newQuery($class,$criteria=[]){++$this->queryCount;$this->criteria=$criteria;return $this->q=$this->queryOK?new SS028GalleryOrderQuery():null;}
    function getCollection($class,$criteria=[]){return $this->collectionOK&&$criteria->sort===[['`rank`','ASC'],['`item`','ASC']]?$this->rows:false;}
}
$linksCheck=new ReflectionMethod('SchemaStudioGalleryReader','configuredLinks');$linksCheck->setAccessible(true);
$galleryDb=new SS028GalleryCountModx();$readLinks=static function($m)use($linksCheck){return $linksCheck->invoke(null,$m,12);};
check($readLinks($galleryDb)===[1,2,3],'SS028 Gallery quoted rank and item');
check($galleryDb->sql==='SELECT COUNT(*) FROM `modx_gallery_album_items` WHERE `album`=:album'&&$galleryDb->params===[':album'=>12]&&$galleryDb->criteria===['album'=>12]&&$galleryDb->q->max===201,'SS028 Gallery bound album and candidate limit');
$galleryDb=new SS028GalleryCountModx();$galleryDb->countResult='0';check($readLinks($galleryDb)===[]&&$galleryDb->queryCount===0,'SS028 empty album is verified without collection');
foreach(['0','200',200] as $n){$db=new SS028GalleryCountModx();$db->countResult=$n;$db->rows=array_fill(0,(int)$n,1);check(count($readLinks($db))===(int)$n,'SS028 valid Gallery count boundary '.$n);}
foreach([['countResult',false],['countResult',''],['countResult','03'],['countResult',-1],['countResult','1e2'],['countResult',201],['countResult','9999999999'],['countResult',3.0],['countResult',null],['state','42000'],['executeOK',false],['prepareOK',false],['table','bad table'],['table','`a`;DROP TABLE x'],['queryOK',false],['collectionOK',false],['rows',[]],['rows',[1,2]],['rows',[1,2,3,4]]] as [$k,$v]){$db=new SS028GalleryCountModx();$db->$k=$v;check($readLinks($db)===null,'SS028 incomplete or failed Gallery membership '.$k);}
// Cross-context preview is opt-in and compares native system + target-context options.
if(!defined('MODX_BASE_PATH'))define('MODX_BASE_PATH',dirname(__DIR__).'/');
if(!defined('MODX_BASE_URL'))define('MODX_BASE_URL','/');
class SS028PreviewContext {
    public $config=[],$key;
    function __construct($key){$this->key=$key;}
    function get($name){return $name==='key'?$this->key:null;}
    function checkPolicy($name){return $name==='load';}
}
class SS028PreviewUser {
    public $sudo=true,$mgr=true;
    function get($key){return $key==='sudo'?$this->sudo:null;}
    function hasSessionContext($key){return $key==='mgr'&&$this->mgr;}
}
class SS028PreviewModx extends modX {
    public $context,$target,$_systemConfig=['site_url'=>'https://example.test/'],$active=[],$resourceUrl='https://example.test/801/';
    function getContext($key){return $this->target;}
    function getOption($name,$options=null,$default=null){return $this->active[$name]??$this->_systemConfig[$name]??$default;}
    function makeUrl($id,$a='',$b='',$c=''){return $this->resourceUrl;}
}
$previewSiteMethod=new ReflectionMethod('SchemaStudioGalleryReader','previewSite');$previewSiteMethod->setAccessible(true);
$newPreview=static function(){ $m=new SS028PreviewModx();$m->context=new SS028PreviewContext('mgr');$m->target=new SS028PreviewContext('web');$m->user=new SS028PreviewUser();return $m;};
$previewSite=static function($m)use($previewSiteMethod,$origin){$helper=new SchemaStudioResourceHelper($m,false);$probe=null;return $previewSiteMethod->invokeArgs(null,[$m,$helper,$origin,&$probe]);};
$p=$newPreview();$before=serialize([$p->context,$p->target,$p->user,$p->_systemConfig,$p->active]);check($previewSite($p)==='https://example.test/'&&serialize([$p->context,$p->target,$p->user,$p->_systemConfig,$p->active])===$before,'SS028 Gallery manager preview matching local context, no mutation');
foreach(['base_path','base_url','core_path','assets_path','assets_url','gallery.core_path','gallery.mediaSource','gallery.files_path','gallery.files_url'] as $name){
    $p=$newPreview();$p->active[$name]='manager-only';check($previewSite($p)===null,'SS028 Gallery preview rejects manager override '.$name);
    $p=$newPreview();$p->target->config[$name]='different-public';check($previewSite($p)===null,'SS028 Gallery preview rejects context mismatch '.$name);
}
$p=$newPreview();$p->_systemConfig['gallery.mediaSource']=1;$p->target->config['gallery.mediaSource']='1';check($previewSite($p)==='https://example.test/','SS028 Gallery preview scalar native numeric parity');
foreach(['https://other.test/','http://example.test/','https://example.test:444/','https://example.test/subdir/','https://example.test/?x=1','https://example.test/#x','file:///root',''] as $site){$p=$newPreview();$p->target->config['site_url']=$site;check($previewSite($p)===null,'SS028 Gallery preview rejects different or invalid public site');}
$p=$newPreview();$p->active['site_url']='https://manager.test/';check($previewSite($p)===null,'SS028 Gallery preview rejects different manager host');
$p=$newPreview();$p->resourceUrl='https://other.test/801/';check($previewSite($p)===null,'SS028 Gallery preview rejects different resource host');
$p=$newPreview();$p->target=null;check($previewSite($p)===null,'SS028 Gallery preview rejects missing target context');
$p=$newPreview();$p->target->key='other';check($previewSite($p)===null,'SS028 Gallery preview rejects wrong target context');
$p=$newPreview();$p->target->config=null;check($previewSite($p)===null,'SS028 Gallery preview rejects unavailable target config');
$p=$newPreview();$p->_systemConfig=null;check($previewSite($p)===null,'SS028 Gallery preview rejects unavailable system config');
$p=$newPreview();$p->context->key='other';check($previewSite($p)===null,'SS028 Gallery preview rejects non-manager cross-context caller');
$p=$newPreview();$p->user=null;check($previewSite($p)===null,'SS028 Gallery preview requires manager user');
$p=$newPreview();$p->user->sudo=false;check($previewSite($p)===null,'SS028 Gallery preview requires authorized sudo');
$p=$newPreview();$p->user->mgr=false;check($previewSite($p)===null,'SS028 Gallery preview requires manager session');
$p=$newPreview();$p->target->config['base_path']=[];check($previewSite($p)===null,'SS028 Gallery preview rejects nonscalar path');
// A manager session is not an implicit authorization to cross contexts in public generation.
$p=$newPreview();$p->resources=[$origin];$h=new SchemaStudioResourceHelper($p,false);$probe=null;
$list=['source'=>'gallery','value'=>'1','selection'=>['limit'=>0,'offset'=>0,'order'=>'rank','direction'=>'ASC']];
check(SchemaStudioGalleryReader::configured($p,$h,$origin,$list,$probe)===null&&$probe===1,'SS028 Gallery public call remains cross-context fail closed');
$p=$newPreview();$deniedOrigin=new modResource(['id'=>801,'published'=>0]);$h=new SchemaStudioResourceHelper($p,false);$probe=null;
check(SchemaStudioGalleryReader::configured($p,$h,$deniedOrigin,$list,$probe,true)===null&&$probe===1,'SS028 Gallery manager preview does not bypass public origin');
check(SchemaStudioActivation::ENABLED===true,'SS028 release candidate gate enabled');
echo 'SS028 CONFIGURED SOURCE PASS'.PHP_EOL;
