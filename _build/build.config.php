<?php
define('PKG_NAME', 'SchemaStudio');
define('PKG_NAME_LOWER', 'schemastudio');
$ssVersion = require dirname(__DIR__).'/schemastudio/version.php'; define('PKG_VERSION', $ssVersion['version']);
define('PKG_RELEASE', $ssVersion['release']);

$root = dirname(dirname(__FILE__)) . '/';
$modxRoot = getenv('SCHEMASTUDIO_MODX_ROOT');
$modxRoot = $modxRoot !== false && $modxRoot !== '' ? rtrim($modxRoot, '/\\'). '/' : dirname(dirname(dirname(__FILE__))) . '/';
$sources = array(
    'root' => $modxRoot,
    'build' => $root . '_build/',
    'core' => $root . PKG_NAME_LOWER . '/',
    'assets' => $root . 'assets/components/' . PKG_NAME_LOWER . '/',
    'snippets' => $root . PKG_NAME_LOWER . '/elements/snippets/',
    'plugins' => $root . PKG_NAME_LOWER . '/elements/plugins/',
    'resolvers' => $root . '_build/resolvers/',
);
