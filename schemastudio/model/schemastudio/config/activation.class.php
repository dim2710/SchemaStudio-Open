<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}

/** Release gate, not a system setting or request option. Change only after
 * native HTTP/cache/visibility acceptance of the integrated candidate. */
final class SchemaStudioActivation {
    const ENABLED = false;
}
