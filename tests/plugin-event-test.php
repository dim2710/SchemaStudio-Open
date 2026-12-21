<?php
/** Standalone regression test for the actual PL14 event resolver. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

class xPDOTransport {
    const PACKAGE_ACTION = 'action';
    const ACTION_INSTALL = 1;
    const ACTION_UPGRADE = 2;
    const ACTION_UNINSTALL = 3;
}

class SSEventRecord {
    public $fields;
    private $db;

    function __construct($fields, $db) {
        $this->fields = $fields;
        $this->db = $db;
    }

    function get($key) {
        return $this->fields[$key] ?? null;
    }

    function set($key, $value) {
        $this->fields[$key] = $value;
        return true;
    }

    function save() {
        $this->db->saves++;
        if ($this->db->failSave) {
            return false;
        }
        $this->db->rows[] = $this;
        return true;
    }
}

class SSEventModx {
    public $rows = [];
    public $plugin;
    public $reads = 0;
    public $creates = 0;
    public $counts = 0;
    public $saves = 0;
    public $logs = [];
    public $failSave = false;
    public $failLookup = false;
    public $stringCount = false;
    private $prefix;

    function __construct($prefix, $id) {
        $this->prefix = $prefix;
        $this->plugin = new SSEventRecord(['id'=>$id, 'name'=>'SchemaStudioAutoOutput'], $this);
    }

    private function matching($class, $criteria) {
        if ($class !== $this->prefix.'modPluginEvent' ||
            array_keys($criteria) !== ['pluginid','event'] ||
            $criteria['pluginid'] !== 42 ||
            $criteria['event'] !== 'OnWebPagePrerender') {
            throw new RuntimeException('Unexpected event lookup');
        }
        return array_values(array_filter($this->rows, function ($row) use ($criteria) {
            return $row->get('pluginid') === $criteria['pluginid'] &&
                   $row->get('event') === $criteria['event'];
        }));
    }

    function getObject($class, $criteria) {
        $this->reads++;
        if ($this->failLookup) {
            throw new RuntimeException('Mock database failure');
        }
        if ($class === $this->prefix.'modPlugin') {
            if ($criteria !== ['name'=>'SchemaStudioAutoOutput']) {
                throw new RuntimeException('Unexpected plugin lookup');
            }
            return $this->plugin;
        }
        $matches = $this->matching($class, $criteria);
        return $matches[0] ?? null;
    }

    function newObject($class) {
        $this->creates++;
        if ($class !== $this->prefix.'modPluginEvent') {
            throw new RuntimeException('Unexpected object creation');
        }
        return new SSEventRecord([], $this);
    }

    function getCount($class, $criteria) {
        $this->counts++;
        $n = count($this->matching($class, $criteria));
        return $this->stringCount ? (string)$n : $n;
    }

    function log($level, $message) {
        $this->logs[] = [$level, $message];
    }

    function seed($id, $event, $priority, $propertyset) {
        $row = new SSEventRecord([
            'pluginid'=>$id, 'event'=>$event,
            'priority'=>$priority, 'propertyset'=>$propertyset
        ], $this);
        $this->rows[] = $row;
        return $row;
    }

    function operations() {
        return $this->reads + $this->creates + $this->counts + $this->saves;
    }
}

function ssRequire($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

function ssInvoke($object, $action) {
    $options = [xPDOTransport::PACKAGE_ACTION=>$action];
    return include __DIR__.'/../_build/resolvers/plugin-event.resolver.php';
}

function ssFixture($prefix, $id = 42) {
    $db = new SSEventModx($prefix, $id);
    return [(object)['xpdo'=>$db], $db];
}

function ssLogged($db, $fragment) {
    foreach ($db->logs as $entry) {
        if ($entry[0] === 1 && strpos($entry[1], $fragment) !== false) {
            return true;
        }
    }
    return false;
}

function ssSuite($prefix, $label) {
    [$object, $db] = ssFixture($prefix);
    $other = $db->seed(99, 'OnWebPagePrerender', 9, 7);
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === true &&
        count($db->rows) === 2 && $db->creates === 1 && $db->saves === 1 &&
        $db->rows[0] === $other &&
        $db->rows[1]->fields === ['pluginid'=>42, 'event'=>'OnWebPagePrerender',
            'priority'=>0, 'propertyset'=>0], "$label: install persists binding for correct plugin");

    [$object, $db] = ssFixture($prefix);
    $existing = $db->seed(42, 'OnWebPagePrerender', 5, 10);
    $other = $db->seed(42, 'OnPageNotFound', 7, 9);
    $before = $existing->fields;
    $otherBefore = $other->fields;
    $db->stringCount = true;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_UPGRADE) === true &&
        $db->rows === [$existing, $other] && $existing->fields === $before &&
        $other->fields === $otherBefore && $db->creates === 0 && $db->saves === 0,
        "$label: upgrade preserves existing binding and other event");

    [$object, $db] = ssFixture($prefix);
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_UPGRADE) === true &&
        count($db->rows) === 1 && $db->saves === 1,
        "$label: upgrade creates missing binding");

    [$object, $db] = ssFixture($prefix);
    $db->seed(42, 'OnWebPagePrerender', 5, 10);
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === true &&
        count($db->rows) === 1 && $db->creates === 0 && $db->saves === 0,
        "$label: repeated install does not duplicate binding");

    [$object, $db] = ssFixture($prefix);
    $db->seed(42, 'OnWebPagePrerender', 5, 10);
    $before = $db->rows;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_UNINSTALL) === true &&
        $db->operations() === 0 && $db->logs === [] && $before === $db->rows &&
        ssInvoke(null, xPDOTransport::ACTION_UNINSTALL) === true,
        "$label: uninstall performs no database operations");

    foreach ([0, -7] as $id) {
        [$object, $db] = ssFixture($prefix, $id);
        ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === false &&
            $db->reads === 1 && $db->creates === 0 && $db->saves === 0 &&
            ssLogged($db, 'non-positive ID'), "$label: rejects plugin ID $id");
    }

    [$object, $db] = ssFixture($prefix);
    $db->plugin = null;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === false &&
        $db->creates === 0 && $db->saves === 0 && ssLogged($db, 'plugin missing'),
        "$label: missing plugin rejected");

    [$object, $db] = ssFixture($prefix);
    $db->failSave = true;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === false &&
        $db->creates === 1 && $db->saves === 1 && $db->rows === [] &&
        ssLogged($db, 'Failed to create'), "$label: save failure rejected");

    [$object, $db] = ssFixture($prefix);
    $db->seed(42, 'OnWebPagePrerender', 5, 10);
    $db->seed(42, 'OnWebPagePrerender', 6, 11);
    $before = $db->rows;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_INSTALL) === false &&
        $db->rows === $before && $db->saves === 0 && $db->creates === 0 &&
        ssLogged($db, 'found 2'), "$label: duplicate rejected without mutation");

    [$object, $db] = ssFixture($prefix);
    $db->failLookup = true;
    ssRequire(ssInvoke($object, xPDOTransport::ACTION_UPGRADE) === false &&
        $db->saves === 0 && ssLogged($db, 'Installer resolver failed'),
        "$label: database exception rejected");

    ssRequire(ssInvoke(null, xPDOTransport::ACTION_INSTALL) === false,
        "$label: missing transport object rejected");
}

try {
    if (!is_file(__DIR__.'/../_build/resolvers/plugin-event.resolver.php')) {
        throw new RuntimeException('Actual resolver not found');
    }
    ssSuite('', 'MODX 2 mock');
    // Aliases activate the MODX 3 namespace branches of the actual resolver.
    class_alias('xPDOTransport', 'xPDO\\Transport\\xPDOTransport');
    class_alias('SSEventModx', 'MODX\\Revolution\\modX');
    ssSuite('MODX\\Revolution\\', 'MODX 3 mock');
    echo "PLUGIN EVENT RESOLVER TEST PASS\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: '.$e->getMessage().PHP_EOL);
    exit(1);
}
