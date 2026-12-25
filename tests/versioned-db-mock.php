<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
// Test production API against a deterministic, isolated SQL statement double.
// This does not substitute for native InnoDB execution.
final class VersionedDb {
    public $rows=['template'=>[],'resource'=>[],'global'=>[]],$beforeWrite=null,$nextId=1,$writes=0,$user;
    function __construct() {$this->user=new class {function get($key){return 1;}};}
    function getOption($name) {return 'modx_';}
    function prepare($sql) {return new VersionedStatement($this,$sql);}
}
final class VersionedStatement {
    private $db,$sql,$row=false,$count=0;
    function __construct($db,$sql) {$this->db=$db;$this->sql=$sql;}
    function execute($a) {
        if (!preg_match('/(?:FROM|INTO|UPDATE) `modx_schemastudio_(resource|template|global)_configs`/',$this->sql,$m))
            throw new LogicException('Unexpected SQL table');
        $scope=$m[1];$global=$scope==='global';$rows=&$this->db->rows[$scope];$op=strtok($this->sql,' ');
        if ($global&&$op!=='INSERT'&&strpos($this->sql,'context_key=? AND BINARY context_key=BINARY ?')===false)
            throw new LogicException('Missing exact context predicate');
        if ($op==='SELECT') {
            if (count($a)!==($global?2:1)||($global&&$a[0]!==$a[1])) throw new LogicException('Invalid SELECT arguments');
            $this->row=$rows[$a[0]]??false;return true;
        }
        if ($this->db->beforeWrite!==null) {$fn=$this->db->beforeWrite;$this->db->beforeWrite=null;$fn($this->db);}
        ++$this->db->writes;
        if ($op==='INSERT') {
            if (strpos($this->sql,'ON DUPLICATE')!==false||count($a)!==($global?5:3)) throw new LogicException('Unexpected INSERT');
            if (isset($rows[$a[0]])) return false;
            $rows[$a[0]]=['id'=>(string)$this->db->nextId++,'enabled'=>$a[1],'config_json'=>$a[2]];$this->count=1;return true;
        }
        if (strpos($this->sql,'AND id=? AND enabled=? AND BINARY config_json=BINARY ?')===false)
            throw new LogicException('Missing CAS predicate');
        if ($op==='UPDATE') {
            if ($global) {[$enabled,$json,$uid,$key,$key2,$id,$oldEnabled,$oldJson]=$a;if($key!==$key2)throw new LogicException('Context mismatch');}
            else {[$enabled,$json,$key,$id,$oldEnabled,$oldJson]=$a;}
        } elseif ($op==='DELETE'&&!$global) {[$key,$id,$oldEnabled,$oldJson]=$a;}
        else throw new LogicException('Unexpected operation');
        if (!isset($rows[$key])||$rows[$key]!==['id'=>$id,'enabled'=>$oldEnabled,'config_json'=>$oldJson]) return true;
        if ($op==='UPDATE') $rows[$key]=['id'=>$id,'enabled'=>$enabled,'config_json'=>$json];
        else unset($rows[$key]);
        $this->count=1;return true;
    }
    function fetch($mode) {return $this->row;}
    function rowCount() {return $this->count;}
}
