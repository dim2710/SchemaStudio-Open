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


/** Pure graph enrichment; receives only the selected context's public values. */
final class SchemaStudioGlobalGraph {
    private $_diag;
    public function __construct(SchemaStudioDiagnostics $diag) {$this->_diag=$diag;}
    private function _warn($block,$field) {$this->_diag->warning($block,'Недопустимое или отсутствующее значение: '.$field.'. Свойство пропущено.');}
    public static function url($v) {if (!is_string($v)||strpos($v,'[[')!==false||strpos($v,']]')!==false||preg_match('/[\x00-\x20<>"\'\\\\]/',$v)||!filter_var($v,FILTER_VALIDATE_URL))return null;$p=parse_url($v);if (!$p||!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass']))return null;return $v;}
    public static function base($v) {$v=self::url($v);if (!$v)return null;$p=parse_url($v);$scheme=strtolower($p['scheme']);$port=$p['port']??null;$authority=strtolower($p['host']);if ($port!==null&&!(($scheme==='https'&&$port===443)||($scheme==='http'&&$port===80)))$authority.=':'.$port;return $scheme.'://'.$authority.(!empty($p['path'])?$p['path']:'/').(isset($p['query'])?'?'.$p['query']:'');}
    private function _text($v) {return is_string($v)&&preg_match('//u',$v)===1&&!preg_match('/[<>]|\[\[|\]\]|[\x00-\x08\x0B\x0C\x0E-\x1F]/u',$v)?trim($v):null;}
    private function _address($b,$type) {$a=[];foreach ($b['address'] as $k=>$v) {if ($v==='')continue;$s=$this->_text($v);if ($s===null)$this->_warn($type,'address.'.$k);else $a[$k]=$s;}return $a;}
    private function _node($b,$type,$id,$fields) {$n=['@type'=>$type,'@id'=>$id];foreach ($fields as $k) {$v=$b[$k];if ($v==='')continue;$s=in_array($k,['url','logo','image'],true)?self::url($v):($k==='email'?(filter_var($v,FILTER_VALIDATE_EMAIL)?$v:null):$this->_text($v));if ($s===null)$this->_warn($type,$k);elseif ($s!=='')$n[$k]=$s;}
        if (empty($n['name'])||($type==='WebSite'&&empty($n['url']))) {$this->_diag->error($type,'Блок пропущен: нет обязательного названия или URL.');return null;}
        if (isset($b['address'])) {$a=$this->_address($b,$type);if ($type==='LocalBusiness'&&(!isset($a['streetAddress'],$a['addressLocality'],$a['addressCountry']))) {$this->_diag->error($type,'Блок пропущен: необходимы улица, населённый пункт и страна.');return null;}if ($a)$n['address']=['@type'=>'PostalAddress']+$a;}
        if (isset($b['sameAs'])) {$links=[];foreach ($b['sameAs'] as $v) {$u=self::url($v);if ($u===null)$this->_warn($type,'sameAs');else $links[]=$u;}if ($links)$n['sameAs']=array_values(array_unique($links));}
        if ($type==='LocalBusiness') {$lat=$b['latitude'];$lon=$b['longitude'];if ($lat!==''||$lon!=='') {if (is_numeric($lat)&&is_numeric($lon)&&is_finite((float)$lat)&&is_finite((float)$lon)&&abs((float)$lat)<=90&&abs((float)$lon)<=180)$n['geo']=['@type'=>'GeoCoordinates','latitude'=>(float)$lat,'longitude'=>(float)$lon];else $this->_warn($type,'geo');}
            $hours=[];foreach ($b['hours'] as $h) {$days=$h['days'];if (!$days||array_diff($days,['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'])) {$this->_warn($type,'dayOfWeek');continue;}$opens=$h['opens'];$closes=$h['closes'];if ($h['mode']==='allDay') {$opens='00:00';$closes='23:59';} elseif ($h['mode']==='closed') {$opens='00:00';$closes='00:00';} elseif (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$opens)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$closes)||$opens===$closes) {$this->_warn($type,'openingHoursSpecification');continue;}$hours[]=['@type'=>'OpeningHoursSpecification','dayOfWeek'=>array_map(function($d) {return 'https://schema.org/'.$d;},$days),'opens'=>$opens,'closes'=>$closes];}if ($hours)$n['openingHoursSpecification']=$hours;
        }return $n;
    }
    private function _ref(&$node,$key,$id) {if ($id&&!array_key_exists($key,$node))$node[$key]=['@id'=>$id];}
    public function enrich(array $graph,array $c,array $settings,array $explicitProviders=[]) {if (!$graph||!$c['enabled'])return $graph;
        $base=self::base($c['base']!==''?$c['base']:($settings['site_url']??''));if (!$base) {$this->_diag->error('Global','Не задан безопасный канонический URL контекста.');return $graph;}
        foreach ($c['sources'] as $path=>$source) {list($b,$f)=explode('.',$path,2);$c[$b][$f]=$source==='site_url'?$base:($settings[$source]??'');}
        $fields=SchemaStudioGlobalConfig::fields();$nodes=[];$mode=$c['mode'];
        if ($mode!=='single'&&$c['organization']['enabled'])$nodes['organization']=$this->_node($c['organization'],'Organization',$base.'#organization',$fields['organization']);
        if ($mode!=='organization'&&$c['localbusiness']['enabled'])$nodes['localbusiness']=$this->_node($c['localbusiness'],'LocalBusiness',$base.($mode==='single'?'#organization':'#localbusiness'),$fields['localbusiness']);
        if ($c['website']['enabled'])$nodes['website']=$this->_node($c['website'],'WebSite',$base.'#website',$fields['website']);
        $ids=[];$walk=function($v)use(&$walk,&$ids) {if (!is_array($v))return;if (isset($v['@id'])&&count($v)>1)$ids[$v['@id']]=true;foreach ($v as $x)if (is_array($x))$walk($x);};$walk($graph);
        foreach ($nodes as $k=>$n) {if (!$n) {unset($nodes[$k]);continue;}if (isset($ids[$n['@id']])) {$this->_diag->warning('Global','Коллизия ID глобальной сущности: '.$k.'. Узел пропущен.');unset($nodes[$k]);continue;}$ids[$n['@id']]=true;}
        $target=function($name)use($nodes,$mode) {if ($mode==='single'&&$name==='organization')$name='localbusiness';return $nodes[$name]['@id']??null;};
        $publisher=$target($c['links']['publisher']);$provider=$target($c['links']['provider']);$site=$target('website');
        if (isset($nodes['website']))$this->_ref($nodes['website'],'publisher',$publisher);
        if ($mode==='branch'&&isset($nodes['localbusiness'])) {if (!$target('organization'))$this->_warn('LocalBusiness','parentOrganization');$this->_ref($nodes['localbusiness'],'parentOrganization',$target('organization'));}
        if ($c['links']['publisher']!=='none'&&!$publisher)$this->_warn('Global','publisher');if ($c['links']['provider']!=='none'&&!$provider)$this->_warn('Global','provider');if ($c['links']['isPartOf']&&!$site)$this->_warn('Global','isPartOf');
        foreach ($graph as &$n) {if (($n['@type']??'')==='WebPage') {if ($c['links']['isPartOf'])$this->_ref($n,'isPartOf',$site);if ($c['links']['pagePublisher'])$this->_ref($n,'publisher',$publisher);}if (($n['@type']??'')==='Service'&&!isset($explicitProviders[$n['@id']??'']))$this->_ref($n,'provider',$provider);if ($provider&&$c['links']['nestedProvider']&&in_array($n['@type']??'',['ItemList','OfferCatalog'],true)&&isset($n['itemListElement']))foreach ($n['itemListElement'] as &$item) {foreach (['item','itemOffered'] as $k)if (($item[$k]['@type']??'')==='Service')$this->_ref($item[$k],'provider',$provider);}unset($item);}unset($n);
        foreach ($nodes as $n) {$graph[]=$n;$this->_diag->success($n['@type'],'Глобальная сущность сформирована.');}return $graph;
    }
}
