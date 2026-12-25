<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/jsonserializer.class.php';

// Reference the previous implementation only for short fixtures.
function ss028OldJson(array $graph) {
    $j=json_encode(['@context'=>'https://schema.org','@graph'=>$graph],
        JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE);
    return preg_replace_callback('~"(?:[^"\\\\]|\\\\.)*"~s',static function($m){
        return str_replace(['[',']'],['\u005B','\u005D'],$m[0]);
    },$j);
}
$encode=function($g){return SchemaStudioJsonSerializer::encode($g);};
$fixtures=[[],[['@type'=>'Service','name'=>'Монтаж','offers'=>['price'=>'0']]],
    [['[key]'=>'[[!example]]','html'=>'<script>&"\'</script>','slash'=>'a\\b','unicode'=>'é 中文']],
    [['a'=>[1,2,['b'=>true,'c'=>null]],'control'=>"line\n\t\r","q"=>"\\\"[x]\\\\"]],
    [['literal'=>'\\u005B and \\u005D','url'=>'https://example.test/']]];
foreach($fixtures as $i=>$g){
    $j=$encode($g);
    check($j!==null && $j===ss028OldJson($g),'SS028 serializer legacy byte parity fixture '.$i);
    check(json_decode($j,true)['@graph']===$g,'SS028 serializer round trip fixture '.$i);
}
$atoms=['a','[',']','\\','"',"\n",'é','<','&'];
for($i=0;$i<128;$i++){
    $s='';for($k=0;$k<32;$k++)$s.=$atoms[($i*7+$k*$k+$k*$i)%count($atoms)];
    $g=[['[key]'.$i=>$s,'nested'=>[$s,[$s]]]];
    if($encode($g)!==ss028OldJson($g)) throw new RuntimeException('SS028 parity case '.$i);
}
check(true,'SS028 serializer 128 deterministic mixed-string parity cases');
$max=SchemaStudioJsonSerializer::MAX_JSON_BYTES;
$overhead=strlen($encode([['name'=>'']]));
$n=$max-$overhead;
$g=[['name'=>str_repeat('x',$n)]];
$j=$encode($g);
check($j!==null&&strlen($j)===$max,'SS028 serializer exact 2MiB ordinary boundary');
check($encode([['name'=>str_repeat('x',$n+1)]])===null,'SS028 serializer ordinary overflow');
$g=[['name'=>str_repeat('[',intdiv($n,6)).str_repeat('x',$n%6)]];
$j=$encode($g);
check($j!==null&&strlen($j)===$max&&json_decode($j,true)['@graph']===$g,'SS028 serializer exact escaped boundary');
$g[0]['name'].='x';check($encode($g)===null,'SS028 serializer escaped overflow');
$g=[['name'=>str_repeat('\\',250000).'[[x]]'.str_repeat('\\',250000)]];
$j=$encode($g);check($j!==null&&json_decode($j,true)['@graph']===$g&&strpos($j,'[[x]]')===false,'SS028 serializer large escape-heavy input');
check($encode([['name'=>"\xff"]])===null,'SS028 serializer invalid UTF8 fails closed');
check($encode([['value'=>INF]])===null,'SS028 serializer non-finite value fails closed');
class SS028SerializerStudio extends SchemaStudio {
    public $fixtureGraph=[];
    public function buildGraph($resourceId=null,?array $configOverride=null,?array $globalOverride=null) {
        return ['graph'=>$this->fixtureGraph];
    }
}
$rawStudio=new SS028SerializerStudio($m,['output'=>'json']);
$scriptStudio=new SS028SerializerStudio($m);
$rawStudio->fixtureGraph=$scriptStudio->fixtureGraph=$fixtures[2];
$expected=ss028OldJson($fixtures[2]);
check($rawStudio->render()===$expected,'SS028 renderer raw output exact');
check($scriptStudio->render()==='<script type="application/ld+json">'.$expected.'</script>','SS028 renderer script output exact');
$rawStudio->fixtureGraph=[['name'=>str_repeat('x',$n)]];
check(strlen($rawStudio->render())===$max,'SS028 renderer accepts full valid budget');
$rawStudio->fixtureGraph=[['name'=>str_repeat('x',$n+1)]];
check($rawStudio->render()==='','SS028 renderer rejects over budget');
$rawStudio->fixtureGraph=[];check($rawStudio->render()==='','SS028 renderer empty graph unchanged');
echo 'SS028 JSON SERIALIZER PASS'.PHP_EOL;
