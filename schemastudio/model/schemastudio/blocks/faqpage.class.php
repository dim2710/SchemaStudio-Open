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


class SchemaStudioFAQPageBlock extends SchemaStudioBaseBlock
{
    public function build(SchemaStudioResourceBase $resource, array $config)
    {
        if (!$this->isEnabled($config)) {
            $this->diagnostics->info('FAQPage', 'Блок отключён.');
            return array();
        }

        $resources = $this->helper->getResourcesByConfig($config, $resource, $this->diagnostics);
        if (empty($resources)) {
            $this->diagnostics->warning('FAQPage', 'Не найдены вопросы. Проверьте ids/parents.');
            return array();
        }

        $entities = array();
        foreach ($resources as $faqResource) {
            $question = $this->helper->fieldValue($faqResource, isset($config['questionField']) ? $config['questionField'] : 'pagetitle');
            $answer = $this->helper->fieldValue($faqResource, isset($config['answerField']) ? $config['answerField'] : 'content,introtext,description');
            if ($question === '' || $answer === '') {
                $this->diagnostics->warning('FAQPage', 'Вопрос #' . $faqResource->get('id') . ' пропущен: пустой вопрос или ответ.');
                continue;
            }
            $entities[] = array(
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text' => $answer,
                ),
            );
        }

        if (empty($entities)) {
            $this->diagnostics->warning('FAQPage', 'Все вопросы были пропущены.');
            return array();
        }

        $node = array(
            '@type' => 'FAQPage',
            '@id' => $this->helper->makeUrl($resource->get('id')) . '#faq',
            'mainEntity' => $entities,
        );

        $this->diagnostics->info('FAQPage', 'Блок будет выведен, вопросов: ' . count($entities) . '.');
        return array($node);
    }
}
