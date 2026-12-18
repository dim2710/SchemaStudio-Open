<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
/** Upgrade resolver: disable old tab without deleting data or modifying other plugins. */
class xPDOTransport {const PACKAGE_ACTION='action';const ACTION_INSTALL=1;const ACTION_UPGRADE=2;}
class OldPlugin {public $disabled=false,$saved=0;function set($k,$v){if($k!=='disabled')throw new RuntimeException('Unexpected field');$this->disabled=$v;}function save(){$this->saved++;return true;}}
class PluginModelDouble {public $plugin;function getObject($model,$criteria){if($model!=='modPlugin'||$criteria!==['name'=>'SchemaStudioResourceTab'])throw new RuntimeException('Unexpected lookup');return $this->plugin;}}
$m=new PluginModelDouble();$m->plugin=new OldPlugin();$object=(object)['xpdo'=>$m];$options=['action'=>2];$path=dirname(__DIR__).'/_build/resolvers/legacy-tab.resolver.php';
if(!(include $path)||!$m->plugin->disabled||$m->plugin->saved!==1)throw new RuntimeException('Upgrade failed');echo "PASS upgrade disables legacy resource tab only\n";
$m->plugin=null;$options=['action'=>1];if(!(include $path))throw new RuntimeException('Fresh install failed');echo "PASS fresh install without legacy plugin\n";
$m->plugin=new OldPlugin();$options=['action'=>3];if(!(include $path)||$m->plugin->saved)throw new RuntimeException('Uninstall modified plugin');echo "PASS resolver does not modify on uninstall\n";
