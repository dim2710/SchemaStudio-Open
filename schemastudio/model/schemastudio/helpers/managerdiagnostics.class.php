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
        if (($safe['stage']??null)==='Review'&&$safe['reason']==='invalid_authoritative_aggregate') return $this->aggregateIssue($issue,$safe);
        if (in_array($safe['stage']??null,['Service','Review'],true)) return $this->extendedIssue($issue,$safe);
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
        } elseif (in_array($list['source']??null,['gallery','gallery-tv'],true)) {
            // Never interpret a rejected reader row, raw album ID or resource ID as a Gallery member.
            $gallery=$issue['diagnostic_gallery_member']??null;
            $galleryId=is_array($gallery)?($gallery['item_id']??null):null;
            if (($instance['itemType']??null)==='ImageObject'&&is_array($gallery)&&($gallery['origin_id']??null)===$this->origin&&
                is_int($galleryId)&&$galleryId>0&&$galleryId<=4294967295) {
                $id=$this->origin;
                if ($list['source']==='gallery-tv'&&($tv=self::token($list['value']??null))!==null) $safe['source_tv']=$tv;
            }
        } elseif (in_array($list['source']??null,['children','ids','parents','tv'],true)) {
            $id=$issue['resource_id']??null;
        }
        if (($item=$this->item($id))!==null) {
            $safe['item']=$item;
            if (($list['source']??null)==='migx') $safe['row']=$row;
            elseif (in_array($list['source']??null,['gallery','gallery-tv'],true)) $safe['gallery_item_id']=$galleryId;
            else $safe['resource_id']=$id;
            if (in_array($issue['effect']??null,['item_omitted','property_omitted','property_partial','mapping_omitted'],true)) $safe['effect']=$issue['effect'];
        }
        return $safe;
    }

    /** Authoritative aggregate findings have the origin as their source, not a review member. */
    private function aggregateIssue(array $issue,array $safe) {
        unset($safe['property']);
        $member=$issue['diagnostic_member']??null;
        if (!is_array($member)||($member['kind']??null)!=='aggregate'||($member['resource_id']??null)!==$this->origin) return $safe;
        $subject=self::token($issue['review_subject']??null);$aggregate=null;
        foreach($this->page['extension']['reviews']??[] as $r) {
            if (($r['subject']??null)===$subject&&!empty($r['config']['enabled'])&&($r['config']['aggregate']['mode']??null)==='authoritative') {
                $aggregate=$r['config']['aggregate'];break;
            }
        }
        if ($aggregate===null||($item=$this->item($this->origin))===null) return $safe;
        $safe['item']=$item;$safe['review_subject']=$subject;$safe['effect']='aggregate_omitted';
        $property=$issue['property']??null;
        if (in_array($property,['ratingValue','worstRating','bestRating','ratingCount','reviewCount'],true)) {
            $safe['property']=$property;
            $safe+=self::mapping($aggregate['properties'][$property]??null);
        }
        return $safe;
    }

    /** Only consume adapter-produced member provenance; never interpret generic ordinals. */
    private function extendedIssue(array $issue,array $safe) {
        $member=$issue['diagnostic_member']??null;
        $reason=$safe['reason'];$stage=$safe['stage'];$extension=$this->page['extension']??[];
        $card=null;$list=null;$kind=is_array($member)?($member['kind']??null):null;
        if ($stage==='Service') {
            $pricing=$extension['servicePricing']??null;
            if (!is_array($pricing)) return $safe;
            if ($kind==='ordinary'&&($pricing['mode']??null)==='ordinary') $card=$pricing['ordinary'];
            elseif (($pricing['mode']??null)==='tariffs') {
                $t=$pricing['tariffs'];
                if ($kind==='slot'&&$t['source']==='slots') {
                    foreach($t['slots'] as $slot) if($slot['enabled']&&$slot['key']===($member['slot']??null)) {
                        $card=$slot['card'];break;
                    }
                } elseif ($kind==='resource'&&$t['source']==='resources') {$card=$t['resources']['card'];$list=$t['resources']['list'];}
                elseif ($kind==='migx'&&$t['source']==='migx') {$card=$t['migx']['card'];$list=$t['migx']['list'];}
            }
            $partial=['invalid_previous_price'=>'previousPrice','invalid_name'=>'name','invalid_description'=>'description'];
            $excluded=['invalid_price_mode','invalid_price','price_precision','range_terms_conflict','inverted_range','invalid_validity','inverted_validity','expired_offer','future_offer','invalid_row','invalid_row_key','duplicate_row_key'];
            if (isset($partial[$reason])) {$safe['effect']='property_omitted';$safe['property']=$partial[$reason];}
            elseif (in_array($reason,$excluded,true)) {$safe['effect']='item_omitted';if($reason==='invalid_price_mode')$safe['property']='mode';}
        } else {
            $subject=self::token($issue['review_subject']??null);
            $review=null;
            foreach($extension['reviews']??[] as $r) if(($r['subject']??null)===$subject&&!empty($r['config']['enabled'])) {$review=$r['config'];break;}
            if (!$review) return $safe;
            $safe['review_subject']=$subject;
            $list=$review['list'];
            if ($list!==null&&(($kind==='migx'&&$list['source']==='migx')||($kind==='resource'&&in_array($list['source'],['children','ids','parents','tv'],true))))
                $card=['properties'=>$review['properties']];
            if ($reason==='invalid_review_date') {$safe['effect']='property_omitted';$safe['property']='datePublished';}
            elseif(in_array($reason,['invalid_review_values','invalid_or_duplicate_review','review_identity_collision','invalid_row','invalid_row_key','duplicate_row_key'],true)) $safe['effect']='item_omitted';
        }
        // An unavailable or unconfirmed source remains a general finding without identity.
        if ($card===null||!is_array($member)) return $safe;
        $id=$member['resource_id']??null;$row=$member['row']??null;
        if (in_array($kind,['ordinary','slot','migx'],true)&&$id!==$this->origin) return $safe;
        if ($kind==='migx'&&(!is_int($row)||$row<1||$row>200)) return $safe;
        if (($item=$this->item($id))===null) return $safe;
        $safe['item']=$item;
        if ($kind==='slot'&&($slot=self::token($member['slot']??null))!==null) $safe['slot']=$slot;
        if ($kind==='resource') $safe['resource_id']=$id;
        if ($kind==='migx') {$safe['row']=$row;if(($tv=self::token($list['value']??null))!==null)$safe['source_tv']=$tv;}
        $safe+=self::mapping($card['properties'][$safe['property']??'']??null);
        if (!isset($safe['source_type'])) $safe+=self::mapping($list,true);
        return $safe;
    }

    /** Existing diagnostic text remains unchanged for eligible resources. */
    public function diagnostic(array $diagnostic) {
        $c=$diagnostic['context']??[];
        if (!is_array($c)) return $diagnostic;
        $block=$this->page['blocks'][$diagnostic['block']??'']??[];
        $property=self::token($c['property']??null);
        $effect=$c['effect']??null;$priceGroup=($c['price_group']??null)===true&&$property==='offers.price';
        $conflict=$c['price_conflict']??null;
        unset($c['effect'],$c['price_group'],$c['price_conflict']);
        $diagnostic['context']=$c;
        // Do not echo literal configured ID lists or raw conflict values in manager findings.
        if (in_array($diagnostic['block']??null,['RelatedServices','CompanyServices','FAQPage'],true)&&
            in_array($c['source']??null,['children','ids','parents','tv'],true)&&
            is_int($c['found']??null)&&is_int($c['accepted']??null)&&is_int($c['excluded']??null)) {
            $diagnostic['message']='Найдено: '.$c['found'].', доступно: '.$c['accepted'].', исключено источником: '.$c['excluded'].'.';
            $diagnostic+=self::mapping($block['list']??null,true);
        }
        if ($priceGroup) {
            $labels=['currency'=>'валюты','unit'=>'единицы измерения','quantity'=>'количества'];
            $diagnostic['message']='Цена пропущена: '.(is_string($conflict)&&isset($labels[$conflict])?'конфликт '.$labels[$conflict].'. ':'некорректные или конфликтующие условия. ').'Проверьте источники цены, валюты, единицы и количества.';
        }
        if (isset($c['row'])&&($block['list']['source']??null)==='migx') {
            if (in_array($property,['question','answer'],true))
                $diagnostic+=self::mapping(['enabled'=>true,'source'=>'row','value'=>$block['list'][$property]??null]);
            else $diagnostic+=self::mapping($block['list'],true);
            if (($tv=self::token($block['list']['value']??null))!==null) $diagnostic['source_tv']=$tv;
        } elseif (!$priceGroup) $diagnostic+=self::mapping($block['properties'][$property]??null);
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
        if (in_array($effect,['item_omitted','property_omitted','mapping_omitted'],true)) $diagnostic['effect']=$effect;
        if (is_int($c['row']??null)&&$c['row']>0&&$c['row']<=200&&$id===$this->origin
            &&($block['list']['source']??null)==='migx') $diagnostic['row']=$c['row'];
        return $diagnostic;
    }
}
