<?php
$ssTransport = class_exists('xPDO\Transport\xPDOTransport')
    ? 'xPDO\Transport\xPDOTransport' : 'xPDOTransport';
if (!in_array($options[$ssTransport::PACKAGE_ACTION] ?? null,
    [$ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE], true)) return true;

$ssModx = $object->xpdo;
$ssModel = class_exists('MODX\Revolution\modX') ? 'MODX\\Revolution\\' : '';
$ssFail = static function ($reason) use ($ssModx) {
    $ssModx->log(1, '[SchemaStudio] INSTALLATION INCOMPLETE: '.$reason
        .'. Keep the site out of service and verify recovery from the pre-install backup.');
    return false;
};
try {
    $prefix = $ssModx->getOption('table_prefix');
    if (!is_string($prefix) || strlen($prefix) > 30 || !preg_match('/^[A-Za-z0-9_]*$/D', $prefix)) {
        return $ssFail('invalid database table prefix');
    }
    foreach (['resource'=>'resource_id','template'=>'template_id','global'=>'context_key'] as $kind => $column) {
        if (!$ssModx->query("SELECT id, `{$column}`, enabled, config_json FROM `{$prefix}schemastudio_{$kind}_configs` LIMIT 0")) {
            return $ssFail('configuration table unavailable: '.$kind);
        }
    }
    $expected = [
        ['modNamespace', ['name'=>'schemastudio']],
        ['modCategory', ['category'=>'SchemaStudio']],
        ['modSnippet', ['name'=>'SchemaStudio']],
    ];
    foreach (['output_mode','enabled','core_path','assets_url','default_currency'] as $setting) {
        $expected[] = ['modSystemSetting', ['key'=>'schemastudio.'.$setting]];
    }
    foreach ($expected as [$model, $criteria]) {
        if (!$ssModx->getObject($ssModel.$model, $criteria)) return $ssFail('missing '.$model.' entry');
    }
    $plugin = $ssModx->getObject($ssModel.'modPlugin', ['name'=>'SchemaStudioAutoOutput']);
    if (!$plugin || !$ssModx->getObject($ssModel.'modPluginEvent', [
        'pluginid'=>(int)$plugin->get('id'), 'event'=>'OnWebPagePrerender',
    ])) return $ssFail('missing automatic output plugin or event binding');
} catch (Throwable $e) {
    return $ssFail('could not verify the installed component state');
}
$ssModx->log(3, '[SchemaStudio] Component state verified. Check the MODX package registry for the final outcome.');
return true;
