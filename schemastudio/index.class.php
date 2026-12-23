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
/** Shared manager controller and administrative access boundary. */
abstract class SchemaStudioManagerController extends SchemaStudioControllerBase {
    /** Require a sudo user with an active manager session. */
    public function checkPermissions() {return $this->modx->user && $this->modx->user->get('sudo') && $this->modx->user->hasSessionContext('mgr');}
    /** Load the component lexicon topic. */
    public function getLanguageTopics() {return array('schemastudio:default');}
}
/** MODX-required index controller; the integration class name is intentional. */
class IndexManagerController extends SchemaStudioManagerController {public static function getDefaultController() {return 'home';}}
