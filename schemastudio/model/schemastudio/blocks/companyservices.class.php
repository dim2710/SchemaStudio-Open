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


class SchemaStudioCompanyServicesBlock extends SchemaStudioRelatedServicesBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        $nodes = parent::build($resource, $config);
        if (!empty($nodes[0])) {
            $nodes[0]['@type'] = 'OfferCatalog';
            $nodes[0]['@id'] = $this->helper->makeUrl($resource->get('id')) . '#company-services';
            $nodes[0]['name'] = !empty($config['catalogName']) ? $config['catalogName'] : 'Услуги компании';
            $this->diagnostics->info('CompanyServices', 'Блок будет выведен.');
        }
        return $nodes;
    }
}
