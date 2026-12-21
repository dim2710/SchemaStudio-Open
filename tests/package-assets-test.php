<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$root = dirname(__DIR__);
$assets = $root.'/assets/components/schemastudio/';
$legacy = $root.'/schemastudio/_install';
if (file_exists($legacy) || is_link($legacy)) throw new RuntimeException('Unexpected duplicate package assets');
$manifest = file($root.'/_build/pl12-legacy-assets.sha256', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (count($manifest) !== 7) throw new RuntimeException('Unexpected legacy asset inventory');
foreach ($manifest as $line) {
    if (!preg_match('/^[a-f0-9]{64}  ([A-Za-z0-9_.\/-]+)$/D', $line, $match) || !is_file($assets.$match[1])) {
        throw new RuntimeException('A required public asset is missing');
    }
}
echo "PASS seven required assets present once in the transport source\n";
