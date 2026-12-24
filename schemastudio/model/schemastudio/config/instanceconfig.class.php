<?php

// SchemaStudio: protect internal PHP files from direct HTTP access.
if (PHP_SAPI !== 'cli' && (
    !defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__)
)) {
    http_response_code(403);
    exit;
}

/** Storage contract for repeatable blocks. Not wired to persistence or graph generation yet. */
final class SchemaStudioInstanceConfig {
    const MAX_INSTANCES = 64;
    const MAX_PROPERTIES = 100;
    const MAX_BYTES = 262144;

    public static function newId() {
        return 'i-' . bin2hex(random_bytes(16));
    }

    private static function fail($path) {
        throw new InvalidArgumentException('SS028_INVALID_INSTANCE: ' . $path);
    }

    private static function keys($value, array $keys, $path) {
        if (!is_array($value) || array_diff(array_keys($value), $keys) || array_diff($keys, array_keys($value))) {
            self::fail($path);
        }
    }

    private static function text($value, $limit, $path) {
        if (!is_string($value) || strlen($value) > $limit || preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            self::fail($path);
        }
    }

    private static function keyName($value, $path) {
        if (!is_string($value) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $value)) {
            self::fail($path);
        }
    }

    private static function positiveId($value, $path) {
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $value) || (float)$value > 4294967295) {
            self::fail($path);
        }
    }

    public static function galleryFields() {
        return ['contentUrl'=>['image'],'thumbnailUrl'=>['thumbnail'],'name'=>['name'],
            'caption'=>['name','description'],'description'=>['description']];
    }

    private static function listSource($list, $itemType, $path) {
        if (is_array($list) && ($list['source']??null)==='migx' && array_key_exists('rowKey',$list)) {
            self::keys($list, ['source', 'value', 'rowKey'], $path);
            self::keyName($list['rowKey'], $path . '.rowKey');
        } else {
            self::keys($list, ['source', 'value'], $path);
        }
        $source = $list['source'];
        $value = $list['value'];
        self::text($value, 4000, $path . '.value');
        if ($source === 'children') {
            if ($value !== '') self::fail($path . '.value');
        } elseif ($source === 'ids' || $source === 'parents') {
            if (!preg_match('/^\s*[1-9][0-9]{0,9}(?:[\s,]+[1-9][0-9]{0,9})*\s*$/D', $value)) self::fail($path . '.value');
            foreach (preg_split('/[\s,]+/', trim($value)) as $id) self::positiveId($id, $path . '.value');
        } elseif ($source === 'tv' || $source === 'migx') {
            self::keyName($value, $path . '.value');
        } elseif ($source === 'gallery' || $source === 'gallery-tv') {
            if ($itemType !== 'ImageObject') self::fail($path . '.source');
            if ($source === 'gallery') self::positiveId($value, $path . '.value');
            else self::keyName($value, $path . '.value');
        } else {
            self::fail($path . '.source');
        }
        return $source;
    }

    /**
     * $registry is a trusted server-side map: item type => property => permitted source names.
     * $fields is the trusted MODX resource field allowlist. Neither is read from saved JSON.
     * This checks structure and source isolation, not resolved values, graph links or required fields.
     * Source/adapter availability and semantic validation belong to subsequent integration.
     */
    public static function validate($instances, array $registry, array $fields) {
        if (!is_array($instances) || count($instances) > self::MAX_INSTANCES || array_keys($instances) !== array_keys(array_values($instances))) {
            self::fail('instances');
        }
        $seen = [];
        foreach ($instances as $i => $instance) {
            $path = 'instances.' . $i;
            self::keys($instance, ['id', 'type', 'enabled', 'name', 'itemType', 'list', 'properties'], $path);
            $id = $instance['id'];
            if (!is_string($id) || !preg_match('/^i-[a-f0-9]{32}$/D', $id) || isset($seen[$id])) self::fail($path . '.id');
            $seen[$id] = true;
            if ($instance['type'] !== 'ItemList' || !is_bool($instance['enabled'])) self::fail($path);
            self::text($instance['name'], 512, $path . '.name');
            $type = $instance['itemType'];
            if (!is_string($type) || !isset($registry[$type]) || !is_array($registry[$type])) self::fail($path . '.itemType');
            $source = self::listSource($instance['list'], $type, $path . '.list');
            $allowed = $source === 'migx' ? ['row'] : (in_array($source, ['gallery', 'gallery-tv'], true) ? ['gallery'] : ['field', 'tv', 'url']);
            $properties = $instance['properties'];
            if (!is_array($properties) || count($properties) > self::MAX_PROPERTIES) self::fail($path . '.properties');
            foreach ($properties as $key => $p) {
                // Do not echo untrusted property names or values in diagnostics.
                $propPath = $path . '.properties';
                if (!is_string($key) || !isset($registry[$type][$key]) || !is_array($registry[$type][$key])) self::fail($propPath);
                self::keys($p, ['enabled', 'source', 'value'], $propPath);
                if (!is_bool($p['enabled']) || !in_array($p['source'], $allowed, true) || !in_array($p['source'], $registry[$type][$key], true)) self::fail($propPath . '.source');
                self::text($p['value'], 100, $propPath . '.value');
                if ($p['source'] === 'url') {
                    if ($p['value'] !== '') self::fail($propPath . '.value');
                } elseif ($p['enabled'] || $p['value'] !== '') {
                    if ($p['source'] === 'field') {
                        if (!in_array($p['value'], $fields, true)) self::fail($propPath . '.value');
                    } else {
                        self::keyName($p['value'], $propPath . '.value');
                        if ($p['source']==='gallery' && !in_array($p['value'],self::galleryFields()[$key]??[],true))
                            self::fail($propPath . '.value');
                    }
                }
            }
        }
        $encoded = json_encode($instances, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > self::MAX_BYTES) self::fail('instances.size');
        return $instances;
    }
}
