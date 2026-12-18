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


class SchemaStudioWebPageBlock extends SchemaStudioBaseBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        if (!$this->isEnabled($config)) {
            $this->diagnostics->info('WebPage', 'Блок отключён.');
            return array();
        }

        $url = $this->helper->makeUrl($resource->get('id'));
        $name = $this->helper->fieldValue($resource, isset($config['nameField']) ? $config['nameField'] : 'longtitle,pagetitle');
        $description = $this->helper->fieldValue($resource, isset($config['descriptionField']) ? $config['descriptionField'] : 'description,introtext');

        $node = array(
            '@type' => 'WebPage',
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $name,
        );

        if ($description !== '') {
            $node['description'] = $description;
        }
        if (!empty($config['mainEntity']) && $config['mainEntity'] === 'ServicePage') {
            $node['mainEntity'] = array('@id' => $url . '#service');
        }

        $this->diagnostics->info('WebPage', 'Блок будет выведен.');
        return array($node);
    }
}
