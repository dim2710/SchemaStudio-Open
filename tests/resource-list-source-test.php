<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/resourcelistsource.class.php';
class SS028ListItem {
    private $data;
    public function __construct(array $data){$this->data=$data+['deleted'=>0,'published'=>1,'context_key'=>'web','deny'=>false];}
    public function get($key){return $this->data[$key]??null;}
}
class SS028ListHelper {
    public $candidates=[],$calls=[],$truncate=false;
    public function parseIds($raw,&$truncated){$this->calls[]=['parse',$raw];return array_map('intval',explode(',',$raw));}
    public function tvValue($origin,$name){$this->calls[]=['tv',$origin->get('id'),$name];return '3,2';}
    public function candidateResources($ids,$parents,$context,&$truncated){$this->calls[]=['select',$ids,$parents,$context];$truncated=$truncated||$this->truncate;return $this->candidates;}
    public function isPublic($item){return !$item->get('deny');}
}
$n=0;
function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException('FAIL '.$msg);++$n;echo 'PASS '.$msg.PHP_EOL;}
$origin=new SS028ListItem(['id'=>1]);$helper=new SS028ListHelper();
$two=new SS028ListItem(['id'=>2]);$three=new SS028ListItem(['id'=>3]);
$helper->candidates=[[3,$three],[2,$two],[3,$three],[4,null],[5,new SS028ListItem(['id'=>5,'deleted'=>1])],[6,new SS028ListItem(['id'=>6,'published'=>0])],[7,new SS028ListItem(['id'=>7,'deny'=>true])],[1,$origin],[8,new SS028ListItem(['id'=>8,'context_key'=>'other'])]];
$result=SchemaStudioResourceListSource::select($helper,$origin,['source'=>'ids','value'=>'3,2']);
check($helper->calls===[['parse','3,2'],['select',[3,2],[],'web']],'IDs use existing parser and candidate selector');
check($result['items']===[$three,$two],'source order and unique public items');
check($result['found']===9&&$result['accepted']===2&&$result['excluded']===7,'selection counters');
check($result['exclusions']===[],'no rejected IDs by default');
$result=SchemaStudioResourceListSource::select($helper,$origin,['source'=>'ids','value'=>'3,2'],true);
check(array_column($result['exclusions'],'reason')===['duplicate','missing','deleted','unpublished','denied','self','context'],'legacy preview reason priority');
check(array_column($result['exclusions'],'id')===[3,4,5,6,7,1,8],'explicit legacy preview IDs');
$helper->calls=[];
SchemaStudioResourceListSource::select($helper,$origin,['source'=>'children','value'=>'']);
check($helper->calls===[['select',[],[1],'web']],'children source');
$helper->calls=[];
SchemaStudioResourceListSource::select($helper,$origin,['source'=>'parents','value'=>'5,6']);
check($helper->calls===[['parse','5,6'],['select',[],[5,6],'web']],'parent source');
$helper->calls=[];
SchemaStudioResourceListSource::select($helper,$origin,['source'=>'tv','value'=>'related']);
check($helper->calls===[['tv',1,'related'],['parse','3,2'],['select',[3,2],[],'web']],'TV uses origin and existing TV access helper');
$helper->truncate=true;
check(SchemaStudioResourceListSource::select($helper,$origin,['source'=>'children','value'=>''])['truncated']===true,'existing candidate budget propagated');
try{SchemaStudioResourceListSource::select($helper,$origin,['source'=>'gallery','value'=>'4']);throw new RuntimeException('FAIL gallery treated as resource');}catch(InvalidArgumentException $e){check(true,'nonresource source rejected');}
echo 'RESOURCE LIST SOURCE: '.$n.' PASS'.PHP_EOL;
