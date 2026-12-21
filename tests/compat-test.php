<?php
namespace MODX\Revolution {
    require_once __DIR__.'/modx-acl-mock.php';
    class modX {
        use \SchemaStudioAclMock;
        public $resource,$user=null,$tv;
        public function prepare($sql){return $this->prepareAcl($sql);}
        public function getOption($key,$options=null,$default=null){if($key==='schemastudio.core_path')return dirname(__DIR__).'/schemastudio/';if($key==='schemastudio.assets_url')return '{assets_url}components/schemastudio/';return $default;}
        public function getObject($class,$criteria){
            if($class===modTemplateVar::class)return $this->tv;
            if($class===modTemplateVarTemplate::class)return $criteria['templateid']===7?new modResource():null;
            if($class===modTemplateVarResource::class)return null;
            if($class!==modResource::class)throw new \Exception('Wrong model class: '.$class);
            return $criteria['id']===1?$this->resource:null;
        }
        public function makeUrl($id,$ctx='',$args='',$scheme=''){return 'https://example.test/'.$id;}
    }
    class modResource {function get($key){return ['id'=>1,'pagetitle'=>'MODX3','published'=>1,'deleted'=>0,'privateweb'=>0,'context_key'=>'web','template'=>7][$key]??null;}function checkPolicy($name){return true;}}
    class modTemplateVar {function get($key){return ['id'=>42,'category'=>8,'default_text'=>'namespace TV'][$key]??null;}function checkPolicy($name){return $name==='view';}}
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
    $grant=['principal_class'=>'modUserGroup','principal'=>0,'authority'=>9999,'data'=>'{"load":true,"view":true}'];
    $m->aclContextRows['web']=[$grant];
    $m->aclResourceRows['web'][1]=[$grant];
    $out=$studio->buildGraph(1,$cfg);
    $checks=[
        'graph size'=>count($out['graph'])===1,
        'resource name'=>($out['graph'][0]['name']??null)==='MODX3',
        'processor inheritance'=>is_subclass_of('SchemaStudioActionProcessor','MODX\Revolution\Processors\Processor'),
        'controller inheritance'=>is_subclass_of('SchemaStudioManagerController','MODX\Revolution\modExtraManagerController'),
        'no global modX'=>!class_exists('modX',false),
        'portable assets URL'=>SchemaStudioModxCompat::assetsUrl($m)==='/test-assets/components/schemastudio/',
    ];
    $m->aclResourceRows['web'][1][0]['principal']=1;
    $checks['non-anonymous ACL denies graph']=(new SchemaStudio($m))->buildGraph(1,$cfg)['graph']===[];
    $m->aclResourceRows['web'][1]=[$grant];
    $m->tv=new \MODX\Revolution\modTemplateVar();
    $cfg['blocks']['WebPage']['properties']['description']=['enabled'=>true,'source'=>'tv','value'=>'fixture'];
    $tvGrant=$grant;
    $tvGrant['principal_class']=\MODX\Revolution\modUserGroup::class;
    $m->aclTvCategoryRows['web'][8]=[['ancestor'=>8,'acl_id'=>null],['ancestor'=>3,'acl_id'=>1]+$tvGrant];
    $checks['namespaced category grants public TV']=((new SchemaStudio($m))->buildGraph(1,$cfg)['graph'][0]['description']??null)==='namespace TV';
    $m->aclTvCategoryRows['web'][8][1]['principal']=7;
    $anonymous=(new SchemaStudio($m))->buildGraph(1,$cfg)['graph'];
    $m->user=new class {function get($name){return $name==='sudo';}function hasSessionContext($key){return $key==='mgr';}};
    $checks['namespaced public graph is independent of manager login']=!isset($anonymous[0]['description']) && (new SchemaStudio($m))->buildGraph(1,$cfg)['graph']===$anonymous;
    $preview=new SchemaStudio($m,['managerPreview'=>true]);
    $checks['namespaced manager preview honors native TV view']=($preview->buildGraph(1,$cfg)['graph'][0]['description']??null)==='namespace TV';
    $legacy=['version'=>'1.0','enabled'=>true,'blocks'=>['ServicePage'=>['enabled'=>true,'name'=>'fixture','descriptionField'=>'tv:fixture']]];
    $checks['namespaced legacy TV preview']=($preview->buildGraph(1,$legacy)['graph'][0]['description']??null)==='namespace TV';
    foreach($checks as $name=>$ok)if(!$ok)throw new \Exception('MODX3 namespace compatibility mock failed: '.$name);
    echo "PASS namespace-only MODX 3 mock: model, graph, processor/controller inheritance and portable assets URL\n";
}
