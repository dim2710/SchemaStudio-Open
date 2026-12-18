<?php
if (PHP_SAPI !== "cli") { http_response_code(403); exit("CLI only"); }
/** Read-only HTTP smoke test for the supplied SchemaStudio demo fixtures. */
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
$origin=rtrim($argv[1]??'','/');
if (!preg_match('~^https?://[^/\s]+$~i',$origin)) {fwrite(STDERR,"Usage: php tests/live-demo-test.php https://demo.example\n");exit(2);}
function verify($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$expected=[3=>['WebPage','BreadcrumbList','OfferCatalog'],4=>['WebPage','BreadcrumbList','Service','ItemList','FAQPage'],5=>['WebPage','BreadcrumbList','Service','ItemList'],6=>['WebPage','BreadcrumbList','Service','FAQPage'],7=>['WebPage','BreadcrumbList','Service']];
$errors=0;
foreach($expected as $id=>$types){
    try{
        $url=$origin.'/index.php?id='.$id;
        $html=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>20,'user_agent'=>'SchemaStudio demo regression test','follow_location'=>1,'max_redirects'=>3]]));
        verify(is_string($html),'HTTP request failed: '.$url);
        preg_match_all('~<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script\s*>~is',$html,$matches);
        verify(count($matches[1])===1,'expected exactly one JSON-LD script, got '.count($matches[1]));
        $data=json_decode($matches[1][0],true,512,JSON_THROW_ON_ERROR);
        verify(($data['@context']??null)==='https://schema.org'&&is_array($data['@graph']??null),'invalid context or graph');
        $nodes=[];foreach($data['@graph'] as $node){verify(!isset($nodes[$node['@type']]),'duplicate graph type');$nodes[$node['@type']]=$node;verify(strpos($node['@id'],$origin.'/')===0,'unexpected @id host');}
        $actual=array_keys($nodes);sort($actual);sort($types);verify($actual===$types,'unexpected graph types: '.implode(', ',$actual));
        verify(count($nodes['BreadcrumbList']['itemListElement'])===($id===3?2:3),'breadcrumb length');
        verify(($nodes['WebPage']['breadcrumb']['@id']??null)===$nodes['BreadcrumbList']['@id'],'breadcrumb reference');
        if($id===3){$offers=$nodes['OfferCatalog']['itemListElement'];verify(count($offers)===4,'catalog must contain four published offers');$prices=[];foreach($offers as $offer){$service=$offer['itemOffered'];verify(($offer['@type']??null)==='Offer'&&($service['@type']??null)==='Service','offer/service structure');$prices[$service['name']]=isset($offer['price'])?(string)$offer['price']:null;if(isset($offer['price']))verify(($offer['priceCurrency']??null)==='RUB','offer currency');}verify($prices===['Монтаж оборудования'=>'5000','Ремонт оборудования'=>null,'Обслуживание оборудования'=>'8000','Бесплатная консультация'=>'0']|| (count($prices)===4&&($prices['Монтаж оборудования']??null)==='5000'&&array_key_exists('Ремонт оборудования',$prices)&&$prices['Ремонт оборудования']===null&&($prices['Обслуживание оборудования']??null)==='8000'&&($prices['Бесплатная консультация']??null)==='0'),'catalog prices and published services');}
        else{
            $service=$nodes['Service'];verify(($nodes['WebPage']['mainEntity']['@id']??null)===$service['@id'],'mainEntity reference');
            $price=[4=>'5000',5=>null,6=>'8000',7=>'0'][$id];
            if($price===null)verify(!array_key_exists('offers',$service)&&!array_key_exists('image',$service)&&!array_key_exists('areaServed',$service),'empty fields should be omitted');
            else verify((string)($service['offers']['price']??'')===$price&&($service['offers']['priceCurrency']??null)==='RUB','service price/currency');
            if($id===4||$id===5){$items=$nodes['ItemList']['itemListElement'];$names=array_map(function($x){return $x['item']['name'];},$items);sort($names);$want=$id===4?['Ремонт оборудования','Обслуживание оборудования']:['Монтаж оборудования'];sort($want);verify($names===$want,'related services');}
            if($id===4||$id===6)verify(count($nodes['FAQPage']['mainEntity'])===($id===4?2:1),'FAQ count');
        }
        echo 'PASS resource #'.$id.' ('.count($nodes).' nodes)'.PHP_EOL;
    }catch(Throwable $e){$errors++;fwrite(STDERR,'FAIL resource #'.$id.': '.$e->getMessage().PHP_EOL);}
}
echo $errors?'FAILED: '.$errors.PHP_EOL:"PASS all five demo pages\n";exit($errors?1:0);
