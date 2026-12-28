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


/**
 * SchemaStudio snippet
 * Manual JSON-LD output using the central manager configuration and resource inheritance.
 *
 * @package schemastudio
 */

if (!$modx->getOption('schemastudio.enabled', null, false)) return '';
if ($modx->getPlaceholder('schemastudio_graph_rendered') === '1') {
    if (class_exists('SchemaStudioRuntime', false)) {
        SchemaStudioRuntime::noteManualRepeat($modx, isset($this) ? $this : null);
    }
    return '';
}

try {
    $coreBase = realpath(MODX_CORE_PATH);
    $compat = $coreBase === false ? '' : str_replace(DIRECTORY_SEPARATOR, '/', $coreBase).'/components/schemastudio/compatibility.php';
    $canonical = $compat === '' ? false : realpath($compat);
    if ($canonical === false || str_replace(DIRECTORY_SEPARATOR, '/', $canonical) !== $compat || !is_file($compat)) {
        throw new RuntimeException('SchemaStudio compatibility file is unavailable at the installed path.');
    }
    require_once $compat;
    $corePath = SchemaStudioModxCompat::corePath($modx);
    $classFile = SchemaStudioModxCompat::coreFile($corePath, 'model/schemastudio/schemastudio.class.php');
    require_once $classFile;
    require_once SchemaStudioModxCompat::coreFile($corePath, 'model/schemastudio/runtime.class.php');
    $properties = is_array($scriptProperties) ? $scriptProperties : array();
    // Manager preview is exclusively an administrative processor capability.
    unset($properties['managerPreview']);
    $schemaStudio = new SchemaStudio($modx, $properties);
    $output = $schemaStudio->render();
} catch (Throwable $e) {
    $modx->log(1, '[SchemaStudio] Render failed.');
    return '';
}

if (trim($output) === '') {
    return '';
}

SchemaStudioRuntime::rememberManualScript($modx, isset($this) ? $this : null, $output);
$modx->setPlaceholder('schemastudio_graph_rendered', '1');

return "\n" . $output . "\n";
