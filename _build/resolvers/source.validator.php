<?php
$ssTransport = class_exists('xPDO\Transport\xPDOTransport')
    ? 'xPDO\Transport\xPDOTransport' : 'xPDOTransport';
if (!in_array($options[$ssTransport::PACKAGE_ACTION] ?? null,
    [$ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE], true)) return true;

$ssModx = $object->xpdo;
$ssManifest = /* BUILD_MANIFEST */ [];
$ssNormalize = static function ($path) { return str_replace(DIRECTORY_SEPARATOR, '/', $path); };
$ssFail = static function ($reason) use ($ssModx) {
    $ssModx->log(1, '[SchemaStudio] Preflight refused installation: '.$reason.'.');
    return false;
};

try {
    $prefix = $ssModx->getOption('table_prefix');
    $db = $ssModx->query('SELECT 1');
    if (!is_string($prefix) || strlen($prefix) > 30 || !preg_match('/^[A-Za-z0-9_]*$/D', $prefix)
        || !$db || (int)$db->fetchColumn() !== 1) return $ssFail('database or table prefix unavailable');
    if (array_keys($ssManifest) !== ['core','assets'] || !$ssManifest['core'] || !$ssManifest['assets']) {
        return $ssFail('missing packaged file inventory');
    }
    $trees = [];
    foreach (glob($ssNormalize(dirname(__DIR__)).'/modCategory/*/*/schemastudio', GLOB_ONLYDIR) ?: [] as $root) {
        if (is_file($root.'/model/schemastudio/schemastudio.class.php')) $kind = 'core';
        elseif (is_file($root.'/connector.php')) $kind = 'assets';
        else return $ssFail('unknown staged tree');
        if (isset($trees[$kind])) return $ssFail('duplicate staged tree');
        $trees[$kind] = $root;
    }
    foreach ($ssManifest as $kind => $entries) {
        if (!isset($trees[$kind])) return $ssFail('missing staged '.$kind.' tree');
        $stagedRoot = $ssNormalize($trees[$kind]);
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stagedRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($walk as $entry) {
            $path = $ssNormalize($entry->getPathname());
            $canonical = realpath($path);
            $relative = substr($path, strlen($stagedRoot) + 1);
            if ($entry->isLink() || !$canonical || $ssNormalize($canonical) !== $path
                || (!$entry->isDir() && (!$entry->isFile() || !array_key_exists($relative, $entries)))) {
                return $ssFail('unexpected entry in staged '.$kind.' tree');
            }
        }
        foreach ($entries as $relative => $hash) {
            $path = $trees[$kind].'/'.$relative;
            clearstatcache(true, $path);
            $stat = @lstat($path);
            $canonical = realpath($path);
            if (!$stat || !is_file($path) || is_link($path) || $stat['nlink'] !== 1 || !$canonical
                || $ssNormalize($canonical) !== $ssNormalize($path) || @hash_file('sha256', $path) !== $hash) {
                return $ssFail('staged '.$kind.'/'.$relative.' failed the integrity check');
            }
        }
    }
} catch (Throwable $e) {
    return $ssFail('could not verify installation prerequisites');
}
return true;
