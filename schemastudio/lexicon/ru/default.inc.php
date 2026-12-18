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


$_lang['schemastudio'] = 'SchemaStudio';
$_lang['schemastudio_desc'] = 'Конструктор микроразметки Schema.org по шаблонам MODX.';
$_lang['schemastudio_resource_tab'] = 'Микроразметка';
$_lang['setting_schemastudio.enabled'] = 'SchemaStudio включён';
$_lang['setting_schemastudio.enabled_desc'] = 'Если выключено, сниппет не выводит JSON-LD и вкладка ресурса не подключается.';
$_lang['setting_schemastudio.core_path'] = 'SchemaStudio core path';
$_lang['setting_schemastudio.assets_url'] = 'SchemaStudio assets URL';
$_lang['setting_schemastudio.default_currency'] = 'Валюта по умолчанию';
$_lang['setting_schemastudio.default_currency_desc'] = 'Валюта для Offer, если она не указана в настройках блока.';
