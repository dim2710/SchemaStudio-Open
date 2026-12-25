<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once dirname(__DIR__).'/config/entitybuilder.class.php';

/**
 * Read-only bridge for Gallery's galAlbum/galAlbumItem/galItem/galAlbumContext model.
 * Construct only after verifying the installed Gallery model and obtaining a trusted,
 * page-specific selection from the public renderer. Never construct from request/config JSON.
 */
final class SchemaStudioGalleryReader {
    private $modx,$originId,$context,$albums;

    public function __construct(SchemaStudioModxBase $modx,$originId,$context,array $visibleAlbums) {
        $this->modx=$modx;
        $this->originId=(int)$originId;
        $this->context=$context;
        $this->albums=$visibleAlbums;
    }
    private static function permitted($object) {
        return $object && (!is_callable([$object,'checkPolicy']) || $object->checkPolicy('view'));
    }
    public static function id($value) {
        if (!is_string($value) && !is_int($value)) return null;
        $s=(string)$value;
        return preg_match('/^[1-9][0-9]{0,9}$/D',$s) &&
            (float)$s<=min(4294967295,PHP_INT_MAX)?(int)$s:null;
    }
    /** Only direct, absolute public image URLs supplied by the trusted renderer.
     * Do not synthesize connector/phpThumb URLs, use filesystem paths or publish signed URLs. */
    private static function imageUrl($value) {
        $url=SchemaStudioGlobalGraph::url($value);
        if ($url===null) return null;
        $p=parse_url($url);
        if (isset($p['query']) || isset($p['fragment'])) return null;
        $path=$p['path']??'';
        $decoded=rawurldecode($path);
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)|\\\\|[\x00-\x20\x7f%]|(?:^|/)[^/]*\.(?:php[0-9]*|phtml|phar)(?:/|$)~i',$decoded)) return null;
        return preg_match('~\.(?:jpe?g|png|gif|webp|avif|bmp|tiff?|ico)$~i',$decoded)?$url:null;
    }
    private static function emptyResult($reason=null) {
        return ['rows'=>[],'found'=>0,'truncated'=>false,'issues'=>$reason===null?[]:[['reason'=>$reason]]];
    }
    public function read($origin,$albumId) {
        if ((int)$origin->get('id')!==$this->originId || $origin->get('context_key')!==$this->context ||
            !array_key_exists($albumId,$this->albums)) return self::emptyResult('visibility_unconfirmed');
        $visible=$this->albums[$albumId];
        if (!is_array($visible) || array_keys($visible)!==array_keys(array_values($visible))) return self::emptyResult('invalid_visible_selection');
        $result=self::emptyResult();$result['found']=count($visible);
        if (count($visible)>SchemaStudioResourceHelper::MAX_CANDIDATES) {
            $result['truncated']=true;$result['issues'][]=['reason'=>'gallery_candidate_budget'];return $result;
        }
        try {
            $album=$this->modx->getObject('galAlbum',['id'=>$albumId]);
            if (!self::permitted($album) || (int)$album->get('id')!==$albumId || (int)$album->get('active')!==1) {
                $result['issues'][]=['reason'=>'album_unavailable'];return $result;
            }
            $q=$this->modx->newQuery('galAlbumContext',['album'=>$albumId]);
            if (!$q) throw new RuntimeException('Gallery context query unavailable');
            $q->limit(SchemaStudioResourceHelper::MAX_CANDIDATES+1);
            $contexts=$this->modx->getCollection('galAlbumContext',$q);
            if (!is_array($contexts) || count($contexts)>SchemaStudioResourceHelper::MAX_CANDIDATES) {
                $result['issues'][]=['reason'=>'album_context_unavailable'];return $result;
            }
            // Unassigned albums still require page-specific public visibility proof.
            $allowed=count($contexts)===0;
            foreach($contexts as $row) {
                if ((int)$row->get('album')!==$albumId) throw new RuntimeException('Invalid album context');
                if ($row->get('context_key')===$this->context) $allowed=true;
            }
            if (!$allowed) {$result['issues'][]=['reason'=>'album_context_denied'];return $result;}
            $counts=[];$ids=[];
            foreach($visible as $i=>$row) {
                $id=is_array($row)?self::id($row['id']??null):null;$ids[$i]=$id;
                if ($id!==null) $counts[$id]=($counts[$id]??0)+1;
            }
            foreach($visible as $i=>$row) {
                $id=$ids[$i];
                if ($id===null || $counts[$id]!==1) {
                    $result['issues'][]=['row'=>$i+1,'reason'=>$id===null?'invalid_gallery_item':'duplicate_gallery_item'];continue;
                }
                $link=$this->modx->getObject('galAlbumItem',['album'=>$albumId,'item'=>$id]);
                if (!self::permitted($link) || (int)$link->get('album')!==$albumId || (int)$link->get('item')!==$id) {
                    $result['issues'][]=['row'=>$i+1,'reason'=>'gallery_membership_denied'];continue;
                }
                $item=$this->modx->getObject('galItem',['id'=>$id]);
                if (!self::permitted($item) || (int)$item->get('id')!==$id ||
                    (int)$item->get('active')!==1 || $item->get('mediatype')!=='image') {
                    $result['issues'][]=['row'=>$i+1,'reason'=>'gallery_item_unavailable'];continue;
                }
                $image=self::imageUrl($row['image']??null);
                if ($image===null) {
                    $result['issues'][]=['row'=>$i+1,'reason'=>'gallery_image_url_unverified'];continue;
                }
                $result['rows'][]=['id'=>$id,'image'=>$image,
                    'thumbnail'=>self::imageUrl($row['thumbnail']??null),
                    'name'=>$item->get('name'),'description'=>$item->get('description')];
            }
        } catch (Throwable $e) {
            // No table/path/exception detail or partially read data may escape a failed read.
            $result['rows']=[];$result['issues']=[['reason'=>'gallery_read_failed']];
        }
        return $result;
    }
}

final class SchemaStudioGalleryListSource {
    private static function emptyResult($reason=null) {
        return ['items'=>[],'found'=>0,'accepted'=>0,'excluded'=>0,'truncated'=>false,
            'issues'=>$reason===null?[]:[['reason'=>$reason]]];
    }
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $instance,?SchemaStudioGalleryReader $reader=null,?array &$members=null) {
        if ($members!==null) $members=[];
        SchemaStudioInstanceConfig::validate([$instance],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
        $source=$instance['list']['source'];
        if (!in_array($source,['gallery','gallery-tv'],true) || $instance['itemType']!=='ImageObject')
            throw new InvalidArgumentException('SS028_INVALID_GALLERY_SOURCE');
        if (!$instance['enabled']) return self::emptyResult();
        if (!$origin || !$helper->isPublic($origin)) return self::emptyResult('excluded_origin');
        if ($reader===null) return self::emptyResult('adapter_unavailable');
        $url=$helper->makeUrl($origin->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null)
            return self::emptyResult('invalid_identity');
        $value=$source==='gallery-tv'?$helper->tvValue($origin,$instance['list']['value']):$instance['list']['value'];
        if ($value===null && $source==='gallery-tv') return self::emptyResult('unavailable_tv');
        if (is_string($value)) $value=trim($value);
        $albumId=SchemaStudioGalleryReader::id($value);
        if ($albumId===null) return self::emptyResult('invalid_album_id');
        $data=$reader->read($origin,$albumId);
        $out=self::emptyResult();$out['found']=$data['found'];$out['truncated']=$data['truncated'];$out['issues']=$data['issues'];
        foreach($data['rows'] as $row) {
            $values=[];
            foreach($instance['properties'] as $name=>$p) if ($p['enabled']) $values[$name]=$row[$p['value']]??null;
            $built=SchemaStudioEntityBuilder::fromValues($helper,'ImageObject',$url.'#gallery-image-'.$row['id'],$values);
            foreach($built['issues'] as $issue) $out['issues'][]=$issue+
                ['diagnostic_gallery_member'=>['origin_id'=>(int)$origin->get('id'),'item_id'=>$row['id']]]+
                ($built['node']===null?['effect'=>'item_omitted']:['diagnostic_entity_id'=>$built['node']['@id']]);
            if ($built['node']!==null) {
                if ($members!==null) $members[]=['diagnostic_gallery_member'=>['origin_id'=>(int)$origin->get('id'),'item_id'=>$row['id']]];
                $out['items'][]=$built['node'];
            }
        }
        $out['accepted']=count($out['items']);$out['excluded']=$out['found']-$out['accepted'];
        return $out;
    }
}
