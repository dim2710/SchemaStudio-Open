<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}

/** Manager-only projection of already collected findings. Never expose source values. */
final class SchemaStudioManagerDiagnostics {
    private $modx, $helper, $context, $origin, $page, $managerOrigin;
    private $items=[], $instances=[];

    public function __construct($modx, SchemaStudioResourceHelper $helper, $origin, array $page, $managerOrigin=false) {
        $this->managerOrigin=$managerOrigin;
        $this->modx=$modx; $this->helper=$helper; $this->origin=(int)$origin->get('id');
        $this->context=(string)$origin->get('context_key'); $this->page=$page;
        foreach ($page['instances']??[] as $instance) $this->instances[$instance['id']]=$instance;
    }

    private static function token($value) {
        return is_string($value)&&strlen($value)<=128&&preg_match('/^[A-Za-z0-9_.:-]+$/D',$value)?$value:null;
    }

    /** Recheck only IDs already attributed to a finding, once per resource. */
    private function item($id) {
        if (!is_int($id)||$id<=0||$id>4294967295) return null;
        if (array_key_exists($id,$this->items)) return $this->items[$id];
        $this->items[$id]=null;
        try {
            $resource=$this->helper->getResource($id);
            if (!$this->helper->isPublic($resource,$this->context)) {
                // The legacy manager can explicitly preview its own unpublished resource.
                if (!$this->managerOrigin||$id!==$this->origin||!$resource||$resource->get('deleted')
                    ||$resource->get('context_key')!==$this->context
                    ||!$resource->checkPolicy('load')||!$resource->checkPolicy('view')) return null;
                $ctx=$this->modx->getContext($this->context);
                if (!$ctx||!$ctx->checkPolicy('load')) return null;
            }
            $item=['id'=>$id];
            $name=$resource->get('pagetitle');
            if (is_string($name)&&$name!==''&&strlen($name)<=256&&preg_match('//u',$name)
                && !preg_match('/[\x00-\x1F\x7F]/',$name)&&strpos($name,'[[')===false&&strpos($name,']]')===false)
                $item['name']=$name;
            // A viewable resource is not necessarily editable. Missing policy APIs fail closed.
            if (method_exists($this->modx,'hasPermission')&&$this->modx->hasPermission('edit_document')
                && $this->modx->hasPermission('save_document')&&$resource->checkPolicy('save'))
                $item['edit_resource_id']=$id;
            return $this->items[$id]=$item;
        } catch (\Throwable $e) { return null; }
    }

    private static function mapping($p,$list=false) {
        if (!is_array($p)||(!$list&&empty($p['enabled']))) return [];
        $type=$p['source']??null;
        $allowed=$list?['children','ids','parents','tv','migx','gallery','gallery-tv']:['field','tv','row','url','gallery','manual'];
        if (!in_array($type,$allowed,true)) return [];
        $out=['source_type'=>$type];
        // A mapping key is not a resolved value. Never echo manual literals, ID lists or album IDs.
        $keys=$list?['tv','migx','gallery-tv']:['field','tv','row','gallery'];
        if (in_array($type,$keys,true)&&($key=self::token($p['value']??null))!==null) $out['source_key']=$key;
        return $out;
    }

    public function issue(array $issue) {
        $safe=[];
        foreach (['stage','reason','instance','property'] as $field)
            if (($value=self::token($issue[$field]??null))!==null) $safe[$field]=$value;
        $safe['reason']=$safe['reason']??'candidate_issue';
        // Do not infer a source row from a filtered review or tariff ordinal.
        if (($safe['stage']??null)!=='ItemList') return $safe;
        $instance=$this->instances[$safe['instance']??'']??null;
        if (!$instance||empty($instance['enabled'])) return $safe;
        $list=$instance['list']??[];
        $property=$safe['property']??null;
        $safe+=self::mapping($instance['properties'][$property]??null);
        if (!isset($safe['source_type'])) $safe+=self::mapping($list,true);
        $id=null;
        if (($list['source']??null)==='migx') {
            if (($tv=self::token($list['value']??null))!==null) $safe['source_tv']=$tv;
            $row=$issue['row']??null;
            if (is_int($row)&&$row>0&&$row<=200) $id=$this->origin;
        } elseif (in_array($list['source']??null,['children','ids','parents','tv'],true)) {
            $id=$issue['resource_id']??null;
        }
        if (($item=$this->item($id))!==null) {
            $safe['item']=$item;
            if (($list['source']??null)==='migx') $safe['row']=$row;
            else $safe['resource_id']=$id;
        }
        return $safe;
    }

    /** Existing diagnostic text remains unchanged for eligible resources. */
    public function diagnostic(array $diagnostic) {
        $c=$diagnostic['context']??[];
        if (!is_array($c)) return $diagnostic;
        $block=$this->page['blocks'][$diagnostic['block']??'']??[];
        $property=self::token($c['property']??null);
        if (isset($c['row'])&&($block['list']['source']??null)==='migx') {
            if (in_array($property,['question','answer'],true))
                $diagnostic+=self::mapping(['enabled'=>true,'source'=>'row','value'=>$block['list'][$property]??null]);
            else $diagnostic+=self::mapping($block['list'],true);
            if (($tv=self::token($block['list']['value']??null))!==null) $diagnostic['source_tv']=$tv;
        } else $diagnostic+=self::mapping($block['properties'][$property]??null);
        if (!array_key_exists('resource_id',$c)) return $diagnostic;
        $id=$c['resource_id'];
        // Exclusion metadata from the legacy preview is not a proof of eligibility.
        $excluded=isset($c['reason'])&&!isset($c['property'])&&!isset($c['row']);
        $item=$excluded?null:$this->item($id);
        if ($item===null) {
            unset($c['resource_id'],$c['row']);
            $diagnostic['context']=$c;
            $diagnostic['message']='Элемент исключён или недоступен. Проверьте источник данных.';
            return $diagnostic;
        }
        $diagnostic['item']=$item;
        if (is_int($c['row']??null)&&$c['row']>0&&$c['row']<=200&&$id===$this->origin
            &&($block['list']['source']??null)==='migx') $diagnostic['row']=$c['row'];
        return $diagnostic;
    }
}
