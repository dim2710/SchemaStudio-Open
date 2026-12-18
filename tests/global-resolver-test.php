<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
class xPDOTransport {const PACKAGE_ACTION='action';const ACTION_INSTALL=1;const ACTION_UPGRADE=2;}
class MigrationMock {public $queries=[];function getOption($name){return 'custom_';}function query($sql){$this->queries[]=$sql;return true;}function log($level,$message){}}
$modx=new MigrationMock();$object=(object)['xpdo'=>$modx];$options=['action'=>2];$path=dirname(__DIR__).'/_build/resolvers/tables.resolver.php';
if(!(include $path)||count($modx->queries)!==3)throw new RuntimeException('Migration not complete');
$sql=$modx->queries[2];if(strpos($sql,'CREATE TABLE IF NOT EXISTS `custom_schemastudio_global_configs`')===false||strpos($sql,'`context_key` varchar(100) NOT NULL')===false||strpos($sql,'UNIQUE KEY `context_key` (`context_key`)')===false||strpos($sql,'utf8mb4')===false||strpos($sql,'resource_id')!==false)throw new RuntimeException('Global table SQL wrong');echo "PASS additive migration, custom prefix, unique context key (SQL mock)\n";
$modx->queries=[];$options=['action'=>3];if(!(include $path)||$modx->queries)throw new RuntimeException('Uninstall modified storage');echo "PASS uninstall does not remove global configuration table (SQL mock)\n";
