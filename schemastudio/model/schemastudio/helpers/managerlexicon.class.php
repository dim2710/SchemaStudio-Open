<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}

/** Manager-only translation bootstrap. Never derive language from the previewed resource. */
final class SchemaStudioManagerLexicon {
    public static function diagnostics($modx) {return self::topic($modx,'diagnostics','schemastudio.diagnostic.');}
    public static function cmp($modx) {return self::topic($modx,'cmp','schemastudio.cmp.');}
    private static function topic($modx,$topic,$prefix) {
        $culture=$modx->getOption('cultureKey',null,'en');
        // MODX 2 uses manager_language; MODX 3 stores the active manager language in cultureKey.
        $version=is_callable([$modx,'getVersionData'])?$modx->getVersionData():[];
        if (is_array($version)&&preg_match('/^2\./',(string)($version['full_version']??''))) {
            $managerLanguage=$modx->getOption('manager_language',null,$culture);
            if (is_string($managerLanguage)&&$managerLanguage!=='') $culture=$managerLanguage;
        }
        $language=is_string($culture)&&preg_match('/^ru(?:[-_][a-zA-Z0-9_-]+)?$/iD',$culture)?'ru':'en';
        // Bundled topic defines the finite allowlist and fallback when a native entry is unavailable.
        $_lang=[];
        require dirname(__DIR__,3).'/lexicon/'.$language.'/'.$topic.'.inc.php';
        $loaded=false;
        if (isset($modx->lexicon)&&is_callable([$modx->lexicon,'load'])&&is_callable([$modx,'lexicon'])) {
            $loaded=$modx->lexicon->load($language.':schemastudio:'.$topic)!==false;
        }
        $out=[];
        foreach($_lang as $key=>$fallback) {
            if (strpos($key,$prefix)!==0) continue;
            $value=$loaded?$modx->lexicon($key,[],$language):null;
            $out[substr($key,strlen($prefix))]=is_string($value)&&$value!==''&&$value!==$key&&preg_match('//u',$value)===1?$value:$fallback;
        }
        return $out;
    }
}
