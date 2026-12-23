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
$_lang['setting_schemastudio.enabled'] = 'Публикация микроразметки';
$_lang['setting_schemastudio.enabled_desc'] = 'Разрешает вывод JSON-LD через автоматический плагин и сниппет. При отключении публикация прекращается, но предварительный просмотр в компоненте остаётся доступным.';
$_lang['setting_schemastudio.output_mode'] = 'Способ размещения микроразметки';
$_lang['setting_schemastudio.output_mode_desc'] = 'auto — автоматическое добавление JSON-LD в HTML; manual — вывод только через сниппет SchemaStudio. В обоих режимах публикация должна быть включена.';
$_lang['setting_schemastudio.core_path'] = 'Путь к ядру SchemaStudio';
$_lang['setting_schemastudio.core_path_desc'] = 'Путь к серверным файлам компонента. Не изменяйте без необходимости.';
$_lang['setting_schemastudio.assets_url'] = 'URL ресурсов SchemaStudio';
$_lang['setting_schemastudio.assets_url_desc'] = 'Базовый URL ресурсов компонента (JavaScript, CSS и коннектор). Не изменяйте без необходимости.';
$_lang['setting_schemastudio.default_currency'] = 'Валюта по умолчанию';
$_lang['setting_schemastudio.default_currency_desc'] = 'Валюта для Offer, если она не указана в настройках блока.';
