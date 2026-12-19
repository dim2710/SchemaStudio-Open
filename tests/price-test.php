<?php
require_once __DIR__.'/../schemastudio/model/schemastudio/price.class.php';
$cases=[
 ['1500','RUB','','','1500','RUB',null,null],
 ['0','руб.','','','0','RUB',null,null],
 ['1 500 руб./м²','','','','1500','RUB','MTK',1],
 ['2500 руб. за куб. м','','','','2500','RUB','MTQ',1],
 ['500 руб./пог. м','','','','500','RUB','MTR',1],
 ['3000 руб. за 10 шт.','','','','3000','RUB','H87',10],
 ['1 250,50 руб./кг','','','','1250.50','RUB','KGM',1],
 ['120','EUR','MTQ','2','120','EUR','MTQ',2],
 ['от 1500 руб.','','','',null],
 ['1500–2500 руб.','','','',null],
 ['По запросу','','','',null],
 ['1500 руб./м²','USD','','',null],
 ['1500 руб./м²','','MTQ','',null],
 ['3000 руб. за 10 шт.','','','2',null],
 ['1500','RUB','unknown','',null],
 ['1500','RUB','MTK','0',null],
 ['1500','RUB','','2',null],
 ['1500 $','','','',null],
 ['1 50','RUB','','',null],
 ['1500 за м²','RUB','','','1500','RUB','MTK',1],
 ['3000 руб. за комплект из 10 шт.','','','','3000','RUB','H87',10],
 ['3000 руб. за комплект из 10 предметов','','','',null],
 ['1234 567','RUB','','',null],
 ['1500','RUB','MTK','1000000000000001',null],
 ['3000 руб. за 10 шт.','','','010.00','3000','RUB','H87',10],
 ['1500 руб./','','','',null],
 ['1500 руб./м²','RUB',null,'',null],
 ['1500 руб./м²','RUB','','0',null],
 ['1500 ABC','','','',null],
 ['1500','ZZZ','','',null],
 ['1500','XXX','','',null],
 ['1500','XTS','','',null],
 ['1500','BGN','','',null],
 ['1500','XCG','','','1500','XCG',null,null],
 ['1500','cny','','','1500','CNY',null,null],
 [0,'RUB','','','0','RUB',null,null],
 [false,'RUB','','',null],
 ['١٥٠٠','RUB','','',null],
 ['1500','RUB','MTK','١',null],
 ['1500 руб./м²','','','2',null],
 ['1500 руб./м²','','','1.00','1500','RUB','MTK',1],
 ['1500 руб./2 м²','','','2','1500','RUB','MTK',2],
];
$failed=0;
foreach($cases as $i=>$c){
 $actual=SchemaStudioPrice::offer($c[0],$c[1],$c[2],$c[3]);
 if($c[4]===null)$ok=$actual===null;
 else {
  $p=$actual['priceSpecification']??$actual;
  $ok=($p['price']??null)===$c[4] && ($p['priceCurrency']??null)===$c[5] &&
   ($p['referenceQuantity']['unitCode']??null)===$c[6] &&
   ($c[7]===null?!isset($p['referenceQuantity']):($p['referenceQuantity']['value']??null)===(float)$c[7]);
 }
 echo ($ok?'PASS':'FAIL').' '.($i+1).PHP_EOL;
 if(!$ok)$failed++;
}
$extra=[
 [SchemaStudioPrice::offer('100 EUR','','','','RUB')['priceCurrency']??null,'EUR'],
 [SchemaStudioPrice::offer('100','','','','RUB')['priceCurrency']??null,'RUB'],
 [SchemaStudioPrice::offer('100 EUR','RUB','','','RUB'),null],
 [SchemaStudioPrice::offer('100','XXX','','','RUB'),null],
];
foreach($extra as $j=>$pair){$ok=$pair[0]===$pair[1];echo ($ok?'PASS':'FAIL').' fallback '.($j+1).PHP_EOL;if(!$ok)$failed++;}
exit($failed?1:0);
