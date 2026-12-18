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


require_once dirname(__DIR__).'/runtime.class.php';

class SchemaStudioRelatedServicesBlock extends SchemaStudioBaseBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        if (!$this->isEnabled($config)) {
            $this->diagnostics->info('RelatedServices', 'Блок отключён.');
            return array();
        }

        $resources = $this->helper->getResourcesByConfig($config, $resource, $this->diagnostics);
        if (empty($resources)) {
            $this->diagnostics->warning('RelatedServices', 'Не найдены ресурсы услуг. Проверьте ids/parents.');
            return array();
        }

        $items = array();
        $position = 1;
        foreach ($resources as $serviceResource) {
            $serviceUrl = $this->helper->makeUrl($serviceResource->get('id'));
            $name = $this->helper->fieldValue($serviceResource, isset($config['nameField']) ? $config['nameField'] : 'longtitle,pagetitle');
            if ($name === '') {
                $this->diagnostics->warning('RelatedServices', 'Ресурс #' . $serviceResource->get('id') . ' пропущен: пустое название.');
                continue;
            }
            $service = array(
                '@type' => 'Service',
                '@id' => $serviceUrl . '#service',
                'url' => $serviceUrl,
                'name' => $name,
            );
            $description = $this->helper->fieldValue($serviceResource, isset($config['descriptionField']) ? $config['descriptionField'] : 'description,introtext');
            if ($description !== '') {
                $service['description'] = $description;
            }
            $image = $this->helper->normalizeUrl($this->helper->fieldValue($serviceResource, isset($config['imageField']) ? $config['imageField'] : ''));
            if ($image !== '') {
                $service['image'] = $image;
            }
            $price = $this->helper->normalizePrice($this->helper->fieldValue($serviceResource, isset($config['priceField']) ? $config['priceField'] : ''));
            $currency=SchemaStudioRuntime::normalizeCurrency(isset($config['currency']) && $config['currency']!=='' ? $config['currency'] : $this->modx->getOption('schemastudio.default_currency', null, 'RUB'));
            if ($price !== '' && $currency === null) {
                $this->diagnostics->warning('RelatedServices', 'Цена пропущена: отсутствует допустимая валюта.');
            }
            if ($price !== '' && $currency !== null) {
                $service['offers'] = array(
                    '@type' => 'Offer',
                    'price' => $price,
                    'priceCurrency' => $currency,
                    'availability' => 'https://schema.org/InStock',
                    'url' => $serviceUrl,
                );
            }
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $position++,
                'item' => $service,
            );
        }

        if (empty($items)) {
            $this->diagnostics->warning('RelatedServices', 'Все найденные ресурсы были пропущены.');
            return array();
        }

        $node = array(
            '@type' => 'ItemList',
            '@id' => $this->helper->makeUrl($resource->get('id')) . '#related-services',
            'name' => !empty($config['catalogName']) ? $config['catalogName'] : 'Связанные услуги',
            'itemListElement' => $items,
        );

        $this->diagnostics->info('RelatedServices', 'Блок будет выведен, элементов: ' . count($items) . '.');
        return array($node);
    }
}
