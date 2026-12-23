<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/runtime.class.php';

/** Deterministic tariff parser. No MODX dependencies. */
final class SchemaStudioPrice {
    private static function _clean($v) {
        if (!is_string($v) || strlen($v)>256 || preg_match('//u',$v)!==1 ||
            preg_match('/[\x00-\x1f\x7f]/',$v)) return null;
        return trim(preg_replace('/\p{Z}+/u',' ',$v));
    }
    public static function unit($v) {
        $v=self::_clean($v);
        if ($v===null || $v==='') return null;
        $units=[
            'H87'=>'шт\.?|штука|штуки|штук',
            'MTR'=>'м|метр(?:а|ов)?|пог\.?\s*м\.?|п\.?\s*м\.?|погонный метр',
            'MTK'=>'м[²2]|кв\.?\s*м\.?|квадратный метр',
            'MTQ'=>'м[³3]|куб\.?\s*м\.?|кубический метр',
            'CMT'=>'см|сантиметр', 'MMT'=>'мм|миллиметр',
            'KGM'=>'кг|килограмм', 'GRM'=>'г|гр\.?|грамм',
            'TNE'=>'т|тонна', 'LTR'=>'л|литр',
            'HUR'=>'ч\.?|час', 'MIN'=>'мин\.?|минута',
            'DAY'=>'сутки|день', 'MON'=>'мес\.?|месяц',
            'SET'=>'компл\.?|комплект', 'XPK'=>'уп\.?|упаковка', 'PR'=>'пара'
        ];
        foreach ($units as $code=>$pattern) {
            if (strcasecmp($v,$code)===0 || preg_match('~\A(?:'.$pattern.')\z~iu',$v)) return $code;
        }
        return null;
    }
    private static function _decimal($v,$quantity=false) {
        if (!preg_match('/\A(?:[0-9]+|[0-9]{1,3}(?: [0-9]{3})+)(?:[.,][0-9]{1,2})?\z/u',$v)) return null;
        $v=str_replace([' ', ','],['','.'],$v);
        if (strlen($v)>18 || ($quantity && (float)$v<=0)) return null;
        return $v;
    }
    public static function quantity($v) {
        $v=self::_clean($v);
        if ($v===null)return null;
        $v=self::_decimal($v,true);
        // Bound JSON numeric precision; compare normalized decimals before conversion.
        if ($v===null || strlen(str_replace('.','',ltrim($v,'0')))>15)return null;
        $parts=explode('.',$v,2); $whole=ltrim($parts[0],'0');
        $fraction=isset($parts[1])?rtrim($parts[1],'0'):'';
        return ($whole===''?'0':$whole).($fraction===''?'':'.'.$fraction);
    }
    /** Parsed values, possibly incomplete until resource sources are resolved. */
    public static function components($raw,$currency='',$unit='',$quantity='', &$conflict=null) {
        $conflict=null;
        if (is_int($raw)||(is_float($raw)&&is_finite($raw)))$raw=(string)$raw;
        $raw=self::_clean($raw); $currency=self::_clean($currency);
        $unit=self::_clean($unit); $quantity=self::_clean($quantity);
        if (in_array(null,[$raw,$currency,$unit,$quantity],true)) return null;
        if (!preg_match('/\A([0-9]+(?: [0-9]{3})*(?:[.,][0-9]{1,2})?)\s*(.*?)\z/u',$raw,$m)) return null;
        $price=self::_decimal($m[1]); if ($price===null)return null;
        $tail=$m[2];
        if (preg_match('~\Aза\s+~iu',$tail))$tail='/'.preg_replace('~\Aза\s+~iu','',$tail);
        $inlineCurrency=''; $inlineUnit=''; $inlineQty='';
        if (preg_match('~\A(.*?)\s*(?:/|\s+за\s+)\s*(.+)\z~iu',$tail,$parts)) {
            $inlineCurrency=trim($parts[1]); $inlineUnit=trim($parts[2]);
            // Explicit homogeneous set of N pieces, not an unspecified mixed kit.
            if (preg_match('~\Aкомплект\s+из\s+([0-9]+)\s+(шт\.?|штук)\z~iu',$inlineUnit,$kit))$inlineUnit=$kit[1].' шт.';
            if (preg_match('/\A([0-9]+(?:[.,][0-9]{1,2})?)\s+(.+)\z/u',$inlineUnit,$q)) {
                $inlineQty=$q[1]; $inlineUnit=$q[2];
            }
        } else $inlineCurrency=$tail;
        $c=$currency===''?null:SchemaStudioRuntime::normalizeCurrency($currency);
        $ic=$inlineCurrency===''?null:SchemaStudioRuntime::normalizeCurrency($inlineCurrency);
        if (($currency!==''&&$c===null)||($inlineCurrency!==''&&$ic===null))return null;
        if ($c!==null&&$ic!==null&&$c!==$ic) {$conflict=['property'=>'currency','separate'=>$c,'inline'=>$ic];return null;}
        $c=$c??$ic;
        $u=$unit===''?null:self::unit($unit); $iu=$inlineUnit===''?null:self::unit($inlineUnit);
        if (($unit!==''&&$u===null)||($inlineUnit!==''&&$iu===null))return null;
        if ($u!==null&&$iu!==null&&$u!==$iu) {$conflict=['property'=>'unit','separate'=>$u,'inline'=>$iu];return null;}
        $u=$u??$iu;
        $q=$quantity===''?null:self::quantity($quantity);
        $iq=$inlineQty===''?($inlineUnit!==''?'1':null):self::quantity($inlineQty);
        if (($quantity!==''&&$q===null)||($inlineQty!==''&&$iq===null))return null;
        if ($q!==null&&$iq!==null&&$q!==$iq) {$conflict=['property'=>'quantity','separate'=>$q,'inline'=>$iq];return null;}
        return ['price'=>$price,'currency'=>$c,'unit'=>$u,'quantity'=>$q??$iq];
    }
    /** Returns null on malformed, conflicting or incomplete data. */
    public static function offer($raw,$currency='',$unit='',$quantity='',$fallbackCurrency='', &$conflict=null) {
        $parts=self::components($raw,$currency,$unit,$quantity,$conflict);
        if ($parts===null)return null;
        $price=$parts['price']; $c=$parts['currency']; $u=$parts['unit']; $q=$parts['quantity'];
        if ($c===null&&$fallbackCurrency!=='')$c=SchemaStudioRuntime::normalizeCurrency($fallbackCurrency);
        if ($c===null)return null;
        if ($u===null) return $q===null?['@type'=>'Offer','price'=>$price,'priceCurrency'=>$c]:null;
        return ['@type'=>'Offer','priceSpecification'=>['@type'=>'UnitPriceSpecification','price'=>$price,'priceCurrency'=>$c,
            'referenceQuantity'=>['@type'=>'QuantitativeValue','value'=>(float)($q??'1'),'unitCode'=>$u]]];
    }
}
