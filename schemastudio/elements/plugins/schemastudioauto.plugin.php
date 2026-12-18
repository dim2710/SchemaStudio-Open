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


/** Opt-in automatic HTML output. Manual snippet remains supported. */
if ($modx->event->name !== 'OnWebPagePrerender' || !$modx->resource || !$modx->context || $modx->context->get('key') === 'mgr') return;
if (!$modx->getOption('schemastudio.enabled',null,false) || $modx->getOption('schemastudio.output_mode',null,'auto') !== 'auto') return;
if (!isset($modx->resource->_output) || !is_string($modx->resource->_output)) return;
try {
    $type = $modx->resource->getOne('ContentType');
    if (!$type || strtolower(trim(explode(';',(string)$type->get('mime_type'))[0])) !== 'text/html') return;
    require_once MODX_CORE_PATH.'components/schemastudio/compatibility.php';
    $path = SchemaStudioModxCompat::corePath($modx);
    require_once $path.'model/schemastudio/runtime.class.php';
    require_once $path.'model/schemastudio/schemastudio.class.php';
    $modx->resource->_output = SchemaStudioRuntime::insert($modx->resource->_output, function() use ($modx) {
        return (new SchemaStudio($modx))->render();
    });
} catch (Throwable $e) {
    $modx->log(1,'[SchemaStudio] Automatic output failed: '.$e->getMessage());
}
