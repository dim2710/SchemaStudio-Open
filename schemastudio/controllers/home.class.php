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


require_once dirname(__DIR__) . "/index.class.php";
/** Entry point for the central SchemaStudio manager page. */
class SchemaStudioHomeManagerController extends SchemaStudioManagerController {
    /** Return the manager page title. */
    public function getPageTitle() {return 'SchemaStudio';}
    /** Register versioned assets and the escaped client bootstrap configuration. */
    public function loadCustomCssJs() {
        $url=SchemaStudioModxCompat::assetsUrl($this->modx); $info=require dirname(__DIR__).'/version.php'; $version=$info['version'].'-'.$info['release'];
        $this->addCss($url.'mgr/css/studio.css?v='.rawurlencode($version));
        require_once dirname(__DIR__).'/model/schemastudio/helpers/managerlexicon.class.php';
        $this->addHtml('<script>window.SchemaStudioCMP='.json_encode(array('connector'=>$url.'connector.php','version'=>$version,'resource_id'=>isset($_GET['resource_id'])?(int)$_GET['resource_id']:0,'diagnosticLexicon'=>SchemaStudioManagerLexicon::diagnostics($this->modx),'cmpLexicon'=>SchemaStudioManagerLexicon::cmp($this->modx),'managerLanguage'=>SchemaStudioManagerLexicon::language($this->modx)),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';</script>');
        $this->addJavascript($url.'mgr/js/studio.js?v='.rawurlencode($version));
    }
    /** MODX lifecycle hook; data is loaded through the authorized connector. */
    public function process(array $scriptProperties=array()) {}
    /** Return the component manager template path. */
    public function getTemplateFile() {return dirname(__DIR__).'/templates/home.tpl';}
}
