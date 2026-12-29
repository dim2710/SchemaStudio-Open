"""Configured Gallery/reviews in real Chromium, mock MODX AJAX; actual PHP validation."""
import json, pathlib, os, subprocess
from playwright.sync_api import sync_playwright
root=pathlib.Path(__file__).resolve().parents[1]
config=root/'schemastudio/model/schemastudio/config'
registry=f'require "{config}/propertyregistry.class.php";require "{config}/instanceconfig.class.php";'
seed=json.loads(subprocess.check_output(['php','-r',registry+'echo json_encode(["manifest"=>SchemaStudioTemplateConfig::manifest(),"fields"=>SchemaStudioTemplateConfig::fields(),"field_labels"=>SchemaStudioTemplateConfig::fieldLabels(),"itemlist"=>["version"=>1,"types"=>SchemaStudioPropertyRegistry::manifest(),"galleryFields"=>SchemaStudioInstanceConfig::galleryFields(),"maxInstances"=>SchemaStudioInstanceConfig::MAX_INSTANCES]]);']))
defs=json.loads(subprocess.check_output(['php','-r',f'require "{config}/globalconfig.class.php";echo json_encode(["config"=>SchemaStudioGlobalConfig::defaults(),"sources"=>SchemaStudioGlobalConfig::sourceOptions()]);']))
assets=root/'assets/components/schemastudio/mgr'
mock='''window.SchemaStudioCMP={connector:'mock',resource_id:0};let seed=SEED,defs=GLOBALDEFS,calls=[],wrongTarget=false,token='a'.repeat(64),base={version:'2.0',enabled:false,blocks:{}};
window.MODx={Ajax:{request(req){let p=req.params;calls.push({...p});let o={},key=p.scope==='global'?p.context_key:p.scope==='resource'?Number(p.resource_id):Number(p.template_id),c;
if(p.op==='init')o={...seed,templates:[{id:7,name:'Услуги'}],all_tvs:[{name:'team',caption:'Команда'},{name:'price',caption:'Цена'},{name:'reviews',caption:'Отзывы'},{name:'score',caption:'Оценка'},{name:'low',caption:'Нижняя граница'},{name:'high',caption:'Верхняя граница'},{name:'count',caption:'Количество'}]};
else if(p.op==='overview')o={templates:[{id:7,name:'Услуги',count:1,blocks:0,enabled:false}]};
else if(p.op==='directory')o={rows:[{id:21,name:'Страница',context:'web',template:7,published:true,individual:false}],more:false};
else if(p.op==='load')o={scope:'template',key:Number(p.template_id),revision:token,exists:false,legacy:false,config:base,resources:[{id:21,name:'Страница',context:'web'}],count:1,tvs:[{name:'team',caption:'Команда'},{name:'price',caption:'Цена'},{name:'reviews',caption:'Отзывы'},{name:'score',caption:'Оценка'},{name:'low',caption:'Нижняя граница'},{name:'high',caption:'Верхняя граница'},{name:'count',caption:'Количество'}]};
else if(p.op==='global_contexts')o={contexts:[{key:'web',name:'Site'},{key:'other',name:'Other'}],sources:defs.sources};
else if(p.op==='global_load')o={scope:'global',key:p.context_key,revision:'c'.repeat(64),exists:false,legacy:false,config:defs.config,resources:[{id:21,name:'Страница'}],settings:{site_url:'https://example.test/ '}};
else if(p.op==='versioned_read')o={scope:p.scope,key,revision:'b'.repeat(64),exists:false,legacy:false,config:null};
else if(p.op==='versioned_preview'&&p.scope==='global'){c=JSON.parse(p.config_json);o={scope:p.scope,key,previewOnly:true,resource:{id:Number(p.global_resource_id),name:'Страница'},graph:{'@context':'https://schema.org','@graph':c.person.enabled?[{'@type':'Person',name:c.person.properties.name.value}]:[]},diagnostics:[],issues:[]};}
else if(p.op==='versioned_preview'){c=JSON.parse(p.config_json);o={scope:p.scope,key:wrongTarget?99:key,previewOnly:true,jsonBudgetOk:true,resource:{id:Number(p.resource_id),name:'Страница',url:'https://example.test/21/'},graph:{'@context':'https://schema.org','@graph':c.instances.filter(i=>i.enabled&&i.list.source!=='gallery').map(i=>({'@type':'ItemList','@id':'https://example.test/21/#list-'+i.id,name:i.name,numberOfItems:1}))},listStats:Object.fromEntries(c.instances.map(i=>[i.id,{found:1,accepted:1,generated:i.list.source==='gallery'?0:1,excluded:i.list.source==='gallery'?1:0,truncated:false}])),issues:(c.extension&&c.extension.reviews||[]).filter(r=>r.config.enabled).map(()=>({stage:'Review',reason:'review_visibility_unconfirmed'})),diagnostics:[],warnings:['Черновик не опубликован']};}
else if(p.op==='versioned_export')o={scope:p.scope,key,file:{format:p.scope==='global'?'schemastudio/global-config':'schemastudio/config',format_version:['2.1','1.1'].includes(JSON.parse(p.config_json).version)?2:1,...(p.scope==='global'?{}:{scope:p.scope}),config:JSON.parse(p.config_json)}};
else if(p.op==='versioned_import')o={scope:p.scope,key,config:JSON.parse(p.config_json).config,warnings:[]};
else {setTimeout(()=>req.listeners.failure.fn({message:'Unexpected operation '+p.op}),5);return;}
setTimeout(()=>req.listeners.success.fn({success:true,object:o}),5);}}};'''.replace('GLOBALDEFS',json.dumps(defs,ensure_ascii=False))
helpers=config.parent/'helpers'
php_boot=(f'require "{helpers}/managerpresentation.class.php";require "{config}/configenvelope.class.php";'
          'class LocaleFixture {function getOption($k,$o=null,$d=null){return $k==="cultureKey"?getenv("SS_TEST_LOCALE"):$d;}'
          'function getVersionData(){return ["full_version"=>"3.2.5-pl"];}}'
          '$m=new LocaleFixture();$p=new SchemaStudioManagerPresentation($m);'
          'echo json_encode(["cmp"=>SchemaStudioManagerLexicon::cmp($m),"diag"=>SchemaStudioManagerLexicon::diagnostics($m),'
          '"manifest"=>$p->manifest(SchemaStudioTemplateConfig::manifest()),"fields"=>$p->fields(SchemaStudioTemplateConfig::fieldLabels())]);')
validate_code=f'require "{config}/configenvelope.class.php";echo SchemaStudioConfigEnvelope::encode(SchemaStudioConfigEnvelope::decode(stream_get_contents(STDIN)));'
def validate(c):
    return json.loads(subprocess.check_output(['php','-r',validate_code],input=json.dumps(c).encode()))
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('SS_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
    outputs=[]
    for lang in ('ru','en'):
        loc=json.loads(subprocess.check_output(['php','-r',php_boot],env={**os.environ,'SS_TEST_LOCALE':lang}))
        d=loc['cmp']; diag=loc['diag']; boot={**seed,'manifest':loc['manifest'],'field_labels':loc['fields']}
        server=mock.replace('SEED',json.dumps(boot,ensure_ascii=False))
        server+='\nObject.assign(window.SchemaStudioCMP,'+json.dumps({'managerLanguage':lang,'cmpLexicon':d,'diagnosticLexicon':diag},ensure_ascii=False)+');'
        html='<meta charset="utf-8"><style>'+(assets/'css/studio.css').read_text()+'</style><div id="ss-studio" class="ss-studio"></div><script>'+server+'</script><script>'+(assets/'js/studio.js').read_text()+'</script>'
        page=browser.new_page(viewport={'width':1450,'height':1000},accept_downloads=True);page.set_default_timeout(5000);errors=[];page.on('pageerror',lambda e:errors.append(str(e)));page.on('dialog',lambda a:a.accept());page.set_content(html)
        def btn(k):return page.get_by_role('button',name=d[k],exact=True)
        def label(k):return page.get_by_label(d[k],exact=True)
        def add(kind,selector=None):
            btn('add_block').click();page.get_by_placeholder(d['editor_name_or_schema_org_type']).fill(kind)
            row=page.locator(selector) if selector else page.locator('.ss-catalog-list .ss-graph-row').filter(has=page.get_by_text(kind,exact=True))
            row.get_by_role('button',name=d['editor_add'],exact=True).click()
        def count(op):return page.evaluate('(op)=>calls.filter(x=>x.op===op).length',op)
        def preview():
            page.get_by_role('button',name=diag['preview_title'],exact=True).click();page.locator('dialog[open]').wait_for();payload=json.loads(page.evaluate("calls.filter(x=>x.op==='versioned_preview').at(-1).config_json"));page.get_by_role('button',name=diag['close'],exact=True).click();return payload
        def report(name):print('PASS '+lang+' '+name,flush=True)
        page.locator('.ss-nav').get_by_role('button',name=d['templates'],exact=True).click();btn('open').click();page.wait_for_selector('.ss-add .ss-btn:enabled');add('Service');page.get_by_text(d['markup_enabled'],exact=True).click();add('ItemList','.ss-itemlist-catalog')
        label('item_list_name').fill('Фото / gallery');label('item_member_type').select_option('ImageObject');label('list_source').select_option('gallery');label('item_album_id').fill('7');page.get_by_label(d['item_property_prefix']+'contentUrl',exact=True).check()
        assert not page.locator('.ss-display-selection input[type=number]').count();c=preview();assert 'selection' not in c['instances'][0]['list'];validate(c);report('unconfirmed Gallery remains a draft')
        label('display_confirm').check();label('display_limit').fill('2');label('display_offset').fill('1');label('display_order').select_option('rank');label('display_direction').select_option('DESC');c=preview();assert c['instances'][0]['list']['selection']=={'limit':2,'offset':1,'order':'rank','direction':'DESC'};validate(c);report('Gallery limit offset order and PHP roundtrip')
        label('display_limit').fill('201');before=count('versioned_preview');page.get_by_role('button',name=diag['preview_title'],exact=True).click();page.get_by_role('alert').filter(has_text=d['display_invalid']).wait_for();assert count('versioned_preview')==before;label('display_limit').fill('2');report('invalid Gallery limit rejected before AJAX')
        label('list_source').select_option('gallery-tv');assert not label('display_confirm').is_checked();page.locator('.ss-instance-settings select').nth(2).select_option('team');label('display_confirm').check();label('display_limit').fill('5');validate(preview());report('source change resets display selection')
        add('Review','.ss-review-catalog');label('editor_reviewed_entity').select_option('ServicePage');label('editor_review_source').select_option('migx');label('editor_review_list_tv').select_option('reviews');label('editor_review_row_key').fill('uid')
        for k,v in [('authorName','author'),('body','text'),('ratingValue','rating'),('worstRating','low'),('bestRating','high')]:
            page.get_by_label(d['editor_review']+' '+k,exact=True).check();page.get_by_label(d['editor_review']+d['editor_value']+k,exact=True).fill(v)
        label('display_confirm').check();label('display_limit').fill('1');label('display_direction').select_option('DESC');label('display_filter_keys').check();label('display_row_keys').fill('1, 3');label('editor_aggregate_rating_mode').select_option('calculated');label('display_aggregate').check();label('display_complete').check()
        c=preview();r=c['extension']['reviews'][0]['config'];assert r['list']['selection']=={'limit':1,'offset':0,'order':'source','direction':'DESC','keys':['1','3']};assert r['aggregate']['displayed'] is True and r['aggregate']['complete'] is True;validate(c);report('MIGX visible selection and separate aggregate declaration')
        label('display_aggregate').uncheck();c=preview();a=c['extension']['reviews'][0]['config']['aggregate'];assert 'displayed' not in a and 'complete' not in a;validate(c);report('aggregate off removes completeness declaration')
        label('editor_review_source').select_option('parents');page.get_by_placeholder(d.get('ids_placeholder','21, 35, 48')).fill('31');assert not label('display_confirm').is_checked();label('display_confirm').check();label('display_order').select_option('publishedon');label('display_direction').select_option('DESC');label('display_limit').fill('3');c=preview();r=c['extension']['reviews'][0]['config'];assert r['list']['source']=='parents' and r['list']['value']=='31' and r['list']['selection']['order']=='publishedon';validate(c);report('parent-resource selection reset and sort')
        with page.expect_download() as dl:btn('export_json').click()
        file=json.loads(pathlib.Path(dl.value.path()).read_bytes());assert file['config']==c;assert not count('versioned_save');assert btn('save').is_disabled();assert not errors,errors;report('export preserves configuration and persistence gate')
        norm=validate(c)
        for i in norm['instances']:i['id']='i-'+'0'*32
        outputs.append(norm);page.close()
    assert outputs[0]==outputs[1];print('PASS RU EN identical validated configuration')
    browser.close()
