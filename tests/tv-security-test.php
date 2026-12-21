<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__.'/graph-test.php';
class TVSecurityModx extends modX {
    public $tvDef, $assigned=true, $rawRow, $calls=[];
    function getObject($class,$criteria){
        $this->calls[]=$class;
        if($class==='modTemplateVar')return $this->tvDef;
        if($class==='modTemplateVarTemplate')return $this->assigned?new modResource(['id'=>1]):null;
        if($class==='modTemplateVarResource')return $this->rawRow;
        return parent::getObject($class,$criteria);
    }
}
$mock=new TVSecurityModx();$res=new modResource(['id'=>21,'template'=>7]);
$mock->tvDef=new modResource(['id'=>42,'category'=>0,'default_text'=>'fallback']);
$mock->rawRow=new modResource(['value'=>'0']);
$h=new SchemaStudioResourceHelper($mock);
check($h->tvValue($res,'price')==='0','TV literal zero retained');
$mock->rawRow=null;
check($h->tvValue($res,'price')==='fallback','TV literal default retained');
$mock->rawRow=new modResource(['value'=>'']);
check($h->tvValue($res,'price')==='','TV explicit empty overrides default');
$mock->assigned=false;
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'TV not assigned to actual template rejected');
$mock->assigned=true;
$mock->tvDef=new modResource(['id'=>42,'category'=>0,'deny'=>true]);
check((new SchemaStudioResourceHelper($mock,true))->tvValue($res,'price')===null,'preview TV policy denial honored');
$mock->tvDef=null;
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'unknown TV rejected');
$mock->tvDef=new modResource(['id'=>42,'category'=>0,'default_text'=>'@INHERIT']);$mock->rawRow=null;
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'dynamic default rejected');
foreach(['@EVAL INERT_MARKER','@SELECT INERT_MARKER',' @FILE INERT_MARKER','@CHUNK INERT_MARKER','@SNIPPET INERT_MARKER','[[!INERT_MARKER]]',str_repeat('a',262145),"\xFF"] as $raw){
    $mock->rawRow=new modResource(['value'=>$raw]);
    check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'unsafe or oversized TV rejected');
}
$mock->rawRow=new modResource(['value'=>'[{"q":"Вопрос","a":"Ответ"}]']);
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'faqs')===$mock->rawRow->get('value'),'literal JSON preserved');
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'not valid')===null,'invalid TV name rejected');
check((new SchemaStudioResourceHelper($mock))->tvValue(new modResource(['id'=>21,'template'=>0]),'price')===null,'no-template TV rejected');
check($h->normalizePrice('1 250 РУБ.')==='1250','price normalization without mbstring');

$mock->tvDef = new modResource(['id'=>42,'category'=>8]);
$mock->rawRow = new modResource(['value'=>'acl-fixture']);
$self = ['ancestor'=>8,'acl_id'=>null];
$grant = ['principal_class'=>'modUserGroup','principal'=>0,'authority'=>9999,'data'=>'{"view":true}'];
$ancestorGrant = ['ancestor'=>3,'acl_id'=>1] + $grant;
$mock->aclTvCategoryRows['web'][8] = [$self, $ancestorGrant];
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')==='acl-fixture','anonymous category ancestor view permits TV');
$mock->aclTvCategoryRows['web'][8][1]['principal'] = 7;
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'nonanonymous category ancestor view withholds TV');
$mock->aclTvGroupRows['web'][42] = [$grant];
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')==='acl-fixture','anonymous TV resource-group policy permits TV');
$mock->aclTvOptionRows['web'] = [
    ['key'=>'access_resource_group_enabled','value'=>'1','scoped'=>0],
    ['key'=>'access_resource_group_enabled','value'=>'0','scoped'=>1],
];
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'disabled TV group grant cannot override active category ACL');
$mock->aclTvOptionRows = [];
$mock->aclTvGroupRows['web'][42][0]['data'] = '{';
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'malformed anonymous policy withholds TV');
$mock->aclTvGroupRows['web'][42][0]['data'] = '{"view":"false"}';
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'false policy string does not grant TV view');
$mock->aclTvGroupRows['web'][42] = [$grant];
$mock->aclTvGroupRows['web'][42][0]['principal_class'] = 'UnknownPrincipal';
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'unknown policy principal withholds TV');
$mock->aclTvGroupRows['web'][42] = [$grant];
foreach (['tv-group','tv-category','tv-options'] as $query) {
    $mock->aclFailedQuery = $query;
    check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'failed '.$query.' query withholds TV');
}
$mock->aclFailedQuery = null;
$mock->aclTvCategoryRows['web'][8] = [];
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'missing category closure withholds TV');
$mock->aclTvCategoryRows['web'][8] = [$self];
$mock->aclTvCategoryRows['other'][8] = [$self, $ancestorGrant];
$mock->aclTvGroupRows['web'][42][0]['principal'] = 7;
$publicHelper = new SchemaStudioResourceHelper($mock);
check($publicHelper->tvValue($res,'price')===null &&
    $publicHelper->tvValue(new modResource(['id'=>21,'context_key'=>'other']),'price')==='acl-fixture','public TV policy cache is scoped to resource context');

$mock->resources = [$res];
$mock->resource = $res;
$tvConfig = SchemaStudioTemplateConfig::emptyConfig();
$tvConfig['enabled'] = true;
$tvConfig['blocks']['ServicePage'] = ['enabled'=>true,'properties'=>[
    'name'=>['enabled'=>true,'source'=>'manual','value'=>'fixture'],
    'description'=>['enabled'=>true,'source'=>'tv','value'=>'price'],
]];
$mock->stored['template'][7] = stored($tvConfig);
$anonymous = (new SchemaStudio($mock))->buildGraph(21,$tvConfig)['graph'];
$session = $_SESSION ?? null;
$manager = new class {
    public $sudo = true;
    public $mgr = true;
    public function get($key) { return $key === 'sudo' && $this->sudo; }
    public function hasSessionContext($key) { return $key === 'mgr' && $this->mgr; }
};
$mock->user = $manager;
$previewStudio = new SchemaStudio($mock,['managerPreview'=>true]);
check(!isset($anonymous[0]['description']) && (new SchemaStudio($mock))->buildGraph(21,$tvConfig)['graph']===$anonymous,
    'public graph uses the same restricted TV eligibility for anonymous and manager users');
check(($previewStudio->buildGraph(21,$tvConfig)['graph'][0]['description']??null)==='acl-fixture','authorized manager preview uses native TV policy');
check(strpos($previewStudio->render(),'acl-fixture')===false,'public render stays anonymous on a preview instance');
$legacyTv = ['version'=>'1.0','enabled'=>true,'blocks'=>['ServicePage'=>['enabled'=>true,'name'=>'fixture','descriptionField'=>'tv:price']]];
check(!isset((new SchemaStudio($mock))->buildGraph(21,$legacyTv)['graph'][0]['description']) &&
    ($previewStudio->buildGraph(21,$legacyTv)['graph'][0]['description']??null)==='acl-fixture','legacy graph uses the same public and preview modes');
$manager->sudo = false;
check($previewStudio->buildGraph(21,$tvConfig)['graph']===$anonymous,'manager without sudo does not enter preview');
$manager->sudo = true;
$manager->mgr = false;
check($previewStudio->buildGraph(21,$tvConfig)['graph']===$anonymous,'sudo without a manager session does not enter preview');
$mock->aclTvGroupRows['web'][42] = [$grant];
$mock->tvDef->data['deny'] = true;
check(((new SchemaStudio($mock))->buildGraph(21,$tvConfig)['graph'][0]['description']??null)==='acl-fixture',
    'public anonymous grant is independent of the current native TV policy result');
$manager->mgr = true;
check(!isset($previewStudio->buildGraph(21,$tvConfig)['graph'][0]['description']), 'authorized preview still honors a native TV denial');
check($mock->user===$manager && ($_SESSION??null)===$session,'TV graph evaluation preserves the current user and session');
echo "TV SECURITY PASS\n";
