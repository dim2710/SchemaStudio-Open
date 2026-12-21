<?php
// xPDO 2.8 / 3.1 file resolvers consume the local $options array.
// Scope is this vehicle's resolve() call, not global MODX configuration.
$ssTransport = class_exists('xPDO\\Transport\\xPDOTransport')
    ? 'xPDO\\Transport\\xPDOTransport' : 'xPDOTransport';
if (!in_array($options[$ssTransport::PACKAGE_ACTION] ?? null,
    [$ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE], true)) {
    return true;
}
$ssModes = function_exists('schemastudio_pl9_modes')
    ? schemastudio_pl9_modes($object->xpdo, $options) : false;
if ($ssModes === false) {
    $object->xpdo->log(1, '[SchemaStudio] Permission policy unavailable; deployment not verified.');
    return false;
}
// Compare effective native defaults with the approved policy, not version labels.
$ssNative = false;
try {
    $ssCache = $object->xpdo->getCacheManager();
    if ($ssCache && is_callable([$ssCache, 'getFilePermissions'])
        && is_callable([$ssCache, 'getFolderPermissions'])) {
        $ssNative = true;
        foreach (['new_file_permissions' => $ssCache->getFilePermissions(),
                  'new_folder_permissions' => $ssCache->getFolderPermissions()] as $ssKey => $ssDefault) {
            $ssValue = $ssCache->getOption($ssKey, $options, $ssDefault);
            if (is_string($ssValue) && preg_match('/^[0-7]{3,4}$/D', $ssValue)) {
                $ssValue = octdec($ssValue);
            }
            if ($ssValue !== $ssModes[$ssKey]) $ssNative = false;
        }
    }
} catch (Throwable $e) {
    $ssNative = false;
}
$object->xpdo->log(3, '[SchemaStudio] Installer strategy: ' . ($ssNative ? 'native' : 'scoped permission options'));
$options = array_merge($options, $ssNative ? [] : $ssModes, [
    'copy_preserve_permissions' => false,
    'copy_newer_only' => false,
]);
return true;
