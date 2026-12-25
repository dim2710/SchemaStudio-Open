"""Review editor DOM + AJAX contract; candidate graph is a mock, not real MODX."""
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
setTimeout(()=>req.listeners.success.fn({success:true,object:o}),5);}}};'''.replace('SEED',json.dumps(seed,ensure_ascii=False)).replace('GLOBALDEFS',json.dumps(defs,ensure_ascii=False))
html='<meta charset="utf-8"><style>'+ (assets/'css/studio.css').read_text()+'</style><div id="ss-studio" class="ss-studio"></div><script>'+mock+'</script><script>'+(assets/'js/studio.js').read_text()+'</script>'
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('SS_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
    page=browser.new_page(viewport={'width':1450,'height':1000},accept_downloads=True);page.set_default_timeout(5000);errors=[];page.on('pageerror',lambda e:errors.append(str(e)));confirm=[True]
    page.on('dialog',lambda d:d.accept() if confirm[0] else d.dismiss());page.set_content(html)
    def btn(name):return page.get_by_role('button',name=name,exact=True)
    def add(typ,universal=False):
        btn('+ Добавить блок').click();page.get_by_placeholder('Название или тип Schema.org').fill(typ)
        loc=page.locator('.ss-itemlist-catalog') if universal else page.locator('.ss-catalog-list .ss-graph-row').filter(has=page.get_by_text(typ,exact=True))
        loc.get_by_role('button',name='Добавить',exact=True).click()
    def select_block(typ):page.locator('.ss-blockname').filter(has=page.get_by_text(typ,exact=True)).click()
    def count(op):return page.evaluate('(op)=>calls.filter(x=>x.op===op).length',op)
    def preview():
        btn('Предпросмотр JSON-LD').click();page.locator('dialog[open]').wait_for();payload=json.loads(page.evaluate("calls.filter(x=>x.op==='versioned_preview').at(-1).config_json"));btn('Закрыть').click();return payload
    def upload(raw,global_=False):
        with page.expect_file_chooser() as fc:btn('Импорт JSON').click()
        fc.value.set_files({'name':'draft.json','mimeType':'application/json','buffer':raw});page.locator('.ss-operation').filter(has_text='Импорт в редактор' if global_ else 'Расширенный черновик загружен').wait_for()
    def download():
        with page.expect_download() as dl:btn('Экспорт JSON').click()
        return pathlib.Path(dl.value.path()).read_bytes()
    def prop(k,v):
        page.get_by_label('Свойство сущности '+k,exact=True).check();page.get_by_label('Значение сущности '+k,exact=True).fill(v)
    def review_card(i):return page.locator('.ss-review-card').nth(i)
    def review_select(i,label,v):review_card(i).get_by_label(label,exact=True).select_option(v)
    def review_map(i,prefix,k,source,v):
        c=review_card(i);c.get_by_label(prefix+' '+k,exact=True).check();c.get_by_label(prefix+' источник '+k,exact=True).select_option(source)
        loc=c.get_by_label(prefix+' значение '+k,exact=True)
        if source=='row':loc.fill(v)
        else:loc.select_option(v)
    def add_review():
        btn('+ Добавить блок').click();page.get_by_placeholder('Название или тип Schema.org').fill('Review');page.locator('.ss-review-catalog').get_by_role('button',name='Добавить',exact=True).click()
    page.locator('.ss-nav').get_by_role('button',name='Шаблоны',exact=True).click();btn('Открыть').click();page.wait_for_selector('.ss-add .ss-btn:enabled');add('WebPage');page.get_by_text('Микроразметка включена',exact=True).click();add('Service');add_review();assert page.locator('.ss-review-card').count()==1;assert review_card(0).get_by_label('Оцениваемая сущность',exact=True).input_value()=='';assert btn('Сохранить').is_disabled();before=count('versioned_preview');btn('Предпросмотр JSON-LD').click();page.get_by_role('alert').filter(has_text='уникальную оцениваемую сущность').wait_for();assert count('versioned_preview')==before;print('PASS Review catalog explicit subject and no premature save')
    review_select(0,'Оцениваемая сущность','ServicePage');review_select(0,'Источник отзывов','migx');review_select(0,'TV списка отзывов','reviews');review_card(0).get_by_label('Ключ строки отзыва',exact=True).fill('uid');review_map(0,'Отзыв','authorName','row','author');review_map(0,'Отзыв','body','row','text');assert not review_card(0).get_by_label('Отзыв worstRating',exact=True).count();p=preview();assert p['extension']['reviews'][0]['config']['properties']['body']['value']=='text';assert p['extension']['reviews'][0]['config']['aggregate']['mode']=='none';assert 'ratingValue' not in p['extension']['reviews'][0]['config']['properties'];assert not review_card(0).locator('option[value="manual"]').count();print('PASS MIGX text-only review with stable custom row key and no manual member values')
    review_map(0,'Отзыв','ratingValue','row','stars');assert review_card(0).get_by_label('Отзыв worstRating',exact=True).is_visible();review_map(0,'Отзыв','worstRating','row','low');review_map(0,'Отзыв','bestRating','row','high');review_map(0,'Отзыв','authorType','row','authorType');review_select(0,'Режим совокупного рейтинга','calculated');p=preview();assert p['extension']['reviews'][0]['config']['aggregate']['mode']=='calculated';assert p['extension']['reviews'][0]['config']['properties']['worstRating']['value']=='low';print('PASS rating automatically reveals scale mapping; calculated aggregate only with list')
    btn('+ Добавить оцениваемую сущность').click();assert not review_card(1).locator('select[aria-label="Оцениваемая сущность"] option[value="ServicePage"]').count();review_select(1,'Оцениваемая сущность','Organization');assert not review_card(1).locator('select[aria-label="Режим совокупного рейтинга"] option[value="calculated"]').count();review_select(1,'Режим совокупного рейтинга','authoritative');
    for key,val in [('ratingValue','score'),('worstRating','low'),('bestRating','high'),('ratingCount','count')]:review_map(1,'Рейтинг',key,'tv',val)
    p=preview();assert len(p['extension']['reviews'])==2 and p['extension']['reviews'][1]['config']['list'] is None;assert p['extension']['reviews'][1]['config']['properties']==[];assert p['extension']['reviews'][1]['config']['aggregate']['properties']['ratingCount']['value']=='count';print('PASS separate company aggregate without review list or duplicate subject')
    review_select(1,'Режим совокупного рейтинга','none');review_select(1,'Режим совокупного рейтинга','authoritative');assert review_card(1).get_by_label('Рейтинг значение ratingCount',exact=True).input_value()=='count';confirm[0]=False;review_select(0,'Источник отзывов','children');assert review_card(0).get_by_label('Источник отзывов',exact=True).input_value()=='migx';confirm[0]=True;print('PASS inactive aggregate mappings retained and incompatible source switch requires confirmation')
    btn('Предпросмотр JSON-LD').click();page.locator('dialog[open]').wait_for();btn('Диагностика').click();page.get_by_text('Видимость отзывов не подтверждена.',exact=True).first.wait_for();btn('Закрыть').click();raw=download();assert json.loads(raw)['config']==p;upload(raw);page.locator('.ss-blockname').filter(has_text='Отзывы и рейтинг').click();assert review_card(0).get_by_label('Отзыв значение ratingValue',exact=True).input_value()=='stars';assert btn('Сохранить').is_disabled();print('PASS visibility warning and exact extended draft import/export')
    if os.environ.get('SS_REVIEW_DRAFT'):pathlib.Path(os.environ['SS_REVIEW_DRAFT']).write_bytes(raw)
    review_select(0,'Источник отзывов','children');assert not review_card(0).get_by_label('Отзыв значение authorName',exact=True).count();review_map(0,'Отзыв','authorName','field','pagetitle');review_map(0,'Отзыв','body','field','description');p2=preview();assert p2['extension']['reviews'][0]['config']['properties']['body']['source']=='field';assert p2['extension']['reviews'][1]['config']==p['extension']['reviews'][1]['config'];print('PASS resource-backed review mappings separate from company aggregate')
    select_block('Услуга');btn('Удалить блок').click();p3=preview();assert [r['subject'] for r in p3['extension']['reviews']]==['Organization'];page.locator('.ss-blockname').filter(has_text='Отзывы и рейтинг').click();review_card(0).get_by_role('button',name='Удалить настройки отзывов',exact=True).click();assert not page.locator('.ss-review-card').count();assert btn('Сохранить').is_enabled();assert not count('versioned_save') and not count('save') and not errors,errors;print('PASS explicit subject deletion removes dependent review only; final removal restores legacy draft')
    browser.close()
