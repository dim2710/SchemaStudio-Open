<?php
namespace MODX\Revolution {
    class modX {
        public $resource,$user=null;
        public function getOption($key,$options=null,$default=null){if($key==='schemastudio.core_path')return dirname(__DIR__).'/schemastudio/';if($key==='schemastudio.assets_url')return '{assets_url}components/schemastudio/';return $default;}
        public function getObject($class,$criteria){if($class!==modResource::class)throw new \Exception('Wrong model class: '.$class);return $criteria['id']===1?$this->resource:null;}
        public function makeUrl($id,$ctx='',$args='',$scheme=''){return 'https://example.test/'.$id;}
    }
    class modResource {function get($key){return ['id'=>1,'pagetitle'=>'MODX3','published'=>1,'deleted'=>0,'privateweb'=>0,'context_key'=>'web'][$key]??null;}function checkPolicy($name){return true;}}
    abstract class modExtraManagerController {}
}
namespace MODX\Revolution\Processors {abstract class Processor {}}
namespace {
    if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
    define('MODX_CORE_PATH',dirname(__DIR__).'/');define('MODX_ASSETS_URL','/test-assets/');
    require dirname(__DIR__).'/schemastudio/model/schemastudio/schemastudio.class.php';
    require dirname(__DIR__).'/schemastudio/index.class.php';
    require dirname(__DIR__).'/schemastudio/processors/mgr/studio/action.class.php';
    $m=new \MODX\Revolution\modX();$m->resource=new \MODX\Revolution\modResource();$studio=new SchemaStudio($m);$cfg=SchemaStudioTemplateConfig::emptyConfig();$cfg['enabled']=true;$cfg['blocks']['WebPage']=['enabled'=>true,'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
    $out=$studio->buildGraph(1,$cfg);
    if(count($out['graph'])!==1||$out['graph'][0]['name']!=='MODX3'||!is_subclass_of('SchemaStudioActionProcessor','MODX\Revolution\Processors\Processor')||!is_subclass_of('SchemaStudioManagerController','MODX\Revolution\modExtraManagerController')||class_exists('modX',false)||SchemaStudioModxCompat::assetsUrl($m)!=='/test-assets/components/schemastudio/')throw new \Exception('MODX3 namespace compatibility mock failed');
    echo "PASS namespace-only MODX 3 mock: model, graph, processor/controller inheritance and portable assets URL\n";
}
