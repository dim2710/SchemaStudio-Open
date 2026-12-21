<?php

// SchemaStudio: protect internal PHP files from direct HTTP access.
if (PHP_SAPI !== 'cli' && (
    !defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) &&
     realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__)
)) {
    http_response_code(403);
    exit;
}


abstract class SchemaStudioBaseBlock implements SchemaStudioBlockInterface
{
    /** @var modX */
    protected $modx;
    /** @var SchemaStudioResourceHelper */
    protected $helper;
    /** @var SchemaStudioDiagnostics */
    protected $diagnostics;

    public function __construct(SchemaStudioModxBase $modx, SchemaStudioResourceHelper $helper, SchemaStudioDiagnostics $diagnostics)
    {
        $this->modx = $modx;
        $this->helper = $helper;
        $this->diagnostics = $diagnostics;
    }

    protected function isEnabled(array $config)
    {
        return !isset($config['enabled']) || (bool)$config['enabled'];
    }
}
