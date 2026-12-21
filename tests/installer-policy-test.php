<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
class xPDOTransport {
    const PACKAGE_ACTION='action', ACTION_INSTALL='install', ACTION_UPGRADE='upgrade', ACTION_UNINSTALL='uninstall';
}
class PolicyMock {
    public $settings=[];
    public $nativeFile=0644, $nativeFolder=0755;
    function getCacheManager() { return $this; }
    function getFilePermissions() { return $this->nativeFile; }
    function getFolderPermissions() { return $this->nativeFolder; }
    function log($level,$message) {}
    function getOption($key,$options=[],$default=null) { return $options[$key] ?? $this->settings[$key] ?? $default; }
}
$options=['action'=>'uninstall'];
// Extract only the pure policy function from the actual validator for unit testing.
$source=file_get_contents(__DIR__.'/../_build/resolvers/requirements.validator.php');
$start=strpos($source, "if (!function_exists('schemastudio_pl9_modes'))");
$end=strpos($source, 'if ($ssInstalling && schemastudio_pl9_modes', $start);
if ($start===false || $end===false) throw new RuntimeException('Policy function not found');
eval(substr($source,$start,$end-$start));
$m=new PolicyMock();
function checkPolicy($ok,$label) { if (!$ok) throw new RuntimeException($label); echo "PASS $label\n"; }
$old=umask();
try {
    foreach ([0022=>[0644,0755],0027=>[0640,0750],0077=>[0600,0700]] as $mask=>$expected) {
        umask($mask);
        checkPolicy(array_values(schemastudio_pl9_modes($m,[]))===$expected,sprintf('umask %04o',$mask));
    }
    $m->settings=['new_file_permissions'=>'0640','new_folder_permissions'=>'0750'];
    checkPolicy(array_values(schemastudio_pl9_modes($m,[]))===[0640,0750],'explicit settings');
    checkPolicy(schemastudio_pl9_modes($m,['new_file_permissions'=>'0466'])===false,'reject owner read-only');
    checkPolicy(schemastudio_pl9_modes($m,['new_file_permissions'=>'0666'])===false,'reject world writable');
    $m->settings=[];
    umask(0077);
    $m->nativeFile=0466; $m->nativeFolder=0700;
    $object=(object)['xpdo'=>$m];
    $options=['action'=>'upgrade'];
    checkPolicy((include __DIR__.'/../_build/resolvers/permissions.resolver.php') === true,'resolver returns success');
    checkPolicy($options['new_file_permissions']===0600 && $options['new_folder_permissions']===0700,'resolver passes integer modes');
    checkPolicy($m->settings===[],'global settings unchanged');
    $m->nativeFile=0600;
    $options=['action'=>'upgrade'];
    checkPolicy((include __DIR__.'/../_build/resolvers/permissions.resolver.php') === true,'native resolver success');
    checkPolicy(!isset($options['new_file_permissions'], $options['new_folder_permissions']),'native modes not overridden');
    checkPolicy(umask()===0077,'process umask unchanged');
} finally { umask($old); }
