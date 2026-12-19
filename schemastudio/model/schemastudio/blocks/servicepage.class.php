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

class SchemaStudioServicePageBlock extends SchemaStudioBaseBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        if (!$this->isEnabled($config)) {
            $this->diagnostics->info('ServicePage', 'Блок отключён.');
            return array();
        }

        $url = $this->helper->makeUrl($resource->get('id'));
        $name = isset($config['name']) && trim($config['name']) !== ''
            ? $this->helper->cleanText($config['name'])
            : $this->helper->fieldValue($resource, isset($config['nameField']) ? $config['nameField'] : 'longtitle,pagetitle');

        if ($name === '') {
            $this->diagnostics->warning('ServicePage', 'Название услуги пустое. Блок пропущен.');
            return array();
        }

        $description = isset($config['description']) && trim($config['description']) !== ''
            ? $this->helper->cleanText($config['description'])
            : $this->helper->fieldValue($resource, isset($config['descriptionField']) ? $config['descriptionField'] : 'description,introtext,content');

        $imageRaw = isset($config['image']) ? $config['image'] : '';
        if ($imageRaw === '') {
            $imageRaw = $this->helper->fieldValue($resource, isset($config['imageField']) ? $config['imageField'] : '');
        }
        $image = $this->helper->normalizeUrl($imageRaw);

        $node = array(
            '@type' => 'Service',
            '@id' => $url . '#service',
            'url' => $url,
            'name' => $name,
        );
        if ($description !== '') {
            $node['description'] = $description;
        }
        if ($image !== '') {
            $node['image'] = $image;
        }

        $priceRaw = isset($config['price']) ? $config['price'] : '';
        if ($priceRaw === '') {
            $priceRaw = $this->helper->fieldValue($resource, isset($config['priceField']) ? $config['priceField'] : '');
        }
        $currency = $config['currency'] ?? '';
        if ($currency === '') $currency = (string)$this->modx->getOption('schemastudio.default_currency', null, 'RUB');
        $offer = SchemaStudioPrice::offer((string)$priceRaw, $currency);
        if ($offer !== null) {
            $node['offers'] = $offer + array('availability'=>'https://schema.org/InStock','url'=>$url);
        } elseif ($priceRaw !== '') {
            $this->diagnostics->warning('ServicePage', 'Цена пропущена: некорректная или конфликтующая стоимость.');
        }

        $this->diagnostics->info('ServicePage', 'Блок будет выведен.');
        return array($node);
    }
}
