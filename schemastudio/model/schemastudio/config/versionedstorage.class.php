<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/templateconfig.class.php';
require_once __DIR__.'/configenvelope.class.php';
require_once __DIR__.'/globalenvelope.class.php';

/** Internal, revision-aware storage API. Not exposed to the manager or public renderer yet.
 * Callers must authorize the exact template, resource or context before invoking it. */
final class SchemaStudioVersionedStorage {
    private static function target($m,$scope,$key) {
        $prefix=$m->getOption('table_prefix');
        if (!is_string($prefix)||!preg_match('/^[A-Za-z0-9_]*$/D',$prefix)||strlen($prefix)>30
            ||!in_array($scope,['template','resource','global'],true)) throw new InvalidArgumentException('Invalid storage scope');
        if ($scope==='global') {
            if (!is_string($key)||$key===''||strtolower($key)==='mgr'||strlen($key)>100||!preg_match('//u',$key)
                ||preg_match('/[\x00-\x1F\x7F]/',$key)) throw new InvalidArgumentException('Invalid context key');
            // The extra binary predicate prevents a case-insensitive context match.
            $where='context_key=? AND BINARY context_key=BINARY ?';$args=[$key,$key];$column='context_key';
        } else {
            if (!is_int($key)||$key<0||$key>4294967295||($scope==='resource'&&$key===0))
                throw new InvalidArgumentException('Invalid storage ID');
            $column=$scope.'_id';$where=$column.'=?';$args=[$key];
        }
        return ['scope'=>$scope,'key'=>$key,'table'=>'`'.$prefix.'schemastudio_'.$scope.'_configs`',
            'column'=>$column,'where'=>$where,'args'=>$args];
    }
    private static function statement($m,$sql,array $args) {
        $s=$m->prepare($sql);
        if (!$s||!$s->execute($args)) throw new RuntimeException('Configuration storage operation failed');
        return $s;
    }
    private static function snapshot($m,array $t) {
        $s=self::statement($m,'SELECT id, enabled, config_json FROM '.$t['table'].' WHERE '.$t['where'].' LIMIT 1',$t['args']);
        $r=$s->fetch(PDO::FETCH_ASSOC);
        if ($r===false) return null;
        if (!is_array($r)||!isset($r['id'],$r['enabled'],$r['config_json'])
            ||(!is_int($r['id'])&&!is_string($r['id']))||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$r['id'])
            ||(float)$r['id']>4294967295||!in_array($r['enabled'],[0,1,'0','1'],true)
            ||!is_string($r['config_json'])||strlen($r['config_json'])>262144)
            throw new InvalidArgumentException('SS028: stored configuration is protected');
        return ['id'=>(string)$r['id'],'enabled'=>(int)$r['enabled'],'config_json'=>$r['config_json']];
    }
    private static function revision(array $t,?array $r) {
        // A content revision, not an authorization credential. Bind to scope and physical row ID.
        return hash('sha256',serialize(['SS028-revision-v1',$t['table'],$t['key'],$r]));
    }
    private static function result(array $t,?array $r) {
        $legacy=false;
        if ($r===null) $c=$t['scope']==='global'?SchemaStudioGlobalConfig::defaults():null;
        elseif ($t['scope']==='global') $c=SchemaStudioGlobalEnvelope::decode($r['config_json']);
        else {
            $c=json_decode($r['config_json'],true,32);
            if (json_last_error()!==JSON_ERROR_NONE||!is_array($c)) throw new InvalidArgumentException('Invalid stored page configuration');
            if (!array_key_exists('version',$c)||$c['version']==='1.0') {
                // Expose old data intact; migration is a distinct, explicit manager action.
                if (!isset($c['blocks'])||!is_array($c['blocks'])||array_key_exists('instances',$c)||array_key_exists('extension',$c))
                    throw new InvalidArgumentException('Invalid legacy page configuration');
                $legacy=true;
            } else $c=SchemaStudioConfigEnvelope::decode($r['config_json']);
        }
        if ($r!==null) $c['enabled']=(bool)$r['enabled']&&(!isset($c['enabled'])||(bool)$c['enabled']);
        return ['exists'=>$r!==null,'legacy'=>$legacy,'config'=>$c,'revision'=>self::revision($t,$r)];
    }
    private static function requireRevision(array $t,?array $r,$expected) {
        if (!is_string($expected)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!hash_equals(self::revision($t,$r),$expected))
            throw new RuntimeException('SS028: configuration revision conflict');
    }
    private static function predicate(array $t) {
        return $t['where'].' AND id=? AND enabled=? AND BINARY config_json=BINARY ?';
    }
    private static function predicateArgs(array $t,array $r) {
        return array_merge($t['args'],[$r['id'],$r['enabled'],$r['config_json']]);
    }
    public static function read($m,$scope,$key) {
        $t=self::target($m,$scope,$key);
        return self::result($t,self::snapshot($m,$t));
    }
    public static function save($m,$scope,$key,$config,$expectedRevision,bool $replaceLegacy=false) {
        $t=self::target($m,$scope,$key);
        $global=$scope==='global';
        $c=$global?SchemaStudioGlobalEnvelope::validate($config):SchemaStudioConfigEnvelope::validate($config);
        $json=$global?SchemaStudioGlobalEnvelope::encode($c):SchemaStudioConfigEnvelope::encode($c);
        $enabled=(int)$c['enabled'];$old=self::snapshot($m,$t);
        self::requireRevision($t,$old,$expectedRevision);
        $previous=self::result($t,$old);
        if ($replaceLegacy) {
            // Deliberate replacement of a legacy resource override, not a conversion
            // of its mappings. The caller must obtain explicit user confirmation.
            if (!$previous['legacy']||$scope!=='resource'||$c['version']!=='2.0')
                throw new InvalidArgumentException('SS028: explicit replacement requires a legacy resource');
        } elseif ($previous['legacy']) throw new InvalidArgumentException('SS028: explicit legacy migration required');
        if ($old!==null) {
            $v=$previous['config']['version']??null;
            if (($v==='2.1'&&$c['version']!=='2.1')||($v==='1.1'&&$c['version']!=='1.1'))
                throw new InvalidArgumentException('SS028: configuration downgrade refused');
            if ($old['enabled']===$enabled&&$old['config_json']===$json) return $previous;
        }
        if ($old===null) {
            // A duplicate logical key is an error, never an upsert.
            if ($global) {
                $uid=(int)$m->user->get('id');
                self::statement($m,'INSERT INTO '.$t['table'].' (context_key,enabled,config_json,createdon,createdby,editedon,editedby) VALUES (?,?,?,NOW(),?,NOW(),?)',[$key,$enabled,$json,$uid,$uid]);
            } else self::statement($m,'INSERT INTO '.$t['table'].' ('.$t['column'].',enabled,config_json,createdon,editedon) VALUES (?,?,?,NOW(),NOW())',[$key,$enabled,$json]);
        } else {
            $set='enabled=?,config_json=?,editedon=NOW()';$args=[$enabled,$json];
            if ($global) {$set.=',editedby=?';$args[]=(int)$m->user->get('id');}
            $s=self::statement($m,'UPDATE '.$t['table'].' SET '.$set.' WHERE '.self::predicate($t),array_merge($args,self::predicateArgs($t,$old)));
            if ($s->rowCount()!==1) throw new RuntimeException('SS028: configuration changed concurrently');
        }
        $r=self::snapshot($m,$t);
        if ($r===null||$r['enabled']!==$enabled||$r['config_json']!==$json||($old!==null&&$r['id']!==$old['id']))
            throw new RuntimeException('Configuration readback mismatch');
        return self::result($t,$r);
    }
    public static function resetResource($m,$key,$expectedRevision) {
        $t=self::target($m,'resource',$key);$r=self::snapshot($m,$t);
        self::requireRevision($t,$r,$expectedRevision);
        self::result($t,$r); // Never delete an unsupported or damaged configuration.
        if ($r!==null) {
            $s=self::statement($m,'DELETE FROM '.$t['table'].' WHERE '.self::predicate($t),self::predicateArgs($t,$r));
            if ($s->rowCount()!==1) throw new RuntimeException('SS028: configuration changed concurrently');
            if (self::snapshot($m,$t)!==null) throw new RuntimeException('Configuration changed after reset');
        }
        return self::result($t,null);
    }
}
