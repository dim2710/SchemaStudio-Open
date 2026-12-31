<?php

// SchemaStudio: protect internal PHP files from direct HTTP access.
if (PHP_SAPI !== 'cli' && (
    !defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) &&
     realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__)
)) {
    http_response_code(403);
    exit;
}


class SchemaStudioResourceHelper {
    /** @var modX */
    protected $modx;
    private $_managerPreview;

    public function __construct(SchemaStudioModxBase $modx, bool $managerPreview = false) {
        $this->modx = $modx;
        $this->_managerPreview = $managerPreview;
    }

    public function getResource($id) {
        return $this->modx->getObject(SchemaStudioModxCompat::model('modResource'), array('id' => (int)$id, 'deleted' => 0));
    }

    public function makeUrl($resourceId) {
        return $this->modx->makeUrl((int)$resourceId, '', '', 'full');
    }

    public function siteUrl() {
        $url = $this->modx->getOption('site_url');
        return rtrim($url, '/') . '/';
    }

    /** Public eligibility is independent of manager sudo privileges. */
    public function isPublic($resource, $context = null) {
        if (!($resource instanceof SchemaStudioResourceBase)
            || (int)$resource->get('id') <= 0 || $resource->get('deleted')
            || !$resource->get('published')) return false;
        $key = (string)$resource->get('context_key');
        if ($key === '' || $key === 'mgr' || ($context !== null && $key !== $context)) return false;
        if (!SchemaStudioModxCompat::is3() && $resource->get('privateweb')) return false;
        try {
            if (!$resource->checkPolicy('load') || !$resource->checkPolicy('view')) return false;
            $ctx = $this->modx->getContext($key);
            if (!$ctx || !$ctx->checkPolicy('load')) return false;
            return $this->_anonymousAllows($ctx, $key, 'load')
                && $this->_anonymousAllows($resource, $key, 'load')
                && $this->_anonymousAllows($resource, $key, 'view');
        } catch (\Throwable $e) { return false; }
    }

    private $_anonymousAcl = array();
    private function _anonymousAllows($object, $context, $permission) {
        $m = $this->modx;
        $policy = $m->getTableName(SchemaStudioModxCompat::model('modAccessPolicy'));
        if ($object instanceof SchemaStudioResourceBase) {
            $access = $m->getTableName(SchemaStudioModxCompat::model('modAccessResourceGroup'));
            $membership = $m->getTableName(SchemaStudioModxCompat::model('modResourceGroupResource'));
            $sql = "SELECT A.principal_class,A.principal,A.authority,P.data FROM {$access} A
                JOIN {$membership} R ON R.document_group=A.target
                LEFT JOIN {$policy} P ON P.id=A.policy
                WHERE R.document=:target
                AND (A.context_key=:context OR A.context_key IS NULL OR A.context_key='')";
            $params = array(':target'=>(int)$object->get('id'), ':context'=>$context);
        } else {
            $access = $m->getTableName(SchemaStudioModxCompat::model('modAccessContext'));
            $sql = "SELECT A.principal_class,A.principal,A.authority,P.data FROM {$access} A
                LEFT JOIN {$policy} P ON P.id=A.policy WHERE A.target=:target";
            $params = array(':target'=>$context);
        }
        $cacheKey = $context . ':' . ($object instanceof SchemaStudioResourceBase ? (int)$object->get('id') : 'context');
        if (!array_key_exists($cacheKey, $this->_anonymousAcl)) {
            $rows = $this->_readAclRows($sql, $params);
            if ($rows === null) return false;
            $this->_anonymousAcl[$cacheKey] = $rows;
        }
        $rows = $this->_anonymousAcl[$cacheKey];
        if (!$rows) return true;
        foreach ($rows as $grant) {
            if (!in_array($grant['principal_class'], array('modUserGroup', 'MODX\\Revolution\\modUserGroup'), true)) return false;
        }
        foreach ($rows as $grant) {
            if ((string)$grant['principal'] !== '0'
                || !is_numeric($grant['authority']) || (int)$grant['authority'] < 0
                || !is_string($grant['data'])) continue;
            $data = json_decode($grant['data'], true);
            if (is_array($data) && isset($data[$permission])
                && in_array($data[$permission], array(true, 1, '1'), true)) return true;
        }
        return false;
    }

    private function _readAclRows($sql, array $params): ?array
    {
        $stmt = $this->modx->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) return null;
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) && $stmt->errorCode() === '00000' ? $rows : null;
    }

    private $_anonymousTvAcl = array();
    private $_tvAclOptions = array();

    private function _publicTvAllows($tvId, $category, $context): bool
    {
        if (!(is_int($category) || is_string($category)) || !ctype_digit((string)$category)
            || !is_string($context) || $context === '' || $context === 'mgr') return false;
        $category = (int)$category;
        $key = $context.':'.$tvId.':'.$category;
        if (!array_key_exists($key, $this->_anonymousTvAcl)) {
            $this->_anonymousTvAcl[$key] = $this->_readPublicTvAccess($tvId, $category, $context);
        }
        return $this->_anonymousTvAcl[$key];
    }

    private function _readPublicTvAccess($tvId, $category, $context): bool
    {
        // Native TV policy has two sources, TV resource groups and category ancestors.
        // Read both directly because loading native user attributes can change the session.
        $m = $this->modx;
        $policy = $m->getTableName(SchemaStudioModxCompat::model('modAccessPolicy'));
        $groupAccess = $m->getTableName(SchemaStudioModxCompat::model('modAccessResourceGroup'));
        $tvGroups = $m->getTableName(SchemaStudioModxCompat::model('modTemplateVarResourceGroup'));
        $groupRows = $this->_readAclRows(
            "SELECT A.principal_class,A.principal,A.authority,P.data FROM {$groupAccess} A
             JOIN {$tvGroups} T ON T.documentgroup=A.target
             LEFT JOIN {$policy} P ON P.id=A.policy
             WHERE T.tmplvarid=:tv AND (A.context_key=:context OR A.context_key IS NULL OR A.context_key='')",
            array(':tv'=>$tvId, ':context'=>$context)
        );
        if ($groupRows === null) return false;

        $categoryAccess = $m->getTableName(SchemaStudioModxCompat::model('modAccessCategory'));
        $closure = $m->getTableName(SchemaStudioModxCompat::model('modCategoryClosure'));
        $categoryRows = $this->_readAclRows(
            "SELECT C.ancestor,A.id AS acl_id,A.principal_class,A.principal,A.authority,P.data FROM {$closure} C
             LEFT JOIN {$categoryAccess} A ON A.target=C.ancestor
                 AND (A.context_key=:context OR A.context_key IS NULL OR A.context_key='')
             LEFT JOIN {$policy} P ON P.id=A.policy WHERE C.descendant=:category",
            array(':category'=>$category, ':context'=>$context)
        );
        if ($categoryRows === null) return false;
        $hasCategory = $category === 0;
        $categoryGrants = array();
        foreach ($categoryRows as $row) {
            if (!isset($row['ancestor']) || !array_key_exists('acl_id', $row)) return false;
            if ((int)$row['ancestor'] === $category) $hasCategory = true;
            if ($row['acl_id'] !== null) $categoryGrants[] = $row;
        }
        if (!$hasCategory) return false;
        if (!$groupRows && !$categoryGrants) return true;

        $options = $this->_publicTvAclOptions($context);
        if ($options === null) return false;
        $grants = array_merge(
            $options['access_resource_group_enabled'] ? $groupRows : array(),
            $options['access_category_enabled'] ? $categoryGrants : array()
        );
        if (!$grants) return true;

        $principalClass = SchemaStudioModxCompat::model('modUserGroup');
        $allowed = false;
        foreach ($grants as $row) {
            if (($row['principal_class'] ?? null) !== $principalClass
                || !ctype_digit((string)($row['principal'] ?? ''))
                || !ctype_digit((string)($row['authority'] ?? ''))) return false;
            if ((string)$row['principal'] !== '0') continue;
            $data = is_string($row['data'] ?? null) ? json_decode($row['data'], true) : null;
            if (!is_array($data)) return false;
            if (in_array($data['view'] ?? null, array(true, 1, '1'), true)) $allowed = true;
        }
        return $allowed;
    }

    private function _publicTvAclOptions($context): ?array
    {
        if (array_key_exists($context, $this->_tvAclOptions)) return $this->_tvAclOptions[$context];
        // Use persisted settings for the resource context, without current-user overrides.
        $system = $this->modx->getTableName(SchemaStudioModxCompat::model('modSystemSetting'));
        $contextSettings = $this->modx->getTableName(SchemaStudioModxCompat::model('modContextSetting'));
        $keys = "('access_resource_group_enabled','access_category_enabled')";
        $rows = $this->_readAclRows(
            "SELECT S.`key`,S.value,0 AS scoped FROM {$system} S WHERE S.`key` IN {$keys}
             UNION ALL SELECT C.`key`,C.value,1 AS scoped FROM {$contextSettings} C
             WHERE C.context_key=:context AND C.`key` IN {$keys}",
            array(':context'=>$context)
        );
        if ($rows === null) return null;
        $options = array('access_resource_group_enabled'=>true, 'access_category_enabled'=>true);
        $overrides = array();
        foreach ($rows as $row) {
            $key = $row['key'] ?? '';
            $scope = (string)($row['scoped'] ?? '');
            $value = $row['value'] ?? null;
            if (!array_key_exists($key, $options) || !in_array($scope, array('0','1'), true)
                || !in_array($value, array('', '0', '1', 0, 1, false, true), true)) return null;
            if ($scope === '1') $overrides[$key] = (bool)$value;
            else $options[$key] = (bool)$value;
        }
        return $this->_tvAclOptions[$context] = $overrides + $options;
    }

    public function normalizeUrl($url) {
        if (!is_scalar($url) || strlen((string)$url) > 10000) return '';
        $url = trim((string)$url);
        if ($url === '') return '';
        if (preg_match('~<img[^>]+src=["\']([^"\']+)["\']~i', $url, $m)) $url = $m[1];
        $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $url) && !preg_match('~^https?://~i', $url)) return '';
        if (strpos($url, '//') === 0) $url = 'https:' . $url;
        elseif (!preg_match('~^https?://~i', $url)) $url = rtrim($this->siteUrl(), '/') . '/' . ltrim($url, '/');
        return SchemaStudioGlobalGraph::url($url) ?? '';
    }

    /** Read literal TV data only, never render a TV or evaluate a MODX binding.
     * A TV must be assigned to this resource's actual template and accessible.
     */
    private $_tvDefinitions = array();
    private $_tvAssignments = array();
    public function tvValue(SchemaStudioResourceBase $resource, $name, bool $asUrl = false) {
        if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $name)) return null;
        try {
            return $this->_readTvValue($resource, $name, $asUrl);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function _readTvValue(SchemaStudioResourceBase $resource, $name, bool $asUrl) {
        if (!array_key_exists($name, $this->_tvDefinitions)) {
            $this->_tvDefinitions[$name] = $this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVar'), array('name'=>$name));
        }
        $tv = $this->_tvDefinitions[$name];
        if (!$tv) return null;
        $tvId = (int)$tv->get('id');
        $template = (int)$resource->get('template');
        if ($tvId <= 0 || $template <= 0) return null;
        if ($this->_managerPreview ? !$tv->checkPolicy('view')
            : !$this->_publicTvAllows($tvId, $tv->get('category'), $resource->get('context_key'))) return null;
        $key = $template . ':' . $tvId;
        if (!array_key_exists($key, $this->_tvAssignments)) {
            $this->_tvAssignments[$key] = (bool)$this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVarTemplate'), array('tmplvarid'=>$tvId,'templateid'=>$template));
        }
        if (!$this->_tvAssignments[$key]) return null;
        $row = $this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVarResource'), array('tmplvarid'=>$tvId,'contentid'=>(int)$resource->get('id')));
        $raw = $row ? $row->get('value') : $tv->get('default_text');
        if (!is_scalar($raw) || strlen((string)$raw) > self::MAX_FAQ_BYTES) return null;
        $raw = (string)$raw;
        // Do not publish dynamic instructions or attempt to resolve them.
        if (preg_match('//u', $raw)!==1 || preg_match('/^\s*@[a-z]/i', $raw) || strpos($raw, '[[')!==false) return null;
        if ($asUrl && trim($raw)!=='' && in_array($tv->get('type'), ['image','file'], true)) {
            return $this->_mediaTvUrl($resource, $tvId, $raw);
        }
        return $raw;
    }

    /** Read only the explicit assignment for this TV/context, not MODX's rendered
     * TV or media-source cache (which can initialize arbitrary drivers/plugins).
     * Native modMediaSource::findPolicy in MODX 2/3 scopes file-manager policy
     * to mgr. Only during matching public-context rendering may an exact mgr
     * user-group row be ignored for a literal URL. All other/unknown scopes,
     * principals and manager previews retain the conservative denial policy.
     * No assignment means native literal output; a broken assignment fails closed. */
    private $_mediaTvSources = [];
    private function _mediaTvSource(int $tvId, string $context): ?array {
        $m=$this->modx;
        $public=!$this->_managerPreview && $context!=='' && $context!=='mgr' &&
            isset($m->context) && $m->context->get('key')===$context;
        $key=$context.':'.$tvId.':'.($public?'public':'restricted');
        if (array_key_exists($key,$this->_mediaTvSources)) return $this->_mediaTvSources[$key];
        $prefix=SchemaStudioModxCompat::is3()?'MODX\\Revolution\\Sources\\':'sources.';
        $element=$m->getTableName($prefix.'modMediaSourceElement');
        $source=$m->getTableName($prefix.'modMediaSource');
        $access=$m->getTableName($prefix.'modAccessMediaSource');
        foreach ([$element,$source,$access] as $table) {
            if (!is_string($table)||!preg_match('/\A(?:`[A-Za-z0-9_]+`|[A-Za-z0-9_]+)\z/D',$table)) return null;
        }
        $params=[':tv'=>$tvId,':class'=>SchemaStudioModxCompat::model('modTemplateVar'),':context'=>$context];
        $aclScope='';
        if ($public) {
            // Exact byte comparison; NULL, blank, unknown and non-native rows
            // remain restrictive. Do not initialize a media driver or grant ACL.
            $aclScope=" AND (A.context_key IS NULL OR BINARY A.context_key<>BINARY 'mgr' OR A.principal_class IS NULL OR BINARY A.principal_class<>BINARY :mediaPrincipal)";
            $params[':mediaPrincipal']=SchemaStudioModxCompat::model('modUserGroup');
        }
        $rows=$this->_readAclRows(
            "SELECT E.source,M.class_key,CASE WHEN OCTET_LENGTH(M.properties)>65536 THEN 'invalid' ELSE M.properties END AS properties,(SELECT COUNT(*) FROM {$access} A WHERE A.target=E.source{$aclScope}) AS acl_count
             FROM {$element} E LEFT JOIN {$source} M ON M.id=E.source
             WHERE E.object=:tv AND BINARY E.object_class=BINARY :class AND BINARY E.context_key=BINARY :context LIMIT 2",
            $params
        );
        if ($rows===null||count($rows)>1) return $this->_mediaTvSources[$key]=null;
        if (!$rows) return $this->_mediaTvSources[$key]=[];
        $row=$rows[0];
        $classes=SchemaStudioModxCompat::is3()?['MODX\\Revolution\\Sources\\modFileMediaSource']:['sources.modFileMediaSource','modFileMediaSource'];
        if (!ctype_digit((string)($row['source']??''))||(int)$row['source']<=0||
            !in_array($row['class_key']??null,$classes,true)||!in_array($row['acl_count']??null,[0,'0'],true)||
            !array_key_exists('properties',$row)) return $this->_mediaTvSources[$key]=null;
        $props=self::decodeMediaProperties($row['properties']);
        if ($props===null) return $this->_mediaTvSources[$key]=null;
        foreach (array_keys($props) as $property) if (!is_string($property)) return $this->_mediaTvSources[$key]=null;
        $values=['baseUrl'=>'','baseUrlRelative'=>true,'visibility'=>'public'];
        foreach ($values as $name=>$default) {
            if (!array_key_exists($name,$props)) continue;
            if (!is_array($props[$name])||!array_key_exists('value',$props[$name])) return $this->_mediaTvSources[$key]=null;
            $values[$name]=$props[$name]['value'];
        }
        if (!is_string($values['baseUrl'])||!in_array($values['baseUrlRelative'],[true,false,1,0,'1','0','true','false'],true)||
            $values['visibility']!=='public') return $this->_mediaTvSources[$key]=null;
        return $this->_mediaTvSources[$key]=$values;
    }

    private function _mediaSite(string $context): ?string {
        $m=$this->modx;
        if (isset($m->context)&&$m->context->get('key')===$context) {
            $site=$this->siteUrl();
        } else {
            // Resolve the target context without switching the native context/session.
            $ctx=$m->getContext($context);
            if (!$ctx||$ctx->get('key')!==$context||!is_array($ctx->config??null)||!is_array($m->_systemConfig??null)) return null;
            $options=array_replace($m->_systemConfig,$ctx->config);
            $site=$options['site_url']??null;
        }
        $url=SchemaStudioGlobalGraph::url($site);
        if ($url===null||parse_url($url,PHP_URL_QUERY)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null) return null;
        return rtrim($url,'/').'/';
    }

    private static function _mediaPathSafe(string $value): bool {
        if (strlen($value)>10000||preg_match('//u',$value)!==1||preg_match('~[\x00-\x20<>"\x27\\\\]~',$value)||
            strpos($value,'[[')!==false||strpos($value,']]')!==false||strpbrk($value,'{}')!==false||preg_match('/^@[a-z]/i',$value)) return false;
        $path=parse_url($value,PHP_URL_PATH);
        if (!is_string($path)||$path==='') return false;
        // Do not turn traversal or encoded path separators into a public URL.
        for($i=0;$i<3;$i++) {
            if (preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f\\\\]|%(?:2f|5c)~i',$path)) return false;
            $next=rawurldecode($path);if ($next===$path) return true;$path=$next;
        }
        return false;
    }

    private function _mediaTvUrl(SchemaStudioResourceBase $resource,int $tvId,string $raw): ?string {
        $context=$resource->get('context_key');
        if (!is_string($context)||$context===''||$context==='mgr') return null;
        $source=$this->_mediaTvSource($tvId,$context);
        if ($source===null) return null;
        if (!$source) return $raw; // no native assignment in this context
        $base=$source['baseUrl'];
        $value=html_entity_decode(trim($raw),ENT_QUOTES,'UTF-8');
        if (!self::_mediaPathSafe($value)||html_entity_decode($value,ENT_QUOTES,'UTF-8')!==$value) return null;
        // Explicit web URLs are already resolved; never prefix them.
        if (strpos($value,'//')===0) $value='https:'.$value;
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i',$value)) return SchemaStudioGlobalGraph::url($value);
        $site=$this->_mediaSite($context);
        if ($site===null) return null;
        $parts=parse_url($site);
        $host=$parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'');
        // Root-relative URL is not relative to the source directory.
        if ($value[0]==='/') return SchemaStudioGlobalGraph::url($host.$value);
        if ($base==='') return SchemaStudioGlobalGraph::url($site.$value);
        if ($base!==trim($base)||html_entity_decode($base,ENT_QUOTES,'UTF-8')!==$base||strpbrk($base,'?#')!==false) return null;
        if (preg_match('~^(?:https?:)?//[^/]+$~i',$base)) $base.='/';
        if (!self::_mediaPathSafe($base)) return null;
        if (strpos($base,'//')===0) $base='https:'.$base;
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i',$base)) {
            $baseUrl=SchemaStudioGlobalGraph::url($base);
            if ($baseUrl===null) return null;
        } elseif ($base[0]==='/') {
            $baseUrl=$host.$base;
        } else {
            // Native FileMediaSource::prepareOutputUrl prefixes the stored baseUrl
            // regardless of the browsing-only baseUrlRelative flag.
            $baseUrl=$site.$base;
        }
        // A stored path may already contain the source prefix; compare a full path
        // segment boundary, not a string fragment (assets/image != assets/images).
        $baseUrl=rtrim($baseUrl,'/').'/';
        $candidate=$site.$value;
        if (strpos($candidate,$baseUrl)===0) return SchemaStudioGlobalGraph::url($candidate);
        $relative=trim((string)parse_url($base,PHP_URL_PATH),'/').'/';
        if ($relative!=='/'&&strpos($value,$relative)===0) {
            return SchemaStudioGlobalGraph::url($baseUrl.substr($value,strlen($relative)));
        }
        return SchemaStudioGlobalGraph::url($baseUrl.$value);
    }

    /** Decode stored xPDO media properties without invoking PHP object deserialization. */
    public static function decodeMediaProperties($raw): ?array {
        if ($raw===null||$raw==='') return [];
        if (!is_string($raw)||strlen($raw)>65536) return null;
        if (strncmp($raw,'a:',2)===0) {
            $pos=0;$budget=2048;
            try {$properties=self::mediaArrayValue($raw,$pos,$budget,0);}
            catch (InvalidArgumentException $e) {return null;}
            if ($pos!==strlen($raw)) return null;
        } else {$properties=json_decode($raw,true,16);}
        return is_array($properties)?$properties:null;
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
    public function fieldValue(SchemaStudioResourceBase $resource, $fieldList, $fallback = '', bool $asUrl = false) {
        $fields = is_array($fieldList) ? $fieldList : explode(',', substr((string)$fieldList, 0, 4000));
        $fields = array_slice($fields, 0, 20);
        foreach ($fields as $field) {
            if (!is_string($field)) continue;
            $field = trim($field);
            if ($field === '') {
                continue;
            }
            $value = '';
            if (strpos($field, 'tv:') === 0) {
                $tvName = substr($field, 3);
                if (!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $tvName)) continue;
                $value = $this->tvValue($resource, $tvName, $asUrl);
            } else {
                if (!in_array($field, SchemaStudioTemplateConfig::fields(), true)) continue;
                $value = $resource->get($field);
            }
            $value = $this->cleanText($value);
            if ($value !== '') {
                return $value;
            }
        }
        return $this->cleanText($fallback);
    }

    public function cleanText($value) {
        if (!is_scalar($value) || strlen((string)$value) > 65536 || preg_match('//u', (string)$value) !== 1) return '';
        // Mark block boundaries before stripping tags. Leave attributes (including quoted >) to strip_tags.
        $value = preg_replace(
            '~</?(?:br|hr|p|div|h[1-6]|ul|ol|li|dl|dt|dd|table|caption|thead|tbody|tfoot|tr|th|td|'
            . 'article|section|header|footer|main|aside|nav|address|blockquote|pre|figure|figcaption|'
            . 'details|summary|form|fieldset|legend)(?=[\s/>])~i',
            ' $0',
            (string)$value
        );
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value);
        return trim($value);
    }

    public function normalizePrice($value) {
        $value = $this->cleanText($value);
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/(?:руб\.?|₽|\s)+/iu', '', $value);
        $value = str_replace(',', '.', $value);
        if (preg_match('/\d+(?:\.\d+)?/', $value, $m)) {
            return $m[0];
        }
        return '';
    }

    const MAX_CANDIDATES = 200;
    const MAX_ID_BYTES = 16384;
    const MAX_FAQ_BYTES = 262144;

    /** Query limit is applied before xPDO materializes objects. */
    public function candidateResources(array $ids, array $parents, $context, &$truncated) {
        $limit = self::MAX_CANDIDATES;
        $model = SchemaStudioModxCompat::model('modResource');
        $out = array();
        $candidateIds = array();
        foreach ($ids as $id) {
            if (count($candidateIds) >= $limit) { $truncated = true; break; }
            $candidateIds[] = $id;
        }
        if ($candidateIds) {
            $byId = array();
            foreach ($this->modx->getCollection($model, array('id:IN' => array_values(array_unique($candidateIds)))) as $item) {
                $byId[(int)$item->get('id')] = $item;
            }
            foreach ($candidateIds as $id) {
                $out[] = array($id, $byId[(int)$id] ?? null);
            }
        }
        foreach ($parents as $parent) {
            $remaining = $limit - count($out);
            if ($remaining <= 0) { $truncated = true; break; }
            $q = $this->modx->newQuery($model, array('parent'=>$parent, 'context_key'=>$context));
            $q->sortby('id','ASC');
            $q->limit($remaining + 1);
            foreach ($this->modx->getCollection($model,$q) as $item) {
                if (count($out) >= $limit) { $truncated = true; break 2; }
                $out[] = array((int)$item->get('id'),$item);
            }
        }
        return $out;
    }

    public function getResourcesByConfig(array $config, SchemaStudioResourceBase $origin, $diagnostics) {
        $truncated = false;
        $ids = $this->parseIds($config['ids'] ?? '', $truncated);
        $parents = $this->parseIds($config['parents'] ?? '', $truncated);
        $resources = array(); $seen = array(); $context = $origin->get('context_key');
        foreach ($this->candidateResources($ids,$parents,$context,$truncated) as $candidate) {
            list($id,$resource) = $candidate;
            if ($id === (int)$origin->get('id') || isset($seen[$id]) || !$this->isPublic($resource,$context)) continue;
            $resources[] = $resource; $seen[$id] = true;
        }
        if ($truncated) $diagnostics->warning('General','Список ограничен бюджетом 200 кандидатов; часть ресурсов не проверена.');
        return $resources;
    }

    public function parseIds($value, &$truncated = false) {
        if (is_array($value)) $parts = $value;
        elseif (is_scalar($value)) {
            $value = (string)$value;
            if (strlen($value) > self::MAX_ID_BYTES) { $truncated = true; return array(); }
            $parts = preg_split('/[,\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        } else return array();
        $ids = array(); $scanned = 0;
        foreach ($parts as $part) {
            if (++$scanned > self::MAX_CANDIDATES) { $truncated = true; break; }
            if (!is_int($part) && (!is_string($part) || !ctype_digit($part))) continue;
            $id = (int)$part;
            if ($id > 0) $ids[$id] = $id;
        }
        return array_values($ids);
    }
}
