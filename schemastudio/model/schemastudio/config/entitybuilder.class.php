<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/propertyregistry.class.php';
require_once __DIR__.'/instanceconfig.class.php';
require_once __DIR__.'/globalgraph.class.php';
require_once dirname(__DIR__).'/helpers/resourcehelper.class.php';

/** Entity construction only; graph composition and persistence are separate. */
final class SchemaStudioEntityBuilder {
    const MAX_LIST_VALUES=32;
    const MAX_TEXT_BYTES=65536;

    private static function literal($value,$limit) {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
        if (is_float($value) && !is_finite($value)) return null;
        $s=(string)$value;
        if (strlen($s)>$limit || preg_match('//u',$s)!==1 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$s) ||
            strpos($s,'[[')!==false || strpos($s,']]')!==false ||
            preg_match('/^\s*@[a-z]/i',$s)) return null;
        $s=trim($s);
        return $s===''?null:$s;
    }
    private static function date($value) {
        if (preg_match('/^[0-9]{1,12}$/D',$value)) {
            if ((float)$value<=0 || (float)$value>253402300799 || (float)$value>PHP_INT_MAX) return null;
            return gmdate('c',(int)$value);
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(Z|[+-]\d{2}:\d{2}))?$/D',$value,$m) ||
            !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return null;
        if (!isset($m[4])) return $value;
        if ((int)$m[4]>23 || (int)$m[5]>59 || (int)$m[6]>59) return null;
        if ($m[7]!=='Z') {
            $h=(int)substr($m[7],1,2);$min=(int)substr($m[7],4,2);
            if ($h>14 || $min>59 || ($h===14 && $min!==0)) return null;
        }
        return $value;
    }
    private static function gtin($value) {
        if (!preg_match('/^(?:[0-9]{8}|[0-9]{12}|[0-9]{13}|[0-9]{14})$/D',$value)) return false;
        $sum=0;$weight=3;
        for($i=strlen($value)-2;$i>=0;$i--) {
            $sum+=(int)$value[$i]*$weight;$weight=4-$weight;
        }
        return (10-$sum%10)%10===(int)substr($value,-1);
    }
    private static function scalar($helper,$key,$kind,$raw) {
        $s=self::literal($raw,self::MAX_TEXT_BYTES);
        if ($s===null) return null;
        if ($kind==='url') {
            $url=$helper->normalizeUrl($s);
            return SchemaStudioGlobalGraph::url($url);
        }
        if ($kind==='date') return self::date($s);
        if ($kind==='availability') {
            $name=preg_replace('~^https?://schema\.org/~D','',$s);
            return in_array($name,['InStock','OutOfStock','PreOrder','BackOrder','Discontinued','InStoreOnly','LimitedAvailability','OnlineOnly','PreSale','SoldOut'],true)?'https://schema.org/'.$name:null;
        }
        if (in_array($kind,['price','currency','unit','quantity'],true)) {
            return strlen($s)<=256 && !preg_match('/[\x00-\x1F\x7F]/',$s)?$s:null;
        }
        if (!in_array($kind,['text','brand-name'],true)) return null;
        $s=self::literal($helper->cleanText($s),self::MAX_TEXT_BYTES);
        if ($s===null) return null;
        if ($key==='gtin' && !self::gtin($s)) return null;
        if ($key==='email' && !filter_var($s,FILTER_VALIDATE_EMAIL)) return null;
        return $kind==='brand-name'?['@type'=>'Brand','name'=>$s]:$s;
    }
    private static function listValue($helper,$kind,$raw,&$partial) {
        $partial=false;
        if (!is_array($raw)) {
            $s=self::literal($raw,self::MAX_TEXT_BYTES);
            if ($s===null) return null;
            $raw=preg_split('/\r\n|\n|\r/',$s);
        }
        if (array_keys($raw)!==array_keys(array_values($raw)) || count($raw)>self::MAX_LIST_VALUES) return null;
        $out=[];$bytes=0;
        foreach($raw as $value) {
            $s=self::literal($value,10000);
            if ($s===null) {if ($value!=='') $partial=true;continue;}
            $bytes+=strlen($s);
            if ($bytes>self::MAX_TEXT_BYTES) return null;
            $v=$kind==='url-list'?SchemaStudioGlobalGraph::url($s):self::scalar($helper,'','text',$s);
            if ($v===null) {$partial=true;continue;}
            if (!in_array($v,$out,true)) $out[]=$v;
        }
        return $out?:null;
    }
    /** $raw contains only explicitly selected, individually resolved properties. */
    public static function fromValues($helper,$type,$id,array $raw) {
        $manifest=SchemaStudioPropertyRegistry::manifest();
        if (!is_string($type) || !isset($manifest[$type]) ||
            SchemaStudioGlobalGraph::url($id)===null || !parse_url($id,PHP_URL_FRAGMENT) ||
            array_diff(array_keys($raw),array_keys($manifest[$type]))) {
            throw new InvalidArgumentException('SS028_INVALID_ENTITY_INPUT');
        }
        $node=['@type'=>$type,'@id'=>$id];$issues=[];$prices=[];$invalidPrice=false;
        foreach($raw as $key=>$value) {
            $kind=$manifest[$type][$key]['kind'];$partial=false;
            $v=in_array($kind,['url-list','text-list'],true)?
                self::listValue($helper,$kind,$value,$partial):self::scalar($helper,$key,$kind,$value);
            if ($v===null) {
                $issues[]=['property'=>$key,'reason'=>$value===null||$value===''?'missing':'invalid'];
                if (strpos($key,'offers.')===0&&$key!=='offers.availability') $invalidPrice=true;
                continue;
            }
            if ($partial) $issues[]=['property'=>$key,'reason'=>'partial'];
            if (strpos($key,'offers.')===0) $prices[$key]=$v;
            else $node[$key]=$v;
        }
        $required=$type==='ImageObject'?'contentUrl':'name';
        if (!isset($node[$required])) {
            $issues[]=['property'=>$required,'reason'=>'required'];
            return ['node'=>null,'issues'=>$issues];
        }
        if (array_key_exists('offers.price',$raw)) {
            $offer=$invalidPrice?null:SchemaStudioPrice::offer(
                $prices['offers.price']??'',$prices['offers.priceCurrency']??'',
                $prices['offers.unitCode']??'',$prices['offers.quantity']??''
            );
            if ($offer===null) $issues[]=['property'=>'offers.price','reason'=>'incomplete_or_conflicting_offer'];
            else {if(isset($prices['offers.availability']))$offer['availability']=$prices['offers.availability'];$node['offers']=$offer;}
        }
        return ['node'=>$node,'issues'=>$issues];
    }
    /** Only actual public resource members are accepted; never read parent values. */
    public static function fromResource(SchemaStudioResourceHelper $helper,$origin,$item,array $instance) {
        SchemaStudioInstanceConfig::validate([$instance],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
        if (!in_array($instance['list']['source'],['children','ids','parents','tv'],true)) {
            throw new InvalidArgumentException('SS028_INVALID_RESOURCE_ENTITY_SOURCE');
        }
        if (!$instance['enabled']) return ['node'=>null,'issues'=>[]];
        if (!$item || !$helper->isPublic($item,$origin->get('context_key')) ||
            (int)$item->get('id')===(int)$origin->get('id')) {
            return ['node'=>null,'issues'=>[['property'=>'','reason'=>'excluded_resource']]];
        }
        $url=$helper->makeUrl($item->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null) {
            return ['node'=>null,'issues'=>[['property'=>'','reason'=>'invalid_identity']]];
        }
        $raw=[];
        foreach($instance['properties'] as $key=>$p) {
            if (!$p['enabled']) continue;
            if ($p['source']==='field') $raw[$key]=$item->get($p['value']);
            elseif ($p['source']==='tv') $raw[$key]=$helper->tvValue($item,$p['value'],SchemaStudioPropertyRegistry::manifest()[$instance['itemType']][$key]['kind']==='url');
            elseif ($p['source']==='url') $raw[$key]=$url;
        }
        return self::fromValues($helper,$instance['itemType'],$url.'#'.strtolower($instance['itemType']),$raw);
    }
}
