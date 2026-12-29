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
    /** Standard Gallery 2.0.5 local public file source only. The administrator declares
     * the display selection; no claim that custom page templates have been inspected.
     * Never invoke Gallery snippets, connector, phpThumb or a custom media source. */
    public static function configured(SchemaStudioModxBase $m,SchemaStudioResourceHelper $helper,$origin,array $list,?int &$probe=null,bool $managerPreview=false) {
        try {
            $probe=1;
            if (!isset($list['selection'])||!$helper->isPublic($origin)) return null;
            $selection=SchemaStudioConfiguredSelection::validate($list['selection'],$list['source']);
            $value=$list['source']==='gallery-tv'?$helper->tvValue($origin,$list['value']):$list['value'];
            $id=self::id(is_string($value)?trim($value):$value);if ($id===null) return null;
            $context=$origin->get('context_key');
            $previewSite=null;
            if (!isset($m->context)) return null;
            if ($m->context->get('key')!==$context) {
                if (!$managerPreview) return null;
                $previewSite=self::previewSite($m,$helper,$origin,$probe);
                if ($previewSite===null) return null;
            }
            $probe=2;
            $packageClass=SchemaStudioModxCompat::is3()?'MODX\\Revolution\\Transport\\modTransportPackage':'transport.modTransportPackage';
            $package=$m->getObject($packageClass,['signature'=>'gallery-2.0.5-pl']);
            if (!$package||!$package->get('installed')||$package->get('disabled')) return null;
            $probe=3;
            $core=rtrim(MODX_CORE_PATH,'/\\').'/components/gallery/';
            $configured=$m->getOption('gallery.core_path',null,$core);
            $configured=str_replace('{core_path}',rtrim(MODX_CORE_PATH,'/\\').'/',(string)$configured);
            if (realpath($core)!==rtrim($core,'/')||realpath($configured)!==rtrim($core,'/')||is_link($core)||
                realpath($core.'model')!==$core.'model') return null;
            // Exact tested Gallery version and class bytes, not just a historical registry row.
            foreach(['galitem.class.php'=>'08edf27270fc4ffcf131d83f6443b78cddcd348f706cbd4c12200b6a96854ed2',
                'galalbum.class.php'=>'a5f2db20f2531cd2c46304dcea21004f402859a504ce705b9e37319405dd9c66',
                'galalbumitem.class.php'=>'734ce74d2e21b7a96141baa8eff7368d79c4bc277081604211c142ddfe1e7dcc',
                'galalbumcontext.class.php'=>'242704a290dc763de3ec8a510f19d66d5e7a97b573ecaf47dc959a156d2c0acd'] as $name=>$digest) {
                $file=$core.'model/gallery/'.$name;
                if (realpath($file)!==$file||!is_file($file)||hash_file('sha256',$file)!==$digest) return null;
            }
            if (!$m->addPackage('gallery',$core.'model/')) return null;
            $probe=4;
            // Reject any explicit media-source ACL, independent of the current visitor's privileges.
            $mediaId=self::id($m->getOption('gallery.mediaSource',null,1));if ($mediaId===null) return null;
            $accessClass=SchemaStudioModxCompat::is3()?'MODX\\Revolution\\Sources\\modAccessMediaSource':'sources.modAccessMediaSource';
            $table=$m->getTableName($accessClass);
            if (!is_string($table)||!preg_match('/\A(?:`[A-Za-z0-9_]+`|[A-Za-z0-9_]+)\z/D',$table)) return null;
            $stmt=$m->prepare('SELECT COUNT(*) FROM '.$table.' WHERE target=:target');
            if (!$stmt||!$stmt->execute([':target'=>$mediaId])) return null;
            $count=$stmt->fetchColumn();if ($stmt->errorCode()!=='00000'||!in_array($count,[0,'0'],true)) return null;
            // Read only the built-in root filesystem source's stored properties; do not
            // instantiate or initialize any custom media source or modify native session state.
            $probe=5;
            $mediaClass=SchemaStudioModxCompat::is3()?'MODX\\Revolution\\Sources\\modMediaSource':'sources.modMediaSource';
            $table=$m->getTableName($mediaClass);
            if (!is_string($table)||!preg_match('/\A(?:`[A-Za-z0-9_]+`|[A-Za-z0-9_]+)\z/D',$table)) return null;
            $stmt=$m->prepare('SELECT class_key,properties FROM '.$table.' WHERE id=:id');
            if (!$stmt||!$stmt->execute([':id'=>$mediaId])) return null;
            $media=$stmt->fetch(PDO::FETCH_ASSOC);
            if ($stmt->errorCode()!=='00000'||!is_array($media)||!self::rootMedia($media,SchemaStudioModxCompat::is3())) return null;
            $root=rtrim(MODX_BASE_PATH,'/\\');$baseUrl=MODX_BASE_URL;
            if (realpath($root)!==$root||$baseUrl!=='/'||rtrim((string)$m->getOption('base_path',null,MODX_BASE_PATH),'/\\')!==$root||$m->getOption('base_url',null,MODX_BASE_URL)!==$baseUrl) return null;
            $probe=6;
            // Exact standard local path/URL pair; no remote host or private core/manager path.
            $path=$m->call('galAlbum','getFilesPath',[$m]);$filesUrl=$m->call('galAlbum','getFilesUrl',[$m]);
            if (!is_string($path)||!is_string($filesUrl)||!is_string($baseUrl)||!preg_match('~\A/(?:[A-Za-z0-9_-]+/)*\z~D',$baseUrl)) return null;
            $path=rtrim($path,'/');
            if (realpath($path)!==$path||($path!==$root.'/assets/gallery'&&strpos($path,$root.'/assets/gallery/')!==0)||is_link($path)) return null;
            $relative=substr($path,strlen($root)+1).'/';
            if (!preg_match('~\Aassets/(?:[A-Za-z0-9_-]+/)+\z~D',$relative)||$filesUrl!==$baseUrl.$relative) return null;
            $site=SchemaStudioGlobalGraph::url($previewSite??$helper->siteUrl());$parts=$site===null?null:parse_url($site);
            if (!$parts||isset($parts['query'])||isset($parts['fragment'])) return null;
            $host=$parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'');
            $probe=7;
            $album=$m->getObject('galAlbum',['id'=>$id]);
            if (!self::permitted($album)||(int)$album->get('active')!==1) return null;
            // Query is bounded before loading any member objects. Do not silently truncate
            // a gallery that exceeds the existing candidate budget.
            $probe=8;
            $links=self::configuredLinks($m,$id);
            if ($links===null) return null;
            $items=[];$seen=[];
            foreach($links as $link) {
                $itemId=self::id($link->get('item'));
                if ($itemId===null||isset($seen[$itemId])||(int)$link->get('album')!==$id) return null;
                $seen[$itemId]=true;
                if (!self::permitted($link)) continue;
                $item=$m->getObject('galItem',['id'=>$itemId]);
                if (!self::permitted($item)||(int)$item->get('active')!==1||$item->get('mediatype')!=='image') continue;
                $items[$itemId]=['rank'=>$link->get('rank'),'id'=>$itemId,'createdon'=>$item->get('createdon'),'item'=>$item];
            }
            // Gallery rank/ID/date sorts use source-specific stable numeric values.
            $probe=9;
            $keys=SchemaStudioConfiguredSelection::keys($items,$selection,static function($row,$order){
                $v=$row[$order];if ($order==='createdon'&&is_string($v)&&!is_numeric($v)) { $t=strtotime($v);return $t===false?null:$t; }return $v;
            });
            $visible=[];
            foreach($keys as $itemId) {
                $filename=$items[$itemId]['item']->get('filename');
                // Reject ambiguous paths, percent encoding, traversal and symlinks.
                if (!is_string($filename)||!preg_match('~\A(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\z~D',$filename)) continue;
                $file=$path.'/'.$filename;$image=self::imageUrl($host.$filesUrl.$filename);
                if ($image===null||realpath($file)!==$file||!is_file($file)||!is_readable($file)||is_link($file)) continue;
                $visible[]=['id'=>$itemId,'image'=>$image];
            }
            $probe=10;
            return new self($m,(int)$origin->get('id'),$context,[$id=>$visible]);
        } catch (Throwable $e) {return null;}
    }
    /** Cross-context access is limited to the authorized internal CMP preview.
     * MODX initializes a context from system config + that context's prepared config.
     * Compare every option consumed by the exact Gallery file/path methods; do not
     * inherit manager/user overrides or switch the native context/session. A different
     * public host, custom media/path setting, or unavailable config remains fail closed. */
    private static function previewSite(SchemaStudioModxBase $m,SchemaStudioResourceHelper $helper,$origin,?int &$probe): ?string {
        $probe=11;
        if (!isset($m->context,$m->user)||$m->context->get('key')!=='mgr'||!$m->user->get('sudo')||!$m->user->hasSessionContext('mgr')) return null;
        $key=$origin->get('context_key');$target=$m->getContext($key);
        $probe=12;
        if (!$target||$target->get('key')!==$key||!is_array($target->config??null)||!is_array($m->_systemConfig??null)) return null;
        $options=array_replace($m->_systemConfig,$target->config);
        $probe=13;
        $defaults=['base_path'=>MODX_BASE_PATH,'base_url'=>MODX_BASE_URL,'core_path'=>MODX_CORE_PATH,
            'assets_path'=>MODX_BASE_PATH.'assets/','assets_url'=>MODX_BASE_URL.'assets/',
            'gallery.core_path'=>rtrim(MODX_CORE_PATH,'/\\').'/components/gallery/',
            'gallery.mediaSource'=>1];
        $basePath=$options['base_path']??MODX_BASE_PATH;$baseUrl=$options['base_url']??MODX_BASE_URL;
        if (!is_string($basePath)||!is_string($baseUrl)) return null;
        $defaults['gallery.files_path']=$basePath.'assets/gallery/';
        $defaults['gallery.files_url']=$baseUrl.'assets/gallery/';
        $probe=19;
        foreach($defaults as $name=>$default) {
            ++$probe;
            $value=array_key_exists($name,$options)?$options[$name]:$default;
            $active=$m->getOption($name,null,$default);
            if ((!is_string($value)&&!is_int($value))||(!is_string($active)&&!is_int($active))||(string)$value!==(string)$active) return null;
        }
        $probe=14;
        $site=SchemaStudioGlobalGraph::url($options['site_url']??'');
        $current=SchemaStudioGlobalGraph::url($helper->siteUrl());
        $resource=SchemaStudioGlobalGraph::url($helper->makeUrl($origin->get('id')));
        if ($site===null||$current===null||$resource===null) return null;
        $p=parse_url($site);$c=parse_url($current);$r=parse_url($resource);
        if (!$p||!$c||!$r||isset($p['query'])||isset($p['fragment'])||!in_array($p['path']??'', ['', '/'],true)) return null;
        $authority=static function($url){return [$url['scheme']??null,strtolower($url['host']??''),$url['port']??(($url['scheme']??'')==='https'?443:80)];};
        $probe=15;
        if ($authority($p)!==$authority($c)||$authority($p)!==$authority($r)) return null;
        return $site;
    }
    /** Distinguish an empty album from a failed or incomplete native collection read.
     * MySQL 8 reserves RANK; xPDO appends sort expressions verbatim. */
    private static function configuredLinks(SchemaStudioModxBase $m,int $id): ?array {
        $table=$m->getTableName('galAlbumItem');
        if (!is_string($table)||!preg_match('/\A(?:`[A-Za-z0-9_]+`|[A-Za-z0-9_]+)\z/D',$table)) return null;
        $stmt=$m->prepare('SELECT COUNT(*) FROM '.$table.' WHERE `album`=:album');
        if (!$stmt||!$stmt->execute([':album'=>$id])) return null;
        $count=$stmt->fetchColumn();
        if ($stmt->errorCode()!=='00000'||(!is_int($count)&&!is_string($count))||!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/D',(string)$count)|| (float)$count>SchemaStudioResourceHelper::MAX_CANDIDATES) return null;
        if ((int)$count===0) return [];
        $q=$m->newQuery('galAlbumItem',['album'=>$id]);if (!$q) return null;
        $q->sortby('`rank`','ASC');$q->sortby('`item`','ASC');$q->limit(SchemaStudioResourceHelper::MAX_CANDIDATES+1);
        $links=$m->getCollection('galAlbumItem',$q);
        if (!is_array($links)||count($links)!==(int)$count) return null;
        return $links;
    }
    private static function rootMedia(array $media,bool $modern): bool {
        $expected=$modern?'MODX\\Revolution\\Sources\\modFileMediaSource':'sources.modFileMediaSource';
        if (($media['class_key']??null)!==$expected||!array_key_exists('properties',$media)) return false;
        $raw=$media['properties'];
        if ($raw===null||$raw==='') $properties=[];
        elseif(is_string($raw)&&strlen($raw)<=65536) {
            // xPDO fields of phptype=array are stored as PHP serialized data in MODX 2/3.
            // Decode only bounded scalar/array data, never invoke PHP object deserialization.
            if (strncmp($raw,'a:',2)===0) {
                $pos=0;$budget=2048;
                try {$properties=self::mediaArrayValue($raw,$pos,$budget,0);}
                catch (InvalidArgumentException $e) {return false;}
                if ($pos!==strlen($raw)) return false;
            } else {$properties=json_decode($raw,true,16);}
            if(!is_array($properties)) return false;
        } else return false;
        // Native modFileMediaSource defaults: empty paths, relative=true, public.
        foreach(['basePath'=>'','baseUrl'=>'','basePathRelative'=>true,'baseUrlRelative'=>true,'visibility'=>'public'] as $name=>$default) {
            if (!array_key_exists($name,$properties)) continue;
            $p=$properties[$name];if (!is_array($p)||!array_key_exists('value',$p)) return false;
            if (is_bool($default)) {if (!in_array($p['value'],[true,1,'1'],true)) return false;}
            elseif($p['value']!==$default) return false;
        }
        // The native storage format is a keyed property map, not an arbitrary list.
        foreach(array_keys($properties) as $key) if (!is_string($key)) return false;
        return true;
    }
    /** Bounded data-only subset of PHP serialize: arrays, strings, bools, ints, null.
     * No objects, references, duplicate keys, trailing bytes, or implicit key coercion. */
    private static function mediaArrayValue(string $raw,int &$pos,int &$budget,int $depth) {
        if (--$budget<0 || $depth>16 || $pos>=strlen($raw)) throw new InvalidArgumentException('Invalid media properties');
        $tag=$raw[$pos];
        if (substr($raw,$pos,2)==='N;') {$pos+=2;return null;}
        if ($tag==='b' && preg_match('/\Gb:([01]);/',$raw,$m,0,$pos)) {$pos+=strlen($m[0]);return $m[1]==='1';}
        if ($tag==='i' && preg_match('/\Gi:(-?(?:0|[1-9][0-9]{0,18}));/',$raw,$m,0,$pos)) {
            $v=(int)$m[1];if ((string)$v!==$m[1]) throw new InvalidArgumentException('Invalid media integer');
            $pos+=strlen($m[0]);return $v;
        }
        if ($tag==='s' && preg_match('/\Gs:(0|[1-9][0-9]{0,4}):"/',$raw,$m,0,$pos)) {
            $pos+=strlen($m[0]);$n=(int)$m[1];
            if ($n>strlen($raw)-$pos-2 || substr($raw,$pos+$n,2)!=='";') throw new InvalidArgumentException('Invalid media string');
            $v=substr($raw,$pos,$n);$pos+=$n+2;return $v;
        }
        if ($tag==='a' && preg_match('/\Ga:(0|[1-9][0-9]{0,2}):\{/',$raw,$m,0,$pos)) {
            $pos+=strlen($m[0]);$n=(int)$m[1];$v=[];
            if ($n>512) throw new InvalidArgumentException('Invalid media array');
            for ($i=0;$i<$n;$i++) {
                $key=self::mediaArrayValue($raw,$pos,$budget,$depth+1);
                if (!is_int($key)&&!is_string($key)) throw new InvalidArgumentException('Invalid media key');
                // PHP's native serializer uses integer tokens for integer keys.
                if (is_string($key)&&is_int(array_key_first([$key=>true]))) throw new InvalidArgumentException('Invalid media key');
                if (array_key_exists($key,$v)) throw new InvalidArgumentException('Duplicate media key');
                $v[$key]=self::mediaArrayValue($raw,$pos,$budget,$depth+1);
            }
            if (substr($raw,$pos,1)!=='}') throw new InvalidArgumentException('Invalid media array');
            ++$pos;return $v;
        }
        throw new InvalidArgumentException('Invalid media data');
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
