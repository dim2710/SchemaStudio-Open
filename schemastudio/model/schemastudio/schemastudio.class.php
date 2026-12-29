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


require_once dirname(__DIR__,2).'/compatibility.php';
require_once __DIR__.'/jsonserializer.class.php';
require_once __DIR__.'/config/activation.class.php';
SchemaStudioModxCompat::bind('SchemaStudioModxBase','modX','MODX\Revolution\modX');
SchemaStudioModxCompat::bind('SchemaStudioResourceBase','modResource','MODX\Revolution\modResource');
/**
 * SchemaStudio autonomous JSON-LD generator.
 *
 * @package schemastudio
 */
class SchemaStudio {
    /** @var modX */
    public $modx;
    /** @var array */
    protected $properties = array();
    /** @var SchemaStudioDiagnostics */
    protected $diagnostics;
    /** @var SchemaStudioResourceHelper */
    protected $helper;
    /** @var string */
    protected $corePath;

    public function __construct(SchemaStudioModxBase $modx, array $properties = array()) {
        $this->modx = $modx;
        $this->properties = $properties;
        $this->corePath = SchemaStudioModxCompat::corePath($this->modx);

        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/diagnostics.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/config/templateconfig.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/config/templategraph.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/config/globalconfig.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/config/globalgraph.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/helpers/resourcehelper.class.php');

        $this->diagnostics = new SchemaStudioDiagnostics();
        $this->helper = new SchemaStudioResourceHelper($modx);
    }

    public function render() {
        // A public snippet must never publish another context's data on the current page.
        $targetId = (int)$this->getOption('resourceId', 0);
        if ($targetId > 0) {
            $current = $this->modx->resource;
            if (!$current instanceof SchemaStudioResourceBase) return '';
            if ($targetId !== (int)$current->get('id')) {
                $target = $this->helper->getResource($targetId);
                if (!$this->helper->isPublic($target, $current->get('context_key'))) return '';
            }
        }
        $result = !empty($this->properties['managerPreview'])
            ? $this->_buildGraphForMode(null, null, null, false) : $this->buildGraph();
        if (empty($result['graph'])) {
            return '';
        }

        $json = SchemaStudioJsonSerializer::encode($result['graph']);
        if ($json === null) return '';

        $outputMode = isset($this->properties['output']) ? $this->properties['output'] : 'script';
        if ($outputMode === 'json') {
            return $json;
        }

        $output = '<script type="application/ld+json">' . $json . '</script>';
        return $output;
    }

    public function buildGraph($resourceId = null, ?array $configOverride = null, ?array $globalOverride = null) {
        $preview = !empty($this->properties['managerPreview']) && $this->modx->user
            && $this->modx->user->get('sudo') && $this->modx->user->hasSessionContext('mgr');
        return $this->_buildGraphForMode($resourceId, $configOverride, $globalOverride, $preview);
    }

    private function _buildGraphForMode($resourceId, ?array $configOverride, ?array $globalOverride, bool $preview) {
        $this->diagnostics = new SchemaStudioDiagnostics();
        $resourceId = $resourceId !== null ? (int)$resourceId : (int)$this->getOption('resourceId', 0);
        if ($resourceId <= 0 && $this->modx->resource instanceof SchemaStudioResourceBase) {
            $resourceId = (int)$this->modx->resource->get('id');
        }
        if ($resourceId <= 0) {
            $this->diagnostics->error('General', 'Не удалось определить resourceId.');
            return array('graph' => array(), 'diagnostics' => $this->diagnostics->toArray());
        }

        $resource = $this->helper->getResource($resourceId);
        if (!$resource) {
            $this->diagnostics->error('General', 'Ресурс #' . $resourceId . ' не найден.');
            return array('graph' => array(), 'diagnostics' => $this->diagnostics->toArray());
        }

        if (!$preview && !$this->helper->isPublic($resource)) return array('graph'=>array(),'diagnostics'=>array());
        $helper = $preview ? new SchemaStudioResourceHelper($this->modx, true) : $this->helper;
        try {
            if (SchemaStudioActivation::ENABLED && $configOverride===null) {
                require_once SchemaStudioModxCompat::coreFile($this->corePath,'model/schemastudio/config/versionedstorage.class.php');
                $state=SchemaStudioVersionedStorage::read($this->modx,'resource',$resourceId);
                if (!$state['exists']) $state=SchemaStudioVersionedStorage::read($this->modx,'template',(int)$resource->get('template'));
                $config=$state['config'];
            } else {
                $config = $configOverride !== null ? $configOverride : $this->loadResourceConfig($resourceId);
                if ($configOverride === null && $config === array()) {
                    $config = SchemaStudioTemplateConfig::load($this->modx, 'template', (int)$resource->get('template'));
                }
            }
            if (SchemaStudioActivation::ENABLED && ($config['version']??null)==='2.1') {
                // The old preview endpoints must not turn a draft into a public override.
                // The dedicated versioned_preview endpoint remains the draft renderer.
                if ($configOverride!==null) return ['graph'=>[],'diagnostics'=>[]];
                return $this->_buildExtendedStored($resource,$config,$globalOverride,$preview);
            }
            if (is_array($config) && array_key_exists('version',$config)
                && !in_array($config['version'],['1.0','2.0'],true)) {
                $this->diagnostics->error('General','Unsupported configuration version.');
                return ['graph'=>[],'diagnostics'=>$this->diagnostics->toArray()];
            }
            if (isset($config['version']) && $config['version'] === '2.0') {
                $builder = new SchemaStudioTemplateGraph($this->modx,$helper,$this->diagnostics,$preview);
                $result = $builder->build($resource,$config);
                $result['graph']=$this->_appendGlobals($result['graph'],$resource,$globalOverride,$preview);
                $result['diagnostics']=$this->diagnostics->toArray();
                return $result;
            }
        } catch (Throwable $e) {
            $this->diagnostics->error('General','Не удалось получить или обработать конфигурацию.');
            return array('graph'=>array(),'diagnostics'=>$this->diagnostics->toArray());
        }
        if (empty($config) || empty($config['enabled'])) {
            $this->diagnostics->info('General', 'Микроразметка для ресурса отключена или не настроена.');
            return array('graph' => array(), 'diagnostics' => $this->diagnostics->toArray());
        }

        $blocks = isset($config['blocks']) && is_array($config['blocks']) ? $config['blocks'] : array();
        $graph = array();
        foreach ($this->orderedBlockNames($blocks) as $blockName) {
            if (empty($blocks[$blockName]['enabled'])) {
                continue;
            }
            $block = $preview ? $this->_createBlock($blockName, $helper) : $this->loadBlock($blockName);
            if (!$block) {
                $this->diagnostics->warning($blockName, 'Класс блока не найден.');
                continue;
            }
            $nodes = $block->build($resource, $blocks[$blockName]);
            foreach ($nodes as $node) {
                if (!empty($node)) {
                    $graph[] = $node;
                }
            }
        }

        return array('graph' => $this->_appendGlobals($graph,$resource,$globalOverride,$preview), 'diagnostics' => $this->diagnostics->toArray());
    }

    /** Trusted stored global profile. No request-controlled visibility, clock or context. */
    private function _storedProfile($resource,?array $override,bool $preview) {
        require_once SchemaStudioModxCompat::coreFile($this->corePath,'model/schemastudio/config/versionedstorage.class.php');
        $key=(string)$resource->get('context_key');
        if (!SchemaStudioGlobalConfig::context($this->modx,$key)) return null;
        $c=$override!==null&&$preview?SchemaStudioGlobalEnvelope::validate($override):SchemaStudioVersionedStorage::read($this->modx,'global',$key)['config'];
        $settings=[];foreach (['site_url','site_name','cultureKey'] as $setting)$settings[$setting]=SchemaStudioGlobalConfig::setting($this->modx,$key,$setting);
        return ['context'=>$key,'config'=>$c,'settings'=>$settings];
    }

    private function _buildExtendedStored($resource,array $config,?array $globalOverride,bool $preview) {
        if (!$this->helper->isPublic($resource)) return ['graph'=>[],'diagnostics'=>[]];
        try {
            require_once SchemaStudioModxCompat::coreFile($this->corePath,'model/schemastudio/config/extendedgraph.class.php');
            $profile=null;
            try {$profile=$this->_storedProfile($resource,$globalOverride,$preview);}
            catch (Throwable $e) {$this->diagnostics->warning('Global','Глобальный профиль недоступен. Исходный граф сохранён.');}
            $zone=new DateTimeZone(date_default_timezone_get());
            $built=SchemaStudioExtendedGraph::buildCandidate($this->modx,$this->helper,$resource,$config,new DateTimeImmutable('now',$zone),$zone,$profile,[],null,true);
            // Do not export internal issue provenance or unverified Gallery/Review evidence.
            return ['graph'=>$built['graph'],'diagnostics'=>array_merge($this->diagnostics->toArray(),$built['diagnostics'])];
        } catch (Throwable $e) {
            $this->diagnostics->error('General','Не удалось получить или обработать конфигурацию.');
            return ['graph'=>[],'diagnostics'=>$this->diagnostics->toArray()];
        }
    }

    private function _appendGlobals(array $graph,$resource,?array $override,bool $preview) {
        if (!$graph || !$this->helper->isPublic($resource)) return $graph;
        $key=(string)$resource->get('context_key');
        if ($key==='' || $key==='mgr') return $graph;
        try {
            // Overrides are accepted only in the authenticated manager preview path.
            if (SchemaStudioActivation::ENABLED) {
                $profile=$this->_storedProfile($resource,$override,$preview);
                if ($profile===null||!$profile['config']['enabled']) return $graph;
                $c=$profile['config'];$settings=$profile['settings'];
                $graph=(new SchemaStudioGlobalGraph($this->diagnostics))->enrich($graph,SchemaStudioGlobalEnvelope::legacyPart($c),$settings);
                if (($c['version']??null)==='1.1') {
                    $base=SchemaStudioGlobalGraph::base($c['base']!==''?$c['base']:($settings['site_url']??''));
                    if ($base!==null) $graph=SchemaStudioSingletonGraph::build($this->helper,$resource,$graph,[],null,['context'=>$key,'base'=>$base,'block'=>$c['person']])['graph'];
                }
                return $graph;
            }
            $c=$override!==null&&$preview?SchemaStudioGlobalConfig::validate($override):SchemaStudioGlobalConfig::load($this->modx,$key);
            if (!$c['enabled']) return $graph;
            if (!SchemaStudioGlobalConfig::context($this->modx,$key)) return $graph;
            $settings=[];foreach (['site_url','site_name','cultureKey'] as $setting)$settings[$setting]=SchemaStudioGlobalConfig::setting($this->modx,$key,$setting);
            return (new SchemaStudioGlobalGraph($this->diagnostics))->enrich($graph,$c,$settings);
        } catch (Throwable $e) {
            $this->diagnostics->warning('Global','Глобальный профиль недоступен. Исходный граф сохранён.');
            if (method_exists($this->modx,'log'))$this->modx->log(1,'[SchemaStudio] Global profile read/build failed.');
            return $graph;
        }
    }

    public function loadResourceConfig($resourceId) {
        $table = $this->modx->getOption('table_prefix') . 'schemastudio_resource_configs';

        $sql = 'SELECT enabled, config_json FROM ' . $table . ' WHERE resource_id = ' . (int)$resourceId . ' LIMIT 1';
        $stmt = $this->modx->query($sql);
        if (!$stmt) {
            throw new RuntimeException('Таблица конфигураций ресурсов недоступна.');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return array();
        }
        $raw = $row['config_json'];
        $config = is_string($raw) && strlen($raw)<=262144 ? json_decode($raw,true,32) : null;
        if (!is_array($config)) {
            throw new RuntimeException('Повреждённая конфигурация ресурса.');
        }
        $config['enabled'] = (bool)$row['enabled'] && (!isset($config['enabled']) || (bool)$config['enabled']);
        return $config;
    }

    public function defaultConfig() {
        return array(
            'version' => '1.0',
            'enabled' => false,
            'blocks' => array(
                'WebPage' => array('enabled' => true, 'mainEntity' => 'ServicePage'),
                'Breadcrumbs' => array('enabled' => true),
                'ServicePage' => array(
                    'enabled' => false,
                    'nameField' => 'longtitle,pagetitle',
                    'descriptionField' => 'description,introtext,content',
                    'imageField' => '',
                    'priceField' => '',
                    'currency' => $this->modx->getOption('schemastudio.default_currency', null, 'RUB'),
                ),
                'RelatedServices' => array(
                    'enabled' => false, 'ids' => '', 'parents' => '', 'showUnpublished' => false,
                    'nameField' => 'longtitle,pagetitle', 'descriptionField' => 'description,introtext',
                    'imageField' => '', 'priceField' => '', 'catalogName' => 'Связанные услуги',
                    'currency' => $this->modx->getOption('schemastudio.default_currency', null, 'RUB'),
                ),
                'CompanyServices' => array(
                    'enabled' => false, 'ids' => '', 'parents' => '', 'showUnpublished' => false,
                    'nameField' => 'longtitle,pagetitle', 'descriptionField' => 'description,introtext',
                    'imageField' => '', 'priceField' => '', 'catalogName' => 'Услуги компании',
                    'currency' => $this->modx->getOption('schemastudio.default_currency', null, 'RUB'),
                ),
                'FAQPage' => array(
                    'enabled' => false, 'ids' => '', 'parents' => '',
                    'questionField' => 'pagetitle', 'answerField' => 'content,introtext,description',
                ),
            ),
        );
    }

    protected function getOption($key, $default = null) {
        return isset($this->properties[$key]) ? $this->properties[$key] : $default;
    }

    protected function orderedBlockNames(array $blocks) {
        $defaultOrder = array('WebPage', 'Breadcrumbs', 'ServicePage', 'RelatedServices', 'CompanyServices', 'FAQPage');
        $names = array();
        foreach ($defaultOrder as $name) {
            if (isset($blocks[$name])) {
                $names[] = $name;
            }
        }
        foreach ($blocks as $name => $cfg) {
            if (!in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        return $names;
    }

    protected function loadBlock($name) {
        return $this->_createBlock($name, $this->helper);
    }

    private function _createBlock($name, SchemaStudioResourceHelper $helper) {
        $map = array(
            'WebPage' => array('file' => 'webpage.class.php', 'class' => 'SchemaStudioWebPageBlock'),
            'Breadcrumbs' => array('file' => 'breadcrumbs.class.php', 'class' => 'SchemaStudioBreadcrumbsBlock'),
            'ServicePage' => array('file' => 'servicepage.class.php', 'class' => 'SchemaStudioServicePageBlock'),
            'RelatedServices' => array('file' => 'relatedservices.class.php', 'class' => 'SchemaStudioRelatedServicesBlock'),
            'CompanyServices' => array('file' => 'companyservices.class.php', 'class' => 'SchemaStudioCompanyServicesBlock'),
            'FAQPage' => array('file' => 'faqpage.class.php', 'class' => 'SchemaStudioFAQPageBlock'),
        );
        if (!isset($map[$name])) {
            return null;
        }
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/blocks/blockinterface.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/blocks/baseblock.class.php');
        if ($name === 'CompanyServices') require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/blocks/relatedservices.class.php');
        require_once SchemaStudioModxCompat::coreFile($this->corePath, 'model/schemastudio/blocks/' . $map[$name]['file']);
        if (!class_exists($map[$name]['class'])) {
            return null;
        }
        $class = $map[$name]['class'];
        return new $class($this->modx, $helper, $this->diagnostics);
    }
}
