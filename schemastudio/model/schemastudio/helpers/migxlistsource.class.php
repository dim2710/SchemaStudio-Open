<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once dirname(__DIR__).'/config/entitybuilder.class.php';

/** Bounded JSON/MIGX TV adapter. No snippet execution or external package dependency. */
final class SchemaStudioMigxListSource {
    private static function rowKey($value,$field) {
        if (!is_int($value) && !is_string($value)) return null;
        $s=(string)$value;
        if ($field==='MIGX_id') {
            return preg_match('/^[1-9][0-9]{0,9}$/D',$s) && (float)$s<=4294967295?$s:null;
        }
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D',$s)?$s:null;
    }
    private static function emptyResult($reason=null) {
        return ['items'=>[],'found'=>0,'accepted'=>0,'excluded'=>0,'truncated'=>false,
            'issues'=>$reason===null?[]:[['reason'=>$reason]]];
    }
    /** Origin and TV must pass the existing eligibility/access helper. */
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $instance) {
        SchemaStudioInstanceConfig::validate([$instance],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
        if ($instance['list']['source']!=='migx') throw new InvalidArgumentException('SS028_INVALID_MIGX_SOURCE');
        if (!$instance['enabled']) return self::emptyResult();
        if (!$origin || !$helper->isPublic($origin)) return self::emptyResult('excluded_origin');
        $url=$helper->makeUrl($origin->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null) return self::emptyResult('invalid_identity');
        $tv=$instance['list']['value'];
        $keyField=$instance['list']['rowKey']??'MIGX_id';
        $raw=$helper->tvValue($origin,$tv);
        if ($raw===null) return self::emptyResult('unavailable_tv');
        if ($raw==='') return self::emptyResult();
        if (!is_string($raw) || strlen($raw)>SchemaStudioResourceHelper::MAX_FAQ_BYTES) return self::emptyResult('invalid_json');
        $rows=json_decode($raw,false,32,JSON_BIGINT_AS_STRING);
        if (json_last_error()!==JSON_ERROR_NONE || !is_array($rows)) return self::emptyResult('invalid_json');
        $result=self::emptyResult();
        $result['found']=count($rows);
        // Reject oversize lists as a whole; do not generate identities with unexamined duplicates.
        if (count($rows)>SchemaStudioResourceHelper::MAX_CANDIDATES) {
            $result['excluded']=count($rows);$result['truncated']=true;
            $result['issues'][]=['reason'=>'row_budget_exceeded'];
            return $result;
        }
        $keys=[];$counts=[];
        foreach($rows as $i=>$row) {
            $key=$row instanceof stdClass && property_exists($row,$keyField)?self::rowKey($row->{$keyField},$keyField):null;
            $keys[$i]=$key;
            if ($key!==null) {
                $k='k:'.$key;
                $counts[$k]=($counts[$k]??0)+1;
            }
        }
        $type=$instance['itemType'];
        foreach($rows as $i=>$row) {
            $key=$keys[$i];
            if (!($row instanceof stdClass) || $key===null || $counts['k:'.$key]!==1) {
                $result['issues'][]=['row'=>$i+1,'reason'=>!($row instanceof stdClass)?'invalid_row':($key===null?'invalid_row_key':'duplicate_row_key')];
                continue;
            }
            $values=[];
            foreach($instance['properties'] as $name=>$p) {
                if ($p['enabled']) $values[$name]=property_exists($row,$p['value'])?$row->{$p['value']}:null;
            }
            // Scope stable identity to the actual origin, TV, key field, key and entity type.
            $id=$url.'#migx-'.strtolower($type).'-'.hash('sha256',$tv."\0".$keyField."\0".$key);
            $built=SchemaStudioEntityBuilder::fromValues($helper,$type,$id,$values);
            foreach($built['issues'] as $issue) {
                $result['issues'][]=['row'=>$i+1]+$issue;
            }
            if ($built['node']!==null) $result['items'][]=$built['node'];
        }
        $result['accepted']=count($result['items']);
        $result['excluded']=$result['found']-$result['accepted'];
        return $result;
    }
}
