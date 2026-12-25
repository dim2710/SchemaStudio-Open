<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require dirname(__DIR__).'/schemastudio/model/schemastudio/helpers/managerlexicon.class.php';
function lcCheck($condition,$name) {if(!$condition) {fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);} echo 'PASS SS028 I18N '.$name.PHP_EOL;}
function lcTopic($lang,$topic) {$_lang=[];require dirname(__DIR__).'/schemastudio/lexicon/'.$lang.'/'.$topic.'.inc.php';return $_lang;}
$ru=lcTopic('ru','diagnostics');$en=lcTopic('en','diagnostics');
lcCheck(count($ru)>100&&array_keys($ru)===array_keys($en),'diagnostic lexicon key parity');
$dr=lcTopic('ru','default');$de=lcTopic('en','default');
lcCheck(array_keys($dr)===array_keys($de),'default settings lexicon parity');
class SS028LexiconDouble {
    public $topics=[],$ok=true;
    function load($topic) {$this->topics[]=$topic;return $this->ok;}
}
class SS028LexiconModxDouble {
    public $lexicon,$culture='ru',$managerLanguage='en',$version='3.2.5-pl',$overrides=[],$calls=[];
    function __construct() {$this->lexicon=new SS028LexiconDouble();}
    function getVersionData() {return ['full_version'=>$this->version];}
    function getOption($name,$opts=null,$default=null) {if($name==='cultureKey') return $this->culture;if($name==='manager_language')return $this->managerLanguage;throw new RuntimeException('Unexpected language source');}
    function lexicon($key,$params=[],$lang='') {$this->calls[]=[$key,$lang];return $this->overrides[$key]??$key;}
}
$m=new SS028LexiconModxDouble();$r=SchemaStudioManagerLexicon::diagnostics($m);
lcCheck($r['preview_title']==='Предпросмотр JSON-LD'&&$m->lexicon->topics===['ru:schemastudio:diagnostics'],'Russian runtime culture and native topic');
$m->culture='en';$r=SchemaStudioManagerLexicon::diagnostics($m);
lcCheck($r['preview_title']==='JSON-LD preview'&&end($m->lexicon->topics)==='en:schemastudio:diagnostics'&&end($m->calls)[1]==='en','English runtime culture and explicit native language');
$m->culture='en';$m->managerLanguage='ru';$m->version='2.8.6-pl';$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='Предпросмотр JSON-LD','MODX 2 manager language overrides site culture');
$m->version='3.0.4-pl';$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='JSON-LD preview','MODX 3 ignores obsolete manager language setting');
$m->culture='ru_RU';$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='Предпросмотр JSON-LD','Russian regional locale');
$m->culture='../../ru';$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='JSON-LD preview','unsupported culture uses English only');
$m->culture='en';$m->overrides['schemastudio.diagnostic.preview_title']='Custom preview';$m->overrides['schemastudio.diagnostic.row']="\xff";
$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='Custom preview'&&$r['row']==='row ','native override and invalid UTF-8 fallback');
$m->lexicon->ok=false;$r=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($r['preview_title']==='JSON-LD preview','native topic unavailable uses bundled fallback');
$m->lexicon->ok=true;$m->overrides['schemastudio.diagnostic.preview_title']='</script><script>marker</script>';
$r=SchemaStudioManagerLexicon::diagnostics($m);$j=json_encode($r,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
lcCheck(strpos($j,'</script>')===false&&json_decode($j,true)===$r,'bootstrap JSON hex encoding retains text safely');

$cr=lcTopic('ru','cmp');$ce=lcTopic('en','cmp');
lcCheck(count($cr)===465&&array_keys($cr)===array_keys($ce),'CMP key parity');
$m=new SS028LexiconModxDouble();$m->culture='en';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['overview']==='Overview'&&$r['save']==='Save'&&end($m->lexicon->topics)==='en:schemastudio:cmp','CMP native English topic');
$m->version='2.8.6-pl';$m->managerLanguage='ru';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['overview']==='Обзор'&&$r['save']==='Сохранить','CMP uses same manager language selection');
$m->version='3.2.5-pl';$m->culture='en';$m->overrides=['schemastudio.cmp.overview'=>'Custom overview','schemastudio.cmp.save'=>"\xff"];$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['overview']==='Custom overview'&&$r['save']==='Save'&&!isset($r['preview_title_invalid']),'CMP native override and invalid entry fallback');
$m->lexicon->ok=false;$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['overview']==='Overview'&&$r['resource_count']==='Resources: ','CMP bundled fallback preserves spacing');
$d=SchemaStudioManagerLexicon::diagnostics($m);lcCheck($d['preview_title']==='JSON-LD preview'&&!isset($d['overview']),'CMP and diagnostic topics remain separate');

$m=new SS028LexiconModxDouble();$m->culture='en';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck(count($r)===465&&$r['item_generic_list']==='Universal list'&&$r['price_tariffs']==='Tariffs'&&$r['price_from']==='From','I18N-C English ItemList and price entries');
$m->culture='ru';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['item_generic_list']==='Универсальный список'&&$r['price_tariffs']==='Тарифы'&&$r['price_from']==='От','I18N-C Russian ItemList and price entries');
$m->culture='en';$m->overrides=['schemastudio.cmp.price_currency'=>'Custom currency','schemastudio.cmp.price_tariff_name'=>"\xff"];$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['price_currency']==='Custom currency'&&$r['price_tariff_name']==='Tariff name','I18N-C native override and fallback');

$m=new SS028LexiconModxDouble();$m->culture='en';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck(count($r)===465&&$r['editor_reviews_and_aggregate_rating']==='Reviews and aggregate rating'&&$r['editor_opening_hours']==='Opening hours'&&$r['editor_commerce']==='Commerce','I18N-D English extended editor entries');
$m->culture='ru';$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['editor_reviews_and_aggregate_rating']==='Отзывы и совокупный рейтинг'&&$r['editor_opening_hours']==='График работы'&&$r['editor_commerce']==='Коммерция','I18N-D Russian extended editor entries');
$m->culture='en';$m->overrides=['schemastudio.cmp.editor_block_catalog'=>'Custom catalog','schemastudio.cmp.editor_reviews_and_aggregate_rating'=>"\xff"];$r=SchemaStudioManagerLexicon::cmp($m);
lcCheck($r['editor_block_catalog']==='Custom catalog'&&$r['editor_reviews_and_aggregate_rating']==='Reviews and aggregate rating','I18N-D native override and fallback');
