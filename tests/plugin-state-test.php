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

class SSPluginMock {
    public $xpdo;
    public $fields;

    function __construct($fields, $xpdo = null) {
        $this->fields = $fields;
        $this->xpdo = $xpdo;
    }

    function get($key) {
        return $this->fields[$key] ?? null;
    }

    function set($key, $value) {
        $this->fields[$key] = $value;
        return true;
    }
}

class SSModxMock {
    public $existing;
    public $reads = 0;
    public $throw = false;

    function getObject($class, $criteria) {
        $this->reads++;

        if ($class !== 'modPlugin' ||
            $criteria !== ['name'=>'SchemaStudioAutoOutput']) {
            throw new RuntimeException('Unexpected lookup');
        }

        if ($this->throw) {
            throw new RuntimeException('Mock DB failure');
        }

        return $this->existing;
    }

    function log($level, $message) {}
}

function checkState($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }

    echo "PASS ".$message.PHP_EOL;
}

function invokeValidator($object, $action, $class = "modPlugin") {
    $options = ['action'=>$action, 'class'=>$class];

    return include __DIR__
        . '/../_build/resolvers/plugin-state.validator.php';
}

function fixture($existing = null) {
    $modx = new SSModxMock();

    if ($existing !== null) {
        $modx->existing = new SSPluginMock([
            'name'=>'SchemaStudioAutoOutput',
            'disabled'=>$existing,
            'plugincode'=>'old code'
        ]);
    }

    $object = new SSPluginMock([
        'name'=>'SchemaStudioAutoOutput',
        'disabled'=>false,
        'plugincode'=>'new protected code'
    ], $modx);

    return [$object, $modx];
}

[$object, $modx] = fixture();

checkState(
    invokeValidator($object, 1) &&
    $object->get('disabled') === false,
    'fresh installation preserves package default'
);

foreach ([true, false] as $disabled) {
    [$object, $modx] = fixture($disabled);

    checkState(
        invokeValidator($object, 2) &&
        $object->get('disabled') === $disabled,
        'upgrade preserves disabled='.(int)$disabled
    );

    checkState(
        $object->get('plugincode') === 'new protected code' &&
        $modx->existing->get('plugincode') === 'old code',
        'validator preserves new code without modifying existing object'
    );
}

[$object, $modx] = fixture(true);

checkState(
    invokeValidator($object, 1) &&
    $object->get('disabled') === true,
    'install over existing plugin preserves disabled state'
);

[$object, $modx] = fixture(true);

checkState(
    invokeValidator($object, 3) &&
    $modx->reads === 0,
    'uninstall performs no state lookup'
);

[$object, $modx] = fixture();

$modx->throw = true;

checkState(
    invokeValidator($object, 2) === false,
    'database exception rejects validation'
);

[$object, $modx] = fixture();

$object->set('name', 'OtherPlugin');

checkState(
    invokeValidator($object, 2) === false &&
    $modx->reads === 0,
    'unrelated plugin rejected'
);

checkState(
    invokeValidator(null, 2) === false,
    'missing transport object rejected'
);

echo "PASS all plugin state checks\n";

[$object, $modx] = fixture();
$event = new SSPluginMock(
    ['event'=>'OnWebPagePrerender'], $modx
);
checkState(
    invokeValidator($event, 2, 'modPluginEvent') === true,
    'SEC-R12 related event accepted'
);
$event->set('event', 'OtherEvent');
checkState(
    invokeValidator($event, 2, 'modPluginEvent') === false,
    'SEC-R12 unexpected event rejected'
);
checkState(
    invokeValidator($object, 2, 'modResource') === false,
    'SEC-R12 unexpected class rejected'
);