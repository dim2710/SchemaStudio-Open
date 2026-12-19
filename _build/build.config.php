<?php
define('PKG_NAME', 'SchemaStudio');
define('PKG_NAME_LOWER', 'schemastudio');
define('PKG_VERSION', '0.2.6');
define('PKG_RELEASE', 'pl11');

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
