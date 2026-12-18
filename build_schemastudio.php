<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
ini_set('display_errors', 1);
error_reporting(E_ALL);
set_time_limit(0);

$buildFile = __DIR__ . '/_build/build.transport.php';
$modxRoot = getenv('SCHEMASTUDIO_MODX_ROOT');
$configCore = ($modxRoot !== false && $modxRoot !== '' ? rtrim($modxRoot, '/\\') : dirname(__DIR__)) . '/config.core.php';

echo '<pre>';
echo "SchemaStudio build runner\n";
echo "Root MODX config: {$configCore}\n";
echo "Config exists: " . (file_exists($configCore) ? 'yes' : 'no') . "\n";
echo "Build file: {$buildFile}\n";
echo "Build exists: " . (file_exists($buildFile) ? 'yes' : 'no') . "\n\n";

if (!file_exists($configCore)) {
    fwrite(STDERR,"Root config.core.php not found. Set SCHEMASTUDIO_MODX_ROOT to the MODX root directory.\n"); exit(1);
}
if (!file_exists($buildFile)) {
    fwrite(STDERR,"Build file not found. Check archive unpacking.\n"); exit(1);
}

chdir(__DIR__ . '/_build');
require $buildFile;

echo "\nBuild finished. Check core/packages/ for " . PKG_NAME_LOWER . "-" . PKG_VERSION . "-" . PKG_RELEASE . ".transport.zip\n";
echo '</pre>';
