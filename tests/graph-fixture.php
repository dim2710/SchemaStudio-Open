<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
// Isolated tests: no MODX or database required. Run php tests/graph-test.php.
define('MODX_CORE_PATH',dirname(__DIR__).'/');
class FakeStatement {private $row;function __construct($row){$this->row=$row;}function fetch($mode){return $this->row;}}
class modResource {public $data,$tv,$_output;function __construct($data,$tv=array()){$this->data=$data+array('deleted'=>0,'published'=>1,'privateweb'=>0,'parent'=>0,'template'=>7,'context_key'=>'web');$this->tv=$tv;}function get($key){return isset($this->data[$key])?$this->data[$key]:null;}function getTVValue($key){throw new RuntimeException('Unexpected rendered TV call');}function checkPolicy($name){return empty($this->data['deny']);}}
// Read-only model of the versioned storage SELECT. Legacy writes still use FakeGlobalStatement.
class FakeVersionedReadStatement {
    private $m,$scope,$row=false;
    function __construct($m,$scope){$this->m=$m;$this->scope=$scope;}
    function execute($args){
        if($this->scope==='global'){
            if(count($args)!==2 || $args[0]!==$args[1]) throw new LogicException('Missing binary context predicate');
            if($this->m->globalFailure) return false;
            $this->row=$this->m->profiles[$args[0]]??false;
        }else{
            if(count($args)!==1 || !is_int($args[0])) throw new LogicException('Invalid page read parameter');
            $this->row=$this->m->stored[$this->scope][$args[0]]??false;
        }
        if(is_array($this->row) && !isset($this->row['id'])) $this->row['id']='1';
        return true;
    }
    function fetch($mode){return $this->row;}
}
class FakeGlobalStatement {
    private $m,$sql,$row=false,$count=0;
    function __construct($m,$sql){$this->m=$m;$this->sql=$sql;}
    function execute($a){
        if(strpos($this->sql,'SELECT enabled')===0){$this->row=$this->m->profiles[$a[0]]??false;return true;}
        if (isset($this->m->beforeGlobalWrite)) {
            $fn=$this->m->beforeGlobalWrite;$this->m->beforeGlobalWrite=null;$fn($this->m);
        }
        if (isset($this->m->globalWrites)) ++$this->m->globalWrites;
        if(strpos($this->sql,'INSERT INTO')===0){
            if (strpos($this->sql,'ON DUPLICATE')!==false||count($a)!==5) throw new LogicException('Unexpected global INSERT');
            if (isset($this->m->profiles[$a[0]])) return false;
            $this->m->profiles[$a[0]]=['enabled'=>$a[1],'config_json'=>$a[2]];$this->count=1;return true;
        }
        if(strpos($this->sql,'UPDATE')===0){
            if (strpos($this->sql,'AND enabled=? AND BINARY config_json=BINARY ?')===false||count($a)!==6) throw new LogicException('Missing global CAS predicate');
            [$enabled,$json,$uid,$key,$oldEnabled,$oldJson]=$a;
            $old=$this->m->profiles[$key]??null;
            if ($old!==null&&(int)$old['enabled']===$oldEnabled&&$old['config_json']===$oldJson) {
                $this->m->profiles[$key]=['enabled'=>$enabled,'config_json'=>$json];$this->count=1;
            }
            return true;
        }
        return false;
    }
    function fetch($mode){return $this->row;}
    function rowCount(){return $this->count;}
}
class GraphQueryDouble {public $criteria,$max=0;function __construct($c){$this->criteria=$c;}function sortby($a,$b){}function limit($n){$this->max=$n;}}
require_once __DIR__.'/modx-acl-mock.php';
class modX {use SchemaStudioAclMock;function newQuery($class,$criteria=[]){return new GraphQueryDouble($criteria);}public $resource,$user=null,$resources=array(),$stored=array(),$profiles=array(),$globalFailure=false,$settings=array();function getCacheManager(){return new class{function refresh($a){return isset($a['resource']);}};}function prepare($sql){$acl=$this->prepareAcl($sql);if($acl!==null)return $acl;if(preg_match('/^SELECT id, enabled, config_json FROM `modx_schemastudio_(resource|template|global)_configs` WHERE (?:resource_id=\?|template_id=\?|context_key=\? AND BINARY context_key=BINARY \?) LIMIT 1$/D',$sql,$match))return new FakeVersionedReadStatement($this,$match[1]);if($this->globalFailure)return false;return new FakeGlobalStatement($this,$sql);}function getOption($k,$o=null,$default=null){if($k==='schemastudio.core_path')return dirname(__DIR__).'/schemastudio/';if($k==='site_url')return 'https://example.test/';if($k==='table_prefix')return 'modx_';return $default;}function getObject($class,$criteria){if($class==='modTemplateVar'){ $name=$criteria['name']; return new modResource(['id'=>abs(crc32($name)),'name'=>$name,'category'=>0,'default_text'=>'']); }if($class==='modTemplateVarTemplate')return new modResource(['id'=>1]);if($class==='modTemplateVarResource'){ foreach($this->resources as $res){if($res->get('id')!=$criteria['contentid'])continue;foreach($res->tv as $name=>$value)if(abs(crc32($name))==$criteria['tmplvarid'])return new modResource(['value'=>$value]);}return null;}if($class==='modContext')return in_array($criteria['key'],['web','other'],true)?new modResource(['key'=>$criteria['key']]):null;if($class==='modContextSetting'){ $v=$this->settings[$criteria['context_key']][$criteria['key']]??null;return $v!==null?new modResource(['value'=>$v]):null;}if($class==='modSystemSetting')return null;foreach($this->resources as $r){$ok=true;foreach($criteria as $k=>$v)if($r->get($k)!=$v)$ok=false;if($ok)return $r;}return null;}function getCollection($class,$criteria=[]){if($class==='modContext')return [new modResource(['key'=>'web']),new modResource(['key'=>'other']),new modResource(['key'=>'mgr'])];if($criteria instanceof GraphQueryDouble){$max=$criteria->max;$criteria=$criteria->criteria;}else $max=0;$rows=array_values(array_filter($this->resources,function($r)use($criteria){foreach($criteria as $k=>$v){if($k==='id:IN'){if(!in_array($r->get('id'),$v))return false;}elseif($r->get($k)!=$v)return false;}return true;}));return $max?array_slice($rows,0,$max):$rows;}function makeUrl($id,$a='',$b='',$c=''){return 'https://example.test/'.$id.'/';}function query($sql){if(preg_match('/schemastudio_(resource|template)_configs WHERE (?:resource|template)_id\s*=\s*(\d+)/',$sql,$m)){return new FakeStatement(isset($this->stored[$m[1]][$m[2]])?$this->stored[$m[1]][$m[2]]:false);}throw new Exception('Unexpected SQL: '.$sql);}function fromJSON($s){return json_decode($s,true);}}
require dirname(__DIR__).'/schemastudio/model/schemastudio/schemastudio.class.php';
$m=new modX();$m->resources=array(new modResource(array('id'=>1,'pagetitle'=>'Главная')),new modResource(array('id'=>21,'parent'=>1,'pagetitle'=>'Монтаж','description'=>'Описание'),array('price'=>'0','image'=>'<img src="/image.jpg">','faqs'=>'[{"q":"Вопрос","a":"Ответ"},{"q":"Пустой","a":""}]')),new modResource(array('id'=>22,'parent'=>1,'pagetitle'=>'Ремонт'),array('price'=>'от 5000','faqs'=>'[]')),new modResource(array('id'=>23,'parent'=>21,'pagetitle'=>'Услуга 2')),new modResource(array('id'=>24,'parent'=>21,'pagetitle'=>'Скрытый','privateweb'=>1)),new modResource(array('id'=>25,'parent'=>21,'pagetitle'=>'Черновик','published'=>0)));
$m->resource=$m->resources[1];$studio=new SchemaStudio($m);$defs=SchemaStudioTemplateConfig::manifest();$config=array('version'=>'2.0','enabled'=>true,'blocks'=>array());foreach($defs as $k=>$d){$b=array('enabled'=>true,'properties'=>array());foreach($d['properties'] as $key=>$p)$b['properties'][$key]=$p['default'];if($d['list']===true)$b['list']=array('source'=>'children','value'=>'');$config['blocks'][$k]=$b;}
$config['blocks']['ServicePage']['properties']['offers.price']=array('enabled'=>true,'source'=>'tv','value'=>'price');$config['blocks']['ServicePage']['properties']['image']=array('enabled'=>true,'source'=>'tv','value'=>'image');$config['blocks']['FAQPage']['list']=array('source'=>'migx','value'=>'faqs','question'=>'q','answer'=>'a');
function check($ok,$msg){if(!$ok){fwrite(STDERR,'FAIL '.$msg.PHP_EOL);exit(1);}echo 'PASS '.$msg.PHP_EOL;}
function byType($result){$out=array();foreach($result['graph'] as $node)$out[$node['@type']]=$node;return $out;}
function stored($c){return array('enabled'=>$c['enabled']?1:0,'config_json'=>json_encode($c));}
