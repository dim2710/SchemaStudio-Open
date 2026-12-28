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
if (!$modx->getOption('schemastudio.enabled',null,false)) return;
$ssAuto = $modx->getOption('schemastudio.output_mode',null,'auto') === 'auto';
// Manual mode still places a normal snippet at its call site. Only recover
// a lost identical-tag result in the current request, never generate a new graph.
if (!$ssAuto && (!class_exists('SchemaStudioRuntime',false) || !SchemaStudioRuntime::hasManualRepeat($modx))) return;
if (!isset($modx->resource->_output) || !is_string($modx->resource->_output)) return;
try {
    $type = $modx->resource->getOne('ContentType');
    if (!$type || strtolower(trim(explode(';',(string)$type->get('mime_type'))[0])) !== 'text/html') return;
    $coreBase = realpath(MODX_CORE_PATH);
    $compat = $coreBase === false ? '' : str_replace(DIRECTORY_SEPARATOR, '/', $coreBase).'/components/schemastudio/compatibility.php';
    $canonical = $compat === '' ? false : realpath($compat);
    if ($canonical === false || str_replace(DIRECTORY_SEPARATOR, '/', $canonical) !== $compat || !is_file($compat)) {
        throw new RuntimeException('SchemaStudio compatibility file is unavailable at the installed path.');
    }
    require_once $compat;
    $path = SchemaStudioModxCompat::corePath($modx);
    require_once SchemaStudioModxCompat::coreFile($path, 'model/schemastudio/runtime.class.php');
    if (SchemaStudioRuntime::hasManualRepeat($modx)) {
        $modx->resource->_output = SchemaStudioRuntime::recoverManualScript($modx, $modx->resource->_output);
        return;
    }
    if (!$ssAuto) return;
    require_once SchemaStudioModxCompat::coreFile($path, 'model/schemastudio/schemastudio.class.php');
    $modx->resource->_output = SchemaStudioRuntime::insert($modx->resource->_output, function() use ($modx) {
        return (new SchemaStudio($modx))->render();
    });
} catch (Throwable $e) {
    $modx->log(1,'[SchemaStudio] Automatic output failed: '.$e->getMessage());
}
