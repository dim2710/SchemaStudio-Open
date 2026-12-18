<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
/** Processor tests with an xPDO-style query double; real database SQL still needs live testing. */
require __DIR__.'/global-processor-test.php';
class DirectoryQueryDouble {
    public $criteria=[],$limitCount=null,$offset=0;
    function __construct($criteria=[]){if($criteria)$this->where($criteria);}
    function where($criteria){$this->criteria[]=$criteria;return $this;}
    function sortby($field,$direction){return $this;}
    function limit($count,$offset=0){$this->limitCount=$count;$this->offset=$offset;return $this;}
}
class DirectoryModxDouble extends modX {
    public $templates=[];
    function newQuery($class,$criteria=[]){return new DirectoryQueryDouble($criteria);}
    function getCollection($class,$criteria=[]){
        if(!($criteria instanceof DirectoryQueryDouble))return parent::getCollection($class,$criteria);
        $rows=$class==='modTemplate'?$this->templates:$this->resources;
        foreach($criteria->criteria as $filter){
            $rows=array_values(array_filter($rows,function($r)use($filter){
                if(is_string($filter)){
                    if(strpos($filter,'privateweb')!==false)return !$r->get('privateweb');
                    if(strpos($filter,'resource_id FROM')!==false)return (strpos($filter,'NOT IN')!==false)!==isset($this->stored['resource'][$r->get('id')]);
                    throw new RuntimeException('Unexpected filter: '.$filter);
                }
                if(array_key_exists('OR:privateweb:IS',$filter))return !$r->get('privateweb');
                foreach($filter as $k=>$v){if($k==='pagetitle:LIKE'){if(strpos($r->get('pagetitle'),trim($v,'%'))===false)return false;}elseif($r->get($k)!=$v)return false;}return true;
            }));
        }
        return array_slice($rows,$criteria->offset,$criteria->limitCount);
    }
    function getCount($class,$criteria=[]){return count($this->getCollection($class,$criteria));}
    function query($sql){if(preg_match('/SELECT COUNT\(\*\) FROM `modx_schemastudio_(resource|global)_configs`/',$sql,$match)){
        $n=$match[1]==='resource'?count($this->stored['resource']??[]):count(array_filter($this->profiles,function($r){return !empty($r['enabled']);}));
        return new class($n){private $n;function __construct($n){$this->n=$n;}function fetchColumn(){return $this->n;}};
    }return parent::query($sql);}
    function log($level,$message){fwrite(STDERR,$message.PHP_EOL);}
}
$d=new DirectoryModxDouble();$d->resources=$m->resources;$d->stored=$m->stored;$d->profiles=$m->profiles;$d->settings=$m->settings;
$d->user=new class {function get($key){return $key==='sudo'?true:1;}function hasSessionContext($c){return true;}};
$d->templates=[new modResource(['id'=>7,'templatename'=>'Services'])];$d->stored['template'][7]=stored($config);$d->stored['resource'][21]=stored($config);
$d->resources[]=new modResource(['id'=>99,'pagetitle'=>'Private null','context_key'=>'web','privateweb'=>null]);
$r=action($d,'overview');check($r['success']&&$r['object']['configured']===1&&$r['object']['overrides']===1&&$r['object']['templates'][1]['blocks']===6,'overview counts configured templates and overrides');
$r=action($d,'directory',['query'=>'21','template_filter'=>'7','context_filter'=>'web','config_filter'=>'individual']);check($r['success']&&count($r['object']['rows'])===1&&$r['object']['rows'][0]['individual'],'directory search, template, context, individual filter');
$r=action($d,'directory',['config_filter'=>'inherit']);check($r['success']&&!in_array(21,array_column($r['object']['rows'],'id'),true),'directory inheritance filter');
$r=action($d,'directory',['config_filter'=>'bad']);check(!$r['success'],'directory rejects invalid filter');
for($i=100;$i<165;$i++)$d->resources[]=new modResource(['id'=>$i,'pagetitle'=>'Pagination '.$i]);
$r=action($d,'directory',['query'=>'Pagination']);check($r['success']&&count($r['object']['rows'])===50&&$r['object']['more'],'directory first page');
$r=action($d,'directory',['query'=>'Pagination','offset'=>50]);check($r['success']&&count($r['object']['rows'])===15&&!$r['object']['more'],'directory second page');
$r=action($d,'global_load',['context_key'=>'web']);check($r['success']&&in_array(99,array_column($r['object']['resources'],'id'),true)&&!in_array(24,array_column($r['object']['resources'],'id'),true)&&!in_array(25,array_column($r['object']['resources'],'id'),true),'global resource selection accepts NULL privateweb but excludes private and unpublished');
$r=action($d,'global_preview',['context_key'=>'web','global_resource_id'=>99,'config_json'=>$raw]);check($r['success']&&$r['object']['resource']['id']===99,'global preview accepts NULL privateweb and returns resource metadata');
