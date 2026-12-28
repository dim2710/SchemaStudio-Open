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


require_once dirname(__DIR__,3).'/compatibility.php';
SchemaStudioModxCompat::bind('SchemaStudioProcessorBase','modProcessor','MODX\Revolution\Processors\Processor');
abstract class SchemaStudioResourceConfigProcessor extends SchemaStudioProcessorBase {
    protected $corePath;
    protected $table;
    protected function localizedFailure($message) {
        try {
            require_once dirname(__DIR__,3).'/model/schemastudio/helpers/managerpresentation.class.php';
            $message=(new SchemaStudioManagerPresentation($this->modx))->message($message);
        } catch (Throwable $e) {}
        return $this->failure($message);
    }

    public function checkPermissions() { return $this->modx->user && $this->modx->user->get('sudo') && $this->modx->user->hasSessionContext('mgr'); }

    public function initialize() {
        $this->corePath = SchemaStudioModxCompat::corePath($this->modx);
        $this->table = $this->modx->getOption('table_prefix') . 'schemastudio_resource_configs';
        return true;
    }

    protected function getDefaultConfig() {
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/schemastudio.class.php');
        $studio = new SchemaStudio($this->modx, array());
        return $studio->defaultConfig();
    }

    protected function validateResourceId() {
        $resourceId = (int)$this->getProperty('resource_id');
        if ($resourceId <= 0) {
            $resourceId = (int)$this->getProperty('resourceId');
        }
        if ($resourceId <= 0) {
            return 0;
        }
        $resource = $this->modx->getObject(SchemaStudioModxCompat::model('modResource'), array('id' => $resourceId, 'deleted' => 0));
        return $resource ? $resourceId : 0;
    }

    protected function fetchConfig($resourceId) {
        $sql = 'SELECT * FROM ' . $this->table . ' WHERE resource_id = ' . (int)$resourceId . ' LIMIT 1';
        $stmt = $this->modx->query($sql);
        if (!$stmt) {
            return null;
        }
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
