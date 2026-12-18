<?php
/**
 * Preserve the administrator's plugin disabled state
 * before xPDO updates an existing transport object.
 */
$ssTransport = class_exists('xPDO\Transport\xPDOTransport')
    ? 'xPDO\Transport\xPDOTransport'
    : 'xPDOTransport';

$ssAction = $options[$ssTransport::PACKAGE_ACTION] ?? null;

if (!in_array($ssAction, [
    $ssTransport::ACTION_INSTALL,
    $ssTransport::ACTION_UPGRADE
], true)) {
    return true;
}

if (!isset($object) || !is_object($object) || !$object->xpdo) {
    return false;
}

// SEC-R12: handle related transport objects.
$ssType = $options['class'] ?? null;

if (in_array($ssType, ['modPluginEvent', 'MODX\Revolution\modPluginEvent'], true)) {
    return $object->get('event') === 'OnWebPagePrerender';
}

if (!in_array($ssType, ['modPlugin', 'MODX\Revolution\modPlugin'], true)) {
    return false;
}

if ($object->get('name') !== 'SchemaStudioAutoOutput') {
    return false;
}

$ssModx = $object->xpdo;

$ssClass = class_exists('MODX\Revolution\modX')
    ? 'MODX\Revolution\modPlugin'
    : 'modPlugin';

try {
    $ssExisting = $ssModx->getObject(
        $ssClass,
        ['name' => 'SchemaStudioAutoOutput']
    );

    if (!$ssExisting) {
        return true;
    }

    $ssDisabled = (bool)$ssExisting->get('disabled');

    $object->set('disabled', $ssDisabled);

    return (bool)$object->get('disabled') === $ssDisabled;

} catch (Throwable $e) {
    $ssModx->log(
        1,
        '[SchemaStudio] Could not preserve plugin state.'
    );

    return false;
}
