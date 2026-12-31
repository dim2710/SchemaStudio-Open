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


require_once dirname(__DIR__,3).'/compatibility.php';
SchemaStudioModxCompat::bind('SchemaStudioProcessorBase','modProcessor','MODX\Revolution\Processors\Processor');
class SchemaStudioActionProcessor extends SchemaStudioProcessorBase {
    public function checkPermissions() {return $this->modx->user && $this->modx->user->get('sudo') && $this->modx->user->hasSessionContext('mgr');}
    private $presentation;
    private function presentation() {
        if ($this->presentation===null) {
            require_once dirname(__DIR__,3).'/model/schemastudio/helpers/managerpresentation.class.php';
            $this->presentation=new SchemaStudioManagerPresentation($this->modx);
        }
        return $this->presentation;
    }
    private function localizedFailure($message) {
        try {$message=$this->presentation()->message($message);} catch (Throwable $e) {}
        return $this->failure($message);
    }
    private function localizedSuccess($message='',array $object=[]) {
        if (func_num_args()===0) return $this->success();
        if ($message===''&&empty($object['warnings'])&&empty($object['diagnostics'])) return $this->success($message,$object);
        // A missing or broken translation must not change the result of a completed write.
        try {$p=$this->presentation();$object=$p->response($object);$message=$p->message($message);} catch (Throwable $e) {}
        return $this->success($message,$object);
    }
    public function process() {
        $path=SchemaStudioModxCompat::corePath($this->modx);
        require_once SchemaStudioModxCompat::coreFile($path, 'model/schemastudio/schemastudio.class.php');
        $studio=new SchemaStudio($this->modx,array('managerPreview'=>true));
        require_once SchemaStudioModxCompat::coreFile($path, 'model/schemastudio/runtime.class.php');
        require_once SchemaStudioModxCompat::coreFile($path, 'model/schemastudio/config/transfer.class.php');
        $op=$this->getProperty('op');$tid=(int)$this->getProperty('template_id');$rid=(int)$this->getProperty('resource_id');
        try {
            if (!$this->checkPermissions())return $this->localizedFailure('Недостаточно прав.');
            if (in_array($op,['save','reset','global_save','settings_save','versioned_save','versioned_reset'],true) && (isset($_SERVER['REQUEST_METHOD']) || PHP_SAPI!=='cli') && ($_SERVER['REQUEST_METHOD']??'')!=='POST')return $this->localizedFailure('Для изменения настроек требуется POST.');
            if ($op==='versioned_preview' && (isset($_SERVER['REQUEST_METHOD']) || PHP_SAPI!=='cli') && ($_SERVER['REQUEST_METHOD']??'')!=='POST')return $this->localizedFailure('Для расширенного предпросмотра требуется POST.');
            if (in_array($op,['versioned_read','versioned_save','versioned_reset','versioned_import','versioned_export','versioned_preview'],true)) return $this->_versionedAction($op,$path);
            if (strpos((string)$op,'global_')===0)return $this->_globalAction($op,$studio);
            if ($op==='overview')return $this->_overview();
            if ($op==='directory')return $this->_directory();
            if ($op==='settings_save')return $this->_saveSettings();
            if ($op==='environment') return $this->localizedSuccess('',SchemaStudioRuntime::environment($this->modx));
            if ($op==='init') {
                require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/propertyregistry.class.php');
                require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/instanceconfig.class.php');
                require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/extensionconfig.class.php');
                $itemlist=['version'=>1,'types'=>SchemaStudioPropertyRegistry::manifest(),'galleryFields'=>SchemaStudioInstanceConfig::galleryFields(),'maxInstances'=>SchemaStudioInstanceConfig::MAX_INSTANCES,'singletonTypes'=>SchemaStudioSingletonGraph::types(),'memberRoles'=>SchemaStudioExtensionConfig::memberRoles(),'pageListMentions'=>true];
                $templates=array(array('id'=>0,'name'=>$this->presentation()->text('no_template','Без шаблона')));
                $q=$this->modx->newQuery(SchemaStudioModxCompat::model('modTemplate'));$q->sortby('templatename','ASC');foreach ($this->modx->getCollection(SchemaStudioModxCompat::model('modTemplate'),$q) as $t)$templates[]=array('id'=>(int)$t->get('id'),'name'=>$t->get('templatename'));
                $allTvs=array();$tvq=$this->modx->newQuery(SchemaStudioModxCompat::model('modTemplateVar'));$tvq->sortby('name','ASC');foreach ($this->modx->getCollection(SchemaStudioModxCompat::model('modTemplateVar'),$tvq) as $tv)$allTvs[]=array('name'=>$tv->get('name'),'caption'=>$tv->get('caption'));
                $initial=$rid?$this->modx->getObject(SchemaStudioModxCompat::model('modResource'),array('id'=>$rid,'deleted'=>0)):null;
                return $this->localizedSuccess('',array('templates'=>$templates,'itemlist'=>$itemlist,'extended_enabled'=>SchemaStudioActivation::ENABLED,'manifest'=>$this->presentation()->manifest(SchemaStudioTemplateConfig::manifest((string)$this->modx->getOption('schemastudio.default_currency',null,'RUB'))),'fields'=>SchemaStudioTemplateConfig::fields(),'field_labels'=>$this->presentation()->fields(SchemaStudioTemplateConfig::fieldLabels()),'all_tvs'=>$allTvs,'contexts'=>array_values(array_filter(array_map(function($c) {return $c->get('key');},$this->modx->getCollection(SchemaStudioModxCompat::model('modContext'))),function($k) {return $k!=='mgr';})),'initial_template'=>$initial?(int)$initial->get('template'):null));
            }
            if ($tid<0||($tid>0&&!$this->modx->getObject(SchemaStudioModxCompat::model('modTemplate'),$tid)))return $this->localizedFailure('Шаблон не найден.');
            $resource=$rid?$this->modx->getObject(SchemaStudioModxCompat::model('modResource'),array('id'=>$rid,'template'=>$tid,'deleted'=>0)):null;
            if ($rid&&!$resource)return $this->localizedFailure('Ресурс не относится к выбранному шаблону.');
            if ($op==='load') {
                if ($this->_editorRevisionRequested()) $this->_versionedId('template_id',true);
                $q=$this->modx->newQuery(SchemaStudioModxCompat::model('modResource'),array('template'=>$tid,'deleted'=>0));$q->sortby('id','ASC');$q->limit(200);
                $resources=array();foreach ($this->modx->getCollection(SchemaStudioModxCompat::model('modResource'),$q) as $r)$resources[]=array('id'=>(int)$r->get('id'),'name'=>$r->get('pagetitle'),'context'=>$r->get('context_key'));
                if ($resource&&!in_array($rid,array_column($resources,'id'),true))$resources[]=array('id'=>$rid,'name'=>$resource->get('pagetitle'),'context'=>$resource->get('context_key'));
                $tvs=array();foreach ($this->modx->getCollection(SchemaStudioModxCompat::model('modTemplateVarTemplate'),array('templateid'=>$tid)) as $link) {$tv=$this->modx->getObject(SchemaStudioModxCompat::model('modTemplateVar'),(int)$link->get('tmplvarid'));if ($tv)$tvs[]=array('name'=>$tv->get('name'),'caption'=>$tv->get('caption'));}
                if ($this->_editorRevisionRequested()) {
                    $state=$this->_editorRevisionState('template',$this->_versionedId('template_id',true));
                    if ($state['config']===null) $state['config']=SchemaStudioTemplateConfig::emptyConfig();
                } else $state=['config'=>SchemaStudioTemplateConfig::load($this->modx,'template',$tid)?:SchemaStudioTemplateConfig::emptyConfig()];
                return $this->localizedSuccess('', $state+['resources'=>$resources,'count'=>$this->modx->getCount(SchemaStudioModxCompat::model('modResource'),array('template'=>$tid,'deleted'=>0)),'tvs'=>$tvs]);
            }
            if ($op==='search_resources') {
                $term=trim((string)$this->getProperty('query',''));if (strlen($term)>200)return $this->localizedFailure('Слишком длинный запрос.');
                $q=$this->modx->newQuery(SchemaStudioModxCompat::model('modResource'));$q->where(array('deleted'=>0));
                if ($term!=='') {$q->where(ctype_digit($term)?array('id'=>(int)$term):array('pagetitle:LIKE'=>'%'.$term.'%'));}
                $q->sortby('id','ASC');$q->limit(51);$rows=array();foreach ($this->modx->getCollection(SchemaStudioModxCompat::model('modResource'),$q) as $item) {if (!$item->checkPolicy('view'))continue;$rows[]=array('id'=>(int)$item->get('id'),'name'=>$item->get('pagetitle'),'context'=>$item->get('context_key'),'published'=>(bool)$item->get('published'));}
                return $this->localizedSuccess('',array('rows'=>array_slice($rows,0,50),'more'=>count($rows)>50));
            }
            if ($op==='resource') {
                if (!$resource)return $this->localizedFailure('Выберите ресурс.');$cfg=SchemaStudioTemplateConfig::load($this->modx,'resource',$rid);
                return $this->localizedSuccess('',array('config'=>$cfg,'legacy'=>$cfg!==null&&(!isset($cfg['version'])||$cfg['version']!=='2.0')));
            }
            if ($op==='reset') {
                if (!$resource)return $this->localizedFailure('Выберите ресурс.');SchemaStudioTemplateConfig::resetLegacy($this->modx,$rid);return $this->localizedSuccess();
            }
            if (in_array($op,array('export','import'),true)) {
                $scope=$this->getProperty('scope','template');
                if (!in_array($scope,array('template','resource'),true)||($scope==='resource'&&!$resource))return $this->localizedFailure('Неверная область переноса.');
                $raw=$this->getProperty('config_json','');
                if (!is_string($raw)||strlen($raw)>262144)return $this->localizedFailure('Превышен размер файла.');
                if ($op==='export')return $this->localizedSuccess('',array('file'=>SchemaStudioConfigTransfer::pack(json_decode($raw,true,32),$scope)));
                $cfg=SchemaStudioConfigTransfer::unpack($raw,$scope);
                return $this->localizedSuccess('',array('config'=>$cfg,'warnings'=>SchemaStudioConfigTransfer::warnings($this->modx,$cfg)));
            }
            if (!in_array($op,array('save','preview'),true))return $this->localizedFailure('Неизвестная операция.');
            $raw=$this->getProperty('config_json','');if (!is_string($raw)||strlen($raw)>262144)return $this->localizedFailure('Превышен размер конфигурации.');
            $config=SchemaStudioTemplateConfig::validate(json_decode($raw,true,32),true);
            if ($op==='save') {
                $scope=$this->getProperty('scope','template');if (!in_array($scope,array('template','resource'),true)||($scope==='resource'&&!$resource))return $this->localizedFailure('Неверная область сохранения.');
                return $this->localizedSuccess('Сохранено',array('config'=>SchemaStudioTemplateConfig::save($this->modx,$scope,$scope==='resource'?$rid:$tid,$config)));
            }
            if (!$resource)return $this->localizedFailure('Выберите тестовый ресурс.');
            $result=$studio->buildGraph($rid,$config);
            require_once SchemaStudioModxCompat::coreFile(SchemaStudioModxCompat::corePath($this->modx),'model/schemastudio/helpers/managerdiagnostics.class.php');
            $projection=new SchemaStudioManagerDiagnostics($this->modx,new SchemaStudioResourceHelper($this->modx,false),$resource,$config,true);
            $diagnostics=array_map([$projection,'diagnostic'],array_slice($result['diagnostics'],0,500));
            return $this->localizedSuccess('',array('graph'=>array('@context'=>'https://schema.org','@graph'=>$result['graph']),'values'=>isset($result['values'])?$result['values']:array(),'diagnostics'=>$diagnostics,'diagnosticsTruncated'=>count($result['diagnostics'])>500,'resource'=>array('id'=>$rid,'name'=>$resource->get('pagetitle'),'url'=>$this->modx->makeUrl($rid,$resource->get('context_key'),'','full'))));
        } catch (InvalidArgumentException $e) {return $this->localizedFailure($e->getMessage());} catch (Throwable $e) {$this->modx->log(1,'[SchemaStudio] '.$e->getMessage());return $this->localizedFailure('Ошибка чтения или сохранения данных. Проверьте журнал MODX.');}
    }
    // Metadata and configuration use one revision-aware configuration snapshot.
    // Legacy callers retain the existing response shape.
    private function _editorRevisionRequested() {
        return in_array($this->getProperty('revision_api',null),[1,'1'],true);
    }
    private function _editorRevisionState($scope,$key) {
        $m=$this->modx;
        $path=SchemaStudioModxCompat::corePath($m);
        require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/versionedstorage.class.php');
        return SchemaStudioVersionedStorage::read($m,$scope,$key)+['scope'=>$scope,'key'=>$key];
    }

    private function _versionedId($name,$allowZero=false) {
        $raw=$this->getProperty($name,null);
        if ((!is_int($raw)&&!is_string($raw))||!preg_match('/^(0|[1-9][0-9]{0,9})$/D',(string)$raw)
            ||(float)$raw>4294967295||(!$allowZero&&(int)$raw===0))
            throw new InvalidArgumentException('SS028: invalid target ID');
        return (int)$raw;
    }

    /** Revision-aware manager path; extended persistence is controlled only by the release gate. */
    private function _versionedAction($op,$path) {
        try {
            require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/versionedstorage.class.php');
            $m=$this->modx;$scope=$this->getProperty('scope',null);
            if (!in_array($scope,['template','resource','global'],true))
                throw new InvalidArgumentException('SS028: invalid scope');
            $global=$scope==='global';
            if ($global) {
                $key=$this->getProperty('context_key',null);
                if (!is_string($key)||strtolower($key)==='mgr'||!SchemaStudioGlobalConfig::context($m,$key))
                    throw new InvalidArgumentException('SS028: invalid context');
            } else {
                $tid=$this->_versionedId('template_id',true);
                if ($tid>0&&!$m->getObject(SchemaStudioModxCompat::model('modTemplate'),$tid))
                    throw new InvalidArgumentException('SS028: template not found');
                $key=$tid;
                if ($scope==='resource') {
                    $key=$this->_versionedId('resource_id');
                    $r=$m->getObject(SchemaStudioModxCompat::model('modResource'),['id'=>$key,'template'=>$tid,'deleted'=>0]);
                    if (!$r||!$r->checkPolicy('view')||
                        (in_array($op,['versioned_save','versioned_reset'],true)&&!$r->checkPolicy('save')))
                        throw new InvalidArgumentException('SS028: resource unavailable');
                }
            }
            $target=['scope'=>$scope,'key'=>$key];
            if ($op==='versioned_read') {
                $data=SchemaStudioVersionedStorage::read($m,$scope,$key)+$target;
                if ($scope==='resource'&&in_array($this->getProperty('relation_targets',null),[1,'1'],true))
                    $data['globalTargets']=$this->_globalRelationTargets($r);
                return $this->localizedSuccess('',$data);
            }
            if ($op==='versioned_reset') {
                if ($scope!=='resource') throw new InvalidArgumentException('SS028: resource reset only');
                $current=SchemaStudioVersionedStorage::read($m,$scope,$key);
                if (!SchemaStudioActivation::ENABLED&&($current['config']['version']??null)==='2.1')
                    return $this->localizedFailure('SS028: расширенный формат пока не активирован.');
                $reset=SchemaStudioVersionedStorage::resetResource($m,$key,$this->getProperty('revision',null));
                return $this->localizedSuccess('',$reset+$target+(SchemaStudioActivation::ENABLED?['warnings'=>$this->_refreshResourceCache()]:[]));
            }
            $raw=$this->getProperty('config_json',null);
            if (!is_string($raw)||strlen($raw)>262144)
                throw new InvalidArgumentException('SS028: invalid configuration size');
            if ($op==='versioned_import') {
                $c=$global?SchemaStudioGlobalEnvelope::unpack($raw):SchemaStudioConfigEnvelope::unpack($raw,$scope);
                $warnings=$global?['Проверьте URL, адрес и контакты.']:SchemaStudioConfigTransfer::warnings($m,$c);
                if (!SchemaStudioActivation::ENABLED&&in_array($c['version'],['2.1','1.1'],true))
                    $warnings[]='Расширенный черновик: проверьте источники, идентификаторы и связи перед активацией.';
                // Imported drafts never acquire a storage revision or cause a write.
                return $this->localizedSuccess('', ['config'=>$c,'warnings'=>$warnings]+$target);
            }
            $c=$global?SchemaStudioGlobalEnvelope::decode($raw):SchemaStudioConfigEnvelope::decode($raw);
            if ($op==='versioned_preview') return $this->_candidatePreview($path,$target,$c);
            if ($op==='versioned_export')
                return $this->localizedSuccess('', ['file'=>$global?SchemaStudioGlobalEnvelope::pack($c):SchemaStudioConfigEnvelope::pack($c,$scope)]+$target);
            if ($op!=='versioned_save') throw new InvalidArgumentException('SS028: unknown operation');
            if (!SchemaStudioActivation::ENABLED&&$c['version']!==($global?'1.0':'2.0'))
                return $this->localizedFailure('SS028: расширенный формат пока не активирован.');
            $replace=$this->getProperty('replace_legacy',null);
            if ($replace!==null&&(!in_array($replace,[1,'1'],true)||$scope!=='resource'))
                throw new InvalidArgumentException('SS028: invalid explicit replacement');
            $saved=SchemaStudioVersionedStorage::save($m,$scope,$key,$c,$this->getProperty('revision',null),$replace!==null);
            $warnings=[];
            if ($global) $warnings=$this->_globalCollisionWarnings($key,$saved['config']);
            if ($global||SchemaStudioActivation::ENABLED) $warnings=array_merge($warnings,$this->_refreshResourceCache());
            return $this->localizedSuccess('Сохранено',$saved+$target+['warnings'=>$warnings]);
        } catch (InvalidArgumentException $e) {
            return $this->localizedFailure('SS028: неверная или защищённая конфигурация либо область.');
        } catch (Throwable $e) {
            // Avoid returning raw SQL, stored JSON or resource data in errors/logs.
            if (method_exists($this->modx,'log')) $this->modx->log(1,'[SchemaStudio] Revision-aware manager operation failed.');
            return $this->localizedFailure('SS028: конфликт редакции или ошибка хранения. Перечитайте конфигурацию.');
        }
    }
    /** Only availability flags, from the authorized test resource's own context.
     * This is editor guidance, not proof of graph validity or public visibility. */
    private function _globalRelationTargets($resource) {
        try {
            $m=$this->modx;$context=$resource->get('context_key');
            if (!SchemaStudioGlobalConfig::context($m,$context)) return null;
            $c=SchemaStudioVersionedStorage::read($m,'global',$context)['config'];
            $on=$c['enabled']===true;$mode=$c['mode'];
            return ['Person'=>$on&&!empty($c['person']['enabled']),
                'Organization'=>$on&&$mode!=='single'&&!empty($c['organization']['enabled']),
                'LocalBusiness'=>$on&&$mode!=='organization'&&!empty($c['localbusiness']['enabled']),
                'WebSite'=>$on&&!empty($c['website']['enabled'])];
        } catch (Throwable $e) {return null;}
    }

    private function _refreshResourceCache() {
        try {if ($this->modx->getCacheManager()->refresh(['resource'=>[]])) return [];}
        catch (Throwable $e) {}
        return ['Очистите кэш MODX вручную.'];
    }
    /** Candidate preview is intentionally independent of publication and storage mutation.
     * Never accept a caller-supplied profile, visibility evidence, clock or Gallery adapter. */
    private function _candidatePreview($path,array $target,array $draft) {
        $m=$this->modx;$scope=$target['scope'];$key=$target['key'];
        require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/config/extendedgraph.class.php');
        require_once SchemaStudioModxCompat::coreFile($path,'model/schemastudio/helpers/managerdiagnostics.class.php');
        $helper=new SchemaStudioResourceHelper($m,false);
        if ($scope==='global') {
            $rid=$this->_versionedId('global_resource_id');
            $origin=$m->getObject(SchemaStudioModxCompat::model('modResource'),['id'=>$rid,'context_key'=>$key,'deleted'=>0,'published'=>1]);
        } else {
            $rid=$this->_versionedId('resource_id');$tid=$this->_versionedId('template_id',true);
            $origin=$m->getObject(SchemaStudioModxCompat::model('modResource'),['id'=>$rid,'template'=>$tid,'deleted'=>0,'published'=>1]);
        }
        if (!$helper->isPublic($origin,$scope==='global'?$key:null))
            return $this->localizedFailure('SS028: выберите публичный тестовый ресурс выбранной области.');
        $context=(string)$origin->get('context_key');
        if (!SchemaStudioGlobalConfig::context($m,$context))
            return $this->localizedFailure('SS028: контекст тестового ресурса недоступен.');
        if ($scope==='global') {
            // Use the effective stored page, never a request-supplied page override.
            $state=SchemaStudioVersionedStorage::read($m,'resource',$rid);
            if (!$state['exists']) $state=SchemaStudioVersionedStorage::read($m,'template',(int)$origin->get('template'));
            if ($state['legacy']) return $this->localizedFailure('SS028: для расширенного предпросмотра нужна конфигурация страницы 2.x.');
            $page=$state['config']??SchemaStudioTemplateConfig::emptyConfig();$global=$draft;
        } else {
            // The page draft applies to the selected test resource. Global settings
            // come exclusively from its actual context, not arbitrary request data.
            $page=$draft;
            $global=SchemaStudioVersionedStorage::read($m,'global',$context)['config'];
        }
        $settings=[];
        foreach (['site_url','site_name','cultureKey'] as $name)
            $settings[$name]=SchemaStudioGlobalConfig::setting($m,$context,$name);
        $profile=['context'=>$context,'config'=>$global,'settings'=>$settings];
        // Use the server's configured timezone; native cache/timezone parity is a later gate.
        $zone=new DateTimeZone(date_default_timezone_get());$now=new DateTimeImmutable('now',$zone);
        $result=SchemaStudioExtendedGraph::buildCandidate($m,$helper,$origin,$page,$now,$zone,$profile,[],null,true,true);
        $projection=new SchemaStudioManagerDiagnostics($m,$helper,$origin,$page);
        $diagnostics=array_map([$projection,'diagnostic'],array_slice($result['diagnostics'],0,500));
        $issues=array_map([$projection,'issue'],array_slice($result['issues'],0,500));
        // Candidate preview only: native HTTP/cache parity has not been established.
        $warnings=['Расширенный предпросмотр: данные не сохранены; совпадение с опубликованной страницей ещё не подтверждено.'];
        if ($result['issuesTruncated']||count($result['diagnostics'])>500) $warnings[]='Часть диагностических сообщений сокращена.';
        if (!$result['jsonBudgetOk']) $warnings[]='Превышен допустимый размер JSON-LD.';
        return $this->localizedSuccess('', $target+[
            'resource'=>['id'=>$rid,'context'=>$context,'name'=>$origin->get('pagetitle'),'url'=>$helper->makeUrl($rid)],
            'graph'=>['@context'=>'https://schema.org','@graph'=>$result['graph']],
            'diagnostics'=>$diagnostics,'issues'=>$issues,'issueCount'=>$result['issueCount'],
            'issuesTruncated'=>$result['issuesTruncated'],'diagnosticsTruncated'=>count($result['diagnostics'])>500,
            'listStats'=>$result['listStats'],'nextTransition'=>$result['nextTransition'],
            'previewOnly'=>true,'jsonBudgetOk'=>$result['jsonBudgetOk'],'timezone'=>$zone->getName(),'warnings'=>$warnings
        ]);
    }

    private function _saveSettings() {
        $raw=$this->getProperty('settings_json','');
        if (!is_string($raw)||strlen($raw)>1024)return $this->localizedFailure('Некорректные настройки.');
        $c=json_decode($raw,true,4);
        if (!is_array($c)||count($c)!==3||!isset($c['enabled'],$c['mode'],$c['currency'])||!is_bool($c['enabled'])||!in_array($c['mode'],['auto','manual'],true)||!is_string($c['currency'])||SchemaStudioRuntime::normalizeCurrency($c['currency'])===null)return $this->localizedFailure('Некорректные настройки.');
        $m=$this->modx;$class=SchemaStudioModxCompat::model('modSystemSetting');
        $c['currency']=SchemaStudioRuntime::normalizeCurrency($c['currency']);
        $values=['schemastudio.enabled'=>$c['enabled']?'1':'0','schemastudio.output_mode'=>$c['mode'],'schemastudio.default_currency'=>$c['currency']];
        foreach ($values as $key=>$value) {$row=$m->getObject($class,['key'=>$key]);if (!$row||$row->get('namespace')!=='schemastudio')return $this->localizedFailure('Системные настройки SchemaStudio отсутствуют. Проверьте установку.');}
        $table=$m->getTableName($class);
        $sql='UPDATE '.$table.' SET `value`=CASE `key` WHEN ? THEN ? WHEN ? THEN ? WHEN ? THEN ? ELSE `value` END WHERE `namespace`=? AND `key` IN (?,?,?)';
        $args=[];foreach ($values as $key=>$value) {$args[]=$key;$args[]=$value;}$args[]='schemastudio';$args=array_merge($args,array_keys($values));
        $stmt=$m->prepare($sql);if (!$stmt||!$stmt->execute($args))throw new RuntimeException('Settings write failed');
        $stmt=$m->prepare('SELECT `key`, `value` FROM '.$table.' WHERE `namespace`=? AND `key` IN (?,?,?)');
        if (!$stmt||!$stmt->execute(array_merge(['schemastudio'],array_keys($values))))throw new RuntimeException('Settings readback failed');
        $stored=[];foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row)$stored[$row['key']]=(string)$row['value'];ksort($stored);ksort($values);
        if ($stored!==$values)throw new RuntimeException('Settings readback mismatch');
        $warnings=[];
        try {if (!$m->getCacheManager()->refresh())$warnings[]='Настройки записаны. Очистите кэш MODX и проверьте публичную страницу.';} catch (Throwable $e) {$warnings[]='Настройки записаны. Очистите кэш MODX и проверьте публичную страницу.';}
        return $this->localizedSuccess('Настройки сохранены.',['settings'=>$c,'warnings'=>$warnings]);
    }
    private function _storageTable($kind) {
        $prefix=$this->modx->getOption('table_prefix');
        if (!is_string($prefix)||!preg_match('/^[a-zA-Z0-9_]*$/D',$prefix)||!in_array($kind,['template','resource','global'],true))throw new RuntimeException('Invalid storage table');
        return '`'.$prefix.'schemastudio_'.$kind.'_configs`';
    }
    private function _overview() {
        $m=$this->modx;$model=SchemaStudioModxCompat::model('modTemplate');$resource=SchemaStudioModxCompat::model('modResource');
        $templates=[['id'=>0,'name'=>$this->presentation()->text('no_template','Без шаблона')]];$q=$m->newQuery($model);$q->sortby('templatename','ASC');
        foreach ($m->getCollection($model,$q) as $t)$templates[]=['id'=>(int)$t->get('id'),'name'=>$t->get('templatename')];
        $configured=0;
        foreach ($templates as &$t) {$c=SchemaStudioTemplateConfig::load($m,'template',$t['id']);$t['enabled']=!empty($c['enabled']);$t['blocks']=isset($c['blocks'])&&is_array($c['blocks'])?count($c['blocks']):0;$t['count']=$m->getCount($resource,['template'=>$t['id'],'deleted'=>0]);if ($t['enabled'])$configured++;}unset($t);
        $counts=[];foreach (['resource','global'] as $kind) {$stmt=$m->query('SELECT COUNT(*) FROM '.$this->_storageTable($kind).($kind==='global'?' WHERE enabled=1':''));if (!$stmt)throw new RuntimeException('Summary query failed');$counts[$kind]=(int)$stmt->fetchColumn();}
        return $this->localizedSuccess('', ['templates'=>$templates,'configured'=>$configured,'overrides'=>$counts['resource'],'globals'=>$counts['global'],'mode'=>SchemaStudioRuntime::mode($m),'enabled'=>(bool)$m->getOption('schemastudio.enabled',null,false)]);
    }
    private function _directory() {
        $m=$this->modx;$model=SchemaStudioModxCompat::model('modResource');$term=trim((string)$this->getProperty('query',''));$context=(string)$this->getProperty('context_filter','');$template=(string)$this->getProperty('template_filter','');$filter=$this->getProperty('config_filter','all');$offset=max(0,(int)$this->getProperty('offset',0));
        if (strlen($term)>200||strlen($context)>100||($template!==''&&!ctype_digit($template))||!in_array($filter,['all','individual','inherit'],true)||$offset>1000000)return $this->localizedFailure('Некорректный фильтр.');
        $q=$m->newQuery($model);$q->where(['deleted'=>0]);
        if ($term!=='')$q->where(ctype_digit($term)?['id'=>(int)$term]:['pagetitle:LIKE'=>'%'.$term.'%']);
        if ($context!=='')$q->where(['context_key'=>$context]);if ($template!=='')$q->where(['template'=>(int)$template]);
        if ($filter!=='all')$q->where('id '.($filter==='inherit'?'NOT IN':'IN').' (SELECT resource_id FROM '.$this->_storageTable('resource').')');
        $q->sortby('id','ASC');$q->limit(51,$offset);$rows=[];$seen=0;
        foreach ($m->getCollection($model,$q) as $r) {$seen++;if ($seen>50||!$r->checkPolicy('view'))continue;$id=(int)$r->get('id');$rows[]=['id'=>$id,'name'=>$r->get('pagetitle'),'context'=>$r->get('context_key'),'template'=>(int)$r->get('template'),'published'=>(bool)$r->get('published'),'individual'=>SchemaStudioTemplateConfig::load($m,'resource',$id)!==null];}
        return $this->localizedSuccess('', ['rows'=>$rows,'more'=>$seen>50]);
    }
    private function _globalAction($op,$studio) {
        $m=$this->modx;
        if ($op==='global_contexts') {
            $contexts=[];foreach ($m->getCollection(SchemaStudioModxCompat::model('modContext')) as $c) {$key=$c->get('key');if ($key==='mgr')continue;$contexts[]=['key'=>$key,'name'=>$c->get('name')?:$key];}
            return $this->localizedSuccess('', ['contexts'=>$contexts,'defaults'=>SchemaStudioGlobalConfig::defaults(),'sources'=>SchemaStudioGlobalConfig::sourceOptions()]);
        }
        $key=$this->getProperty('context_key','');
        if (!SchemaStudioGlobalConfig::context($m,$key))return $this->localizedFailure('Контекст не найден или недоступен.');
        if ($op==='global_load') {
            $q=$m->newQuery(SchemaStudioModxCompat::model('modResource'),['context_key'=>$key,'deleted'=>0,'published'=>1]);$q->sortby('id','ASC');$q->limit(200);
            $helper=new SchemaStudioResourceHelper($m);$resources=[];foreach ($m->getCollection(SchemaStudioModxCompat::model('modResource'),$q) as $r)if ($helper->isPublic($r,$key))$resources[]=['id'=>(int)$r->get('id'),'name'=>$r->get('pagetitle')];
            $settings=[];foreach (['site_url','site_name','cultureKey'] as $name)$settings[$name]=SchemaStudioGlobalConfig::setting($m,$key,$name);
            $state=$this->_editorRevisionRequested()?$this->_editorRevisionState('global',$key):['config'=>SchemaStudioGlobalConfig::load($m,$key)];
            return $this->localizedSuccess('', $state+['resources'=>$resources,'settings'=>$settings]);
        }
        $raw=$this->getProperty('config_json','');
        if ($op==='global_import')return $this->localizedSuccess('', ['config'=>SchemaStudioGlobalConfig::unpack($raw),'warnings'=>['Проверьте вручную заданные URL, адрес и контакты перед сохранением.']]);
        $c=SchemaStudioGlobalConfig::decode($raw);
        if ($op==='global_export')return $this->localizedSuccess('', ['file'=>SchemaStudioGlobalConfig::pack($c)]);
        if ($op==='global_save') {
            $c=SchemaStudioGlobalConfig::save($m,$key,$c);$warnings=$this->_globalCollisionWarnings($key,$c);
            try {if (!$m->getCacheManager()->refresh(['resource'=>[]]))$warnings[]='Не удалось подтвердить очистку кэша ресурсов. Очистите кэш MODX вручную.';} catch (Throwable $e) {$warnings[]='Очистите кэш MODX вручную.';}
            return $this->localizedSuccess('Сохранено',['config'=>$c,'warnings'=>$warnings]);
        }
        if ($op==='global_preview') {
            $id=(int)$this->getProperty('global_resource_id');$r=$m->getObject(SchemaStudioModxCompat::model('modResource'),['id'=>$id,'context_key'=>$key,'deleted'=>0,'published'=>1]);
            if (!(new SchemaStudioResourceHelper($m))->isPublic($r,$key))return $this->localizedFailure('Выберите публичный ресурс этого контекста.');
            $result=$studio->buildGraph($id,null,$c);return $this->localizedSuccess('', ['graph'=>['@context'=>'https://schema.org','@graph'=>$result['graph']],'diagnostics'=>$result['diagnostics'],'warnings'=>$this->_globalCollisionWarnings($key,$c),'resource'=>['id'=>$id,'name'=>$r->get('pagetitle'),'url'=>$m->makeUrl($id,$key,'','full')]]);
        }
        return $this->localizedFailure('Неизвестная операция.');
    }

    private function _globalCollisionWarnings($key,$config) {
        if (!$config['enabled'])return [];
        $m=$this->modx;$warnings=[];
        try {
            if (SchemaStudioActivation::ENABLED) require_once SchemaStudioModxCompat::coreFile(SchemaStudioModxCompat::corePath($m),'model/schemastudio/config/versionedstorage.class.php');
            $base=SchemaStudioGlobalGraph::base($config['base']?:SchemaStudioGlobalConfig::setting($m,$key,'site_url'));if (!$base)return ['Не задан безопасный канонический URL контекста.'];
            foreach ($m->getCollection(SchemaStudioModxCompat::model('modContext')) as $ctx) {$other=$ctx->get('key');if ($other===$key||$other==='mgr')continue;$c=SchemaStudioActivation::ENABLED?SchemaStudioVersionedStorage::read($m,'global',$other)['config']:SchemaStudioGlobalConfig::load($m,$other);if (!$c['enabled'])continue;$url=SchemaStudioGlobalGraph::base($c['base']?:SchemaStudioGlobalConfig::setting($m,$other,'site_url'));if ($base===$url)$warnings[]='Совпадает канонический URL контекста '.$other.'. Возможна коллизия глобальных ID.';}
        } catch (Throwable $e) {$warnings[]='Не удалось проверить коллизии между контекстами.';}
        return $warnings;
    }

}
return 'SchemaStudioActionProcessor';
