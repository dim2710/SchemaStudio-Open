<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/config/itemlistgraph.class.php';

class SS028GalleryModx extends modX {
    public $albums=[],$galleryItems=[],$members=[],$albumContexts=[],$reads=0,$fail=false;
    public function getObject($class,$criteria) {
        if (strpos($class,'gal')!==0) return parent::getObject($class,$criteria);
        ++$this->reads;if ($this->fail) throw new RuntimeException('PRIVATE_DB_ERROR');
        if ($class==='galAlbum') return $this->albums[$criteria['id']]??null;
        if ($class==='galItem') return $this->galleryItems[$criteria['id']]??null;
        if ($class==='galAlbumItem') return $this->members[$criteria['album']][$criteria['item']]??null;
        throw new RuntimeException('Unexpected Gallery model');
    }
    public function getCollection($class,$criteria=[]) {
        if ($class!=='galAlbumContext') return parent::getCollection($class,$criteria);
        return array_slice($this->albumContexts[$criteria->criteria['album']]??[],0,$criteria->max);
    }
}
$mx=new SS028GalleryModx();
$origin=new modResource(['id'=>401,'pagetitle'=>'First service'],['album_id'=>'51']);
$second=new modResource(['id'=>402,'pagetitle'=>'Second service'],['album_id'=>'52']);
$private=new modResource(['id'=>403,'privateweb'=>1],['album_id'=>'51']);
$mx->resources=[$origin,$second,$private,new modResource(['id'=>51,'pagetitle'=>'RESOURCE_NOT_ALBUM'])];
foreach([51,52,53] as $id)$mx->albums[$id]=new modResource(['id'=>$id,'active'=>$id===53?0:1]);
foreach([1,2,3,4,5,6,7] as $id)$mx->galleryItems[$id]=new modResource(['id'=>$id,'active'=>$id===4?0:1,
    'mediatype'=>$id===5?'video':'image','name'=>'Image '.$id,'description'=>'<p>Description '.$id.'</p>','filename'=>'PRIVATE_PATH']);
foreach([1,2,4,5,6,7] as $id)$mx->members[51][$id]=new modResource(['album'=>51,'item'=>$id]);
$mx->members[52][3]=new modResource(['album'=>52,'item'=>3]);
$mx->albumContexts[51]=[new modResource(['album'=>51,'context_key'=>'web'])];
$helper=new SchemaStudioResourceHelper($mx);
$instance=['id'=>SchemaStudioInstanceConfig::newId(),'type'=>'ItemList','enabled'=>true,'name'=>'Photos','itemType'=>'ImageObject',
    'list'=>['source'=>'gallery-tv','value'=>'album_id'],'properties'=>[
        'contentUrl'=>['enabled'=>true,'source'=>'gallery','value'=>'image'],
        'name'=>['enabled'=>true,'source'=>'gallery','value'=>'name'],
        'description'=>['enabled'=>true,'source'=>'gallery','value'=>'description'],
        'thumbnailUrl'=>['enabled'=>true,'source'=>'gallery','value'=>'thumbnail']
    ]];
$row=function($id,$image=null,$thumb=null){return ['id'=>$id,'image'=>$image??'https://example.test/assets/gallery/'.$id.'.jpg','thumbnail'=>$thumb];};
$visible=[51=>[$row(2,null,'https://example.test/thumb/2.jpg'),$row(1),$row(3),$row(4),$row(5),$row(6,'https://example.test/connector.php?action=web/phpthumb')]];
$reader=new SchemaStudioGalleryReader($mx,401,'web',$visible);
$build=function($cfg=null,$resource=null,$r=null)use($helper,$origin,$instance,$reader){
    return SchemaStudioGalleryListSource::build($helper,$resource??$origin,$cfg??$instance,$r??$reader);
};
$a=$build();
check($a['found']===6&&$a['accepted']===2&&$a['excluded']===4,'SS028 Gallery membership and active image checks');
check(array_column($a['items'],'name')===['Image 2','Image 1'],'SS028 Gallery actual visible order');
check($a['items'][0]['contentUrl']==='https://example.test/assets/gallery/2.jpg'&&$a['items'][0]['thumbnailUrl']==='https://example.test/thumb/2.jpg','SS028 Gallery direct public image URLs');
check($a['items'][0]['description']==='Description 2'&&!isset($a['items'][1]['thumbnailUrl']),'SS028 Gallery individual descriptions');
check(strpos(json_encode($a),'PRIVATE_PATH')===false&&strpos(json_encode($a),'RESOURCE_NOT_ALBUM')===false,'SS028 Gallery no private path or resource ID collision');
$b=$instance;$b['list']=['source'=>'gallery','value'=>'51'];
check($build($b)['items']===$a['items'],'SS028 Gallery explicit album matches TV selection');
$b['id']=SchemaStudioInstanceConfig::newId();$b['name']='Another list';
check($build($b)['items']===$a['items'],'SS028 Gallery member identity independent of list');
$reversed=new SchemaStudioGalleryReader($mx,401,'web',[51=>[$row(1),$row(2)]]);
check($build(null,null,$reversed)['items'][0]['@id']===$a['items'][1]['@id'],'SS028 Gallery stable identity on reorder');
$r2=new SchemaStudioGalleryReader($mx,402,'web',[52=>[$row(3)]]);
check($build(null,$second,$r2)['items'][0]['name']==='Image 3','SS028 Gallery independent resource TV album');
check($build(null,$second)['issues']===[['reason'=>'visibility_unconfirmed']],'SS028 Gallery selection bound to origin');
check($build(null,$private)['issues']===[['reason'=>'excluded_origin']],'SS028 Gallery private origin denied');
check(SchemaStudioGalleryListSource::build($helper,$origin,$instance)['issues']===[['reason'=>'adapter_unavailable']],'SS028 Gallery optional dependency absent');
$before=$mx->reads;
$empty=new SchemaStudioGalleryReader($mx,401,'web',[]);
check($build(null,null,$empty)['issues']===[['reason'=>'visibility_unconfirmed']]&&$mx->reads===$before,'SS028 Gallery no visibility means no database read');
$empty=new SchemaStudioGalleryReader($mx,401,'web',[51=>[]]);
check($build(null,null,$empty)['found']===0&&$build(null,null,$empty)['items']===[],'SS028 Gallery empty visible album');
$b=$instance;$b['list']=['source'=>'gallery','value'=>'53'];
check($build($b,null,new SchemaStudioGalleryReader($mx,401,'web',[53=>[$row(1)]]))['issues']===[['reason'=>'album_unavailable']],'SS028 Gallery inactive album');
$b['list']['value']='99';
check($build($b,null,new SchemaStudioGalleryReader($mx,401,'web',[99=>[$row(1)]]))['issues']===[['reason'=>'album_unavailable']],'SS028 Gallery missing album');
$mx->albumContexts[51]=[new modResource(['album'=>51,'context_key'=>'other'])];
check($build()['issues']===[['reason'=>'album_context_denied']],'SS028 Gallery cross context denied');
$mx->albumContexts[51]=[];
check($build()['accepted']===2,'SS028 Gallery unassigned context still requires visibility');
$mx->galleryItems[1]->data['deny']=true;
check($build()['accepted']===1,'SS028 Gallery explicit item ACL denied');
unset($mx->galleryItems[1]->data['deny']);
$dup=new SchemaStudioGalleryReader($mx,401,'web',[51=>[$row(1),$row('1'),$row(2)]]);
check($build(null,null,$dup)['accepted']===1,'SS028 Gallery duplicate IDs excluded');
$unsafe=new SchemaStudioGalleryReader($mx,401,'web',[51=>[$row(1,'https://example.test/a.jpg?token=PRIVATE_TOKEN'),$row(2,'https://example.test/%2e%2e/a.jpg'),$row(7,'https://example.test/x.php/a.jpg')]]);
$u=$build(null,null,$unsafe);
check($u['items']===[]&&strpos(json_encode($u),'PRIVATE_TOKEN')===false,'SS028 Gallery unsafe and signed URLs omitted');
$big=new SchemaStudioGalleryReader($mx,401,'web',[51=>array_fill(0,201,$row(1))]);
check($build(null,null,$big)['truncated']===true&&$build(null,null,$big)['items']===[],'SS028 Gallery candidate bound');
$mx->fail=true;
check($build()['issues']===[['reason'=>'gallery_read_failed']],'SS028 Gallery database failure closed without private exception');
$mx->fail=false;
$origin->tv['album_id']='';
check($build()['issues']===[['reason'=>'invalid_album_id']],'SS028 Gallery empty album TV');
$origin->tv['album_id']='51,52';
check($build()['issues']===[['reason'=>'invalid_album_id']],'SS028 Gallery TV not resource IDs');
$origin->tv['album_id']='@CODE hidden';
check($build()['issues']===[['reason'=>'unavailable_tv']],'SS028 Gallery existing TV literal ACL guard');
$origin->tv['album_id']='51';
$b=$instance;$b['properties']['name']['value']='filename';
try{$build($b);throw new RuntimeException('forbidden mapping');}catch(InvalidArgumentException $e){check(true,'SS028 Gallery property allowlist');}
$b=$instance;$b['properties']['name']['source']='manual';
try{$build($b);throw new RuntimeException('manual mapping');}catch(InvalidArgumentException $e){check(true,'SS028 Gallery no manual member value');}
$graph=SchemaStudioItemListGraph::build($helper,$origin,[$instance],[],$reader);
check(count($graph['graph'])===3&&$graph['graph'][0]['numberOfItems']===2,'SS028 Gallery ItemList composition');
check($graph['graph'][0]['itemListElement'][0]['item']['@id']===$a['items'][0]['@id'],'SS028 Gallery graph preserves order');
check(SchemaStudioItemListGraph::build($helper,$origin,[$instance])['graph']===[],'SS028 Gallery no automatic activation');
// A trusted, eligible image has its own identity, never an identity of a MODX resource.
require_once dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/managerdiagnostics.class.php';
$gdiag=SchemaStudioItemListGraph::build($helper,$origin,[$instance],[],$reader);
$gfind=function($issues,$reason,$id=null){return array_values(array_filter($issues,function($i)use($reason,$id){return ($i['reason']??null)===$reason&&($id===null||($i['diagnostic_gallery_member']['item_id']??null)===$id);}));};
$missing=$gfind($gdiag['issues'],'missing',1);
check(count($missing)===1&&($missing[0]['property']??null)==='thumbnailUrl'&&($missing[0]['effect']??null)==='property_omitted'&&!isset($missing[0]['diagnostic_entity_id']),'SS028 001D actual Gallery optional property omitted and internal entity stripped');
$gd=new SchemaStudioManagerDiagnostics($mx,$helper,$origin,['instances'=>[$instance]]);
$reads=$mx->reads;$safe=$gd->issue(['stage'=>'ItemList']+$missing[0]);
check(($safe['item']['id']??null)===401&&($safe['gallery_item_id']??null)===1&&($safe['source_key']??null)==='thumbnail'&&($safe['source_tv']??null)==='album_id'&&($safe['effect']??null)==='property_omitted'&&!isset($safe['resource_id'])&&!isset($safe['diagnostic_gallery_member'])&&$mx->reads===$reads,'SS028 001D manager Gallery identity, parent, configured source and no additional Gallery query');
$privateIssues=$gfind($gdiag['issues'],'gallery_membership_denied');
check(count($privateIssues)>0,'SS028 001D membership failure exists');
$hidden=$gd->issue(['stage'=>'ItemList']+$privateIssues[0]);
check(!isset($hidden['gallery_item_id'])&&!isset($hidden['row'])&&!isset($hidden['item']),'SS028 001D rejected Gallery membership has no manager identity');
$spoof=['stage'=>'ItemList','instance'=>$instance['id'],'reason'=>'missing','property'=>'thumbnailUrl','row'=>7,'gallery_item_id'=>1,'resource_id'=>1];
$hidden=$gd->issue($spoof);check(!isset($hidden['gallery_item_id'])&&!isset($hidden['row'])&&!isset($hidden['item']),'SS028 001D generic row and resource IDs not interpreted as Gallery provenance');
$hidden=$gd->issue(array_replace($spoof,['diagnostic_gallery_member'=>['origin_id'=>402,'item_id'=>1]]));check(!isset($hidden['gallery_item_id'])&&!isset($hidden['item']),'SS028 001D wrong Gallery origin refused');
$hidden=$gd->issue(array_replace($spoof,['diagnostic_gallery_member'=>['origin_id'=>401,'item_id'=>'1']]));check(!isset($hidden['gallery_item_id'])&&!isset($hidden['item']),'SS028 001D non-integer Gallery ID refused');
$legacy=[['@type'=>'ImageObject','@id'=>'https://example.test/401/#gallery-image-1','name'=>'Incompatible existing name']];
$conflicted=SchemaStudioItemListGraph::build($helper,$origin,[$instance],$legacy,$reader);
$missing=$gfind($conflicted['issues'],'missing',1);check(count($missing)===1&&($missing[0]['effect']??null)==='item_omitted','SS028 001D late Gallery conflict overrides property-only effect');
$unconfirmed=SchemaStudioItemListGraph::build($helper,$origin,[$instance]);
check($unconfirmed['graph']===[]&&count($gfind($unconfirmed['issues'],'adapter_unavailable'))===1&&!isset($gd->issue(['stage'=>'ItemList']+$unconfirmed['issues'][0])['gallery_item_id']),'SS028 001D unavailable provider remains generic and inactive');

// Image 2 has all selected properties and previously generated no property finding.
$legacy=[['@type'=>'ImageObject','@id'=>'https://example.test/401/#gallery-image-2','name'=>'Different name']];
$late=SchemaStudioItemListGraph::build($helper,$origin,[$instance],$legacy,$reader);
$issues=$gfind($late['issues'],'legacy_identity_conflict',2);
check(count($issues)===1&&($issues[0]['effect']??null)==='item_omitted'&&!isset($issues[0]['row'])&&!isset($issues[0]['resource_id'])&&$late['stats'][$instance['id']]['generated']===1,'SS028 001F late Gallery conflict identifies verified image without prior property issue');
$reads=$mx->reads;$safe=$gd->issue(['stage'=>'ItemList']+$issues[0]);
check(($safe['gallery_item_id']??null)===2&&($safe['item']['id']??null)===401&&($safe['source_type']??null)==='gallery-tv'&&($safe['source_tv']??null)==='album_id'&&!isset($safe['property'])&&!isset($safe['diagnostic_gallery_member'])&&$mx->reads===$reads,'SS028 001F late Gallery conflict safely projected without new Gallery query');
$save=$mx->galleryItems[2]->data;$mx->galleryItems[2]->data['name']=str_repeat('n',1000);$mx->galleryItems[2]->data['description']=str_repeat('x',65000);
$late=SchemaStudioItemListGraph::build($helper,$origin,[$instance],[],$reader);$issues=$gfind($late['issues'],'entity_size',2);
check(count($issues)===1&&($issues[0]['effect']??null)==='item_omitted'&&$late['stats'][$instance['id']]['generated']===1,'SS028 001F oversized Gallery member attributed only after eligibility proof');
$mx->galleryItems[2]->data=$save;
$members=[['stale'=>true]];$g=SchemaStudioGalleryListSource::build($helper,$origin,$instance,null,$members);
check($members===[]&&$g['issues']===[['reason'=>'adapter_unavailable']],'SS028 001F absent Gallery provider clears side channel');
$members=[];$g=SchemaStudioGalleryListSource::build($helper,$origin,$instance,$reader,$members);
check(array_column(array_column($members,'diagnostic_gallery_member'),'item_id')===[2,1],'SS028 001F only accepted Gallery members populate side channel');
$before=SchemaStudioGalleryListSource::build($helper,$origin,$instance,$reader);
check($before===$g,'SS028 001F optional side channel does not change adapter return');

echo 'SS028 GALLERY ADAPTER PASS'.PHP_EOL;
