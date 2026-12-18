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


class SchemaStudioResourceHelper
{
    /** @var modX */
    protected $modx;

    public function __construct(SchemaStudioModxBase $modx)
    {
        $this->modx = $modx;
    }

    public function getResource($id)
    {
        return $this->modx->getObject(SchemaStudioModxCompat::model('modResource'), array('id' => (int)$id, 'deleted' => 0));
    }

    public function makeUrl($resourceId)
    {
        return $this->modx->makeUrl((int)$resourceId, '', '', 'full');
    }

    public function siteUrl()
    {
        $url = $this->modx->getOption('site_url');
        return rtrim($url, '/') . '/';
    }

    /** Public eligibility is independent of the manager's sudo privileges. */
    public function isPublic($resource, $context = null)
    {
        if (!($resource instanceof SchemaStudioResourceBase)
            || (int)$resource->get('id') <= 0 || $resource->get('deleted')
            || !$resource->get('published')) return false;
        $key = (string)$resource->get('context_key');
        if ($key === '' || $key === 'mgr' || ($context !== null && $key !== $context)) return false;
        // Preserve the legacy restriction only where the field exists.
        if (!SchemaStudioModxCompat::is3() && $resource->get('privateweb')) return false;
        try {
            if (!$resource->checkPolicy('load') || !$resource->checkPolicy('view')) return false;
            $ctx = $this->modx->getContext($key);
            if (!$ctx || !$ctx->checkPolicy('load')) return false;
            return $this->anonymousAllows($ctx, $key, 'load')
                && $this->anonymousAllows($resource, $key, 'load')
                && $this->anonymousAllows($resource, $key, 'view');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Read ACL rows explicitly: native findPolicy() conflates query failure and no ACL.
     * Enforce configured restrictions conservatively even if ACL processing is disabled.
     */
    private $anonymousAcl = array();
    private function anonymousAllows($object, $context, $permission)
    {
        $m = $this->modx;
        $policy = $m->getTableName(SchemaStudioModxCompat::model('modAccessPolicy'));
        $principal = SchemaStudioModxCompat::model('modUserGroup');
        if ($object instanceof SchemaStudioResourceBase) {
            $access = $m->getTableName(SchemaStudioModxCompat::model('modAccessResourceGroup'));
            $membership = $m->getTableName(SchemaStudioModxCompat::model('modResourceGroupResource'));
            $sql = "SELECT A.principal,A.authority,P.data FROM {$access} A
                JOIN {$membership} R ON R.document_group=A.target
                LEFT JOIN {$policy} P ON P.id=A.policy
                WHERE R.document=:target AND A.principal_class=:principal
                AND (A.context_key=:context OR A.context_key IS NULL OR A.context_key='')";
            $params = array(':target'=>(int)$object->get('id'), ':principal'=>$principal, ':context'=>$context);
        } else {
            $access = $m->getTableName(SchemaStudioModxCompat::model('modAccessContext'));
            $sql = "SELECT A.principal,A.authority,P.data FROM {$access} A
                LEFT JOIN {$policy} P ON P.id=A.policy
                WHERE A.target=:target AND A.principal_class=:principal";
            $params = array(':target'=>$context, ':principal'=>$principal);
        }
        $cacheKey = $context . ':' . ($object instanceof SchemaStudioResourceBase ? (int)$object->get('id') : 'context');
        if (!array_key_exists($cacheKey, $this->anonymousAcl)) {
            $stmt = $m->prepare($sql);
            if (!$stmt || !$stmt->execute($params)) return false;
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || $stmt->errorCode() !== '00000') return false;
            $this->anonymousAcl[$cacheKey] = $rows;
        }
        $rows = $this->anonymousAcl[$cacheKey];
        if (!$rows) return true;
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

    public function normalizeUrl($url)
    {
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
    private $tvDefinitions = array();
    private $tvAssignments = array();
    public function tvValue(SchemaStudioResourceBase $resource, $name)
    {
        if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $name)) return null;
        if (!array_key_exists($name, $this->tvDefinitions)) {
            $this->tvDefinitions[$name] = $this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVar'), array('name'=>$name));
        }
        $tv = $this->tvDefinitions[$name];
        if (!$tv || !$tv->checkPolicy('view')) return null;
        $tvId = (int)$tv->get('id');
        $template = (int)$resource->get('template');
        if ($tvId <= 0 || $template <= 0) return null;
        $key = $template . ':' . $tvId;
        if (!array_key_exists($key, $this->tvAssignments)) {
            $this->tvAssignments[$key] = (bool)$this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVarTemplate'), array('tmplvarid'=>$tvId,'templateid'=>$template));
        }
        if (!$this->tvAssignments[$key]) return null;
        $row = $this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVarResource'), array('tmplvarid'=>$tvId,'contentid'=>(int)$resource->get('id')));
        $raw = $row ? $row->get('value') : $tv->get('default_text');
        if (!is_scalar($raw) || strlen((string)$raw) > self::MAX_FAQ_BYTES) return null;
        $raw = (string)$raw;
        // Do not publish dynamic instructions or attempt to resolve them.
        if (preg_match('//u', $raw)!==1 || preg_match('/^\s*@[a-z]/i', $raw) || strpos($raw, '[[')!==false) return null;
        return $raw;
    }

    public function fieldValue(SchemaStudioResourceBase $resource, $fieldList, $fallback = '')
    {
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
                $value = $this->tvValue($resource, $tvName);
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

    public function cleanText($value)
    {
        if (!is_scalar($value) || strlen((string)$value) > 65536 || preg_match('//u', (string)$value) !== 1) return '';
        $value = html_entity_decode(strip_tags((string)$value), ENT_QUOTES, 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value);
        return trim($value);
    }

    public function normalizePrice($value)
    {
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
    public function candidateResources(array $ids, array $parents, $context, &$truncated)
    {
        $limit = self::MAX_CANDIDATES;
        $model = SchemaStudioModxCompat::model('modResource');
        $out = array();
        foreach ($ids as $id) {
            if (count($out) >= $limit) { $truncated = true; break; }
            $out[] = array($id, $this->modx->getObject($model, array('id'=>$id)));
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

    public function getResourcesByConfig(array $config, SchemaStudioResourceBase $origin, $diagnostics)
    {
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

    public function parseIds($value, &$truncated = false)
    {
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
