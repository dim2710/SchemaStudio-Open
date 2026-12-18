<?php
$ssTransport = class_exists('xPDO\\Transport\\xPDOTransport')
    ? 'xPDO\\Transport\\xPDOTransport' : 'xPDOTransport';
if (!in_array($options[$ssTransport::PACKAGE_ACTION] ?? null,
    [$ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE], true)) {
    return true;
}
$ssModx = $object->xpdo;
$ssManifest = /* BUILD_MANIFEST */ [];
$ssModes = function_exists('schemastudio_pl9_modes')
    ? schemastudio_pl9_modes($ssModx, $options) : false;
if (!$ssManifest || $ssModes === false) {
    $ssModx->log(1, '[SchemaStudio] Deployment verification unavailable. Installation refused.');
    return false;
}
foreach ($ssManifest as $ssTree => $ssEntries) {
    $ssRoot = rtrim($ssTree === 'core' ? MODX_CORE_PATH : MODX_ASSETS_PATH, '/\\')
        . '/components/schemastudio/';
    foreach ($ssEntries as $ssRelative => $ssHash) {
        $ssPath = $ssRoot . $ssRelative;
        clearstatcache(true, $ssPath);
        $ssStat = @lstat($ssPath);
        if (!$ssStat || is_link($ssPath) || !is_file($ssPath)
            || realpath($ssPath) !== $ssPath || $ssStat['nlink'] !== 1
            || !is_readable($ssPath) || !is_writable($ssPath)
            || ($ssStat['mode'] & 07777) !== $ssModes['new_file_permissions']
            || @hash_file('sha256', $ssPath) !== $ssHash) {
            $ssModx->log(1, '[SchemaStudio] DEPLOYMENT FAILED: ' . $ssPath
                . '. Do not use the new version; restore the verified backup.');
            return false;
        }
    }
}
$ssModx->log(3, '[SchemaStudio] File payload and permissions verified.');
return true;
