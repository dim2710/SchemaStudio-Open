<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

class xPDOTransport {
    const PACKAGE_ACTION = 'action', ACTION_INSTALL = 1, ACTION_UPGRADE = 2, ACTION_UNINSTALL = 3;
}
class SSOutcomeFixture {
    public $db = true, $missing;
    function getOption($name) { return 'modx_'; }
    function query($sql) {
        return $this->db ? new class { function fetchColumn() { return 1; } } : false;
    }
    function getObject($model, $criteria) {
        return $this->missing === $model ? null : new class { function get($name) { return 11; } };
    }
    function log($level, $message) {}
}
function outcome($check, $message) {
    if (!$check) throw new RuntimeException($message);
    echo 'PASS '.$message.PHP_EOL;
}

$root = str_replace(DIRECTORY_SEPARATOR, '/', realpath(sys_get_temp_dir())).'/ss-install-outcome-'.bin2hex(random_bytes(6));
$core = $root.'/modCategory/fixture/0/schemastudio/model/schemastudio';
$assets = $root.'/modCategory/fixture/1/schemastudio';
$validators = $root.'/modCategory';
mkdir($core, 0700, true);
mkdir($assets, 0700, true);
try {
    file_put_contents($core.'/schemastudio.class.php', 'core fixture');
    file_put_contents($assets.'/connector.php', 'assets fixture');
    $files = ['core'=>['model/schemastudio/schemastudio.class.php'=>hash('sha256','core fixture')],
        'assets'=>['connector.php'=>hash('sha256','assets fixture')]];
    $resolvers = dirname(__DIR__).'/_build/resolvers/';
    $preflight = $validators.'/source.php';
    file_put_contents($preflight, str_replace('/* BUILD_MANIFEST */ []', var_export($files, true), file_get_contents($resolvers.'source.validator.php')));
    $result = $resolvers.'result.validator.php';
    $mock = new SSOutcomeFixture();
    $object = (object)['xpdo'=>$mock];
    $options = ['action'=>2];
    outcome((include $preflight) === true, 'preflight accepts readable staged payload and test DB');
    file_put_contents($assets.'/extra.txt', 'unlisted fixture');
    outcome((include $preflight) === false, 'unlisted payload entry refuses installation');
    unlink($assets.'/extra.txt');
    file_put_contents($assets.'/connector.php', 'different fixture');
    outcome((include $preflight) === false, 'staged integrity failure refuses installation');
    file_put_contents($assets.'/connector.php', 'assets fixture');
    $mock->db = false;
    outcome((include $preflight) === false && (include $result) === false, 'database failure refuses installation and completion');
    $mock->db = true;
    outcome((include $result) === true, 'complete installed state permits final menu operation');
    $mock->missing = 'modPluginEvent';
    outcome((include $result) === false, 'missing event binding prevents successful completion');
    $options = ['action'=>3];
    outcome((include $preflight) === true && (include $result) === true, 'uninstall does not run install-only gates');
} finally {
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        if ($entry->isDir()) rmdir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($root);
}
