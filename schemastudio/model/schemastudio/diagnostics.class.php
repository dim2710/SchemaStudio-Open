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


class SchemaStudioDiagnostics
{
    protected $items = array();

    public function success($block, $message, array $context = array())
    {
        $this->add('success', $block, $message, $context);
    }

    public function info($block, $message, array $context = array())
    {
        $this->add('info', $block, $message, $context);
    }

    public function warning($block, $message, array $context = array())
    {
        $this->add('warning', $block, $message, $context);
    }

    public function error($block, $message, array $context = array())
    {
        $this->add('error', $block, $message, $context);
    }

    protected function add($level, $block, $message, array $context = array())
    {
        $this->items[] = array(
            'level' => $level,
            'block' => $block,
            'message' => $message,
            'context' => $context,
        );
    }

    public function toArray()
    {
        return $this->items;
    }

    public function toHtmlComment()
    {
        $lines = array('SchemaStudio diagnostics:');
        foreach ($this->items as $item) {
            $lines[] = strtoupper($item['level']) . ' ' . $item['block'] . ': ' . $item['message'];
        }
        $safe = htmlspecialchars(implode("\n", $lines), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safe = str_replace(array('[',']','-'),array('&#91;','&#93;','&#45;'),$safe);
        return "<!--\n" . $safe . "\n-->";
    }
}
