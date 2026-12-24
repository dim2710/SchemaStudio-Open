<?php
require_once dirname(__DIR__) . '/schemastudio/model/schemastudio/config/instanceconfig.class.php';

// Synthetic registry, deliberately not the final product manifest.
$registry = [
    'Service' => ['name' => ['field', 'tv', 'row'], 'url' => ['url', 'tv', 'row'], 'offers.price' => ['tv', 'row']],
    'Product' => ['name' => ['field', 'tv', 'row']],
    'ImageObject' => ['contentUrl' => ['tv', 'row', 'gallery']],
];
$fields = ['pagetitle', 'description'];
$validate = function ($value) use ($registry, $fields) { return SchemaStudioInstanceConfig::validate($value, $registry, $fields); };
$passed = 0;
function check($condition, $name) {
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $name);
    ++$passed;
    echo 'PASS: ' . $name . PHP_EOL;
}
function reject($fn, $name) {
    try { $fn(); } catch (InvalidArgumentException $e) { check(strpos($e->getMessage(), 'SS028_INVALID_INSTANCE: ') === 0, $name); return; }
    throw new RuntimeException('FAIL: accepted ' . $name);
}
$id1 = SchemaStudioInstanceConfig::newId();
$id2 = SchemaStudioInstanceConfig::newId();
check($id1 !== $id2 && preg_match('/^i-[a-f0-9]{32}$/D', $id1), 'generated IDs');
$a = ['id'=>$id1, 'type'=>'ItemList', 'enabled'=>true, 'name'=>'Related services', 'itemType'=>'Service', 'list'=>['source'=>'children','value'=>''], 'properties'=>['name'=>['enabled'=>true,'source'=>'field','value'=>'pagetitle']]];
$b = $a; $b['id']=$id2; $b['name']='Independent list';
check($validate([]) === [], 'empty optional extension');
check($validate([$a,$b]) === [$a,$b], 'two independent instances');
check($validate([$b,$a]) === [$b,$a], 'reorder preserves identity');
$c=$a; $c['name']='Renamed'; check($validate([$c])[0]['id']===$id1, 'rename preserves identity');
$c=$a; $c['enabled']=false; check($validate([$c])===[$c], 'disabled instance retained');
check($validate(json_decode(json_encode([$a,$b]),true))===[$a,$b], 'JSON round-trip');
reject(function()use($validate,$a){$validate([$a,$a]);},'duplicate ID');
reject(function()use($validate,$a){$validate([2=>$a]);},'non-list envelope');
foreach (['id'=>'i-bad','enabled'=>1,'type'=>'Service','itemType'=>'Unsupported','name'=>"bad\x00name",'extra'=>true] as $key=>$value) {
    $c=$a; $c[$key]=$value; reject(function()use($validate,$c){$validate([$c]);},'invalid '.$key);
}
foreach (['ids'=>'1, 21 42','parents'=>'12','tv'=>'service_ids','migx'=>'rows'] as $source=>$value) {
    $c=$a; $c['list']=['source'=>$source,'value'=>$value]; if($source==='migx')$c['properties']['name']=['enabled'=>true,'source'=>'row','value'=>'title']; check($validate([$c])===[$c],'source '.$source);
}
$c=$a; $c['list']=['source'=>'ids','value'=>'1; DROP']; reject(function()use($validate,$c){$validate([$c]);},'invalid resource IDs');
$c=$a; $c['list']=['source'=>'ids','value'=>'4294967296']; reject(function()use($validate,$c){$validate([$c]);},'out-of-range resource ID');
$c=$a; $c['list']=['source'=>'migx','value'=>'rows']; reject(function()use($validate,$c){$validate([$c]);},'resource property cannot read MIGX row');
$c=$a; $c['properties']['name']=['enabled'=>true,'source'=>'manual','value'=>'Shared']; reject(function()use($validate,$c){$validate([$c]);},'manual item source denied');
$c=$a; $c['properties']['name']['value']='password'; reject(function()use($validate,$c){$validate([$c]);},'resource field allowlist');
$c=$a; $c['properties']['name']=['enabled'=>false,'source'=>'tv','value'=>'']; check($validate([$c])===[$c],'disabled empty mapping retained');
$c=$a; $c['properties']['url']=['enabled'=>true,'source'=>'url','value'=>'']; check($validate([$c])===[$c],'automatic resource URL');
$c['properties']['url']['value']='https://example.org/'; reject(function()use($validate,$c){$validate([$c]);},'automatic URL rejects supplied literal');
$c=$a; $c['properties']['unknown']=$c['properties']['name']; reject(function()use($validate,$c){$validate([$c]);},'unknown property rejected');
$c=$a; $c['list']=['source'=>'gallery','value'=>'4']; reject(function()use($validate,$c){$validate([$c]);},'Gallery restricted to ImageObject');
$c['itemType']='ImageObject'; $c['properties']=['contentUrl'=>['enabled'=>true,'source'=>'gallery','value'=>'image']]; check($validate([$c])===[$c],'Gallery album ID distinct from resource mapping');
$c['list']=['source'=>'gallery-tv','value'=>'album_id']; check($validate([$c])===[$c],'Gallery album TV');
$c['properties']['contentUrl']=['enabled'=>true,'source'=>'tv','value'=>'image']; reject(function()use($validate,$c){$validate([$c]);},'Gallery item cannot read parent TV');
$tooMany=[]; for($i=0;$i<=SchemaStudioInstanceConfig::MAX_INSTANCES;$i++) { $c=$a; $c['id']=SchemaStudioInstanceConfig::newId(); $tooMany[]=$c; }
reject(function()use($validate,$tooMany){$validate($tooMany);},'instance count bounded');
echo 'INSTANCE CONTRACT: '.$passed.' PASS'.PHP_EOL;
