<?php
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/directory-test.php';
class SS028PresentationModx extends DirectoryModxDouble {
    public $managerLocale='en', $managerLanguage='en',$managerVersion='3.2.5-pl';
    function getOption($name,$opts=null,$default=null) {
        if($name==='cultureKey')return $this->managerLocale;
        if($name==='manager_language')return $this->managerLanguage;
        return parent::getOption($name,$opts,$default);
    }
    function getVersionData(){return ['full_version'=>$this->managerVersion];}
}
$lm=new SS028PresentationModx();$lm->resources=$d->resources;$lm->templates=$d->templates;$lm->stored=$d->stored;$lm->profiles=$d->profiles;$lm->settings=$d->settings;$lm->user=$d->user;
$lm->templates=[new modResource(['id'=>7,'templatename'=>'Название'])];
$e=action($lm,'init');$lm->managerLocale='ru';$r=action($lm,'init');
check($e['success']&&$r['success']&&$e['object']['manifest']['ServicePage']['label']==='Service'&&$r['object']['manifest']['ServicePage']['label']==='Услуга'&&$e['object']['itemlist']===$r['object']['itemlist'],'I18N-E actual init translates manifest and preserves registry');
check($e['object']['templates'][0]['name']==='No template'&&$r['object']['templates'][0]['name']==='Без шаблона'&&$e['object']['templates'][1]['name']==='Название'&&$e['object']['templates'][1]===$r['object']['templates'][1],'I18N-E actual init translates synthetic template only');
check($e['object']['field_labels']['pagetitle']==='Title'&&$r['object']['field_labels']['pagetitle']==='Заголовок','I18N-E actual init translates field names');
$lm->managerVersion='2.8.6-pl';$lm->managerLanguage='en';$v=action($lm,'init');check($v['object']['manifest']===$e['object']['manifest'],'I18N-E actual MODX 2 manager language wins over site culture');
$lm->managerVersion='3.2.5-pl';$lm->managerLocale='en';$admin=$lm->user;$lm->user=null;$f=action($lm,'init');$lm->managerLocale='ru';$fr=action($lm,'init');check(!$f['success']&&!$fr['success']&&$f['message']==='Insufficient permissions.'&&$fr['message']==='Недостаточно прав.','I18N-E actual denied access message localized without authorizing');$lm->user=$admin;
$lm->managerLocale='en';$ge=action($lm,'global_preview',['context_key'=>'web','global_resource_id'=>21,'config_json'=>$raw]);$lm->managerLocale='ru';$gr=action($lm,'global_preview',['context_key'=>'web','global_resource_id'=>21,'config_json'=>$raw]);
check($ge['success']&&$gr['success']&&$ge['object']['graph']===$gr['object']['graph']&&$ge['object']['resource']===$gr['object']['resource'],'I18N-E actual global preview graph and resource unchanged across languages');
check(in_array('Global entity generated.',array_column($ge['object']['diagnostics'],'message'),true)&&in_array('Глобальная сущность сформирована.',array_column($gr['object']['diagnostics'],'message'),true),'I18N-E actual global preview diagnostic text localized');
