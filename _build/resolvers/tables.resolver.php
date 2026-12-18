<?php
$ssTransport=class_exists('xPDO\Transport\xPDOTransport')?'xPDO\Transport\xPDOTransport':'xPDOTransport';
if ($object->xpdo && isset($options[$ssTransport::PACKAGE_ACTION]) && in_array($options[$ssTransport::PACKAGE_ACTION],array($ssTransport::ACTION_INSTALL,$ssTransport::ACTION_UPGRADE),true)) {
    /** @var modX $modx */
    $modx =& $object->xpdo;
    $prefix = $modx->getOption('table_prefix');
    if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]*$/D', $prefix) || strlen($prefix) > 30) {
        $modx->log(1, '[SchemaStudio] Unsupported database table prefix.');
        return false;
    }
    $table = $prefix . 'schemastudio_resource_configs';
    $sql = "CREATE TABLE IF NOT EXISTS `" . $table . "` (
        `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
        `resource_id` int(10) unsigned NOT NULL DEFAULT '0',
        `enabled` tinyint(1) NOT NULL DEFAULT '1',
        `config_json` mediumtext NULL,
        `createdon` datetime NULL,
        `createdby` int(10) unsigned NULL,
        `editedon` datetime NULL,
        `editedby` int(10) unsigned NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `resource_id` (`resource_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;";
    $stmt = $modx->query($sql);
    if (!$stmt) {
        $modx->log(1, '[SchemaStudio] Could not create table: ' . $table);
        return false;
    }
    $templateSql = str_replace(array('schemastudio_resource_configs','resource_id','DEFAULT CHARSET=utf8;'),array('schemastudio_template_configs','template_id','DEFAULT CHARSET=utf8mb4;'),$sql);
    if (!$modx->query($templateSql)) return false;
    $globalSql = str_replace(array('schemastudio_resource_configs','`resource_id` int(10) unsigned NOT NULL DEFAULT \'0\'','`resource_id`','DEFAULT CHARSET=utf8;'),array('schemastudio_global_configs','`context_key` varchar(100) NOT NULL','`context_key`','DEFAULT CHARSET=utf8mb4;'),$sql);
    if (!$modx->query($globalSql)) return false;
}
return true;
