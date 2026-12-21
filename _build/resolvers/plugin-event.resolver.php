<?php
$ssTransport = class_exists('xPDO\Transport\xPDOTransport')
    ? 'xPDO\Transport\xPDOTransport' : 'xPDOTransport';
if (!in_array($options[$ssTransport::PACKAGE_ACTION] ?? null,
    [$ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE], true)) return true;

if (!isset($object) || !is_object($object) || !$object->xpdo) return false; $ssModx = $object->xpdo;
if (!$ssModx || !is_object($ssModx)) return false;

$ssModel = class_exists('MODX\Revolution\modX')
    ? 'MODX\Revolution\\'
    : '';

try {
    $ssPlugin = $ssModx->getObject(
        $ssModel.'modPlugin',
        ['name' => 'SchemaStudioAutoOutput']
    );

    if (!$ssPlugin) {
        $ssModx->log(1, '[SchemaStudio] Automatic output plugin missing.'); return false;
    }

    $ssPluginId = (int)$ssPlugin->get('id');
    if ($ssPluginId <= 0) {
        $ssModx->log(1, '[SchemaStudio] Plugin SchemaStudioAutoOutput has non-positive ID.');
        return false;
    }

    $ssBinding = $ssModx->getObject(
        $ssModel.'modPluginEvent',
        [
            'pluginid' => $ssPluginId,
            'event' => 'OnWebPagePrerender'
        ]
    );

    if (!$ssBinding) {
        $ssBinding = $ssModx->newObject($ssModel.'modPluginEvent');
        $ssBinding->set('pluginid', $ssPluginId);
        $ssBinding->set('event', 'OnWebPagePrerender');
        $ssBinding->set('priority', 0);
        $ssBinding->set('propertyset', 0);
        if (!$ssBinding->save()) {
            $ssModx->log(1, '[SchemaStudio] Failed to create OnWebPagePrerender binding.');
            return false;
        }
    }

    $ssCount = $ssModx->getCount(
        $ssModel.'modPluginEvent',
        [
            'pluginid' => $ssPluginId,
            'event' => 'OnWebPagePrerender'
        ]
    );

    if ((int)$ssCount !== 1) {
        $ssModx->log(1, '[SchemaStudio] Expected exactly one OnWebPagePrerender binding, found '.$ssCount.'.');
        return false;
    }

    return true;
} catch (Throwable $e) {
    $ssModx->log(1, '[SchemaStudio] Installer resolver failed.');
    return false;
}