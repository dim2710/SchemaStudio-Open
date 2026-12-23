<?php
$ssTransport=class_exists('xPDO\Transport\xPDOTransport')?'xPDO\Transport\xPDOTransport':'xPDOTransport';
/** Resolve install paths on the destination, not the build host. */
if (!$object || !$object->xpdo) return false;
$modx=$object->xpdo;
if (!isset($options[$ssTransport::PACKAGE_ACTION]) || !in_array($options[$ssTransport::PACKAGE_ACTION],array($ssTransport::ACTION_INSTALL,$ssTransport::ACTION_UPGRADE),true)) return true;
$defaults=array('schemastudio.core_path'=>MODX_CORE_PATH.'components/schemastudio/','schemastudio.assets_url'=>MODX_ASSETS_URL.'components/schemastudio/');
foreach ($defaults as $key=>$value) {
    $setting=$modx->getObject(class_exists('MODX\Revolution\modX')?'MODX\Revolution\modSystemSetting':'modSystemSetting',$key);
    if (!$setting)continue; // Fresh install: portable settings vehicles are installed later.
    // The package installs files to standard paths; normalize these two internal settings.
    $setting->set('value',$value);if (!$setting->save())return false;
}
return true;
