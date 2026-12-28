<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/managerlexicon.class.php';

/** Translates only known manager-owned presentation text. Never translate configuration or resolved values. */
final class SchemaStudioManagerPresentation {
    private $dictionary, $exact=[], $patterns=[];
    public function __construct($modx) {
        $this->dictionary=SchemaStudioManagerLexicon::presentation($modx);
        $_lang=[];
        require dirname(__DIR__,3).'/lexicon/'.SchemaStudioManagerLexicon::language($modx).'/presentation.inc.php';
        $bundled=$_lang;
        $_lang=[];
        require dirname(__DIR__,3).'/lexicon/ru/presentation.inc.php';
        foreach ($_lang as $key=>$source) {
            $prefix='schemastudio.presentation.message_';
            if (strpos($key,$prefix)!==0) continue;
            $target=$this->dictionary[substr($key,strlen('schemastudio.presentation.'))]??$source;
            preg_match_all('/\{[1-3]\}/',$source,$a);
            preg_match_all('/\{[1-3]\}/',$target,$b);
            sort($a[0]);sort($b[0]);
            if ($a[0]!==$b[0]) $target=$bundled[$key]??$source;
            if (!$a[0]) {
                $this->exact[$source]=$target;
                if ($key==='schemastudio.presentation.message_unsupported_version') $this->exact['Unsupported configuration version.']=$target;
                continue;
            }
            // Captures are restricted to safe property/ID tokens. No arbitrary values or titles.
            $parts=preg_split('/(\{[1-3]\})/',$source,-1,PREG_SPLIT_DELIM_CAPTURE);
            $pattern='';$params=[];
            foreach($parts as $part) {
                if (preg_match('/^\{[1-3]\}$/D',$part)) {
                    $capture='[A-Za-z0-9_.:-]{1,128}';
                    if ($key==='schemastudio.presentation.message_missing_entity') $capture='https?://[^\x00-\x20\x7F]{1,4096}';
                    elseif ($key==='schemastudio.presentation.message_check_ids'&&$part==='{2}') $capture='[0-9,\s]{1,4000}';
                    elseif (in_array($key,['schemastudio.presentation.message_counts','schemastudio.presentation.message_generated_count','schemastudio.presentation.message_faq_count','schemastudio.presentation.message_legacy_item_count','schemastudio.presentation.message_legacy_question_count','schemastudio.presentation.message_resource_name_missing','schemastudio.presentation.message_resource_not_found','schemastudio.presentation.message_legacy_empty_name','schemastudio.presentation.message_legacy_empty_question'],true)) $capture='[0-9]{1,20}';
                    $pattern.='('.$capture.')';$params[]=$part;
                }
                else $pattern.=preg_quote($part,'~');
            }
            $this->patterns[]=['~^'.$pattern.'$~uD',$params,$target];
        }
    }
    private static function slug($key) {
        return preg_replace('/[^a-z0-9_]+/','_',strtolower(preg_replace('/([a-z0-9])([A-Z])/','$1_$2',$key)));
    }
    public function text($key,$fallback) {return $this->dictionary[$key]??$fallback;}
    public function manifest(array $manifest) {
        foreach($manifest as $block=>&$definition) {
            $b=self::slug($block);
            $definition['label']=$this->text('block_'.$b,$definition['label']);
            foreach($definition['properties'] as $name=>&$property) {
                $suffix=$b.'_'.self::slug($name);
                $property['label']=$this->text('property_'.$suffix,$property['label']);
                $property['help']=$this->text('help_'.$suffix,$property['help']);
            }unset($property);
        }unset($definition);
        return $manifest;
    }
    public function fields(array $fields) {
        foreach($fields as $key=>&$label) $label=$this->text('field_'.self::slug($key),$label);
        unset($label);return $fields;
    }
    public function message($message) {
        if (!is_string($message)||$message===''||strlen($message)>8192) return $message;
        if (isset($this->exact[$message])) return $this->exact[$message];
        foreach($this->patterns as [$pattern,$params,$target]) if(preg_match($pattern,$message,$matches)===1) {
            array_shift($matches);return strtr($target,array_combine($params,$matches));
        }
        return $message;
    }
    public function response(array $object) {
        if (isset($object['warnings'])&&is_array($object['warnings']))
            foreach($object['warnings'] as &$warning) $warning=$this->message($warning);
        unset($warning);
        if (isset($object['diagnostics'])&&is_array($object['diagnostics']))
            foreach($object['diagnostics'] as &$diagnostic) if(is_array($diagnostic)&&isset($diagnostic['message']))
                $diagnostic['message']=$this->message($diagnostic['message']);
        unset($diagnostic);
        return $object;
    }
}
