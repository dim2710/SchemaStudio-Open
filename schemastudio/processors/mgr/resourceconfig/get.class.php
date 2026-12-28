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


require_once dirname(__FILE__) . '/base.class.php';
class SchemaStudioResourceConfigGetProcessor extends SchemaStudioResourceConfigProcessor {
    public function process() {
        if (!$this->checkPermissions()) return $this->localizedFailure('Недостаточно прав.');
        $resourceId = $this->validateResourceId();
        if ($resourceId <= 0) {
            return $this->localizedFailure('Ресурс не найден.');
        }
        $row = $this->fetchConfig($resourceId);
        if (!$row) {
            return $this->success('', array(
                'resource_id' => $resourceId,
                'enabled' => false,
                'config' => $this->getDefaultConfig(),
            ));
        }
        $config = $this->modx->fromJSON($row['config_json']);
        if (!is_array($config)) {
            $config = $this->getDefaultConfig();
        }
        return $this->success('', array(
            'resource_id' => $resourceId,
            'enabled' => (bool)$row['enabled'],
            'config' => $config,
        ));
    }
}
return 'SchemaStudioResourceConfigGetProcessor';
