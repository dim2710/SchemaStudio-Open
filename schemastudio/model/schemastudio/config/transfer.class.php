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


final class SchemaStudioConfigTransfer {
    const FORMAT = 'schemastudio/config';
    public static function pack($config,$scope) {
        if (!in_array($scope,array('template','resource'),true)) throw new InvalidArgumentException('Неверная область.');
        $file=array('format'=>self::FORMAT,'format_version'=>1,'scope'=>$scope,'config'=>SchemaStudioTemplateConfig::validate($config,true));
        $encoded=json_encode($file,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($encoded===false||strlen($encoded)>262144) throw new InvalidArgumentException('Файл конфигурации превышает 256 КиБ.');
        return $file;
    }
    public static function unpack($json,$scope) {
        if (!is_string($json)||strlen($json)>262144) throw new InvalidArgumentException('Недопустимый размер файла (максимум 256 КиБ).');
        $data=json_decode($json,true,32);
        if (!is_array($data)||($data['format']??null)!==self::FORMAT||($data['format_version']??null)!==1||($data['scope']??null)!==$scope) throw new InvalidArgumentException('Неверный формат файла или область конфигурации.');
        if (array_diff(array_keys($data),['format','format_version','scope','config'])) throw new InvalidArgumentException('Неизвестное поле файла конфигурации.');
        return SchemaStudioTemplateConfig::validate($data['config']??null,true);
    }
    public static function warnings($modx,$config) {
        $warnings=array(); $names=array();
        foreach ($config['blocks'] as $name=>$block) {
            foreach ($block['properties'] as $key=>$prop) {
                if ($prop['enabled'] && $prop['source']==='tv' && $prop['value']!=='') $names[$prop['value']]=true;
                if ($prop['enabled'] && $prop['source']==='manual' && preg_match('~https?://~i',$prop['value'])) $warnings[]=$name.' / '.$key.': проверьте ручной URL.';
            }
            $list=$block['list']??null;
            if ($list && in_array($list['source'],array('tv','migx'),true)) $names[$list['value']]=true;
            if ($list && in_array($list['source'],array('ids','parents'),true)) $warnings[]=$name.': проверьте ID ресурсов на целевом сайте ('.$list['value'].').';
        }
        foreach (array_keys($names) as $name) if (!$modx->getObject(SchemaStudioModxCompat::model('modTemplateVar'),array('name'=>$name))) $warnings[]='TV не найден: '.$name;
        return array_values(array_unique($warnings));
    }
}
