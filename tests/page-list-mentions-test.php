<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/ui-contextual-relations-test.php';
$refList=static function($i)use($instances,$url){return ['@id'=>$url.'#list-'.$instances[$i]['id']];};
$mention=static function($i)use($instances){return ['from'=>'WebPage','property'=>'mentions','to'=>'instance:'.$instances[$i]['id']];};
$pageId=$url.'#webpage';$before=$build($c);
check(!isset($find($before,$pageId)['mentions']),'existing config remains independent');
$x=$c;foreach([0,2,3,4,0] as $i)$x['extension']['relations'][]=$mention($i);
$r=$build($x);$page=$find($r,$pageId);
check($page['mentions']===array_map($refList,[0,2,3,4]),'four explicit list mentions, deduplicated and ordered');
check($page['mainEntity']===$ref($local),'mainEntity remains explicit');
$without=$r['graph'];foreach($without as &$node)if($node['@id']===$pageId)unset($node['mentions']);unset($node);
check($without===$before['graph'],'other graph data exactly unchanged');
check(SchemaStudioConfigEnvelope::decode(SchemaStudioConfigEnvelope::encode($x))===$x,'mentions JSON round trip');
foreach(['resource','template'] as $scope)check(SchemaStudioConfigEnvelope::unpack(json_encode(SchemaStudioConfigEnvelope::pack($x,$scope)),$scope)===$x,'mentions transfer '.$scope);
$y=$x;$y['instances'][0]['enabled']=false;$r=$build($y);check($find($r,$pageId)['mentions']===array_map($refList,[2,3,4]),'disabled list omitted without dangling reference');
check(in_array('relation_target_unavailable',array_column($r['issues'],'reason'),true),'disabled target diagnosed');
$y=$x;$y['instances'][0]['list']['value']='908';$r=$build($y);check($find($r,$pageId)['mentions']===array_map($refList,[2,3,4]),'private-only list omitted');
$y=$x;$y['blocks']['WebPage']['enabled']=false;$r=$build($y);check($find($r,$pageId)===[],'disabled page not fabricated');
foreach([['from'=>'Product','property'=>'mentions','to'=>'instance:'.$instances[0]['id']],['from'=>'WebPage','property'=>'mentions','to'=>'Product'],['from'=>'WebPage','property'=>'mentions','to'=>'instance:i-'.str_repeat('f',32)],['from'=>'WebPage','property'=>'mentions','to'=>'https://example.test/foreign']] as $bad){$y=$c;$y['extension']['relations'][]=$bad;$rejected=false;try{SchemaStudioConfigEnvelope::validate($y);}catch(InvalidArgumentException $e){$rejected=true;}check($rejected,'reject forged mentions target');}
echo "PAGE LIST MENTIONS PASS\n";
