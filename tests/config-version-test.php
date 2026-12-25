<?php
if (PHP_SAPI !== 'cli') {http_response_code(403);exit;}
require __DIR__.'/graph-test.php';

$v=clone $m;
$v->stored['template'][7]=stored($config);
unset($v->stored['resource'][21]);
$generator=new SchemaStudio($v);

foreach (['2.1','3.0','unknown',null,2,[]] as $version) {
    $bad=$legacy;
    $bad['version']=$version;
    $label=json_encode($version);

    $v->stored['resource'][21]=stored($bad);
    check($generator->buildGraph(21)['graph']===[],
        'SS028 unsupported resource version '.$label);

    unset($v->stored['resource'][21]);
    $v->stored['template'][7]=stored($bad);
    check($generator->buildGraph(21)['graph']===[],
        'SS028 unsupported template version '.$label);

    $v->stored['template'][7]=stored($config);
    check($generator->buildGraph(21,$bad)['graph']===[],
        'SS028 unsupported override version '.$label);
}

$bad=$legacy;
$bad['version']='2.1';
$v->stored['resource'][21]=stored($bad);
check($generator->render()==='','SS028 unsupported version render empty');

$v->stored['resource'][21]=stored($legacy);
check(count($generator->buildGraph(21)['graph'])===1,
    'SS028 legacy 1.0 retained');

unset($legacy['version']);
$v->stored['resource'][21]=stored($legacy);
check(count($generator->buildGraph(21)['graph'])===1,
    'SS028 unversioned legacy retained');

unset($v->stored['resource'][21]);
check(count($generator->buildGraph(21)['graph'])===6,
    'SS028 version 2.0 retained');

echo 'SS028 CONFIG VERSION PASS'.PHP_EOL;
