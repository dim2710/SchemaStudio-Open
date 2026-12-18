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
    return true;
}

$ssModx = isset($transport) && $transport
    ? $transport->xpdo
    : (isset($object) && $object ? $object->xpdo : null);

if (!$ssModx) {
    return false;
}

if ($ssInstalling) {
    $ssVersion = $ssModx->getVersionData();

    if (version_compare(PHP_VERSION, '7.4.0', '<') ||
        !extension_loaded('json') ||
        !extension_loaded('pdo_mysql') ||
        !preg_match(
            '/^(?:2\.8\.|3\.)/',
            (string)($ssVersion['full_version'] ?? '')
        )) {

        $ssModx->log(
            1,
            '[SchemaStudio] Requires MODX 2.8.x or 3.x and PHP 7.4+.'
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

return true;
