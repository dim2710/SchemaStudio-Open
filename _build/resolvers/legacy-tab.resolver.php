<?php
/** Disable the legacy resource tab on upgrade; leave the old object for rollback. */
$ssTransport=class_exists('xPDO\Transport\xPDOTransport')?'xPDO\Transport\xPDOTransport':'xPDOTransport';
if (!$object||!$object->xpdo)return false;
if (!in_array($options[$ssTransport::PACKAGE_ACTION]??null,[$ssTransport::ACTION_INSTALL,$ssTransport::ACTION_UPGRADE],true))return true;
$m=$object->xpdo;$class=class_exists('MODX\Revolution\modX')?'MODX\Revolution\modPlugin':'modPlugin';
$plugin=$m->getObject($class,['name'=>'SchemaStudioResourceTab']);
if (!$plugin)return true;
$plugin->set('disabled',true);
if (!$plugin->save())return false;
return true;
