<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/singletongraph.class.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/itemlistgraph.class.php';
class MediaFixtureModx extends modX {
    public $raw='banner/bg-banner-cold.webp',$default='',$type='image',$category=0,$assigned=true,$denied=false,$context,$mediaRows=[],$mediaAclRows=null,$mediaReads=0,$mediaError=false,$_systemConfig=['site_url'=>'https://example.test/'];
    public function __construct() {$this->context=new modResource(['key'=>'web']);}
    public function getContext($key) {
        if (!in_array($key,['web','other','mgr'],true)) return null;
        return new class($key) {
            public $key,$config;
            function __construct($key){$this->key=$key;$this->config=['site_url'=>$key==='other'?'https://other.test/sub/':'https://example.test/'];}
            function get($key){return $key==='key'?$this->key:null;}
            function checkPolicy($name){return $name==='load';}
        };
    }
    public function getOption($k,$o=null,$default=null) {
        if($k==='site_url') return $this->context->get('key')==='other'?'https://other.test/sub/':'https://example.test/';
        return parent::getOption($k,$o,$default);
    }
    public function getObject($class,$criteria) {
        if ($class==='modTemplateVar') return new modResource(['id'=>40,'name'=>'bg_banner','type'=>$this->type,'category'=>$this->category,'default_text'=>$this->default,'deny'=>$this->denied]);
        if ($class==='modTemplateVarTemplate') return $this->assigned?new modResource(['id'=>1]):null;
        if ($class==='modTemplateVarResource') return $this->raw===null?null:new modResource(['value'=>$this->raw]);
        if(stripos($class,'MediaSource')!==false) throw new LogicException('Media source object creation forbidden');
        return parent::getObject($class,$criteria);
    }
    public function getTableName($class) {
        return ['sources.modMediaSourceElement'=>'`modx_media_sources_elements`','sources.modMediaSource'=>'`modx_media_sources`','sources.modAccessMediaSource'=>'`modx_access_media_source`'][$class]??parent::getTableName($class);
    }
    public function prepare($sql) {
        if(strpos($sql,'FROM `modx_media_sources_elements` E')===false) return parent::prepare($sql);
        ++$this->mediaReads;
        if(strpos($sql,'LIMIT 2')===false||strpos($sql,'BINARY E.object_class=BINARY :class')===false||strpos($sql,'BINARY E.context_key=BINARY :context')===false||strpos($sql,'A.target=E.source')===false) throw new LogicException('Unbounded or unscoped media SQL');
        // Interpret only the exact allowed SQL shape in this model; real SQL is
        // exercised separately in the isolated native MODX/MariaDB fixture.
        $scope=" AND (A.context_key IS NULL OR BINARY A.context_key<>BINARY 'mgr' OR A.principal_class IS NULL OR BINARY A.principal_class<>BINARY :mediaPrincipal)";
        $scoped=strpos($sql,'A.target=E.source'.$scope.') AS acl_count')!==false;
        if (!$scoped && strpos($sql,'A.target=E.source) AS acl_count')===false) throw new LogicException('Unexpected media ACL predicate');
        return new class($this,$scoped) {
            private $m,$rows,$scoped;
            function __construct($m,$scoped){$this->m=$m;$this->scoped=$scoped;}
            function execute($a){
                if($a[':tv']!==40||$a[':class']!=='modTemplateVar'||!isset($a[':context']))return false;
                if($this->scoped ? ($a[':mediaPrincipal']??null)!=='modUserGroup' : isset($a[':mediaPrincipal']))return false;
                $this->rows=$this->m->mediaRows[$a[':context']]??[];
                if ($this->m->mediaAclRows!==null) {
                    $count=0;
                    foreach ($this->m->mediaAclRows as $row) {
                        if (!$this->scoped || ($row['context_key']??null)!=='mgr' || ($row['principal_class']??null)!=='modUserGroup') ++$count;
                    }
                    foreach($this->rows as &$row)$row['acl_count']=$count;
                    unset($row);
                }
                return true;
            }
            function fetchAll($mode){return $this->rows;}
            function errorCode(){return $this->m->mediaError?'HY000':'00000';}
        };
    }
}
function mediaRow($base='assets/images/',$extra=[],$class='sources.modFileMediaSource',$acl=0){return ['source'=>3,'class_key'=>$class,'acl_count'=>$acl,'properties'=>serialize(array_replace(['baseUrl'=>['value'=>$base]],$extra))];}
$m=new MediaFixtureModx();$m->mediaRows['web']=[mediaRow()];
$r=new modResource(['id'=>5,'template'=>4,'pagetitle'=>'Fixture']);$child=new modResource(['id'=>12,'template'=>4,'pagetitle'=>'Other']);$m->resources=[$r,$child];$m->resource=$r;
$map=function($source,$value){return ['enabled'=>true,'source'=>$source,'value'=>$value];};
$c=SchemaStudioTemplateConfig::emptyConfig();$c['enabled']=true;
$c['blocks']['ServicePage']=['enabled'=>true,'properties'=>['name'=>$map('manual','Fixture'),'image'=>$map('tv','bg_banner')]];
$expected='https://example.test/assets/images/banner/bg-banner-cold.webp';
$legacy=(new SchemaStudio($m))->buildGraph(5,$c);$actual=byType($legacy)['Service']['image']??null;
$h=new SchemaStudioResourceHelper($m);
$s=SchemaStudioSingletonGraph::build($h,$r,[],['Product'=>['enabled'=>true,'properties'=>['name'=>$map('manual','Fixture'),'image'=>$map('tv','bg_banner')]]]);
$product=byType($s)['Product']['image']??null;
$bad=0;foreach(['TemplateGraph'=>$actual,'SingletonGraph'=>$product] as $path=>$value){$ok=$value===$expected;echo 'SS028-BUG-001 '.$path.' '.($ok?'PASS':'FAIL').PHP_EOL;if(!$ok)++$bad;}
if($bad)exit(1);
$instance=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Fixture','itemType'=>'Product','list'=>['source'=>'ids','value'=>'12'],'properties'=>['name'=>$map('field','pagetitle'),'image'=>$map('tv','bg_banner')]];
check((SchemaStudioEntityBuilder::fromResource($h,$r,$child,$instance)['node']['image']??null)===$expected,'MEDIA ItemList resource image');
check($h->fieldValue($r,'tv:bg_banner','',true)===$expected,'MEDIA legacy imageField');
$reads=$m->mediaReads;check($h->tvValue($r,'bg_banner')===$m->raw&&$m->mediaReads===$reads,'MEDIA literal reading contract unchanged');
$resolve=function($raw,$row,$type='image',$default='',$context='web')use($m,$r){$m->raw=$raw;$m->default=$default;$m->type=$type;$m->mediaRows[$context]=$row===null?[]:[$row];$res=new modResource(['id'=>5,'template'=>4,'context_key'=>$context]);return (new SchemaStudioResourceHelper($m))->tvValue($res,'bg_banner',true);};
foreach([
 ['relative','banner/x.webp',mediaRow(),'image','','web','https://example.test/assets/images/banner/x.webp'],
 ['file','docs/x.pdf',mediaRow('files/'),'file','','web','https://example.test/files/docs/x.pdf'],
 ['default',null,mediaRow(),'image','banner/x.webp','web','https://example.test/assets/images/banner/x.webp'],
 ['explicit empty','',mediaRow(),'image','banner/x.webp','web',''],
 ['no source','banner/x.webp',null,'image','','web','banner/x.webp'],
 ['nonmedia','banner/x.webp',mediaRow(),'text','','web','banner/x.webp'],
 ['root relative','/assets/images/banner/x.webp',mediaRow(),'image','','web','https://example.test/assets/images/banner/x.webp'],
 ['already prefixed','assets/images/banner/x.webp',mediaRow(),'image','','web','https://example.test/assets/images/banner/x.webp'],
 ['similar prefix','assets/images2/x.webp',mediaRow(),'image','','web','https://example.test/assets/images/assets/images2/x.webp'],
 ['absolute','https://remote.test/x.webp',mediaRow(),'image','','web','https://remote.test/x.webp'],
 ['protocol relative','//remote.test/x.webp',mediaRow(),'image','','web','https://remote.test/x.webp'],
 ['remote base','x.webp',mediaRow('https://cdn.test/files/'),'image','','web','https://cdn.test/files/x.webp'],
 ['remote base already','files/x.webp',mediaRow('https://cdn.test/files/'),'image','','web','https://cdn.test/files/x.webp'],
 ['remote origin','x.webp',mediaRow('https://cdn.test'),'image','','web','https://cdn.test/x.webp'],
 ['root base','x.webp',mediaRow('/files/'),'image','','other','https://other.test/files/x.webp'],
 ['root base already','files/x.webp',mediaRow('/files/'),'image','','other','https://other.test/files/x.webp'],
 ['relative context','x.webp',mediaRow('files/'),'image','','other','https://other.test/sub/files/x.webp'],
 ['other context root','/files/x.webp',mediaRow('files/'),'image','','other','https://other.test/files/x.webp'],
 ['root source','x.webp',mediaRow(''),'image','','web','https://example.test/x.webp'],
 ['missing slash','x.webp',mediaRow('files'),'image','','web','https://example.test/files/x.webp'],
 ['native output ignores browse flag','x.webp',mediaRow('files/',['baseUrlRelative'=>['value'=>false]]),'image','','web','https://example.test/files/x.webp'],
 ['query entity','x.webp?a=1&amp;b=2',mediaRow(),'image','','web','https://example.test/assets/images/x.webp?a=1&b=2'],
 ['ACL','x.webp',mediaRow('assets/images/',[],'sources.modFileMediaSource',1),'image','','web',null],
 ['absolute ACL','https://remote.test/x.webp',mediaRow('assets/images/',[],'sources.modFileMediaSource',1),'image','','web',null],
 ['private','x.webp',mediaRow('assets/images/',['visibility'=>['value'=>'private']]),'image','','web',null],
 ['custom driver','x.webp',mediaRow('assets/images/',[],'CustomSource'),'image','','web',null],
 ['binding','@EVAL INERT',mediaRow(),'image','','web',null],
 ['dynamic default',null,mediaRow(),'image','@INHERIT','web',null],
 ['tag','[[!Inert]]',mediaRow(),'image','','web',null],
 ['base binding','x.webp',mediaRow('[[++assets_url]]'),'image','','web',null],
 ['base placeholder','x.webp',mediaRow('{assets_url}/'),'image','','web',null],
 ['base credentials','x.webp',mediaRow('https://user:pass@cdn.test/'),'image','','web',null],
 ['base token','x.webp',mediaRow('https://cdn.test/?token=INERT'),'image','','web',null],
 ['unsafe scheme','javascript:alert(1)',mediaRow(),'image','','web',null],
 ['traversal','../private/x.webp',mediaRow(),'image','','web',null],
 ['encoded traversal','%252e%252e/private/x.webp',mediaRow(),'image','','web',null],
 ['encoded separator','%2fprivate/x.webp',mediaRow(),'image','','web',null],
 ['double entity traversal','&amp;#46;&amp;#46;/private/x.webp',mediaRow(),'image','','web',null],
 ['backslash','foo\\bar.webp',mediaRow(),'image','','web',null],
 ['bad charset',"\xFF",mediaRow(),'image','','web',null],
 ['missing source row','x.webp',['source'=>3,'class_key'=>null,'properties'=>null,'acl_count'=>0],'image','','web',null],
 ['bad serialized','x.webp',['source'=>3,'class_key'=>'sources.modFileMediaSource','properties'=>'a:1:{s:1:"x";O:8:"stdClass":0:{}}','acl_count'=>0],'image','','web',null],
 ['malformed list','x.webp',['source'=>3,'class_key'=>'sources.modFileMediaSource','properties'=>'[1,2]','acl_count'=>0],'image','','web',null],
] as [$name,$raw,$row,$type,$default,$context,$want]){check($resolve($raw,$row,$type,$default,$context)===$want,'MEDIA '.$name);}
$m->raw='x.webp';$m->type='image';$m->mediaRows=['web'=>[mediaRow('first/')],'other'=>[mediaRow('second/')]];
$h=new SchemaStudioResourceHelper($m);$other=new modResource(['id'=>6,'template'=>4,'context_key'=>'other']);$reads=$m->mediaReads;
check($h->tvValue($r,'bg_banner',true)==='https://example.test/first/x.webp'&&$h->tvValue($other,'bg_banner',true)==='https://other.test/sub/second/x.webp'&&$h->tvValue($r,'bg_banner',true)==='https://example.test/first/x.webp'&&$m->mediaReads===$reads+2,'MEDIA context-scoped per-helper cache');
$m->context=new modResource(['key'=>'mgr']);check((new SchemaStudioResourceHelper($m,true))->tvValue($r,'bg_banner',true)==='https://example.test/first/x.webp','MEDIA manager target context');
$m->mediaRows['web']=[mediaRow(),mediaRow()];check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA ambiguous source rejected');
$m->mediaRows['web']=[mediaRow()];$m->mediaError=true;check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA SQL failure rejected');$m->mediaError=false;
$m->denied=true;$reads=$m->mediaReads;check((new SchemaStudioResourceHelper($m,true))->tvValue($r,'bg_banner',true)===null&&$m->mediaReads===$reads,'MEDIA manager TV denial before source read');$m->denied=false;
$m->category=8;$reads=$m->mediaReads;check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null&&$m->mediaReads===$reads,'MEDIA public TV ACL denial before source read');$m->category=0;
$m->assigned=false;$reads=$m->mediaReads;check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null&&$m->mediaReads===$reads,'MEDIA unassigned TV rejected before source read');
// RealSite regression: the installed correction rejected even a manager-only ACL.
$m->assigned=true;$m->raw='banner/bg-banner-cold.webp';$m->context=new modResource(['key'=>'web']);
$m->mediaRows=['web'=>[mediaRow()],'other'=>[mediaRow()]];
$acl=static function($context,$principal='modUserGroup'){return ['context_key'=>$context,'principal_class'=>$principal];};
$m->mediaAclRows=[$acl('mgr')];
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===$expected,'MEDIA CTX manager-only public URL');
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner')===$m->raw,'MEDIA CTX manager-only raw unchanged');
check((byType((new SchemaStudio($m))->buildGraph(5,$c))['Service']['image']??null)===$expected,'MEDIA CTX manager-only Service graph');
$pageConfig=$c;$pageConfig['blocks']['WebPage']=['enabled'=>true,'properties'=>['name'=>$map('manual','Fixture'),'primaryImageOfPage'=>$map('tv','bg_banner')]];
check((byType((new SchemaStudio($m))->buildGraph(5,$pageConfig))['WebPage']['primaryImageOfPage']??null)===$expected,'MEDIA CTX manager-only WebPage primaryImageOfPage');
$h=new SchemaStudioResourceHelper($m);
check((byType(SchemaStudioSingletonGraph::build($h,$r,[],['Product'=>['enabled'=>true,'properties'=>['name'=>$map('manual','Fixture'),'image'=>$map('tv','bg_banner')]]]))['Product']['image']??null)===$expected,'MEDIA CTX manager-only Product graph');
check((SchemaStudioEntityBuilder::fromResource($h,$r,$child,$instance)['node']['image']??null)===$expected,'MEDIA CTX manager-only ItemList image');
foreach ([
    'web'=>[$acl('web')], 'global empty'=>[$acl('')], 'global null'=>[$acl(null)],
    'unknown context'=>[$acl('unknown')], 'other context'=>[$acl('other')],
    'case variant'=>[$acl('MGR')], 'space variant'=>[$acl('mgr ')],
    'unknown principal'=>[$acl('mgr','CustomPrincipal')], 'null principal'=>[$acl('mgr',null)],
    'mixed mgr/web'=>[$acl('mgr'),$acl('web')], 'mixed mgr/global'=>[$acl('mgr'),$acl('')],
] as $name=>$rows) {
    $m->mediaAclRows=$rows;
    check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX deny '.$name);
}
$m->mediaAclRows=[$acl('mgr')];
$m->context=new modResource(['key'=>'other']);
check((new SchemaStudioResourceHelper($m))->tvValue($other,'bg_banner',true)==='https://other.test/sub/assets/images/banner/bg-banner-cold.webp','MEDIA CTX other active public context');
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX cross-context public helper denied');
$m->context=new modResource(['key'=>'web']);
$h=new SchemaStudioResourceHelper($m);check($h->tvValue($r,'bg_banner',true)===$expected,'MEDIA CTX public cache seed');
$m->context=new modResource(['key'=>'mgr']);
check($h->tvValue($r,'bg_banner',true)===null,'MEDIA CTX public cache cannot leak to manager');
check((new SchemaStudioResourceHelper($m,true))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX manager preview stays restricted');
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX manager public-mode stays restricted');
$m->context=new modResource(['key'=>'web']);
check((new SchemaStudioResourceHelper($m,true))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX preview flag stays restricted');
check($h->tvValue($r,'bg_banner',true)===$expected,'MEDIA CTX public cache restored');
$m->mediaRows['web']=[mediaRow('assets/images/',['visibility'=>['value'=>'private']])];
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX private source stays denied');
$m->mediaRows['web']=[mediaRow('assets/images/',[],'CustomSource')];
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX custom driver stays denied');
$m->mediaRows['web']=[mediaRow()];$m->category=8;
check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX TV ACL stays denied');$m->category=0;
$m->raw='@EVAL INERT';check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX dynamic value stays denied');
$m->raw='banner/bg-banner-cold.webp';$m->mediaError=true;check((new SchemaStudioResourceHelper($m))->tvValue($r,'bg_banner',true)===null,'MEDIA CTX SQL error stays denied');$m->mediaError=false;
echo 'SS028-BUG-001 MODEL COMPLETE'.PHP_EOL;
