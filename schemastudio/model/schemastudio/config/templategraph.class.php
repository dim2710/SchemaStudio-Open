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


/** Build v2 without mutating or implicitly filling legacy fields. */
require_once dirname(__DIR__).'/price.class.php';
require_once dirname(__DIR__).'/helpers/resourcelistsource.class.php';

class SchemaStudioTemplateGraph {
    private $_modx,$_helper,$_diagnostics,$_preview,$_managerDiagnostics,$_values=array();
    public function __construct($modx,$helper,$diagnostics,$preview=false,$managerDiagnostics=false) {$this->_modx=$modx;$this->_helper=$helper;$this->_diagnostics=$diagnostics;$this->_preview=$preview;$this->_managerDiagnostics=$preview||$managerDiagnostics;}
    private function _value($r,$p,$kind,&$reason=null) {
        $reason='empty';
        if (empty($p['enabled']))return null;
        $tariff=in_array($kind,['price','currency','unit','quantity'],true);
        switch ($p['source']) {case 'url':$v=$this->_helper->makeUrl($r->get('id'));break;case 'field':$v=$r->get($p['value']);break;case 'tv':$v=$this->_helper->tvValue($r,$p['value'],$kind==='url');break;case 'manual':$v=$p['value'];break;default:return null;}
        if ($tariff) {
            if (!is_string($v)&&!is_int($v)&&!is_float($v)) {$reason='invalid';return null;}
            $v=(string)$v;
            if (strlen($v)>256||preg_match('//u',$v)!==1||preg_match('/[\x00-\x1f\x7f]/',$v)) {$reason='invalid';return null;}
            if (trim($v)==='')return null;
            return $v;
        }
        if (is_scalar($v)&&strlen((string)$v)>65536) {$reason='invalid';return null;}if (!is_scalar($v)) {if ($v!==null)$reason='invalid';return null;}$v=trim((string)$v);if ($v==='')return null;$reason='invalid';
        if ($kind==='url') {
            $v=$this->_helper->normalizeUrl($v);return $v!==''?$v:null;
        }
        $v=$this->_helper->cleanText($v);if ($v==='') {$reason='empty';return null;}
        if ($kind==='price'||$kind==='currency')return $v;
        if ($kind==='date') {if (ctype_digit($v)&& (int)$v>0)return gmdate('c',(int)$v);if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ].*)?$/D',$v))return null;$ts=strtotime($v);return $ts!==false?date('c',$ts):null;}
        return $v;
    }
    private function _props($r,$b,$def,$name,$keys=null) {
        $out=array();$findings=array();
        $member=$this->_managerDiagnostics&&in_array($name,['RelatedServices','CompanyServices','FAQPage'],true);
        foreach ($def['properties'] as $k=>$d) {
            if ($keys!==null&&!in_array($k,$keys,true))continue;
            if (in_array($k,array('offers.priceCurrency','offers.unitCode','offers.quantity'),true)&&empty($b['properties']['offers.price']['enabled']))continue;
            $p=isset($b['properties'][$k])?$b['properties'][$k]:array();$v=$this->_value($r,$p,$d['kind'],$reason);
            if (!empty($p['enabled'])) $this->_values[$name][$k]=$v;
            if ($v===null) {
                if (!empty($d['required'])) $findings[]=[$k,'error',$k.': отсутствует обязательное значение.',$reason];
                elseif (!empty($p['enabled'])) {
                    if ($reason==='invalid') $findings[]=[$k,'warning',$k.': значение не соответствует формату; свойство пропущено.',$reason];
                    else $findings[]=[$k,'info',$k.': нет данных; свойство пропущено.',$reason];
                }
            }
            if ($v!==null||($reason==='invalid'&&strpos($k,'offers.')===0)) $out[$k]=$v;
        }
        // Resolve once, then classify. Never infer absence of currency/unit/quantity
        // from an empty separate mapping: the inline price may provide that term.
        $omitted=$name==='FAQPage'?(!isset($out['question'],$out['answer'])):!isset($out['name']);
        foreach ($findings as $finding) {
            list($k,$level,$message,$reason)=$finding;
            $context=['resource_id'=>(int)$r->get('id'),'property'=>$k];
            if ($member&&$k!=='listName') {
                $context['effect']=$omitted?'item_omitted':(strpos($k,'offers.')===0&&$k!=='offers.price'?'mapping_omitted':'property_omitted');
                if ($level!=='error') $message=$k.($reason==='invalid'?': значение источника не соответствует формату.':': нет данных в настроенном источнике.');
            }
            $this->_diagnostics->{$level}($name,$message,$context);
        }
        return $out;
    }
    /** Resource-backed lists use the shared public eligibility selector. */
    private function _items($r,$list,$name) {
        $source=$list['source'];
        $selection=SchemaStudioResourceListSource::select($this->_helper,$r,$list,$this->_preview);
        if ($selection['truncated'])$this->_diagnostics->warning($name,'Список ограничен бюджетом 200 кандидатов; часть ресурсов не проверена.');
        $reasons=['duplicate'=>'дубликат','missing'=>'ресурс не найден','deleted'=>'удалён','unpublished'=>'не опубликован','denied'=>'нет публичного доступа','self'=>'текущий ресурс','context'=>'другой контекст','limit'=>'лимит 200 элементов'];
        foreach ($selection['exclusions'] as $entry) {
            $id=$entry['id'];$reason=$reasons[$entry['reason']];
            $this->_diagnostics->info($name,'Ресурс #'.$id.' исключён: '.$reason.'.',array('resource_id'=>$id,'reason'=>$reason));
        }
        $labels=array('children'=>'дочерние ресурсы','tv'=>'TV со списком ID','ids'=>'ID ресурсов','parents'=>'родительские разделы');
        $this->_diagnostics->info($name,'Источник: '.($labels[$source]??$source).($this->_preview&&$list['value']!==''?' ('.$list['value'].')':'').'. Найдено: '.$selection['found'].', доступно: '.$selection['accepted'].', исключено: '.$selection['excluded'].'.',array('source'=>$source,'found'=>$selection['found'],'accepted'=>$selection['accepted'],'excluded'=>$selection['excluded']));
        return $selection['items'];
    }
    private function _service($r,$p,$name,$b) {if (!isset($p['name']))return null;$node=array('@type'=>'Service','@id'=>$this->_helper->makeUrl($r->get('id')).'#service');foreach ($p as $k=>$v)if (strpos($k,'offers.')!==0&&$k!=='listName')$node[$k]=$v;if (array_key_exists('offers.price',$p)) {$conflict=null;$invalid=false;foreach (['offers.price','offers.priceCurrency','offers.unitCode','offers.quantity'] as $key) {if (array_key_exists($key,$p)&&$p[$key]===null)$invalid=true;}$offer=$invalid?null:SchemaStudioPrice::offer($p['offers.price'],$p['offers.priceCurrency']??'',$p['offers.unitCode']??'',$p['offers.quantity']??'','',$conflict);if ($offer!==null)$node['offers']=$offer;else {
            $message='offers.price: цена пропущена — некорректная или конфликтующая стоимость.';
            if ($this->_preview&&$conflict!==null) {
                $keys=['currency'=>'offers.priceCurrency','unit'=>'offers.unitCode','quantity'=>'offers.quantity'];
                $labels=['currency'=>'валюты','unit'=>'единицы измерения','quantity'=>'количества'];
                $source=function($key)use($b) {$p=$b['properties'][$key];return $p['source']==='manual'?'ручное значение':$p['source'].' '.$p['value'];};
                $k=$conflict['property'];
                $message='Ресурс #'.(int)$r->get('id').': конфликт '.$labels[$k].': '.$source('offers.price').' ('.$conflict['inline'].') / '.$source($keys[$k]).' ('.$conflict['separate'].'). Цена исключена из JSON-LD.';
            }
            $context=['resource_id'=>(int)$r->get('id')];
            if ($this->_managerDiagnostics) {
                $context+=['property'=>'offers.price','effect'=>'property_omitted','price_group'=>true];
                if ($conflict!==null) $context['price_conflict']=$conflict['property'];
            }
            $this->_diagnostics->warning($name,$message,$context);
        }}return $node;}
    private function _checkLinks($graph,$url) {
        $defined=array();$refs=array();
        $walk=function($node)use(&$walk,&$defined,&$refs) {if (!is_array($node))return;if (isset($node['@id'])&&is_string($node['@id'])) {if (count($node)===1)$refs[]=$node['@id'];else $defined[$node['@id']]=true;}foreach ($node as $value)if (is_array($value))$walk($value);};
        $walk($graph);foreach (array_unique($refs) as $ref)if (strpos($ref,$url.'#')===0&&!isset($defined[$ref]))$this->_diagnostics->warning('General','Ссылка на отсутствующую сущность: '.$ref);
    }
    public function build($r,$config) {$graph=array();$original=$config;if (!is_array($original)||!isset($original['blocks'])||!is_array($original['blocks']))throw new InvalidArgumentException('Некорректная конфигурация.');$envelope=$original;$envelope['blocks']=array();$config=SchemaStudioTemplateConfig::validate($envelope);if (!$config['enabled']) {$this->_diagnostics->info('General','Микроразметка отключена в конфигурации.');return array('graph'=>array(),'values'=>array());}$defs=SchemaStudioTemplateConfig::manifest();$unknown=false;foreach ($original['blocks'] as $key=>$block) {if (!isset($defs[$key])) {$unknown=true;continue;}try {$one=$envelope;$one['blocks']=array($key=>$block);$valid=SchemaStudioTemplateConfig::validate($one);$config['blocks'][$key]=$valid['blocks'][$key];} catch (InvalidArgumentException $e) {$this->_diagnostics->warning($key,'Некорректный блок конфигурации пропущен.');}}if ($unknown)$this->_diagnostics->warning('General','Неизвестные блоки конфигурации пропущены.');$url=$this->_helper->makeUrl($r->get('id'));
        foreach ($config['blocks'] as $name=>$b) {if (!$b['enabled']) {$this->_diagnostics->info($name,'Блок отключён.',array('status'=>'disabled'));continue;}$d=$defs[$name];$node=null;
            if ($name==='WebPage'||$name==='ServicePage') {$p=$this->_props($r,$b,$d,$name);if ($name==='WebPage'&&isset($p['name']))$node=array_merge(array('@type'=>'WebPage','@id'=>$url.'#webpage'),$p);if ($name==='ServicePage') {$node=$this->_service($r,$p,$name,$b);}} elseif ($name==='Breadcrumbs') {$chain=array();$seen=array();$cur=$r;while ($cur&&count($chain)<100) {$id=(int)$cur->get('id');if (isset($seen[$id])) {$chain=array();break;}$seen[$id]=true;if (!$this->_helper->isPublic($cur,$r->get('context_key'))&&!($this->_preview&&$id===(int)$r->get('id'))) {$chain=array();break;}array_unshift($chain,$cur);$parent=(int)$cur->get('parent');if ($parent<=0) {$cur=null;break;}$cur=$this->_helper->getResource($parent);if (!$cur) {$chain=array();break;}}if ($cur)$chain=array();$items=array();foreach ($chain as $c) {$p=$this->_props($c,$b,$d,$name);if (!isset($p['name'],$p['item'])) {$items=array();break;}$items[]=array('@type'=>'ListItem','position'=>count($items)+1,'name'=>$p['name'],'item'=>$p['item']);}if (count($items)<2)$this->_diagnostics->warning($name,'Для цепочки нужно не менее двух корректных пунктов.');if (count($items)>=2)$node=array('@type'=>'BreadcrumbList','@id'=>$url.'#breadcrumbs','itemListElement'=>$items);} elseif ($name==='FAQPage') {$items=array();$itemOrigins=array();$list=$b['list'];if ($list['source']==='migx') {$raw=$this->_helper->tvValue($r,$list['value']);$rows=is_string($raw)&&strlen($raw)<=SchemaStudioResourceHelper::MAX_FAQ_BYTES&&substr(ltrim($raw),0,1)==='['?json_decode($raw,true,32):null;if (!is_array($rows)&&$raw!==null&&$raw!=='')$this->_diagnostics->warning($name,'TV FAQ не содержит корректный JSON-массив.');$this->_diagnostics->info($name,'Источник: JSON TV. Строк получено: '.(is_array($rows)?count($rows):0).'.',array('source'=>'migx','found'=>is_array($rows)?count($rows):0));if (is_array($rows)&&count($rows)>200)$this->_diagnostics->warning($name,'FAQ ограничен 200 строками.');if (is_array($rows))foreach (array_slice($rows,0,200) as $idx=>$row) {if (!is_array($row)) {$this->_diagnostics->warning($name,'Строка FAQ пропущена: некорректная структура JSON.',array('resource_id'=>(int)$r->get('id'),'row'=>$idx+1,'reason'=>'invalid_row')+($this->_managerDiagnostics?['effect'=>'item_omitted']:[]));continue;}$p=array();foreach (array('question','answer') as $k) {if (!empty($b['properties'][$k]['enabled'])&&isset($row[$list[$k]])&&is_scalar($row[$list[$k]]))$p[$k]=$this->_helper->cleanText($row[$list[$k]]);}if (isset($p['question'],$p['answer'])&&$p['question']!==''&&$p['answer']!==''){$items[]=$p;$itemOrigins[]=['resource_id'=>(int)$r->get('id'),'row'=>$idx+1];}else foreach (array('question','answer') as $missing) {if (!isset($p[$missing])||$p[$missing]==='')$this->_diagnostics->warning($name,'Строка FAQ пропущена: отсутствует обязательный вопрос или ответ.',array('resource_id'=>(int)$r->get('id'),'row'=>$idx+1,'property'=>$missing)+($this->_managerDiagnostics?['effect'=>'item_omitted']:[]));}}} else foreach ($this->_items($r,$list,$name) as $item) {$items[]=$this->_props($item,$b,$d,$name);$itemOrigins[]=['resource_id'=>(int)$item->get('id')];}$entities=array();$seen=array();foreach ($items as $idx=>$p) {if (!isset($p['question'],$p['answer']))continue;if (isset($seen[$p['question']])) {if ($this->_managerDiagnostics) $this->_diagnostics->warning($name,'Повторяющийся вопрос FAQ исключён.', $itemOrigins[$idx]+['property'=>'question','effect'=>'item_omitted']);continue;}$seen[$p['question']]=true;$entities[]=array('@type'=>'Question','name'=>$p['question'],'acceptedAnswer'=>array('@type'=>'Answer','text'=>$p['answer']));}if ($entities)$node=array('@type'=>'FAQPage','@id'=>$url.'#faq','mainEntity'=>$entities);} else {$p=$this->_props($r,$b,$d,$name,array('listName'));$items=array();foreach ($this->_items($r,$b['list'],$name) as $item) {$s=$this->_service($item,$this->_props($item,$b,$d,$name,array_diff(array_keys($d['properties']),array('listName'))),$name,$b);if (!$s) {if ($this->_preview)$this->_diagnostics->warning($name,'Ресурс #'.$item->get('id').' пропущен: нет названия.',array('resource_id'=>(int)$item->get('id')));continue;}if ($name==='CompanyServices') {$offer=isset($s['offers'])?$s['offers']:array('@type'=>'Offer');unset($s['offers']);$offer['itemOffered']=$s;$items[]=$offer;} else $items[]=array('@type'=>'ListItem','position'=>count($items)+1,'item'=>$s);}if ($items) {$node=array('@type'=>$d['type'],'@id'=>$url.($name==='CompanyServices'?'#company-services':'#related-services'),'itemListElement'=>$items);if (isset($p['listName']))$node['name']=$p['listName'];}}
            if ($node) {$graph[$name]=$node;$count=isset($node['itemListElement'])?count($node['itemListElement']):($name==='FAQPage'?count($node['mainEntity']):null);$this->_diagnostics->success($name,'Блок сформирован.'.($count!==null?' Элементов: '.$count.'.':''),array('status'=>'generated','count'=>$count));} else $this->_diagnostics->info($name,'Блок пропущен: недостаточно данных.',array('status'=>'skipped'));
        }
        if (isset($graph['WebPage'])) {
            $target=isset($config['mainEntity'])?$config['mainEntity']:'auto';if ($target==='auto')$target='ServicePage';
            if (isset($graph[$target]))$graph['WebPage']['mainEntity']=array('@id'=>$graph[$target]['@id']);
            elseif (!in_array(isset($config['mainEntity'])?$config['mainEntity']:'auto',array('auto','none'),true))$this->_diagnostics->warning('WebPage','Основная сущность не сформирована: ссылка пропущена.');
            if (isset($graph['Breadcrumbs']))$graph['WebPage']['breadcrumb']=array('@id'=>$graph['Breadcrumbs']['@id']);
        }
        $this->_checkLinks($graph,$url);
        if (!$graph)$this->_diagnostics->warning('General','Граф пуст: нет активных блоков с достаточными данными.');
        return array('graph'=>array_values($graph),'values'=>$this->_values);
    }
}
