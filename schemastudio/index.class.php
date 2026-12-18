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


require_once __DIR__.'/compatibility.php';
SchemaStudioModxCompat::bind('SchemaStudioControllerBase','modExtraManagerController','MODX\Revolution\modExtraManagerController');
abstract class SchemaStudioManagerController extends SchemaStudioControllerBase {
    public function checkPermissions(){return $this->modx->user && $this->modx->user->get('sudo') && $this->modx->user->hasSessionContext('mgr');}
    public function getLanguageTopics(){return array('schemastudio:default');}
}
class IndexManagerController extends SchemaStudioManagerController {public static function getDefaultController(){return 'home';}}
