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
$options = array_merge($options, $ssModes, [
    'copy_preserve_permissions' => false,
    'copy_newer_only' => false,
]);
return true;
