<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}

$_lang['schemastudio'] = 'SchemaStudio';
$_lang['schemastudio_desc'] = 'Schema.org structured data builder for MODX templates.';
$_lang['schemastudio_resource_tab'] = 'Structured data';
$_lang['setting_schemastudio.enabled'] = 'Publish structured data';
$_lang['setting_schemastudio.enabled_desc'] = 'Allows JSON-LD output via the automatic plugin and snippet. Disabling publication stops output, while component preview remains available.';
$_lang['setting_schemastudio.output_mode'] = 'Structured data output mode';
$_lang['setting_schemastudio.output_mode_desc'] = 'auto — automatically insert JSON-LD into HTML; manual — output only through the SchemaStudio snippet. Publication must be enabled in both modes.';
$_lang['setting_schemastudio.core_path'] = 'SchemaStudio core path';
$_lang['setting_schemastudio.core_path_desc'] = 'Path to the server-side component files. Do not change unless necessary.';
$_lang['setting_schemastudio.assets_url'] = 'SchemaStudio assets URL';
$_lang['setting_schemastudio.assets_url_desc'] = 'Base URL of component assets (JavaScript, CSS and connector). Do not change unless necessary.';
$_lang['setting_schemastudio.default_currency'] = 'Default currency';
$_lang['setting_schemastudio.default_currency_desc'] = 'Currency for Offer when not specified in the block settings.';
