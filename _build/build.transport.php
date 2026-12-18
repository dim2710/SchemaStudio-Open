<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
set_time_limit(0);
if(version_compare(PHP_VERSION,'7.4.0','<')){fwrite(STDERR,'PHP 7.4+ required.'.PHP_EOL);exit(1);}
require_once dirname(__FILE__) . '/build.config.php';

if (!file_exists($sources['root'] . 'config.core.php')) {
    fwrite(STDERR, 'Could not find config.core.php'.PHP_EOL); exit(1);
}
require_once $sources['root'] . 'config.core.php';
if(!is_file(MODX_CORE_PATH . 'model/modx/modx.class.php')){fwrite(STDERR,'Build on MODX Revolution 2.8.x; MODX 3 build is not supported.'.PHP_EOL);exit(1);}
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';

$modx = new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget('ECHO');
$modx->loadClass('transport.modPackageBuilder', '', false, true);

$signature = PKG_NAME_LOWER.'-'.PKG_VERSION.'-'.PKG_RELEASE;
$zip = MODX_CORE_PATH.'packages/'.$signature.'.transport.zip';
if (file_exists($zip) || is_link($zip) || file_exists(MODX_CORE_PATH.'packages/'.$signature) || is_link(MODX_CORE_PATH.'packages/'.$signature)) {
    fwrite(STDERR, 'Build refused: package archive or staging directory already exists for '.$signature.'.'.PHP_EOL); exit(1);
}
$builder = new modPackageBuilder($modx);
$builder->createPackage(PKG_NAME_LOWER, PKG_VERSION, PKG_RELEASE);
$builder->registerNamespace(PKG_NAME_LOWER, false, true, '{core_path}components/' . PKG_NAME_LOWER . '/', '{assets_path}components/' . PKG_NAME_LOWER . '/');

function getElementContent($file) {
    $content = trim(file_get_contents($file));
    if (strpos($content, '<?php') === 0) { $content = substr($content, 5); }
    if (substr($content, -2) === '?>') { $content = substr($content, 0, -2); }
    return trim($content);
}
function packageTab($title, $file) {
    return $title . "\n\n" . (file_exists($file) ? file_get_contents($file) : 'Файл не найден.');
}

$builder->setPackageAttributes(array(
    'changelog' => packageTab('SchemaStudio — история изменений', $sources['core'] . 'docs/changelog.md'),
    'readme' => packageTab('SchemaStudio — инструкция', $sources['core'] . 'docs/usage.md'),
    'license' => packageTab('SchemaStudio — лицензия', $sources['core'] . 'docs/license.md'),
));

// Generate a trusted manifest outside the shipped payload.
$ssManifest = [];
foreach (['core', 'assets'] as $ssTree) {
    $ssRoot = rtrim($sources[$ssTree], '/');
    if (is_link($ssRoot) || realpath($ssRoot) !== $ssRoot || !is_dir($ssRoot)) throw new RuntimeException('Unsafe build root: '.$ssRoot);
    $ssManifest[$ssTree] = [];
    $ssIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ssRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($ssIterator as $ssEntry) {
        $ssPath = $ssEntry->getPathname();
        if ($ssEntry->isLink() || (!$ssEntry->isFile() && !$ssEntry->isDir()) || realpath($ssPath) !== $ssPath) {
            throw new RuntimeException('Unsafe build payload: '.$ssPath);
        }
        if ($ssEntry->isDir()) continue;
        $ssStat = lstat($ssPath);
        if (!$ssStat || $ssStat['nlink'] !== 1) throw new RuntimeException('Unsafe build hardlink: '.$ssPath);
        $ssHash = hash_file('sha256', $ssPath);
        if ($ssHash === false) throw new RuntimeException('Cannot hash '.$ssPath);
        $ssManifest[$ssTree][substr($ssPath, strlen($ssRoot)+1)] = $ssHash;
    }
    if (!$ssManifest[$ssTree]) throw new RuntimeException('Empty build payload: '.$ssTree);
    ksort($ssManifest[$ssTree]);
}
$ssTemp = sys_get_temp_dir().'/schemastudio-'.bin2hex(random_bytes(12));
if (!mkdir($ssTemp, 0700)) throw new RuntimeException('Cannot create validator staging');
$ssValidator = $ssTemp.'/payload.validator.php';
register_shutdown_function(static function () use ($ssValidator, $ssTemp) {
    if (is_file($ssValidator)) unlink($ssValidator);
    rmdir($ssTemp);
});
$ssTemplate = file_get_contents($sources['resolvers'].'payload.validator.php');
$ssGenerated = str_replace('/* BUILD_MANIFEST */ []', var_export($ssManifest, true), $ssTemplate, $ssCount);
if ($ssCount !== 1) throw new RuntimeException('Invalid payload validator template');
// Critical post-copy operations share one aborting validator.
$ssGenerated = preg_replace('/return true;\s*$/D', '', $ssGenerated, 1, $ssTailCount);
if ($ssTailCount !== 1) throw new RuntimeException('Invalid validator ending');
foreach (['tables', 'paths', 'legacy-tab'] as $ssStep) {
    $ssCode = file_get_contents($sources['resolvers'].$ssStep.'.resolver.php');
    if ($ssCode === false || strpos($ssCode, '<?php') !== 0) throw new RuntimeException('Invalid installer step');
    $ssGenerated .= "\ntry { if ((static function (\$object, \$options) {\n";
    $ssGenerated .= substr($ssCode, 5);
    $ssGenerated .= "\n})(\$object, \$options) !== true) return false; } catch (\\Throwable \$e) { return false; }\n";
}
$ssGenerated .= "\nreturn true;\n";
if (file_put_contents($ssValidator, $ssGenerated) !== strlen($ssGenerated)) {
    throw new RuntimeException('Cannot generate payload validator');
}

$category = $modx->newObject('modCategory');
$category->set('category', PKG_NAME);
$categoryVehicle = $builder->createVehicle($category, array(
    xPDOTransport::PRESERVE_KEYS => false,
    xPDOTransport::UPDATE_OBJECT => true,
    xPDOTransport::UNIQUE_KEY => 'category',
    xPDOTransport::ABORT_INSTALL_ON_VEHICLE_FAIL => true,
));
$categoryVehicle->validate('php', array('source'=>$sources['resolvers'].'requirements.validator.php'));
$categoryVehicle->resolve('php', array('source'=>$sources['resolvers'].'permissions.resolver.php'));
$categoryVehicle->resolve('file', array(
    'source' => $sources['core'],
    'target' => "return MODX_CORE_PATH . 'components/';",
));
$categoryVehicle->resolve('file', array(
    'source' => $sources['assets'],
    'target' => "return MODX_ASSETS_PATH . 'components/';",
));
$builder->putVehicle($categoryVehicle);

$snippet = $modx->newObject('modSnippet');
$snippet->set('name', 'SchemaStudio');
$snippet->set('description', 'Autonomous Schema.org JSON-LD generator configured via templates and resource overrides.');
$snippet->set('snippet', getElementContent($sources['snippets'] . 'schemastudio.snippet.php'));
$snippet->set('category', 0);
$snippet->setProperties(array(
    'resourceId' => array('name'=>'resourceId','desc'=>'ID ресурса. Если пусто, используется текущий ресурс.','type'=>'numberfield','value'=>'','area'=>'Основные'),
    'debug' => array('name'=>'debug','desc'=>'Устаревший параметр. Публичная диагностика отключена; используйте предпросмотр.','type'=>'combo-boolean','value'=>false,'area'=>'Диагностика'),
    'output' => array('name'=>'output','desc'=>'script или json.','type'=>'textfield','value'=>'script','area'=>'Основные'),
));
$snippetVehicle = $builder->createVehicle($snippet, array(
    xPDOTransport::PRESERVE_KEYS => false,
    xPDOTransport::UPDATE_OBJECT => true,
    xPDOTransport::UNIQUE_KEY => 'name',
    xPDOTransport::ABORT_INSTALL_ON_VEHICLE_FAIL => true,
));
$snippetVehicle->validate('php', array('source'=>$ssValidator));
$builder->putVehicle($snippetVehicle);

$auto = $modx->newObject('modPlugin');
$auto->fromArray(array('name'=>'SchemaStudioAutoOutput','description'=>'Optional JSON-LD insertion before closing head.','plugincode'=>getElementContent($sources['plugins'].'schemastudioauto.plugin.php'),'disabled'=>false,'category'=>0),'',true,true);
$autoEvent=$modx->newObject('modPluginEvent');
$autoEvent->fromArray(array('event'=>'OnWebPagePrerender','priority'=>0,'propertyset'=>0),'',true,true);
$autoEvents = array($autoEvent);
$auto->addMany($autoEvents);
$autoVehicle = $builder->createVehicle($auto,array(
    xPDOTransport::PRESERVE_KEYS=>false,xPDOTransport::UPDATE_OBJECT=>true,xPDOTransport::UNIQUE_KEY=>'name',
    xPDOTransport::ABORT_INSTALL_ON_VEHICLE_FAIL=>true,
    xPDOTransport::RELATED_OBJECTS=>true,xPDOTransport::RELATED_OBJECT_ATTRIBUTES=>array('PluginEvents'=>array(xPDOTransport::PRESERVE_KEYS=>true,xPDOTransport::UPDATE_OBJECT=>true,xPDOTransport::UNIQUE_KEY=>array('pluginid','event'))),
));
$autoVehicle->validate('php', array(
    'source'=>$sources['resolvers'].'plugin-state.validator.php'
));
$builder->putVehicle($autoVehicle);

$menu = $modx->newObject('modMenu');
$menu->fromArray(array('text'=>'schemastudio','parent'=>'components','description'=>'schemastudio_desc','namespace'=>'schemastudio','action'=>'home','permissions'=>'','menuindex'=>0), '', true, true);
$builder->putVehicle($builder->createVehicle($menu,array(xPDOTransport::PRESERVE_KEYS=>true,xPDOTransport::UPDATE_OBJECT=>true,xPDOTransport::UNIQUE_KEY=>'text')));

$settings = array(
    'schemastudio.output_mode' => array('value'=>'auto','xtype'=>'textfield','area'=>'SchemaStudio'),
    'schemastudio.enabled' => array('value' => false, 'xtype' => 'combo-boolean', 'area' => 'SchemaStudio'),
    'schemastudio.core_path' => array('value' => '{core_path}components/schemastudio/', 'xtype' => 'textfield', 'area' => 'SchemaStudio'),
    'schemastudio.assets_url' => array('value' => '{assets_url}components/schemastudio/', 'xtype' => 'textfield', 'area' => 'SchemaStudio'),
    'schemastudio.default_currency' => array('value' => 'RUB', 'xtype' => 'textfield', 'area' => 'SchemaStudio'),
);
foreach ($settings as $key => $data) {
    $setting = $modx->newObject('modSystemSetting');
    $setting->set('key', $key);
    $setting->set('value', $data['value']);
    $setting->set('xtype', $data['xtype']);
    $setting->set('namespace', PKG_NAME_LOWER);
    $setting->set('area', $data['area']);
    $vehicle=$builder->createVehicle($setting, array(
        xPDOTransport::PRESERVE_KEYS => true,
        xPDOTransport::UPDATE_OBJECT => false,
        xPDOTransport::UNIQUE_KEY => 'key',
    ));
    $builder->putVehicle($vehicle);
}

if($builder->pack()===false){fwrite(STDERR,'Package build failed.'.PHP_EOL);exit(1);}
$zip=MODX_CORE_PATH.'packages/'.PKG_NAME_LOWER.'-'.PKG_VERSION.'-'.PKG_RELEASE.'.transport.zip';
if(!is_file($zip)||filesize($zip)===0){fwrite(STDERR,'Package build failed: ZIP not found.'.PHP_EOL);exit(1);}
$modx->log(modX::LOG_LEVEL_INFO, 'Package built.');
