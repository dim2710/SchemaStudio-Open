<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

class xPDOTransport {
    const PACKAGE_ACTION = 'action';
    const ACTION_INSTALL = 1;
    const ACTION_UPGRADE = 2;
    const ACTION_UNINSTALL = 3;
}

class SSFilesModxMock {
    public $settings = [];

    function getObject($class, $key) {
        if ($class !== 'modSystemSetting') {
            throw new RuntimeException('Unexpected class lookup');
        }

        if (!array_key_exists($key, $this->settings)) {
            return null;
        }

        return new class($this->settings[$key]) {
            private $value;

            function __construct($value) {
                $this->value = $value;
            }

            function get($key) {
                return $key === 'value'
                    ? $this->value
                    : null;
            }
        };
    }

    function getOption($key, $options = [], $default = null) {
        return $options[$key] ?? $this->settings[$key] ?? $default;
    }

    function log($level, $message) {}

    function getVersionData() {
        return ['full_version'=>'2.8.8-pl'];
    }
}

function verifyFiles($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo "PASS ".$message.PHP_EOL;
}

function removeFixture($path) {
    if (is_link($path) || !is_dir($path)) {
        unlink($path);
        return;
    }

    foreach (scandir($path) as $name) {
        if ($name !== '.' && $name !== '..') {
            removeFixture($path.'/'.$name);
        }
    }

    rmdir($path);
}

function validateFixture($action = 3, $settings = []) {
    $modx = new SSFilesModxMock();
    $modx->settings = $settings;
    $object = (object)['xpdo'=>$modx];
    $options = ['action'=>$action];

    return include __DIR__
        . '/../_build/resolvers/requirements.validator.php';
}

function resolveFixture() {
    $object = (object)['xpdo'=>new SSFilesModxMock()];
    $options = ['action'=>1];

    return include __DIR__
        . '/../_build/resolvers/files.resolver.php';
}

$root = realpath(sys_get_temp_dir())
    . '/ss-files-'.bin2hex(random_bytes(6));

if (!mkdir($root, 0700)) {
    throw new RuntimeException('Cannot create fixture');
}

try {
    mkdir($root.'/core');
    mkdir($root.'/assets');
    mkdir($root.'/outside');

    define('MODX_CORE_PATH', $root.'/core/');
    define('MODX_ASSETS_PATH', $root.'/assets/');
    define('MODX_ASSETS_URL', '/assets/');

    $outside = $root.'/outside';
    $sentinel = $outside.'/sentinel.txt';

    file_put_contents($sentinel, 'unchanged');

    verifyFiles(
        validateFixture() === true,
        'missing component directories accepted'
    );

    symlink($outside, $root.'/core/components');

    verifyFiles(
        validateFixture() === false,
        'linked components directory rejected'
    );

    unlink($root.'/core/components');

    mkdir($root.'/core/components');
    mkdir($root.'/assets/components');

    $core = $root.'/core/components/schemastudio';
    $assets = $root.'/assets/components/schemastudio';

    symlink($outside, $assets);

    verifyFiles(
        validateFixture() === false,
        'linked component root rejected'
    );

    unlink($assets);

    mkdir($core);
    mkdir($assets);

    symlink($outside, $core.'/linked-dir');

    verifyFiles(
        validateFixture() === false,
        'nested directory link rejected'
    );

    unlink($core.'/linked-dir');

    symlink($sentinel, $assets.'/linked-file');

    verifyFiles(
        validateFixture() === false,
        'nested file link rejected'
    );

    unlink($assets.'/linked-file');

    symlink($outside.'/missing', $assets.'/dangling');

    verifyFiles(
        validateFixture() === false,
        'dangling symbolic link rejected'
    );

    unlink($assets.'/dangling');

    $source = $core
        .'/_install/assets/components/schemastudio';

    mkdir($source, 0700, true);

    file_put_contents(
        $source.'/sentinel.txt',
        'packaged content'
    );

    verifyFiles(
        validateFixture() === true,
        'ordinary component directories accepted'
    );

    link($sentinel, $assets.'/hardlink');
    verifyFiles(validateFixture() === false, 'hardlink rejected on uninstall');
    unlink($assets.'/hardlink');
    verifyFiles(validateFixture(999) === false, 'unknown action rejected');

    if (extension_loaded('pdo_mysql')) {
        verifyFiles(
            validateFixture(1) === true &&
            validateFixture(2) === true,
            'install and upgrade validation accepted'
        );
    } else {
        echo "SKIP install/upgrade requirements: pdo_mysql unavailable\n";
    }

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException(
            'pdo_mysql required for REL-R03 verification'
        );
    }

    $standard = [
        'schemastudio.core_path' =>
            MODX_CORE_PATH.'components/schemastudio/',
        'schemastudio.assets_url' =>
            MODX_ASSETS_URL.'components/schemastudio/'
    ];

    $portable = [
        'schemastudio.core_path' =>
            '{core_path}components/schemastudio/',
        'schemastudio.assets_url' =>
            '{assets_url}components/schemastudio/'
    ];

    verifyFiles(
        validateFixture(1, []) === true,
        'REL-R03 fresh install without settings accepted'
    );

    verifyFiles(
        validateFixture(2, $standard) === true,
        'REL-R03 standard paths accepted'
    );

    verifyFiles(
        validateFixture(2, $portable) === true,
        'REL-R03 portable paths accepted'
    );

    $custom = $standard;
    $custom['schemastudio.core_path'] =
        $outside.'/custom/';

    verifyFiles(
        validateFixture(2, $custom) === false,
        'REL-R03 custom core path rejected'
    );

    $custom = $standard;
    $custom['schemastudio.assets_url'] =
        '/custom-assets/';

    verifyFiles(
        validateFixture(2, $custom) === false,
        'REL-R03 custom assets URL rejected'
    );

    verifyFiles(
        validateFixture(1, $custom) === false,
        'REL-R03 install over custom settings rejected'
    );

    $invalid = $standard;
    $invalid['schemastudio.core_path'] = '';

    verifyFiles(
        validateFixture(2, $invalid) === false,
        'REL-R03 empty path rejected'
    );

    $invalid['schemastudio.core_path'] = 123;

    verifyFiles(
        validateFixture(2, $invalid) === false,
        'REL-R03 invalid path type rejected'
    );

    verifyFiles(
        validateFixture(3, $custom) === true,
        'REL-R03 uninstall unaffected by custom settings'
    );

    symlink($sentinel, $assets.'/sentinel.txt');

    verifyFiles(
        resolveFixture() === false,
        'resolver rejects linked destination file'
    );

    verifyFiles(
        file_get_contents($sentinel) === 'unchanged',
        'external destination remains unchanged'
    );

    unlink($assets.'/sentinel.txt');

    symlink($sentinel, $source.'/linked-source');

    verifyFiles(
        resolveFixture() === false,
        'resolver rejects linked source file'
    );

    unlink($source.'/linked-source');

    verifyFiles(
        resolveFixture() === true,
        'ordinary asset copy accepted'
    );

    verifyFiles(
        file_get_contents($assets.'/sentinel.txt')
            === 'packaged content',
        'copied asset contents verified'
    );

    verifyFiles(
        file_get_contents($sentinel) === 'unchanged',
        'outside file remains unchanged'
    );

} finally {
    removeFixture($root);
}

echo "PASS all filesystem safety checks\n";
