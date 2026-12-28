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


/** Runtime policy and safe HTML insertion. No dependency on MODX classes. */
final class SchemaStudioRuntime {
    /** Normalize currency labels without changing monetary amounts. */
    public static function normalizeCurrency($value) {
        if (!is_string($value) || strlen($value)>256 ||
            preg_match('//u',$value)!==1) return null;
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)) return null;
        $value=trim(preg_replace('/[\p{Z}\t\r\n]+/u',' ',$value));
        if ($value==='') return null;
        // Snapshot: ISO 4217 List One (2026-09-17), as reproduced at https://www.iban.com/currency-codes.
        // XTS (testing) and XXX (no currency) are not valid monetary offer currencies.
        // No network access or automatic conversion of retired codes at runtime.
        if (preg_match('/^[a-zA-Z]{3}$/D',$value)) {
            $code=strtoupper($value);
            $allowed=' AED AFN ALL AMD AOA ARS AUD AWG AZN BAM BBD BDT BHD BIF BMD BND BOB BOV BRL BSD BTN BWP BYN BZD CAD CDF CHE CHF CHW CLF CLP CNY COP COU CRC CUP CVE CZK DJF DKK DOP DZD EGP ERN ETB EUR FJD FKP GBP GEL GHS GIP GMD GNF GTQ GYD HKD HNL HTG HUF IDR ILS INR IQD IRR ISK JMD JOD JPY KES KGS KHR KMF KPW KRW KWD KYD KZT LAK LBP LKR LRD LSL LYD MAD MDL MGA MKD MMK MNT MOP MRU MUR MVR MWK MXN MXV MYR MZN NAD NGN NIO NOK NPR NZD OMR PAB PEN PGK PHP PKR PLN PYG QAR RON RSD RUB RWF SAR SBD SCR SDG SEK SGD SHP SLE SOS SRD SSP STN SVC SYP SZL THB TJS TMT TND TOP TRY TTD TWD TZS UAH UGX USD USN UYI UYU UYW UZS VED VES VND VUV WST XAD XAF XAG XAU XBA XBB XBC XBD XCD XCG XDR XOF XPD XPF XPT XSU XUA YER ZAR ZMW ZWG ';
            return strpos($allowed,' '.$code.' ')!==false?$code:null;
        }
        $aliases=array(
            'RUB'=>'руб(?:\.|ль|ля|лей)?|р\.?|₽|российский рубль|российских рублей',
            'USD'=>'доллар(?:а|ов)? сша|долл?\.? сша|американский доллар|us\$',
            'EUR'=>'евро|€',
            'KZT'=>'тенге|₸|казахстанский тенге',
            'BYN'=>'белорусский рубль|белорусских рублей|беларуский рубль',
            'UAH'=>'гривна|гривны|гривен|₴',
            'CNY'=>'юань|юаня|юаней|китайский юань',
            'GBP'=>'фунт стерлингов|фунтов стерлингов',
            'JPY'=>'иена|иены|иен|японская иена|йена',
            'CHF'=>'швейцарский франк|швейцарских франков',
            'TRY'=>'турецкая лира|турецких лир|₺',
            'AMD'=>'армянский драм|драмов|драм',
            'UZS'=>'узбекский сум|узбекских сумов',
            'KGS'=>'киргизский сом|кыргызский сом',
            'GEL'=>'лари|грузинский лари',
            'AED'=>'дирхам оаэ',
            'INR'=>'индийская рупия|₹'
        );
        foreach ($aliases as $code=>$pattern) {
            if (preg_match('~\A(?:'.$pattern.')\z~iu',$value)===1) return $code;
        }
        return null;
    }

    /** Check the configured minimum version policy, not the tested compatibility matrix. */
    public static function supported($modxVersion, $phpVersion = PHP_VERSION) {
        $modxVersion = (string)$modxVersion;
        if (preg_match('/^(?:2\.8|3\.[0-9]+)\.[0-9]+(?:-[a-zA-Z0-9.]+)?$/D', $modxVersion) !== 1) {
            return false;
        }
        if (strpos($modxVersion, '2.8.') === 0) {
            return version_compare($modxVersion, '2.8.6', '>=') &&
                version_compare($phpVersion, '7.4.0', '>=');
        }
        return version_compare($modxVersion, '3.0.4', '>=') &&
            version_compare($phpVersion, '8.1.0', '>=');
    }
    /** Resolve the configured automatic or manual output mode. */
    public static function mode($modx) {
        return $modx->getOption('schemastudio.output_mode', null, 'auto') === 'auto' ? 'auto' : 'manual';
    }
    /** Report canonical package version, runtime capabilities and table availability. */
    public static function environment($modx) {
        $v = $modx->getVersionData(); $version = (string)($v['full_version'] ?? '');
        $tables = array();
        foreach (array('template','resource','global') as $kind) {
            try {
                $table = $modx->getOption('table_prefix').'schemastudio_'.$kind.'_configs';
                $tables[$kind] = (bool)$modx->query('SELECT 1 FROM '.$table.' LIMIT 1');
            } catch (Throwable $e) { $tables[$kind] = false; }
        }
        $component = require dirname(__DIR__, 2) . '/version.php';
        return array('version'=>$component['version'].'-'.$component['release'],'modx'=>$version,'php'=>PHP_VERSION,'sapi'=>PHP_SAPI,
            'supported'=>self::supported($version),'tables'=>$tables,'mode'=>self::mode($modx),
            'enabled'=>(bool)$modx->getOption('schemastudio.enabled',null,false),
            'currency'=>(string)$modx->getOption('schemastudio.default_currency',null,'RUB'),'json'=>extension_loaded('json'),'pdo_mysql'=>extension_loaded('pdo_mysql'));
    }
    // Only the request that rendered the script can recover it. Never save it in
    // a MODX placeholder, resource cache, session or other persistent state.
    private static $manualScript = null;

    private static function manualTag($element) {
        if (!is_object($element) || !class_exists('SchemaStudioModxCompat', false) ||
            !is_a($element, SchemaStudioModxCompat::model('modSnippet'))) return null;
        // runSnippet() also synthesizes a tag in modElement::process(). Only
        // accept a direct native parser->processTag()->snippet->process() call.
        $parserCall = false;
        $frames = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        foreach ($frames as $i=>$frame) {
            if (($frame['object']??null) !== $element || ($frame['function']??'') !== 'process') continue;
            $caller = $frames[$i+1]??[];
            $parserCall = ($caller['function']??'') === 'processTag' &&
                is_object($caller['object']??null) && is_a($caller['object'], SchemaStudioModxCompat::model('modParser'));
            break;
        }
        if (!$parserCall) return null;
        $tag = $element->getTag();
        // Only native uncached SchemaStudio tags; do not recover runSnippet(),
        // cached tags, raw JSON or arbitrary element output.
        return is_string($tag) && strlen($tag) <= 2048 &&
            preg_match('~\A\[\[!SchemaStudio(?:\s*\?[^\r\n]*)?\]\]\z~D', $tag) === 1 ? $tag : null;
    }

    private static function sameManualRequest($modx) {
        $state = self::$manualScript;
        return is_array($state) && $state['modx'] === $modx &&
            $state['resource'] === $modx->resource && $state['context'] === $modx->context &&
            (int)$modx->resource->get('id') === $state['id'] &&
            (string)$modx->resource->get('context_key') === $state['key'] &&
            (string)$modx->context->get('key') === $state['key'];
    }

    public static function rememberManualScript($modx, $element, $script) {
        // Recording must never change the normal snippet result if MODX's
        // element metadata is unavailable or malformed.
        self::$manualScript = null;
        try {
            $tag = self::manualTag($element);
            if ($tag === null || !is_object($modx->resource) || !is_object($modx->context) ||
                !is_string($script) || strlen($script) > 2 * 1024 * 1024 + 128 ||
                strpos($script, '<script type="application/ld+json">') !== 0 ||
                substr($script, -9) !== '</script>') return;
            $id = (int)$modx->resource->get('id');
            $key = (string)$modx->context->get('key');
            if ($id <= 0 || $key === '' || $key === 'mgr' ||
                (string)$modx->resource->get('context_key') !== $key) return;
            self::$manualScript = ['modx'=>$modx, 'resource'=>$modx->resource, 'context'=>$modx->context,
                'id'=>$id, 'key'=>$key, 'tag'=>$tag, 'script'=>$script, 'repeat'=>false];
        } catch (Throwable $e) { self::$manualScript = null; }
    }

    public static function noteManualRepeat($modx, $element) {
        try {
            if (self::sameManualRequest($modx) && self::manualTag($element) === self::$manualScript['tag']) {
                self::$manualScript['repeat'] = true;
            }
        } catch (Throwable $e) { self::$manualScript = null; }
    }

    public static function hasManualRepeat($modx) {
        try { return self::sameManualRequest($modx) && self::$manualScript['repeat']; }
        catch (Throwable $e) { return false; }
    }

    /** MODX may overwrite identical tag results with the last (empty) result.
     * Restore the already-authorized script once, only at final HTML output.
     * A normal single call, a distinct tag, or an existing graph is unchanged.
     */
    public static function recoverManualScript($modx, $html) {
        if (!self::hasManualRepeat($modx)) return $html;
        $script = self::$manualScript['script'];
        self::$manualScript = null;
        return self::insert($html, static function() use ($script) { return $script; });
    }

    /** Conservative policy: never append to an HTML document with existing JSON-LD. */
    public static function insert($html, callable $render) {
        if (!is_string($html) || $html === '') return $html;
        // Treat quoted attributes, comments and raw-text elements as indivisible tokens.
        // Do not reserialize the page (which could alter unrelated HTML).
        $attrs = <<<'RX'
(?:[^>"']|"[^"]*"|'[^']*')*
RX;
        $pattern = '~<!--.*?-->|<(script|style|textarea|title|xmp|iframe|noembed|noframes)\b'.$attrs.'>.*?</\1\s*>|</head\s*>|<[a-zA-Z/!]'.$attrs.'>~is';
        if (!preg_match_all($pattern,$html,$matches,PREG_OFFSET_CAPTURE)) return $html;
        $head = null;
        foreach ($matches[0] as $match) {
            if ($head === null && preg_match('~^</head\s*>$~i',$match[0])) $head = $match[1];
            if (!preg_match('~^<script\b('.$attrs.')>~is',$match[0],$opening)) continue;
            // A malformed/unclosed script is not a safe place to insert new content.
            if (!preg_match('~</script\s*>$~i',$match[0])) return $html;
            $attrPattern = <<<'RX'
~(?:^|\s+)([^\s=/"'<>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?~
RX;
            preg_match_all($attrPattern,$opening[1],$parsed,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
            foreach ($parsed as $attribute) {
                if (strtolower($attribute[1]) !== 'type') continue;
                $value = strtolower(trim(html_entity_decode($attribute[2]??$attribute[3]??$attribute[4]??'',ENT_QUOTES|ENT_HTML5,'UTF-8')));
                if ($value === 'application/ld+json') return $html;
            }
        }
        if ($head === null) return $html;
        $markup = $render();
        if (!is_string($markup) || trim($markup)==='') return $html;
        return substr_replace($html,"\n".$markup."\n",$head,0);
    }
}
