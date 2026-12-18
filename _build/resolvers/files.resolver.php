<?php
$ssTransport=class_exists('xPDO\Transport\xPDOTransport')?'xPDO\Transport\xPDOTransport':'xPDOTransport';
/**
 * SchemaStudio files resolver.
 * Copies packaged assets from core/components/schemastudio/_install/assets/
 * to the real MODX assets directory during install/upgrade.
 *
 * @package schemastudio
 */
if (!$object || !$object->xpdo) {
    return true;
}

/** @var modX $modx */
$modx =& $object->xpdo;
$action = isset($options[$ssTransport::PACKAGE_ACTION]) ? $options[$ssTransport::PACKAGE_ACTION] : null;

if (!in_array($action, array($ssTransport::ACTION_INSTALL, $ssTransport::ACTION_UPGRADE), true)) {
    return true;
}

// SEC-R11: reject unsafe component filesystem trees.
$ssSafeTree = static function ($root) {
    clearstatcache(true);

    if (!is_string($root) || $root === '') {
        return false;
    }

    $root = rtrim($root, '/\\');

    if ($root === '' ||
        is_link($root) ||
        !is_dir($root) ||
        realpath($root) !== $root ||
        !is_readable($root) ||
        !is_executable($root)) {
        return false;
    }

    $path = $root;

    foreach (['components', 'schemastudio'] as $part) {
        $path .= '/'.$part;

        if (is_link($path)) {
            return false;
        }

        if (!file_exists($path)) {
            return true;
        }

        if (!is_dir($path) ||
            !is_readable($path) ||
            !is_executable($path) ||
            realpath($path) !== $path) {
            return false;
        }
    }

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $path,
                FilesystemIterator::SKIP_DOTS
            ),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $entry) {
            $name = $entry->getPathname();

            if (is_link($name)) {
                return false;
            }

            if (!$entry->isFile() && !$entry->isDir()) {
                return false;
            }

            if ($entry->isDir() &&
                (!is_readable($name) ||
                 !is_executable($name))) {
                return false;
            }

            if (realpath($name) !== $name) {
                return false;
            }
        }

    } catch (Throwable $e) {
        return false;
    }

    return true;
};

if (!defined('MODX_CORE_PATH') ||
    !defined('MODX_ASSETS_PATH') ||
    !$ssSafeTree(MODX_CORE_PATH) ||
    !$ssSafeTree(MODX_ASSETS_PATH)) {

    $modx->log(
        1,
        '[SchemaStudio] Unsafe component filesystem tree.'
    );

    return false;
}

$coreComponentPath = MODX_CORE_PATH . 'components/schemastudio/';
$sourceAssets = $coreComponentPath . '_install/assets/components/schemastudio/';
$targetAssets = MODX_ASSETS_PATH . 'components/schemastudio/';

if (!function_exists('schemastudio_copy_dir')) {
    function schemastudio_copy_dir($source, $target, &$modx) {
        clearstatcache(true);

        if (is_link(rtrim($source, '/\\')) ||
            is_link(rtrim($target, '/\\'))) {

            $modx->log(
                1,
                '[SchemaStudio] Symbolic directory rejected.'
            );

            return false;
        }

        if (!is_dir($source)) {
            $modx->log(1, '[SchemaStudio] Source directory not found: ' . $source);
            return false;
        }
        if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
            $modx->log(1, '[SchemaStudio] Could not create target directory: ' . $target);
            return false;
        }
        $items = scandir($source);
        if ($items === false) {
            $modx->log(1, '[SchemaStudio] Could not scan source directory: ' . $source);
            return false;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') { continue; }
            $src = rtrim($source, '/') . '/' . $item;
            $dst = rtrim($target, '/') . '/' . $item;
            clearstatcache(true);

            if (is_link($src) || is_link($dst) ||
                (!is_dir($src) && !is_file($src))) {

                $modx->log(
                    1,
                    '[SchemaStudio] Unsafe filesystem entry rejected.'
                );

                return false;
            }

            if (file_exists($dst) &&
                (
                    (is_dir($src) && !is_dir($dst)) ||
                    (is_file($src) && !is_file($dst))
                )) {

                $modx->log(
                    1,
                    '[SchemaStudio] Incompatible destination type.'
                );

                return false;
            }

            if (is_dir($src)) {
                if (!schemastudio_copy_dir($src, $dst, $modx)) {
                    return false;
                }
            } else {
                if (!is_dir(dirname($dst)) && !mkdir(dirname($dst), 0755, true) && !is_dir(dirname($dst))) {
                    $modx->log(1, '[SchemaStudio] Could not create directory: ' . dirname($dst));
                    return false;
                }
                $warning = '';
                set_error_handler(static function ($level, $message) use (&$warning) {
                    $warning = $message;
                    return true;
                }, E_WARNING);
                try {
                    $copied = copy($src, $dst);
                } finally {
                    restore_error_handler();
                }
                if (!$copied) {
                    clearstatcache(true);
                    $modx->log(1, '[SchemaStudio] Could not copy file: ' . $src . ' -> ' . $dst);
                    $modx->log(1, '[SchemaStudio] PHP copy error: ' .
                        ($warning !== '' ? $warning : 'No PHP warning available.'));
                    $modx->log(1, '[SchemaStudio] Filesystem diagnostics: ' .
                        'source_readable=' . (is_readable($src) ? 'yes' : 'no') .
                        '; target_exists=' . (file_exists($dst) ? 'yes' : 'no') .
                        '; target_writable=' . (is_writable($dst) ? 'yes' : 'no') .
                        '; parent_writable=' . (is_writable(dirname($dst)) ? 'yes' : 'no'));
                    return false;
                }
                $warning = '';
                set_error_handler(static function ($level, $message) use (&$warning) {
                    $warning = $message;
                    return true;
                }, E_WARNING);
                try {
                    $modeChanged = chmod($dst, 0644);
                } finally {
                    restore_error_handler();
                }
                if (!$modeChanged) {
                    $modx->log(2, '[SchemaStudio] Could not set file permissions: ' .
                        $dst . '; ' .
                        ($warning !== '' ? $warning : 'No PHP warning available.'));
                }
            }
        }
        return true;
    }
}

$result = schemastudio_copy_dir($sourceAssets, $targetAssets, $modx);
if ($result) {
    $modx->log(3, '[SchemaStudio] Assets copied to: ' . $targetAssets);
}

return $result;
