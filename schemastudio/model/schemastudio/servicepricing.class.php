<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/price.class.php';

/** Pure pricing model for resolved individual values. Not a persistence or source adapter. */
final class SchemaStudioServicePricing {
    const MAX_TARIFFS=64;

    private static function result($offer=null,$reason=null,$next=null,$discount=null) {
        return ['offer'=>$offer,'issues'=>$reason===null?[]:[['reason'=>$reason]],
            'nextTransition'=>$next,'discountPercent'=>$discount];
    }
    private static function input(array $p,$key) {
        if (!array_key_exists($key,$p)) return '';
        $v=$p[$key];
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        if (is_float($v) && !is_finite($v)) return null;
        $v=(string)$v;
        return strlen($v)<=256 && preg_match('//u',$v)===1 &&
            !preg_match('/[\x00-\x1f\x7f]/',$v) &&
            strpos($v,'[[')===false && strpos($v,']]')===false?trim($v):null;
    }
    private static function amount($value) {
        // Exact comparison as normalized cents, without integer/float overflow.
        $p=explode('.',$value,2);
        $s=ltrim($p[0].str_pad($p[1]??'',2,'0'),'0');
        return $s===''?'0':$s;
    }
    private static function compare($a,$b) {
        $a=self::amount($a);$b=self::amount($b);
        return strlen($a)<=>strlen($b) ?: strcmp($a,$b);
    }
    private static function number($value) {
        // minPrice/maxPrice are Number. Avoid lossy large decimal conversions.
        $c=self::amount($value);
        if (strlen($c)>15) return null;
        return (float)$value;
    }
    private static function terms($parts) {
        return [$parts['currency'],$parts['unit'],$parts['unit']!==null?($parts['quantity']??'1'):null];
    }
    private static function parts(array $p,$key) {
        $v=self::input($p,$key);$c=self::input($p,'currency');
        $u=self::input($p,'unit');$q=self::input($p,'quantity');
        if (in_array(null,[$v,$c,$u,$q],true) || $v==='') return null;
        $parts=SchemaStudioPrice::components($v,$c,$u,$q);
        if ($parts===null || $parts['currency']===null ||
            ($parts['unit']===null && $parts['quantity']!==null)) return null;
        return $parts;
    }
    private static function spec(array $p) {
        $s=['@type'=>$p['unit']===null?'PriceSpecification':'UnitPriceSpecification','priceCurrency'=>$p['currency']];
        if ($p['unit']!==null) $s['referenceQuantity']=['@type'=>'QuantitativeValue',
            'value'=>(float)($p['quantity']??'1'),'unitCode'=>$p['unit']];
        return $s;
    }
    private static function date($raw,DateTimeZone $zone,$end=false,$dateOnly=false) {
        if (!is_string($raw)) return null;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$raw,$m)) {
            if (!checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return null;
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$raw,$zone);
            if (!$d || $d->format('Y-m-d')!==$raw) return null;
            // Exclusive end boundary: local midnight on the following day.
            return $end?$d->modify('+1 day'):$d;
        }
        if ($dateOnly || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(Z|[+-]\d{2}:\d{2})$/D',$raw,$m) ||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || (int)$m[4]>23 || (int)$m[5]>59 || (int)$m[6]>59) return null;
        if ($m[7]!=='Z') {
            $h=(int)substr($m[7],1,2);$min=(int)substr($m[7],4,2);
            if ($h>14 || $min>59 || ($h===14 && $min!==0)) return null;
        }
        try {$d=new DateTimeImmutable($raw);}catch(Throwable $e){return null;}
        // DateTime end is inclusive to its stated second.
        return $end?$d->modify('+1 second'):$d;
    }
    /** $now and $zone are trusted runtime parameters, never read from saved pricing values. */
    public static function offer(array $p,DateTimeImmutable $now,DateTimeZone $zone) {
        $mode=$p['mode']??null;
        if ($mode==='none') return self::result();
        if (!in_array($mode,['fixed','from','range'],true)) return self::result(null,'invalid_price_mode');
        $lo=self::parts($p,$mode==='fixed'?'price':'minPrice');
        if ($lo===null) return self::result(null,'invalid_price');
        if ($mode==='fixed') {
            // Preserve the established fixed price/unit output exactly.
            $offer=SchemaStudioPrice::offer(self::input($p,'price'),self::input($p,'currency'),
                self::input($p,'unit'),self::input($p,'quantity'));
            if ($offer===null) return self::result(null,'invalid_price');
        } else {
            $min=self::number($lo['price']);
            if ($min===null) return self::result(null,'price_precision');
            $spec=self::spec($lo);$spec['minPrice']=$min;
            if ($mode==='range') {
                $hi=self::parts($p,'maxPrice');
                if ($hi===null || self::terms($hi)!==self::terms($lo)) return self::result(null,'range_terms_conflict');
                if (self::compare($lo['price'],$hi['price'])>0) return self::result(null,'inverted_range');
                $max=self::number($hi['price']);
                if ($max===null) return self::result(null,'price_precision');
                $spec['maxPrice']=$max;
            }
            $offer=['@type'=>'Offer','priceSpecification'=>$spec];
        }
        $from=null;$end=null;$next=null;
        foreach(['validFrom','validThrough','priceValidUntil'] as $key) {
            $raw=self::input($p,$key);
            if ($raw===null) return self::result(null,'invalid_validity');
            if ($raw==='') continue;
            $d=self::date($raw,$zone,$key!=='validFrom',$key==='priceValidUntil');
            if ($d===null) return self::result(null,'invalid_validity');
            $ts=$d->getTimestamp();
            if ($key==='validFrom') $from=$ts;
            else $end=$end===null?$ts:min($end,$ts);
            $offer[$key]=$raw;
        }
        if ($from!==null && $end!==null && $from>=$end) return self::result(null,'inverted_validity');
        $ts=$now->getTimestamp();
        if ($end!==null && $ts>=$end) return self::result(null,'expired_offer');
        if ($from!==null && $ts<$from) return self::result(null,'future_offer',$from);
        $next=$end;
        $old=self::input($p,'previousPrice');$discount=null;$issues=[];
        if ($old===null || $old!=='') {
            // Only confirmed fixed-price discounts. Invalid optional old price never replaces current price.
            $prior=$mode==='fixed' && $old!==null?self::parts($p,'previousPrice'):null;
            if ($prior===null || self::terms($prior)!==self::terms($lo) ||
                self::compare($prior['price'],$lo['price'])<=0) {
                $issues[]=['reason'=>'invalid_previous_price'];
            } else {
                $strike=self::spec($prior);
                $strike['@type']='UnitPriceSpecification';
                $strike['price']=$prior['price'];$strike['priceType']='https://schema.org/StrikethroughPrice';
                if (isset($offer['priceSpecification'])) $offer['priceSpecification']=[$offer['priceSpecification'],$strike];
                else $offer['priceSpecification']=$strike;
                $discount=round((1-(float)$lo['price']/(float)$prior['price'])*100,2);
            }
        }
        $result=self::result($offer,null,$next,$discount);$result['issues']=$issues;
        return $result;
    }
    private static function stableKey($v) {
        return is_string($v) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D',$v);
    }
    /** Resolved prices only. Tariff keys are source identities, not row positions.
     * Disabled modes/drafts are ignored; no inherited ordinary price in tariff mode. */
    public static function build(array $config,DateTimeImmutable $now,DateTimeZone $zone) {
        $mode=$config['mode']??null;
        $out=['offers'=>[],'issues'=>[],'nextTransition'=>null,'discounts'=>[]];
        if ($mode==='none') return $out;
        if ($mode==='ordinary') {
            if (!is_array($config['ordinary']??null)) throw new InvalidArgumentException('SS028_INVALID_ORDINARY_PRICE');
            $r=self::offer($config['ordinary'],$now,$zone);
            if ($r['offer']!==null) $out['offers'][]=$r['offer'];
            $out['issues']=$r['issues'];$out['nextTransition']=$r['nextTransition'];
            if ($r['discountPercent']!==null) $out['discounts']['ordinary']=$r['discountPercent'];
            return $out;
        }
        if ($mode!=='tariffs' || !is_array($config['tariffs']??null) ||
            array_keys($config['tariffs'])!==array_keys(array_values($config['tariffs'])) ||
            count($config['tariffs'])>self::MAX_TARIFFS) throw new InvalidArgumentException('SS028_INVALID_TARIFFS');
        $seen=[];
        foreach($config['tariffs'] as $t) {
            if (!is_array($t) || !self::stableKey($t['key']??null) || isset($seen[$t['key']]) ||
                !is_bool($t['enabled']??null) || !is_array($t['pricing']??null)) throw new InvalidArgumentException('SS028_INVALID_TARIFF');
            $seen[$t['key']]=true;
        }
        foreach($config['tariffs'] as $t) {
            if (!$t['enabled']) continue;
            $key=$t['key'];$r=self::offer($t['pricing'],$now,$zone);
            foreach($r['issues'] as $issue) $out['issues'][]=['tariff'=>$key]+$issue;
            if ($r['nextTransition']!==null) $out['nextTransition']=$out['nextTransition']===null?
                $r['nextTransition']:min($out['nextTransition'],$r['nextTransition']);
            if ($r['offer']===null) continue;
            $offer=$r['offer'];
            foreach(['name','description'] as $field) {
                $v=$t[$field]??'';
                if (is_string($v) && strlen($v)<=4096 && preg_match('//u',$v)===1 &&
                    !preg_match('/[\x00-\x1f\x7f<>]|\[\[|\]\]/',$v) &&
                    !preg_match('/^\s*@[a-z]/i',$v) && trim($v)!=='') $offer[$field]=trim($v);
                elseif ($v!=='') $out['issues'][]=['tariff'=>$key,'reason'=>'invalid_'.$field];
            }
            $out['offers'][]=$offer;
            if ($r['discountPercent']!==null) $out['discounts'][$key]=$r['discountPercent'];
        }
        return $out;
    }
}
