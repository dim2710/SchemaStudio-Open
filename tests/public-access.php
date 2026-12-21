<?php
// Isolated unit test; no MODX installation or database required.
class SchemaStudioModxCompat {
    public static $modern = true;
    public static function is3(){return self::$modern;}
    public static function model($name){return $name;}
}
class SchemaStudioResourceBase {
    public $fields = ['id'=>1,'published'=>1,'deleted'=>0,'context_key'=>'web'];
    public $allowed = true;
    public function get($key){
        if ($key==='privateweb' && SchemaStudioModxCompat::$modern) throw new Exception('Removed field accessed');
        return $this->fields[$key] ?? null;
    }
    public function checkPolicy($permission){return $this->allowed;}
}
class TestContext {
    public $allowed = true;
    public function checkPolicy($permission){return $this->allowed;}
}
class TestStatement {
    public $rows,$fail,$fetchError;
    public function execute($params){return !$this->fail;}
    public function fetchAll($mode){return $this->rows;}
    public function errorCode(){return $this->fetchError?'HY000':'00000';}
}
class SchemaStudioModxBase {
    public $context,$resourceRows=[],$contextRows=[],$fail=false,$fetchError=false,$queries=0;
    public function __construct(){$this->context=new TestContext();}
    public function getContext($key){return $key==='web'?$this->context:null;}
    public function getTableName($name){return $name;}
    public function prepare($sql){
        ++$this->queries;
        $s=new TestStatement();
        $s->rows=strpos($sql,'JOIN modResourceGroupResource')!==false?$this->resourceRows:$this->contextRows;
        $s->fail=$this->fail;$s->fetchError=$this->fetchError;
        return $s;
    }
}
require dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/resourcehelper.class.php';
function grant($principal,$data,$authority=9999,$class='modUserGroup'){return ['principal_class'=>$class,'principal'=>$principal,'authority'=>$authority,'data'=>$data];}
function check($name,$expected,$setup){
    $m=new SchemaStudioModxBase();$r=new SchemaStudioResourceBase();
    SchemaStudioModxCompat::$modern=true;
    $context='web';$setup($m,$r,$context);
    $h=new SchemaStudioResourceHelper($m);
    $actual=$h->isPublic($r,$context);
    if($actual!==$expected){fwrite(STDERR,"FAIL: $name\n");exit(1);}
    echo "PASS: $name\n";
}
check('MODX3 public',true,function(){});
check('MODX2 public',true,function(){SchemaStudioModxCompat::$modern=false;});
check('MODX2 legacy private',false,function($m,$r){SchemaStudioModxCompat::$modern=false;$r->fields['privateweb']=1;});
check('unpublished',false,function($m,$r){$r->fields['published']=0;});
check('deleted',false,function($m,$r){$r->fields['deleted']=1;});
check('wrong context',false,function($m,$r,&$c){$c='other';});
check('manager denied',false,function($m,$r){$r->allowed=false;});
check('context denied',false,function($m){$m->context->allowed=false;});
check('private group despite manager access',false,function($m){$m->resourceRows=[grant(2,'{"load":true,"view":true}')];});
check('anonymous group',true,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":true}')];});
check('load only',false,function($m){$m->resourceRows=[grant(0,'{"load":true}')];});
check('view only',false,function($m){$m->resourceRows=[grant(0,'{"view":true}')];});
check('separate grants',true,function($m){$m->resourceRows=[grant(0,'{"load":true}'),grant(0,'{"view":true}')];});
check('private context',false,function($m){$m->contextRows=[grant(2,'{"load":true}')];});
check('anonymous context',true,function($m){$m->contextRows=[grant(0,'{"load":true}')];});
check('SQL execution failure',false,function($m){$m->fail=true;});
check('SQL fetch failure',false,function($m){$m->fetchError=true;});
check('invalid policy JSON',false,function($m){$m->resourceRows=[grant(0,'invalid')];});
check('false string',false,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":"false"}')];});
check('empty policy',false,function($m){$m->resourceRows=[grant(0,'{}')];});
check('negative authority',false,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":true}',-1)];});
$m=new SchemaStudioModxBase();$r=new SchemaStudioResourceBase();$h=new SchemaStudioResourceHelper($m);
if(!$h->isPublic($r)||!$h->isPublic($r)||$m->queries!==2){fwrite(STDERR,"FAIL: cache\n");exit(1);}
echo "PASS: cache\n";
check('namespaced group',true,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":true}',9999,'MODX\\Revolution\\modUserGroup')];});
check('unknown principal class',false,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":true}',9999,'Unknown')];});
check('unknown class mixed with valid grant',false,function($m){$m->resourceRows=[grant(0,'{"load":true,"view":true}'),grant(2,'{}',9999,'Unknown')];});
echo "25 tests passed\n";
