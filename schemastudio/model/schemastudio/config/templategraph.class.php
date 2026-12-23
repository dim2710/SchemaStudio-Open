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

class SchemaStudioTemplateGraph {
    private $_modx,$_helper,$_diagnostics,$_preview,$_values=array();
    public function __construct($modx,$helper,$diagnostics,$preview=false) {$this->_modx=$modx;$this->_helper=$helper;$this->_diagnostics=$diagnostics;$this->_preview=$preview;}
    private function _value($r,$p,$kind,&$reason=null) {
        $reason='empty';
        if (empty($p['enabled']))return null;
        $tariff=in_array($kind,['price','currency','unit','quantity'],true);
        switch ($p['source']) {case 'url':$v=$this->_helper->makeUrl($r->get('id'));break;case 'field':$v=$r->get($p['value']);break;case 'tv':$v=$this->_helper->tvValue($r,$p['value']);break;case 'manual':$v=$p['value'];break;default:return null;}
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
    private function _props($r,$b,$def,$name,$keys=null) {$out=array();foreach ($def['properties'] as $k=>$d) {if ($keys!==null&&!in_array($k,$keys,true))continue;if (in_array($k,array('offers.priceCurrency','offers.unitCode','offers.quantity'),true)&&empty($b['properties']['offers.price']['enabled']))continue;$p=isset($b['properties'][$k])?$b['properties'][$k]:array();$v=$this->_value($r,$p,$d['kind'],$reason);if (!empty($p['enabled'])) {$this->_values[$name][$k]=$v;}if ($v===null) {if (!empty($d['required']))$this->_diagnostics->error($name,$k.': отсутствует обязательное значение.');elseif (!empty($p['enabled'])) {if ($reason==='invalid')$this->_diagnostics->warning($name,$k.': значение не соответствует формату; свойство пропущено.',array('resource_id'=>(int)$r->get('id'),'property'=>$k));else $this->_diagnostics->info($name,$k.': нет данных; свойство пропущено.',array('resource_id'=>(int)$r->get('id'),'property'=>$k));}}if ($v!==null||($reason==='invalid'&&strpos($k,'offers.')===0))$out[$k]=$v;}return $out;}
    /** Keep source order; never include private, unpublished, deleted or cross-context entries. */
    private function _items($r,$list,$name) {
        $source=$list['source'];$ids=array();$parents=array();$truncated=false;
        if ($source==='children')$parents=array((int)$r->get('id'));
        elseif ($source==='tv')$ids=$this->_helper->parseIds($this->_helper->tvValue($r,$list['value']),$truncated);
        elseif ($source==='ids')$ids=$this->_helper->parseIds($list['value'],$truncated);
        elseif ($source==='parents')$parents=$this->_helper->parseIds($list['value'],$truncated);
        $candidates=$this->_helper->candidateResources($ids,$parents,$r->get('context_key'),$truncated);
        if ($truncated)$this->_diagnostics->warning($name,'Список ограничен бюджетом 200 кандидатов; часть ресурсов не проверена.');
        $out=array();$seen=array();$excluded=0;
        foreach ($candidates as $candidate) {list($id,$item)=$candidate;$reason=null;
            if (isset($seen[$id]))$reason='дубликат';
            elseif (!$item)$reason='ресурс не найден';
            elseif ((int)$item->get('deleted'))$reason='удалён';
            elseif (!(int)$item->get('published'))$reason='не опубликован';
            elseif (!$this->_helper->isPublic($item))$reason='нет публичного доступа';
            elseif ($id===(int)$r->get('id'))$reason='текущий ресурс';
            elseif ($item->get('context_key')!==$r->get('context_key'))$reason='другой контекст';
            elseif (count($out)>=200)$reason='лимит 200 элементов';
            $seen[$id]=true;
            if ($reason!==null) {$excluded++;if ($this->_preview&&$excluded<=200)$this->_diagnostics->info($name,'Ресурс #'.$id.' исключён: '.$reason.'.',array('resource_id'=>$id,'reason'=>$reason));continue;}
            $out[]=$item;
        }
        $labels=array('children'=>'дочерние ресурсы','tv'=>'TV со списком ID','ids'=>'ID ресурсов','parents'=>'родительские разделы');
        $this->_diagnostics->info($name,'Источник: '.($labels[$source]??$source).($this->_preview&&$list['value']!==''?' ('.$list['value'].')':'').'. Найдено: '.count($candidates).', доступно: '.count($out).', исключено: '.$excluded.'.',array('source'=>$source,'found'=>count($candidates),'accepted'=>count($out),'excluded'=>$excluded));
        return $out;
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
            $this->_diagnostics->warning($name,$message,array('resource_id'=>(int)$r->get('id')));
        }}return $node;}
    private function _checkLinks($graph,$url) {
        $defined=array();$refs=array();
        $walk=function($node)use(&$walk,&$defined,&$refs) {if (!is_array($node))return;if (isset($node['@id'])&&is_string($node['@id'])) {if (count($node)===1)$refs[]=$node['@id'];else $defined[$node['@id']]=true;}foreach ($node as $value)if (is_array($value))$walk($value);};
        $walk($graph);foreach (array_unique($refs) as $ref)if (strpos($ref,$url.'#')===0&&!isset($defined[$ref]))$this->_diagnostics->warning('General','Ссылка на отсутствующую сущность: '.$ref);
    }
    public function build($r,$config) {$graph=array();$original=$config;if (!is_array($original)||!isset($original['blocks'])||!is_array($original['blocks']))throw new InvalidArgumentException('Некорректная конфигурация.');$envelope=$original;$envelope['blocks']=array();$config=SchemaStudioTemplateConfig::validate($envelope);if (!$config['enabled']) {$this->_diagnostics->info('General','Микроразметка отключена в конфигурации.');return array('graph'=>array(),'values'=>array());}$defs=SchemaStudioTemplateConfig::manifest();$unknown=false;foreach ($original['blocks'] as $key=>$block) {if (!isset($defs[$key])) {$unknown=true;continue;}try {$one=$envelope;$one['blocks']=array($key=>$block);$valid=SchemaStudioTemplateConfig::validate($one);$config['blocks'][$key]=$valid['blocks'][$key];} catch (InvalidArgumentException $e) {$this->_diagnostics->warning($key,'Некорректный блок конфигурации пропущен.');}}if ($unknown)$this->_diagnostics->warning('General','Неизвестные блоки конфигурации пропущены.');$url=$this->_helper->makeUrl($r->get('id'));
        foreach ($config['blocks'] as $name=>$b) {if (!$b['enabled']) {$this->_diagnostics->info($name,'Блок отключён.',array('status'=>'disabled'));continue;}$d=$defs[$name];$node=null;
            if ($name==='WebPage'||$name==='ServicePage') {$p=$this->_props($r,$b,$d,$name);if ($name==='WebPage'&&isset($p['name']))$node=array_merge(array('@type'=>'WebPage','@id'=>$url.'#webpage'),$p);if ($name==='ServicePage') {$node=$this->_service($r,$p,$name,$b);}} elseif ($name==='Breadcrumbs') {$chain=array();$seen=array();$cur=$r;while ($cur&&count($chain)<100) {$id=(int)$cur->get('id');if (isset($seen[$id])) {$chain=array();break;}$seen[$id]=true;if (!$this->_helper->isPublic($cur,$r->get('context_key'))&&!($this->_preview&&$id===(int)$r->get('id'))) {$chain=array();break;}array_unshift($chain,$cur);$parent=(int)$cur->get('parent');if ($parent<=0) {$cur=null;break;}$cur=$this->_helper->getResource($parent);if (!$cur) {$chain=array();break;}}if ($cur)$chain=array();$items=array();foreach ($chain as $c) {$p=$this->_props($c,$b,$d,$name);if (!isset($p['name'],$p['item'])) {$items=array();break;}$items[]=array('@type'=>'ListItem','position'=>count($items)+1,'name'=>$p['name'],'item'=>$p['item']);}if (count($items)<2)$this->_diagnostics->warning($name,'Для цепочки нужно не менее двух корректных пунктов.');if (count($items)>=2)$node=array('@type'=>'BreadcrumbList','@id'=>$url.'#breadcrumbs','itemListElement'=>$items);} elseif ($name==='FAQPage') {$items=array();$list=$b['list'];if ($list['source']==='migx') {$raw=$this->_helper->tvValue($r,$list['value']);$rows=is_string($raw)&&strlen($raw)<=SchemaStudioResourceHelper::MAX_FAQ_BYTES&&substr(ltrim($raw),0,1)==='['?json_decode($raw,true,32):null;if (!is_array($rows)&&$raw!==null&&$raw!=='')$this->_diagnostics->warning($name,'TV FAQ не содержит корректный JSON-массив.');$this->_diagnostics->info($name,'Источник: JSON TV. Строк получено: '.(is_array($rows)?count($rows):0).'.',array('source'=>'migx','found'=>is_array($rows)?count($rows):0));if (is_array($rows)&&count($rows)>200)$this->_diagnostics->warning($name,'FAQ ограничен 200 строками.');if (is_array($rows))foreach (array_slice($rows,0,200) as $row) {if (!is_array($row))continue;$p=array();foreach (array('question','answer') as $k) {if (!empty($b['properties'][$k]['enabled'])&&isset($row[$list[$k]])&&is_scalar($row[$list[$k]]))$p[$k]=$this->_helper->cleanText($row[$list[$k]]);}if (isset($p['question'],$p['answer'])&&$p['question']!==''&&$p['answer']!=='')$items[]=$p;else $this->_diagnostics->warning($name,'Строка FAQ пропущена: отсутствует обязательный вопрос или ответ.');}} else foreach ($this->_items($r,$list,$name) as $item)$items[]=$this->_props($item,$b,$d,$name);$entities=array();$seen=array();foreach ($items as $p) {if (!isset($p['question'],$p['answer'])||isset($seen[$p['question']]))continue;$seen[$p['question']]=true;$entities[]=array('@type'=>'Question','name'=>$p['question'],'acceptedAnswer'=>array('@type'=>'Answer','text'=>$p['answer']));}if ($entities)$node=array('@type'=>'FAQPage','@id'=>$url.'#faq','mainEntity'=>$entities);} else {$p=$this->_props($r,$b,$d,$name,array('listName'));$items=array();foreach ($this->_items($r,$b['list'],$name) as $item) {$s=$this->_service($item,$this->_props($item,$b,$d,$name,array_diff(array_keys($d['properties']),array('listName'))),$name,$b);if (!$s) {if ($this->_preview)$this->_diagnostics->warning($name,'Ресурс #'.$item->get('id').' пропущен: нет названия.',array('resource_id'=>(int)$item->get('id')));continue;}if ($name==='CompanyServices') {$offer=isset($s['offers'])?$s['offers']:array('@type'=>'Offer');unset($s['offers']);$offer['itemOffered']=$s;$items[]=$offer;} else $items[]=array('@type'=>'ListItem','position'=>count($items)+1,'item'=>$s);}if ($items) {$node=array('@type'=>$d['type'],'@id'=>$url.($name==='CompanyServices'?'#company-services':'#related-services'),'itemListElement'=>$items);if (isset($p['listName']))$node['name']=$p['listName'];}}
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
