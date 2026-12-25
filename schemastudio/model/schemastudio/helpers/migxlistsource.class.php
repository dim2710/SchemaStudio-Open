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
    /** Read literal, uniquely identified rows for internal trusted source adapters.
     * Raw rows must never be exposed in a graph, response or diagnostic. */
    public static function readRows(SchemaStudioResourceHelper $helper,$origin,$tv,$keyField='MIGX_id') {
        foreach([$tv,$keyField] as $field) if (!is_string($field) || !preg_match('/^[A-Za-z0-9_.-]{1,100}$/D',$field))
            throw new InvalidArgumentException('SS028_INVALID_MIGX_MAPPING');
        $out=['rows'=>[],'found'=>0,'truncated'=>false,'issues'=>[]];
        if (!$origin || !$helper->isPublic($origin)) {
            $out['issues'][]=['reason'=>'excluded_origin'];return $out;
        }
        $raw=$helper->tvValue($origin,$tv);
        if ($raw===null) {$out['issues'][]=['reason'=>'unavailable_tv'];return $out;}
        if ($raw==='') return $out;
        if (!is_string($raw) || strlen($raw)>SchemaStudioResourceHelper::MAX_FAQ_BYTES) {
            $out['issues'][]=['reason'=>'invalid_json'];return $out;
        }
        $rows=json_decode($raw,false,32,JSON_BIGINT_AS_STRING);
        if (json_last_error()!==JSON_ERROR_NONE || !is_array($rows)) {
            $out['issues'][]=['reason'=>'invalid_json'];return $out;
        }
        $out['found']=count($rows);
        if (count($rows)>SchemaStudioResourceHelper::MAX_CANDIDATES) {
            $out['truncated']=true;$out['issues'][]=['reason'=>'row_budget_exceeded'];return $out;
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
        foreach($rows as $i=>$row) {
            $key=$keys[$i];
            if (!($row instanceof stdClass) || $key===null || $counts['k:'.$key]!==1) {
                $out['issues'][]=['row'=>$i+1,'reason'=>!($row instanceof stdClass)?'invalid_row':($key===null?'invalid_row_key':'duplicate_row_key')];
                continue;
            }
            $out['rows'][]=['index'=>$i+1,'key'=>$key,'row'=>$row];
        }
        return $out;
    }

    /** Origin and TV must pass the existing eligibility/access helper. */
    public static function build(SchemaStudioResourceHelper $helper,$origin,array $instance,?array &$members=null) {
        if ($members!==null) $members=[];
        SchemaStudioInstanceConfig::validate([$instance],SchemaStudioPropertyRegistry::instanceSources(),SchemaStudioPropertyRegistry::resourceFields());
        if ($instance['list']['source']!=='migx') throw new InvalidArgumentException('SS028_INVALID_MIGX_SOURCE');
        if (!$instance['enabled']) return self::emptyResult();
        if (!$origin || !$helper->isPublic($origin)) return self::emptyResult('excluded_origin');
        $url=$helper->makeUrl($origin->get('id'));
        if (SchemaStudioGlobalGraph::url($url)===null || parse_url($url,PHP_URL_FRAGMENT)!==null) return self::emptyResult('invalid_identity');
        $tv=$instance['list']['value'];
        $keyField=$instance['list']['rowKey']??'MIGX_id';
        $selected=self::readRows($helper,$origin,$tv,$keyField);
        $result=self::emptyResult();
        $result['found']=$selected['found'];$result['truncated']=$selected['truncated'];
        $result['issues']=$selected['issues'];
        foreach($result['issues'] as &$issue) if(isset($issue['row'])) $issue['effect']='item_omitted';
        unset($issue);
        $type=$instance['itemType'];
        foreach($selected['rows'] as $entry) {
            $row=$entry['row'];$key=$entry['key'];
            $values=[];
            foreach($instance['properties'] as $name=>$p) {
                if ($p['enabled']) $values[$name]=property_exists($row,$p['value'])?$row->{$p['value']}:null;
            }
            $id=$url.'#migx-'.strtolower($type).'-'.hash('sha256',$tv."\0".$keyField."\0".$key);
            $built=SchemaStudioEntityBuilder::fromValues($helper,$type,$id,$values);
            foreach($built['issues'] as $issue) $result['issues'][]=['row'=>$entry['index']]+$issue+
                ($built['node']===null?['effect'=>'item_omitted']:['diagnostic_entity_id'=>$built['node']['@id']]);
            if ($built['node']!==null) {
                if ($members!==null) $members[]=['row'=>$entry['index']];
                $result['items'][]=$built['node'];
            }
        }
        $result['accepted']=count($result['items']);
        $result['excluded']=$result['found']-$result['accepted'];
        return $result;
    }
}
