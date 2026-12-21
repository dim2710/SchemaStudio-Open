<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }

require_once __DIR__.'/../schemastudio/model/schemastudio/config/templateconfig.class.php';

$config = SchemaStudioTemplateConfig::emptyConfig();
$config['enabled'] = true;
$config['blocks']['ServicePage'] = ['enabled'=>true, 'properties'=>[
    'name'=>['enabled'=>true, 'source'=>'field', 'value'=>'pagetitle'],
    'offers.price'=>['enabled'=>true, 'source'=>'manual', 'value'=>'1500'],
    'offers.priceCurrency'=>['enabled'=>true, 'source'=>'tv', 'value'=>'currency'],
    'offers.unitCode'=>['enabled'=>true, 'source'=>'tv', 'value'=>'unit'],
]];

SchemaStudioTemplateConfig::validate($config, true);
echo "PASS manual price with dynamic currency and unit\n";

$config['blocks']['ServicePage']['properties']['offers.priceCurrency']['enabled'] = false;
try {
    SchemaStudioTemplateConfig::validate($config, true);
} catch (InvalidArgumentException $exception) {
    echo "PASS a dynamic unit cannot replace a currency source\n";
    exit(0);
}

fwrite(STDERR, "FAIL manual price without a currency source was accepted because a dynamic unit was configured\n");
exit(1);
