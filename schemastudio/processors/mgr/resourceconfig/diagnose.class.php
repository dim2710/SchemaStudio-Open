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
class SchemaStudioResourceConfigDiagnoseProcessor extends SchemaStudioResourceConfigProcessor {
    public function process() {
        return $this->localizedFailure('Устаревший процессор отключён. Используйте редактор SchemaStudio.');
    }
}
return 'SchemaStudioResourceConfigDiagnoseProcessor';
