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


class SchemaStudioBreadcrumbsBlock extends SchemaStudioBaseBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        if (!$this->isEnabled($config)) {
            $this->diagnostics->info('Breadcrumbs', 'Блок отключён.');
            return array();
        }

        $chain = array();
        $current = $resource; $seen = array(); $context = $resource->get('context_key');
        while ($current instanceof SchemaStudioResourceBase && (int)$current->get('id') > 0) {
            $id = (int)$current->get('id');
            if (isset($seen[$id]) || count($chain) >= 100 || !$this->helper->isPublic($current,$context)) {
                $this->diagnostics->warning('Breadcrumbs','Цепочка недоступна, циклична или превышает предел глубины.');
                return array();
            }
            $seen[$id] = true;
            array_unshift($chain, $current);
            $parentId = (int)$current->get('parent');
            if ($parentId <= 0) {
                break;
            }
            $current = $this->helper->getResource($parentId);
            if (!$current) return array();
        }

        if (empty($chain)) {
            $this->diagnostics->warning('Breadcrumbs', 'Не удалось построить цепочку ресурсов.');
            return array();
        }

        $items = array();
        $position = 1;
        foreach ($chain as $item) {
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $this->helper->fieldValue($item, 'menutitle,pagetitle'),
                'item' => $this->helper->makeUrl($item->get('id')),
            );
        }

        $node = array(
            '@type' => 'BreadcrumbList',
            '@id' => $this->helper->makeUrl($resource->get('id')) . '#breadcrumbs',
            'itemListElement' => $items,
        );

        $this->diagnostics->info('Breadcrumbs', 'Блок будет выведен, элементов: ' . count($items) . '.');
        return array($node);
    }
}
