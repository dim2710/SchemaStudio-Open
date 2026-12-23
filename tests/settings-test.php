<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
/** Isolated settings processor tests, simulated PDO and MODX cache, not real MODX. */
require __DIR__.'/global-processor-test.php';
class SettingsTestModx extends modX {
    public $prefs=['schemastudio.enabled'=>'0','schemastudio.output_mode'=>'auto','schemastudio.default_currency'=>'RUB'];
    public $writes=0,$denyWrite=false,$event,$context;
    function getObject($class,$criteria){if($class==='modSystemSetting'&&isset($this->prefs[$criteria['key']]))return new modResource(['namespace'=>'schemastudio','value'=>$this->prefs[$criteria['key']]]);return parent::getObject($class,$criteria);}
    function getTableName($class){return $class==='modSystemSetting'?'`modx_system_settings`':parent::getTableName($class);}
    function getOption($k,$o=null,$default=null){return $this->prefs[$k]??parent::getOption($k,$o,$default);}
    function prepare($sql){if(strpos($sql,'`modx_system_settings`')===false)return parent::prepare($sql);return new class($this,$sql){private $m,$sql;function __construct($m,$sql){$this->m=$m;$this->sql=$sql;}function execute($a){if(strpos($this->sql,'UPDATE')===0){if($this->m->denyWrite)return false;for($i=0;$i<6;$i+=2)$this->m->prefs[$a[$i]]=$a[$i+1];$this->m->writes++;}return true;}function fetchAll($mode){$r=[];foreach($this->m->prefs as $k=>$v)$r[]=['key'=>$k,'value'=>$v];return $r;}};}
    function log($level,$message){}
    function getCacheManager(){return new class{function refresh($a=[]){return true;}};}
}
$t=new SettingsTestModx();$t->user=new class{function get($key){return $key==='sudo'?true:1;}function hasSessionContext($c){return $c==='mgr';}};
$t->resources=$m->resources;$t->stored=$m->stored;$t->profiles=$m->profiles;$t->settings=$m->settings;
$good=['enabled'=>true,'mode'=>'manual','currency'=>'EUR'];
foreach([['enabled'=>1]+$good,['mode'=>'bad']+$good,['currency'=>'../../']+$good,$good+['database_password'=>'x']] as $bad){$out=action($t,'settings_save',['settings_json'=>json_encode($bad)]);check(!$out['success']&&$t->writes===0,'settings invalid input rejected without write');}
$out=action($t,'settings_save',['settings_json'=>json_encode($good)]);check($out['success']&&$out['object']['settings']===$good&&$t->prefs['schemastudio.enabled']==='1'&&$t->prefs['schemastudio.default_currency']==='EUR'&&$t->writes===1,'settings save and readback');
$t->denyWrite=true;$out=action($t,'settings_save',['settings_json'=>json_encode(['enabled'=>false,'mode'=>'auto','currency'=>'RUB'])]);check(!$out['success']&&$t->writes===1&&$t->prefs['schemastudio.enabled']==='1','database failure cannot report success');$t->denyWrite=false;
$t->user=new class{function get($key){return false;}function hasSessionContext($c){return true;}};$out=action($t,'settings_save',['settings_json'=>json_encode($good)]);check(!$out['success']&&$t->writes===1,'non-sudo cannot write system settings');
$t->user=null;$out=action($t,'settings_save',['settings_json'=>json_encode($good)]);check(!$out['success']&&$t->writes===1,'anonymous cannot write system settings');
$t->prefs['schemastudio.enabled']='0';$t->resource=$t->resources[1];$modx=$t;$scriptProperties=[];ob_start();$out=include __DIR__.'/../schemastudio/elements/snippets/schemastudio.snippet.php';$printed=ob_get_clean();check($out===''&&$printed==='','manual snippet does not publish when disabled');
$t->event=new stdClass();$t->event->name='OnWebPagePrerender';$t->context=new modResource(['key'=>'web']);$t->resource->_output='<html><head></head><body>test</body></html>';$original=$t->resource->_output;include __DIR__.'/../schemastudio/elements/plugins/schemastudioauto.plugin.php';check($t->resource->_output===$original,'automatic plugin does not publish when disabled');
$t->user=new class{function get($key){return $key==='sudo'?true:1;}function hasSessionContext($c){return $c==='mgr';}};$p=SchemaStudioGlobalConfig::defaults();$p['enabled']=true;$p['organization']['enabled']=true;$p['organization']['name']='Publication off preview';$p['base']='https://example.test/';SchemaStudioGlobalConfig::save($t,'web',$p);$preview=new SchemaStudio($t,['managerPreview'=>true]);$nodes=byType($preview->buildGraph(21));check(($nodes['Organization']['name']??'')==='Publication off preview','global preview works when publication disabled');
check(SchemaStudioTemplateConfig::manifest('EUR')['ServicePage']['properties']['offers.priceCurrency']['default']['value']==='EUR','new block currency defaults to selected currency');

// Every packaged system setting must have a Russian label and description.
$_lang = array();
require __DIR__.'/../schemastudio/lexicon/ru/default.inc.php';
foreach (array('enabled', 'output_mode', 'core_path', 'assets_url', 'default_currency') as $setting) {
    foreach (array('', '_desc') as $suffix) {
        $key = 'setting_schemastudio.'.$setting.$suffix;
        check(isset($_lang[$key]) && is_string($_lang[$key]) && preg_match('/\p{Cyrillic}/u', $_lang[$key]) === 1,
            'Russian system setting lexicon: '.$key);
    }
}
