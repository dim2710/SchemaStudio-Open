<?php
if (PHP_SAPI !== 'cli' && (!defined('MODX_CORE_PATH') ||
    (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__))) {
    http_response_code(403); exit;
}
require_once __DIR__.'/templateconfig.class.php';

/** Trusted registry for the first shared entity/list contract. Not an active CMP catalog yet. */
final class SchemaStudioPropertyRegistry {
    private static function prop($kind, $ru, $en, array $sources, array $requires = []) {
        return ['kind'=>$kind, 'labels'=>['ru'=>$ru,'en'=>$en], 'sources'=>$sources, 'requires'=>$requires];
    }
    public static function manifest() {
        $p = function($kind,$ru,$en,$sources=['field','tv','row'],$requires=[]) {
            return self::prop($kind,$ru,$en,$sources,$requires);
        };
        $common = [
            'name'=>$p('text','Название / имя','Name'),
            'description'=>$p('text','Описание','Description'),
            'url'=>$p('url','URL','URL',['field','tv','row','url']),
            'image'=>$p('url','Изображение','Image'),
        ];
        // Source restrictions for list members are applied by InstanceConfig, not user input.
        $price = [
            'offers.price'=>$p('price','Цена','Price',['field','tv','row'],['offers.priceCurrency']),
            'offers.priceCurrency'=>$p('currency','Валюта','Currency'),
            'offers.unitCode'=>$p('unit','Единица расчёта','Unit'),
            'offers.quantity'=>$p('quantity','Количество единиц','Unit quantity',['field','tv','row'],['offers.unitCode']),
        ];
        return [
            'Service'=>array_merge($common,[
                'serviceType'=>$p('text','Вид услуги','Service type'),
                'category'=>$p('text','Категория','Category'),
                'areaServed'=>$p('text','География','Area served'),
            ],$price),
            'Product'=>array_merge($common,[
                'sku'=>$p('text','Артикул','SKU'),
                'mpn'=>$p('text','Код производителя','MPN'),
                'gtin'=>$p('text','GTIN','GTIN'),
                'category'=>$p('text','Категория','Category'),
                'brand'=>$p('brand-name','Бренд','Brand'),
            ],$price),
            'Person'=>array_merge($common,[
                'alternateName'=>$p('text','Другое имя','Alternate name'),
                'givenName'=>$p('text','Имя','Given name'),
                'familyName'=>$p('text','Фамилия','Family name'),
                'additionalName'=>$p('text','Дополнительное имя','Additional name'),
                'jobTitle'=>$p('text','Профессия / должность','Job title'),
                'identifier'=>$p('text','Публичный идентификатор','Public identifier'),
                'sameAs'=>$p('url-list','Публичные профили','Public profiles'),
                'knowsAbout'=>$p('text-list','Компетенции','Areas of expertise'),
                'email'=>$p('text','Публичная почта','Public email'),
                'telephone'=>$p('text','Публичный телефон','Public telephone'),
            ]),
            'SoftwareApplication'=>array_merge($common,[
                'applicationCategory'=>$p('text','Категория приложения','Application category'),
                'operatingSystem'=>$p('text','Операционная система','Operating system'),
                'softwareVersion'=>$p('text','Версия','Version'),
                'softwareRequirements'=>$p('text','Требования','Requirements'),
                'runtimePlatform'=>$p('text','Платформа','Runtime platform'),
                'license'=>$p('url','Лицензия','License'),
                'downloadUrl'=>$p('url','Ссылка загрузки','Download URL'),
                'featureList'=>$p('text','Возможности','Features'),
                'releaseNotes'=>$p('text','Изменения версии','Release notes'),
                'fileSize'=>$p('text','Размер файла','File size'),
                'screenshot'=>$p('url','Снимок экрана','Screenshot'),
            ],$price),
            'CreativeWork'=>array_merge($common,[
                'datePublished'=>$p('date','Дата публикации','Publication date'),
                'dateModified'=>$p('date','Дата изменения','Modification date'),
                'keywords'=>$p('text-list','Ключевые слова','Keywords'),
            ]),
            'ImageObject'=>[
                'contentUrl'=>$p('url','Адрес файла','Content URL',['field','tv','row','gallery']),
                'name'=>$p('text','Название','Name',['field','tv','row','gallery']),
                'caption'=>$p('text','Подпись','Caption',['field','tv','row','gallery']),
                'description'=>$p('text','Описание','Description',['field','tv','row','gallery']),
                'url'=>$p('url','URL страницы','Page URL',['field','tv','row','url']),
                'thumbnailUrl'=>$p('url','Миниатюра','Thumbnail URL',['field','tv','row','gallery']),
            ],
        ];
    }
    public static function instanceSources() {
        $out=[];
        foreach (self::manifest() as $type=>$properties) {
            foreach ($properties as $key=>$property) $out[$type][$key]=$property['sources'];
        }
        return $out;
    }
    public static function resourceFields() {
        return SchemaStudioTemplateConfig::fields();
    }
}
