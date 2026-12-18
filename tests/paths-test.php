<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
// Test install resolver behavior without a MODX database.
define('MODX_CORE_PATH','/destination/core/');define('MODX_ASSETS_URL','/destination-assets/');
class xPDOTransport {const PACKAGE_ACTION='action';const ACTION_INSTALL=1;const ACTION_UPGRADE=2;}
class FakeSetting {public $value;function __construct($value){$this->value=$value;}function set($key,$value){$this->value=$value;}function save(){return true;}}
class FakeModx {public $settings;function getObject($class,$key){if($class!=='modSystemSetting')throw new Exception('Wrong model');return $this->settings[$key]??null;}}
$modx=new FakeModx();$modx->settings=['schemastudio.core_path'=>new FakeSetting('/old/core/components/schemastudio/'),'schemastudio.assets_url'=>new FakeSetting('/old/assets/components/schemastudio/')];$object=(object)['xpdo'=>$modx];$options=['action'=>2];$path=dirname(__DIR__).'/_build/resolvers/paths.resolver.php';
if(!(include $path)||$modx->settings['schemastudio.core_path']->value!=='/destination/core/components/schemastudio/'||$modx->settings['schemastudio.assets_url']->value!=='/destination-assets/components/schemastudio/')throw new Exception('Path resolver upgrade failed');
$modx->settings=[];$options=['action'=>1];if(!(include $path))throw new Exception('Fresh install path resolver failed');
$modx->settings=['schemastudio.core_path'=>new FakeSetting('preserve')];$options=['action'=>3];if(!(include $path)||$modx->settings['schemastudio.core_path']->value!=='preserve')throw new Exception('Uninstall altered paths');
echo "PASS path resolver: upgrade, fresh install and non-install action (mock)\n";
