<?php

$ssTransport = class_exists('xPDO\Transport\xPDOTransport')
    ? 'xPDO\Transport\xPDOTransport'
    : 'xPDOTransport';

$ssAction = $options[$ssTransport::PACKAGE_ACTION] ?? null;

$ssInstalling = in_array($ssAction, [
    $ssTransport::ACTION_INSTALL,
    $ssTransport::ACTION_UPGRADE
], true);

$ssUninstalling =
    $ssAction === $ssTransport::ACTION_UNINSTALL;

if (!$ssInstalling && !$ssUninstalling) {
    return false;
}

$ssModx = isset($transport) && $transport
    ? $transport->xpdo
    : (isset($object) && $object ? $object->xpdo : null);

if (!$ssModx) {
    return false;
}

if ($ssInstalling) {
    $ssVersion = $ssModx->getVersionData();
    $ssSupports = static function ($modxVersion, $phpVersion) {
        $modxVersion = (string)$modxVersion;
        if (preg_match('/^(?:2\.8|3\.[0-9]+)\.[0-9]+(?:-[a-zA-Z0-9.]+)?$/D', $modxVersion) !== 1) {
            return false;
        }
        if (strpos($modxVersion, '2.8.') === 0) {
            return version_compare($modxVersion, '2.8.6', '>=') &&
                version_compare($phpVersion, '7.4.0', '>=');
        }
        return version_compare($modxVersion, '3.0.4', '>=') &&
            version_compare($phpVersion, '8.1.0', '>=');
    };

    if (!$ssSupports($ssVersion['full_version'] ?? '', PHP_VERSION) ||
        !extension_loaded('json') ||
        !extension_loaded('pdo_mysql')) {

        $ssModx->log(
            1,
            '[SchemaStudio] Requires MODX 2.8.6+ (2.8 branch) with PHP 7.4+, or MODX 3.0.4+ (3.x) with PHP 8.1+, and JSON/PDO MySQL.'
        );

        return false;
    }
}

// REL-R03: refuse to overwrite unsupported custom install paths.
if ($ssInstalling) {
    if (!defined('MODX_CORE_PATH') ||
        !defined('MODX_ASSETS_URL')) {
        return false;
    }

    $ssAllowedPaths = [
        'schemastudio.core_path' => [
            '{core_path}components/schemastudio/',
            MODX_CORE_PATH.'components/schemastudio/'
        ],
        'schemastudio.assets_url' => [
            '{assets_url}components/schemastudio/',
            MODX_ASSETS_URL.'components/schemastudio/'
        ]
    ];

    $ssSettingClass = class_exists('MODX\Revolution\modX')
        ? 'MODX\Revolution\modSystemSetting'
        : 'modSystemSetting';

    try {
        foreach ($ssAllowedPaths as $ssKey => $ssAllowed) {
            $ssSetting = $ssModx->getObject(
                $ssSettingClass,
                $ssKey
            );

            if (!$ssSetting) {
                continue;
            }

            $ssValue = $ssSetting->get('value');

            if (!is_string($ssValue) ||
                !in_array($ssValue, $ssAllowed, true)) {

                $ssModx->log(
                    1,
                    '[SchemaStudio] Unsupported custom path: '
                    .$ssKey.'. Installation refused.'
                );

                return false;
            }
        }
    } catch (Throwable $e) {
        $ssModx->log(
            1,
            '[SchemaStudio] Could not verify installation paths.'
        );

        return false;
    }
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

            if ($entry->isFile()) {
                $stat = @lstat($name);
                if (!$stat || $stat['nlink'] !== 1) return false;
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

    $ssModx->log(
        1,
        '[SchemaStudio] Unsafe component filesystem tree.'
    );

    return false;
}


/* SS-026-019: refuse unsafe upgrades before native file resolvers.
 * This is a read-only gate; never repair permissions implicitly.
 */
if ($ssInstalling) {
    $ssWritableTree = static function ($root) use ($ssModx) {
        $path = rtrim($root, '/\\');
        $reject = static function ($name) use ($ssModx) {
            clearstatcache(true, $name);
            $mode = @fileperms($name);
            $ssModx->log(1, '[SchemaStudio] Installation refused: inaccessible destination: '
                . $name . '; mode=' . ($mode === false ? 'unknown' : sprintf('%04o', $mode & 07777))
                . '. Ask the administrator to restore component access according to hosting policy.');
            return false;
        };
        foreach (['components', 'schemastudio'] as $part) {
            $next = $path . '/' . $part;
            if (!file_exists($next)) {
                return is_writable($path) && is_executable($path) && !(fileperms($path) & 0002) ? true : $reject($path);
            }
            $path = $next;
        }
        if (!is_writable($path) || !is_executable($path) || (fileperms($path) & 0002)) {
            return $reject($path);
        }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $entry) {
                $name = $entry->getPathname();
                $stat = @lstat($name);
                if (!$stat || is_link($name) || ($entry->isFile() && $stat['nlink'] !== 1)
                    || ($stat['mode'] & 0002) || !is_readable($name) || !is_writable($name)
                    || ($entry->isDir() && !is_executable($name))
                    || (!$entry->isDir() && !$entry->isFile())) {
                    return $reject($name);
                }
            }
        } catch (Throwable $e) {
            return $reject($path);
        }
        return true;
    };
    if (!$ssWritableTree(MODX_CORE_PATH) || !$ssWritableTree(MODX_ASSETS_PATH)) {
        return false;
    }
}

/* Calculate policy without xPDO's defective subtraction formula.
 * Explicit administrator settings take precedence; unsafe modes are refused.
 */
if (!function_exists('schemastudio_pl9_modes')) {
    function schemastudio_pl9_modes($modx, array $options) {
        $result = [];
        foreach (['new_file_permissions' => 0666, 'new_folder_permissions' => 0777] as $key => $base) {
            $value = $modx->getOption($key, $options, null);
            if ($value === null || $value === '') {
                $mode = $base & ~umask();
            } elseif (is_string($value) && preg_match('/^[0-7]{3,4}$/D', $value)) {
                $mode = octdec($value);
            } elseif (is_int($value)) {
                $mode = $value;
            } else {
                return false;
            }
            $required = $base === 0666 ? 0600 : 0700;
            if (($mode & $required) !== $required || ($mode & ~$base) !== 0 || ($mode & 0002)) {
                return false;
            }
            $result[$key] = $mode;
        }
        return $result;
    }
}
if ($ssInstalling && schemastudio_pl9_modes($ssModx, $options) === false) {
    $ssModx->log(1, '[SchemaStudio] Installation refused: unsafe or unsupported file permission policy.');
    return false;
}

return true;
