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


require_once dirname(__DIR__).'/price.class.php';

class SchemaStudioRelatedServicesBlock extends SchemaStudioBaseBlock {
    public function build(SchemaStudioResourceBase $resource, array $config) {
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
            $image = $this->helper->normalizeUrl($this->helper->fieldValue($serviceResource, isset($config['imageField']) ? $config['imageField'] : '', '', true));
            if ($image !== '') {
                $service['image'] = $image;
            }
            $priceRaw = $this->helper->fieldValue($serviceResource, $config['priceField'] ?? '');
            // DEC-023: legacy list-wide manual/default currency is not an item source.
            $currency = $this->helper->fieldValue($serviceResource, $config['currencyField'] ?? '');
            $offer = SchemaStudioPrice::offer($priceRaw, $currency);
            if ($offer !== null) {
                $service['offers'] = $offer + array('availability'=>'https://schema.org/InStock','url'=>$serviceUrl);
            } elseif ($priceRaw !== '') {
                $this->diagnostics->warning('RelatedServices', 'Цена пропущена: некорректная или конфликтующая стоимость.');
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
