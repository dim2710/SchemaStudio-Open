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
$mock->tvDef=new modResource(['id'=>42,'default_text'=>'fallback']);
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
$mock->tvDef=new modResource(['id'=>42,'deny'=>true]);
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'TV policy denial honored');
$mock->tvDef=null;
check((new SchemaStudioResourceHelper($mock))->tvValue($res,'price')===null,'unknown TV rejected');
$mock->tvDef=new modResource(['id'=>42,'default_text'=>'@INHERIT']);$mock->rawRow=null;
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
echo "TV SECURITY PASS\n";
