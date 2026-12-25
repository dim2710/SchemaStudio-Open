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


/** Version 2 configuration: one typed source per property. */
require_once dirname(__DIR__).'/price.class.php';

class SchemaStudioTemplateConfig {
    public static function fields() {
        return array('pagetitle','longtitle','menutitle','description','introtext','content','alias','id','publishedon','editedon','createdon','parent','template','context_key');
    }
    public static function fieldLabels() {
        return array('pagetitle'=>'Заголовок','longtitle'=>'Расширенный заголовок','menutitle'=>'Пункт меню','description'=>'Описание','introtext'=>'Аннотация','content'=>'Содержимое','alias'=>'Псевдоним','id'=>'ID ресурса','publishedon'=>'Дата публикации','editedon'=>'Дата изменения','createdon'=>'Дата создания','parent'=>'Родитель','template'=>'Шаблон','context_key'=>'Контекст');
    }
    private static function _prop($label,$type,$source='',$value='',$required=false) {
        $types = $type === 'url' ? array('field','tv','manual','url') : array('field','tv','manual');
        if ($type === 'date') $types = array('field','tv','manual');
        return array('label'=>$label,'kind'=>$type,'sources'=>$types,'required'=>$required,'default'=>array('source'=>$source?:'field','value'=>$value,'enabled'=>$source!==''));
    }
    public static function manifest($currency = 'RUB') {
        $currency=SchemaStudioRuntime::normalizeCurrency($currency)??'';
        $p = function($l,$t,$s='',$v='',$r=false) {return self::_prop($l,$t,$s,$v,$r);};
        $service = array('name'=>$p('Название','text','field','pagetitle',true),'description'=>$p('Описание','text','field','description'),'image'=>$p('Изображение','url'),'url'=>$p('URL','url','url',''),'serviceType'=>$p('Вид услуги','text'),'category'=>$p('Категория','text'),'areaServed'=>$p('География','text'),'offers.price'=>$p('Цена','price'),'offers.priceCurrency'=>$p('Валюта ISO 4217','currency','manual',$currency));
        $service['offers.unitCode']=$p('Единица расчёта','unit');
        $service['offers.quantity']=$p('Количество единиц','quantity');
        $manifest = array(
            'WebPage'=>array('label'=>'Веб-страница','type'=>'WebPage','list'=>false,'properties'=>array('name'=>$p('Название','text','field','pagetitle',true),'description'=>$p('Описание','text','field','description'),'url'=>$p('URL','url','url',''),'inLanguage'=>$p('Язык','text'),'primaryImageOfPage'=>$p('Изображение','url'),'datePublished'=>$p('Дата публикации','date'),'dateModified'=>$p('Дата изменения','date'))),
            'Breadcrumbs'=>array('label'=>'Хлебные крошки','type'=>'BreadcrumbList','list'=>'tree','properties'=>array('name'=>$p('Название пункта','text','field','pagetitle',true),'item'=>$p('URL пункта','url','url','',true))),
            'ServicePage'=>array('label'=>'Услуга','type'=>'Service','list'=>false,'properties'=>$service),
            'RelatedServices'=>array('label'=>'Связанные услуги','type'=>'ItemList','list'=>true,'properties'=>array_merge(array('listName'=>$p('Название списка','text','manual','Связанные услуги')),$service)),
            'CompanyServices'=>array('label'=>'Каталог услуг','type'=>'OfferCatalog','list'=>true,'properties'=>array_merge(array('listName'=>$p('Название каталога','text','manual','Услуги компании')),$service)),
            'FAQPage'=>array('label'=>'Вопросы и ответы','type'=>'FAQPage','list'=>true,'properties'=>array('question'=>$p('Вопрос','text','field','pagetitle',true),'answer'=>$p('Ответ','text','field','content',true)))
        );
        foreach ($manifest as $key=>&$entry) {$entry['mainEntity']=in_array($key,['ServicePage','CompanyServices'],true);$entry['category']=in_array($key,['ServicePage','RelatedServices','CompanyServices'],true)?'Коммерция':'Основные';}unset($entry);
        $help=array('name'=>'Название сущности или элемента списка.','description'=>'Описание, соответствующее содержимому страницы.','url'=>'Адрес страницы или услуги.','image'=>'URL изображения услуги.','primaryImageOfPage'=>'Основное изображение страницы (URL).','inLanguage'=>'Язык контента, например ru или ru-RU.','datePublished'=>'Дата первой публикации.','dateModified'=>'Дата изменения содержимого.','serviceType'=>'Вид предоставляемой услуги.','category'=>'Категория услуги.','areaServed'=>'Территория предоставления услуги.','offers.price'=>'Фиксированная неотрицательная цена или тариф, например 1500 руб./м². 0 — допустимое значение.','offers.priceCurrency'=>'Код валюты ISO 4217 или известное обозначение, например RUB, руб. или ₽. Нужна в отдельном источнике или составе цены.','offers.unitCode'=>'Единица расчёта, например м², м³, пог. м или шт.','offers.quantity'=>'Количество единиц, за которое указана цена; например 10 для цены за 10 шт.','listName'=>'Название списка или каталога.','item'=>'URL пункта навигационной цепочки.','question'=>'Текст вопроса.','answer'=>'Текст ответа.');
        foreach ($manifest as &$block) foreach ($block['properties'] as $key=>&$property) $property['help']=isset($help[$key])?$help[$key]:$property['label'];
        unset($block,$property);
        // External search requirements are deliberately distinct from generator invariants.
        $manifest['Breadcrumbs']['properties']['name']['searchRequirement']='required';
        $manifest['Breadcrumbs']['properties']['item']['searchRequirement']='conditional';
        // DEC-023: every list item property uses item data.
        foreach (array('Breadcrumbs','FAQPage','RelatedServices','CompanyServices') as $block) {
            foreach ($manifest[$block]['properties'] as $key=>&$property) {
                if ($key==='listName')continue;
                $property['sources']=array_values(array_diff($property['sources'],array('manual')));
                if ($property['default']['source']==='manual') {
                    $property['default']['source']='field';
                    $property['default']['value']='';
                    $property['default']['enabled']=false;
                }
            }
            unset($property);
        }
        return $manifest;
    }
    public static function emptyConfig() {return array('version'=>'2.0','enabled'=>false,'blocks'=>array());}
    private static function _assertKeys(array $object,array $allowed) {
        if (array_diff(array_keys($object),$allowed)) throw new InvalidArgumentException('Неизвестное поле конфигурации.');
    }
    public static function validate($config, $strict=false) {
        if (!is_array($config) || !isset($config['version'],$config['enabled'],$config['blocks']) || $config['version']!=='2.0' || !is_bool($config['enabled']) || !is_array($config['blocks'])) throw new InvalidArgumentException('Некорректный формат конфигурации 2.0.');
        if ($strict)self::_assertKeys($config,['version','enabled','blocks','mainEntity']);
        $out=self::emptyConfig(); $out['enabled']=$config['enabled']; $defs=self::manifest();
        if (array_key_exists('mainEntity',$config)) {
            if (!in_array($config['mainEntity'],array('auto','none','ServicePage','CompanyServices','RelatedServices'),true)) throw new InvalidArgumentException('Некорректная основная сущность.');
            $out['mainEntity']=$config['mainEntity'];
        }
        foreach ($config['blocks'] as $name=>$b) {
            if (!isset($defs[$name]) || !is_array($b) || !isset($b['enabled'],$b['properties']) || !is_bool($b['enabled']) || !is_array($b['properties'])) throw new InvalidArgumentException('Некорректный блок.');
            $def=$defs[$name]; if ($strict)self::_assertKeys($b,$def['list']===true?['enabled','properties','list']:['enabled','properties']); $block=array('enabled'=>$b['enabled'],'properties'=>array());
            foreach ($b['properties'] as $key=>$v) {
                if (!isset($def['properties'][$key]) || !is_array($v) || !isset($v['enabled'],$v['source'],$v['value']) || !is_bool($v['enabled']) || !is_string($v['source']) || !is_string($v['value']) || strlen($v['value'])>10000 || !in_array($v['source'],$def['properties'][$key]['sources'],true)) throw new InvalidArgumentException('Некорректный источник: '.$name.'.'.$key);
                if ($strict)self::_assertKeys($v,['enabled','source','value']);
                if (in_array($key,array('offers.priceCurrency','offers.unitCode','offers.quantity'),true) && empty($b['properties']['offers.price']['enabled']))$v['enabled']=false;
                if ($v['enabled'] && $v['source']==='field' && !in_array($v['value'],self::fields(),true)) throw new InvalidArgumentException('Недопустимое поле MODX.');
                if ($v['enabled'] && $v['source']==='tv' && !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$v['value'])) throw new InvalidArgumentException('Укажите имя TV.');
                if ($strict && $out['enabled'] && $block['enabled'] && $v['enabled'] && $v['source']==='manual' && strpos($key,'offers.')===0) {
                    $value=$v['value']; $valid=true;
                    if ($key==='offers.price')$valid=SchemaStudioPrice::components($value)!==null;
                    elseif ($key==='offers.priceCurrency') {$parsed=SchemaStudioPrice::components('0',$value);$valid=$parsed!==null&&$parsed['currency']!==null;} elseif ($key==='offers.unitCode')$valid=SchemaStudioPrice::unit($value)!==null;
                    elseif ($key==='offers.quantity')$valid=SchemaStudioPrice::quantity($value)!==null;
                    if (!$valid)throw new InvalidArgumentException('Некорректное ручное значение цены, валюты, единицы или количества: '.$key);
                }
                $block['properties'][$key]=array('enabled'=>$v['enabled'],'source'=>$v['source'],'value'=>$v['value']);
            }
            if ($def['list']===true) {
                $list=isset($b['list'])?$b['list']:array('source'=>'children','value'=>'');
                if (!is_array($list)||!isset($list['source'],$list['value'])||!in_array($list['source'],array('children','ids','parents','tv','migx'),true)||!is_string($list['value'])||strlen($list['value'])>4000||($list['source']==='migx'&&$name!=='FAQPage')) throw new InvalidArgumentException('Некорректный источник списка.');
                if (in_array($list['source'],array('tv','migx'),true)&&!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$list['value'])) throw new InvalidArgumentException('Укажите TV списка.');
                if (in_array($list['source'],array('ids','parents'),true)&&!preg_match('/^\s*\d+(?:[\s,]+\d+)*\s*$/D',$list['value'])) throw new InvalidArgumentException('Укажите ID ресурсов или разделов.');
                if ($strict)self::_assertKeys($list,$list['source']==='migx'?['source','value','question','answer']:['source','value']);
                $block['list']=array('source'=>$list['source'],'value'=>$list['value']);
                if ($list['source']==='migx') {
                    foreach (array('question','answer') as $k) {$v=isset($list[$k])?$list[$k]:$k;if (!is_string($v)||!preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D',$v))throw new InvalidArgumentException('Некорректный ключ MIGX.');$block['list'][$k]=$v;}
                }
            }
            if ($strict && $out['enabled'] && $block['enabled']) {
                $price=$block['properties']['offers.price']??array();
                if (!empty($price['enabled'])&&$price['source']==='manual') {
                    $parts=array(); $allKnown=true; $dynamicCurrency=false;
                    foreach (['offers.priceCurrency','offers.unitCode','offers.quantity'] as $key) {
                        $setting=$block['properties'][$key]??array();
                        if (!empty($setting['enabled'])&&$setting['source']!=='manual') {
                            $allKnown=false;
                            if ($key==='offers.priceCurrency')$dynamicCurrency=true;
                        }
                        $parts[]=!empty($setting['enabled'])&&$setting['source']==='manual'?$setting['value']:'';
                    }
                    $tariff=SchemaStudioPrice::components($price['value'],$parts[0],$parts[1],$parts[2]);
                    if ($tariff===null || ($tariff['currency']===null&&!$dynamicCurrency) ||
                        ($allKnown&&SchemaStudioPrice::offer($price['value'],$parts[0],$parts[1],$parts[2])===null))
                        throw new InvalidArgumentException('Некорректная или конфликтующая цена: '.$name);
                }
                foreach ($def['properties'] as $key=>$property) {
                    $required=!empty($property['required']) || (!empty($property['requiredWhen']) && !empty($block['properties'][$property['requiredWhen']]['enabled']));
                    if (!$required)continue;
                    $setting=isset($block['properties'][$key])?$block['properties'][$key]:array();
                    $label=$def['label'].' — '.$property['label'];
                    if (empty($setting['enabled']))throw new InvalidArgumentException($label.': обязательное свойство должно быть включено.');
                    if ($name==='FAQPage' && isset($block['list']) && $block['list']['source']==='migx')continue;
                    if ($setting['source']!=='url' && trim($setting['value'])==='')throw new InvalidArgumentException($label.': укажите источник или значение обязательного свойства.');
                    if ($property['kind']==='currency' && $setting['source']==='manual' && SchemaStudioRuntime::normalizeCurrency($setting['value'])===null)throw new InvalidArgumentException($label.': укажите трёхбуквенный код валюты.');
                }
            }
            $out['blocks'][$name]=$block;
        }
        return $out;
    }
    public static function load($modx,$kind,$id) {
        if (!in_array($kind,array('template','resource'),true)) throw new InvalidArgumentException('Unknown scope');
        $table=$modx->getOption('table_prefix').'schemastudio_'.$kind.'_configs';
        $stmt=$modx->query('SELECT enabled, config_json FROM '.$table.' WHERE '.$kind.'_id='.(int)$id.' LIMIT 1');
        if (!$stmt) throw new RuntimeException('Таблица конфигураций недоступна.');
        $row=$stmt->fetch(PDO::FETCH_ASSOC); if (!$row)return null;
        $raw=$row['config_json']; $config=is_string($raw)&&strlen($raw)<=262144?json_decode($raw,true,32):null; if (!is_array($config))throw new RuntimeException('Повреждённая конфигурация.');
        $config['enabled']=(bool)$row['enabled']&&(!isset($config['enabled'])||$config['enabled']);return $config;
    }
    // Legacy writes may replace legacy rows only. Read raw bytes, not the enabled-masked load().
    private static function writeTable($m,$kind) {
        $prefix=$m->getOption('table_prefix');
        if (!is_string($prefix)||!preg_match('/^[A-Za-z0-9_]*$/D',$prefix)||strlen($prefix)>30
            ||!in_array($kind,['template','resource'],true)) throw new InvalidArgumentException('Invalid storage scope');
        return '`'.$prefix.'schemastudio_'.$kind.'_configs`';
    }
    private static function writeStatement($m,$sql,array $args) {
        $s=$m->prepare($sql);
        if (!$s||!$s->execute($args)) throw new RuntimeException('Configuration storage operation failed');
        return $s;
    }
    private static function writeSnapshot($m,$table,$key,$id) {
        $row=self::writeStatement($m,'SELECT enabled, config_json FROM '.$table.' WHERE '.$key.'=? LIMIT 1',[$id])->fetch(PDO::FETCH_ASSOC);
        if ($row===false) return null;
        if (!is_array($row)||!isset($row['enabled'],$row['config_json'])||!is_string($row['config_json'])
            ||strlen($row['config_json'])>262144||!in_array($row['enabled'],[0,1,'0','1'],true))
            throw new InvalidArgumentException('SS028: stored configuration is protected');
        return ['enabled'=>(int)$row['enabled'],'config_json'=>$row['config_json']];
    }
    private static function requireLegacyWrite(array $row) {
        $c=json_decode($row['config_json'],true,32);
        if (json_last_error()!==JSON_ERROR_NONE||!is_array($c)||!isset($c['blocks'])||!is_array($c['blocks'])
            ||(array_key_exists('version',$c)&&!in_array($c['version'],['1.0','2.0'],true))
            ||array_key_exists('instances',$c)||array_key_exists('extension',$c)
            ||(($c['version']??null)==='2.0'&&array_diff(array_keys($c),['version','enabled','blocks','mainEntity'])))
            throw new InvalidArgumentException('SS028: stored configuration is protected');
    }
    public static function save($modx,$kind,$id,$config) {
        $table=self::writeTable($modx,$kind);$key=$kind.'_id';$id=(int)$id;
        if ($id<0||($kind==='resource'&&$id===0)) throw new InvalidArgumentException('Invalid storage ID');
        $config=self::validate($config,true);
        $json=json_encode($config,JSON_UNESCAPED_UNICODE);
        if ($json===false||strlen($json)>262144) throw new RuntimeException('Invalid configuration JSON size');
        $enabled=(int)$config['enabled'];
        $old=self::writeSnapshot($modx,$table,$key,$id);
        if ($old===null) {
            // A concurrent insert must fail, never replace the other writer's row.
            self::writeStatement($modx,'INSERT INTO '.$table.' ('.$key.',enabled,config_json,createdon,editedon) VALUES (?,?,?,NOW(),NOW())',[$id,$enabled,$json]);
        } else {
            self::requireLegacyWrite($old);
            if ($old['enabled']===$enabled&&$old['config_json']===$json) return $config;
            $s=self::writeStatement($modx,'UPDATE '.$table.' SET enabled=?,config_json=?,editedon=NOW() WHERE '.$key.'=? AND enabled=? AND BINARY config_json=BINARY ?',[$enabled,$json,$id,$old['enabled'],$old['config_json']]);
            if ($s->rowCount()!==1) throw new RuntimeException('SS028: configuration changed concurrently');
        }
        $stored=self::writeSnapshot($modx,$table,$key,$id);
        if ($stored!==['enabled'=>$enabled,'config_json'=>$json]) throw new RuntimeException('Configuration readback mismatch');
        return $config;
    }
    public static function resetLegacy($modx,$id) {
        $id=(int)$id;
        if ($id<=0) throw new InvalidArgumentException('Invalid resource ID');
        $table=self::writeTable($modx,'resource');$old=self::writeSnapshot($modx,$table,'resource_id',$id);
        if ($old===null) return;
        self::requireLegacyWrite($old);
        $s=self::writeStatement($modx,'DELETE FROM '.$table.' WHERE resource_id=? AND enabled=? AND BINARY config_json=BINARY ?',[$id,$old['enabled'],$old['config_json']]);
        if ($s->rowCount()!==1) throw new RuntimeException('SS028: configuration changed concurrently');
    }
}
