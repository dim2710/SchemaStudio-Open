<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require dirname(__DIR__).'/schemastudio/compatibility.php';
require dirname(__DIR__).'/schemastudio/model/schemastudio/runtime.class.php';
// A model of the MODX tag-map overwrite, using the real request-only recovery code.
// This does not claim to be native MODX; the isolated HTTP suite verifies that.
class modSnippet {
    private $tag;
    function __construct($tag) { $this->tag=$tag; }
    function getTag() { return $this->tag; }
    function process($fn) { return $fn($this); }
}
class modParser {function processTag($element,$fn){return $element->process($fn);}}
function remember($m,$tag,$script) {
    if (!is_object($tag)) {SchemaStudioRuntime::rememberManualScript($m,$tag,$script);return;}
    (new modParser())->processTag($tag,static function($element)use($m,$script){SchemaStudioRuntime::rememberManualScript($m,$element,$script);});
}
function repeatTag($m,$tag) {
    if (!is_object($tag)) {SchemaStudioRuntime::noteManualRepeat($m,$tag);return;}
    (new modParser())->processTag($tag,static function($element)use($m){SchemaStudioRuntime::noteManualRepeat($m,$element);});
}
function verify($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
function obj($data){return new class($data){private $data;function __construct($data){$this->data=$data;}function get($key){return $this->data[$key]??null;}};}
function request(){return (object)['resource'=>obj(['id'=>7,'context_key'=>'web']),'context'=>obj(['key'=>'web'])];}
$script='<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Person","name":"Synthetic"}]}</script>';
$html='<html><head><title>QA</title></head><body>content</body></html>';
$tag=new modSnippet('[[!SchemaStudio]]');$different=new modSnippet('[[!SchemaStudio? &output=`script`]]');
$m=request();remember($m,$tag,$script);
verify(!SchemaStudioRuntime::hasManualRepeat($m),'single invocation does not arm recovery');
verify(SchemaStudioRuntime::recoverManualScript($m,$html)===$html,'single discarded invocation does not insert');
repeatTag($m,$different);
verify(!SchemaStudioRuntime::hasManualRepeat($m),'distinct tag does not arm recovery');
repeatTag($m,new modSnippet('[[!SchemaStudio]]'));
verify(SchemaStudioRuntime::hasManualRepeat($m),'identical native uncached tag arms recovery');
$out=SchemaStudioRuntime::recoverManualScript($m,$html);
verify(substr_count($out,$script)===1&&strpos($out,$script)<strpos($out,'</head>'),'lost output recovered once in head');
verify(!SchemaStudioRuntime::hasManualRepeat($m)&&SchemaStudioRuntime::recoverManualScript($m,$html)===$html,'recovery consumes request state');
foreach ([$script,'<script type="application/ld+json">{}</script>'] as $existing){
    remember($m,$tag,$script);repeatTag($m,$tag);
    $page=str_replace('content',$existing,$html);verify(SchemaStudioRuntime::recoverManualScript($m,$page)===$page,'existing graph not changed');
}
remember($m,$tag,$script);repeatTag($m,$tag);
verify(SchemaStudioRuntime::recoverManualScript($m,'<div>fragment</div>')==='<div>fragment</div>','fragment without head untouched');
foreach ([new modSnippet('[[SchemaStudio]]'),null,new modSnippet('[[!Other]]')] as $bad){
    remember($m,$bad,$script);repeatTag($m,$bad);
    verify(!SchemaStudioRuntime::hasManualRepeat($m),'non-native or cached tag not armed');
}
remember($m,$tag,'{"@graph":[]}');repeatTag($m,$tag);
verify(!SchemaStudioRuntime::hasManualRepeat($m),'raw JSON not recovered as HTML');
remember($m,$tag,$script);repeatTag($m,$tag);
verify(!SchemaStudioRuntime::hasManualRepeat(request()),'different MODX instance rejected');
$m->resource=obj(['id'=>8,'context_key'=>'web']);verify(!SchemaStudioRuntime::hasManualRepeat($m),'different resource rejected');
remember($m,$tag,$script);repeatTag($m,$tag);
$m->context=obj(['key'=>'other']);verify(!SchemaStudioRuntime::hasManualRepeat($m),'different context rejected');
$m=request();remember($m,$tag,$script);repeatTag($m,$tag);
remember($m,$tag,'');verify(!SchemaStudioRuntime::hasManualRepeat($m),'new unsuccessful capture clears previous state');
$m=request();remember($m,$tag,str_repeat('x',2*1024*1024+129));repeatTag($m,$tag);
verify(!SchemaStudioRuntime::hasManualRepeat($m),'oversized capture rejected');
$m=request();
$tag->process(static function($element)use($m,$script){SchemaStudioRuntime::rememberManualScript($m,$element,$script);});
$tag->process(static function($element)use($m){SchemaStudioRuntime::noteManualRepeat($m,$element);});
verify(!SchemaStudioRuntime::hasManualRepeat($m),'programmatic invocation with synthesized tag not recovered');
