<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
require dirname(__DIR__).'/schemastudio/model/schemastudio/runtime.class.php';
function expect($ok,$msg){if(!$ok)throw new RuntimeException($msg);echo 'PASS '.$msg.PHP_EOL;}
$versionInfo = require dirname(__DIR__) . '/schemastudio/version.php';
$versionProbe = new class {
    public function getVersionData() {
        return array('full_version' => '2.8.8-pl');
    }
    public function getOption($key, $options = null, $default = null) {
        return $key === 'table_prefix' ? 'modx_' : $default;
    }
    public function query($sql) {
        return true;
    }
};
$environment = SchemaStudioRuntime::environment($versionProbe);
expect($environment['version'] === $versionInfo['version'] . '-' . $versionInfo['release'], 'environment reads canonical version');
$markup='<script type="application/ld+json">{"@context":"https://schema.org"}</script>';
$render=function()use($markup){return $markup;};
$html='<!doctype html><html><head><title>Test</title></head><body>Body</body></html>';
$out=SchemaStudioRuntime::insert($html,$render);
expect(strpos($out,$markup)<strpos($out,'</head>')&&substr_count($out,$markup)===1,'auto output in head');
expect(SchemaStudioRuntime::insert($out,$render)===$out,'repeated auto output has no duplicate');
foreach (array('<script type=application/ld+json>{}</script>',"<SCRIPT nonce='test' TYPE='application/ld+json'>{}</SCRIPT>",'<script TYPE = "application/ld+json" defer>{}</script>') as $tag){$existing=str_replace('Body',$tag,$html);expect(SchemaStudioRuntime::insert($existing,$render)===$existing,'existing JSON-LD respected');}
expect(SchemaStudioRuntime::insert('<div>No head</div>',$render)==='<div>No head</div>','HTML fragment left alone');
expect(SchemaStudioRuntime::insert($html,function(){return '';})===$html,'empty graph leaves page intact');
$tricky='<html><head><!-- </head> --><script>var a="</head>";</script></head><body></body></html>';
$actual=SchemaStudioRuntime::insert($tricky,$render);expect(strpos($actual,$markup)>strpos($actual,'</script>'),'head in raw text ignored');
$versionCases = [
    ['2.8.6-pl', '7.4.0', true],
    ['2.8.6', '7.4.33', true],
    ['2.8.10-pl', '8.3.38', true],
    ['2.8.5-pl', '8.2.29', false],
    ['2.8.6-pl', '7.3.33', false],
    ['2.8.6-rc1', '7.4.33', false],
    ['2.7.3-pl', '8.4.0', false],
    ['3.0.4-pl', '8.1.0', true],
    ['3.0.4', '8.1.34', true],
    ['3.2.5-pl', '8.5.14', true],
    ['3.0.3-pl', '8.2.29', false],
    ['3.0.4-pl', '8.0.30', false],
    ['3.2.5-pl', '7.4.33', false],
    ['3.0.4-rc1', '8.2.29', false],
    ['4.0.0-pl', '8.5.0', false],
    ['', '8.2.29', false],
    ['3.0.invalid', '8.2.29', false],
];
foreach ($versionCases as $case) {
    expect(SchemaStudioRuntime::supported($case[0], $case[1]) === $case[2],
        'minimum version policy: '.$case[0].' / '.$case[1]);
}
// The independently executed installer must retain exactly the same policy.
$runtimeSource = file_get_contents(dirname(__DIR__).'/schemastudio/model/schemastudio/runtime.class.php');
$validatorSource = file_get_contents(dirname(__DIR__).'/_build/resolvers/requirements.validator.php');
expect(preg_match('~public static function supported\(\$modxVersion, \$phpVersion = PHP_VERSION\) \{\R(.*?)\R    \}~s', $runtimeSource, $runtimePolicy) === 1 &&
    preg_match('~\$ssSupports = static function \(\$modxVersion, \$phpVersion\) \{\R(.*?)\R    \};~s', $validatorSource, $installerPolicy) === 1 &&
    str_replace("\r\n", "\n", $runtimePolicy[1]) === str_replace("\r\n", "\n", $installerPolicy[1]), 'installer and runtime minimum policy parity');
$quoted=str_replace('Body','<script data-note="a > b" type="application/ld+json">{}</script>',$html);expect(SchemaStudioRuntime::insert($quoted,$render)===$quoted,'existing JSON-LD with quoted greater-than attribute respected');
$quoted='<html><head><meta content="</head>"></head><body></body></html>';expect(strpos(SchemaStudioRuntime::insert($quoted,$render),$markup)>strpos($quoted,'content='),'head marker in quoted attribute ignored');
