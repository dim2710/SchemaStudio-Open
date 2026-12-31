"""Single ItemList catalog and legacy-format preservation. Real PHP metadata, mocked AJAX."""
import json, pathlib, os, subprocess
from playwright.sync_api import sync_playwright
root=pathlib.Path(__file__).resolve().parents[1]
config=root/'schemastudio/model/schemastudio/config'
registry=f'require "{config}/propertyregistry.class.php";require "{config}/instanceconfig.class.php";require "{config}/extensionconfig.class.php";'
seed=json.loads(subprocess.check_output(['php','-r',registry+'echo json_encode(["manifest"=>SchemaStudioTemplateConfig::manifest(),"fields"=>SchemaStudioTemplateConfig::fields(),"field_labels"=>SchemaStudioTemplateConfig::fieldLabels(),"itemlist"=>["version"=>1,"types"=>SchemaStudioPropertyRegistry::manifest(),"galleryFields"=>SchemaStudioInstanceConfig::galleryFields(),"maxInstances"=>SchemaStudioInstanceConfig::MAX_INSTANCES,"singletonTypes"=>SchemaStudioSingletonGraph::types(),"memberRoles"=>SchemaStudioExtensionConfig::memberRoles()]]);']))
defs=json.loads(subprocess.check_output(['php','-r',f'require "{config}/globalconfig.class.php";echo json_encode(["config"=>SchemaStudioGlobalConfig::defaults(),"sources"=>SchemaStudioGlobalConfig::sourceOptions()]);']))
assets=root/'assets/components/schemastudio/mgr'
mock='''window.SchemaStudioCMP={connector:'mock',resource_id:0};let seed=SEED,defs=GLOBALDEFS,calls=[],wrongTarget=false,token='a'.repeat(64),base={version:'2.0',enabled:false,blocks:{}};
window.MODx={Ajax:{request(req){let p=req.params;calls.push({...p});let o={},key=p.scope==='global'?p.context_key:p.scope==='resource'?Number(p.resource_id):Number(p.template_id),c;
if(p.op==='init')o={...seed,extended_enabled:true,templates:[{id:7,name:'Услуги'}],all_tvs:[{name:'team',caption:'Команда'},{name:'price',caption:'Цена'}]};
else if(p.op==='overview')o={templates:[{id:7,name:'Услуги',count:1,blocks:0,enabled:false}]};
else if(p.op==='directory')o={rows:[{id:21,name:'Страница',context:'web',template:7,published:true,individual:false}],more:false};
else if(p.op==='load')o={scope:'template',key:Number(p.template_id),revision:token,exists:false,legacy:false,config:base,resources:[{id:21,name:'Страница',context:'web'}],count:1,tvs:[{name:'team',caption:'Команда'},{name:'price',caption:'Цена'}]};
else if(p.op==='global_contexts')o={contexts:[{key:'web',name:'Site'},{key:'other',name:'Other'}],sources:defs.sources};
else if(p.op==='global_load')o={scope:'global',key:p.context_key,revision:'c'.repeat(64),exists:false,legacy:false,config:defs.config,resources:[{id:21,name:'Страница'}],settings:{site_url:'https://example.test/ '}};
else if(p.op==='versioned_read')o={scope:p.scope,key,revision:'b'.repeat(64),exists:false,legacy:false,config:null,globalTargets:{Person:true,Organization:true,LocalBusiness:false,WebSite:true}};
else if(p.op==='versioned_preview'&&p.scope==='global'){c=JSON.parse(p.config_json);o={scope:p.scope,key,previewOnly:true,resource:{id:Number(p.global_resource_id),name:'Страница'},graph:{'@context':'https://schema.org','@graph':c.person.enabled?[{'@type':'Person',name:c.person.properties.name.value}]:[]},diagnostics:[],issues:[]};}
else if(p.op==='versioned_preview'){c=JSON.parse(p.config_json);o={scope:p.scope,key:wrongTarget?99:key,previewOnly:true,jsonBudgetOk:true,resource:{id:Number(p.resource_id),name:'Страница',url:'https://example.test/21/'},graph:{'@context':'https://schema.org','@graph':c.instances.filter(i=>i.enabled&&i.list.source!=='gallery').map(i=>({'@type':'ItemList','@id':'https://example.test/21/#list-'+i.id,name:i.name,numberOfItems:1}))},listStats:Object.fromEntries(c.instances.map(i=>[i.id,{found:1,accepted:1,generated:i.list.source==='gallery'?0:1,excluded:i.list.source==='gallery'?1:0,truncated:false}])),issues:[],diagnostics:[],warnings:['Черновик не опубликован']};}
else if(p.op==='versioned_export')o={scope:p.scope,key,file:{format:p.scope==='global'?'schemastudio/global-config':'schemastudio/config',format_version:['2.1','1.1'].includes(JSON.parse(p.config_json).version)?2:1,...(p.scope==='global'?{}:{scope:p.scope}),config:JSON.parse(p.config_json)}};
else if(p.op==='versioned_import')o={scope:p.scope,key,config:JSON.parse(p.config_json).config,warnings:[]};
else {setTimeout(()=>req.listeners.failure.fn({message:'Unexpected operation '+p.op}),5);return;}
setTimeout(()=>req.listeners.success.fn({success:true,object:o}),5);}}};'''.replace('SEED',json.dumps(seed,ensure_ascii=False)).replace('GLOBALDEFS',json.dumps(defs,ensure_ascii=False))
html='<meta charset="utf-8"><style>'+ (assets/'css/studio.css').read_text()+'</style><div id="ss-studio" class="ss-studio"></div><script>'+mock+'</script><script>'+pathlib.Path(os.environ.get('SS_LEGACY_CATALOG_JS',str(assets/'js/studio.js'))).read_text()+'</script>'
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('SS_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
    page=browser.new_page(viewport={'width':1450,'height':1000},accept_downloads=True);page.set_default_timeout(5000);errors=[];page.on('pageerror',lambda e:errors.append(str(e)));confirm=[True]
    page.on('dialog',lambda d:d.accept() if confirm[0] else d.dismiss());page.set_content(html)
    def btn(name):return page.get_by_role('button',name=name,exact=True)
    def add(typ,universal=False):
        btn('+ Добавить блок').click();page.get_by_placeholder('Название или тип Schema.org').fill(typ)
        loc=page.locator('.ss-itemlist-catalog') if universal else page.locator('.ss-review-catalog') if typ=='Review' else page.locator('.ss-catalog-list .ss-graph-row').filter(has=page.get_by_text(typ,exact=True))
        loc.get_by_role('button',name='Добавить',exact=True).click()
    def select_block(typ):page.locator('.ss-blockname').filter(has=page.get_by_text(typ,exact=True)).click()
    def count(op):return page.evaluate('(op)=>calls.filter(x=>x.op===op).length',op)
    def preview():
        btn('Предпросмотр JSON-LD').click();page.locator('dialog[open]').wait_for();payload=json.loads(page.evaluate("calls.filter(x=>x.op==='versioned_preview').at(-1).config_json"));btn('Закрыть').click();return payload
    def upload(raw,global_=False):
        with page.expect_file_chooser() as fc:btn('Импорт JSON').click()
        fc.value.set_files({'name':'draft.json','mimeType':'application/json','buffer':raw});page.locator('.ss-operation').filter(has_text='Импорт в редактор' if global_ else 'Конфигурация загружена в редактор').wait_for()
    def download():
        with page.expect_download() as dl:btn('Экспорт JSON').click()
        return pathlib.Path(dl.value.path()).read_bytes()
    def prop(k,v):
        page.get_by_label('Свойство сущности '+k,exact=True).check();page.get_by_label('Значение сущности '+k,exact=True).fill(v)
    page.locator('.ss-nav').get_by_role('button',name='Шаблоны',exact=True).click();btn('Открыть').click();page.wait_for_selector('.ss-add .ss-btn:enabled')
    page.get_by_text('Микроразметка включена',exact=True).click()
    def catalog(query='ItemList'):
        btn('+ Добавить блок').click();page.get_by_placeholder('Название или тип Schema.org').fill(query);return page.locator('.ss-catalog-list')
    def add_legacy():
        rows=catalog()
        if os.environ.get('SS_LEGACY_CATALOG_JS'):
            rows.locator('.ss-graph-row').filter(has_text='ItemList — связанные услуги (совместимость)').get_by_role('button',name='Добавить',exact=True).click()
        else:
            assert rows.locator('.ss-graph-row').count()==1
            row=rows.locator('.ss-itemlist-catalog');choice=row.get_by_label('Формат списка');assert not choice.is_visible();row.locator('summary').click();choice.select_option('legacy');row.get_by_role('button',name='Добавить',exact=True).click()
    add_legacy()
    raw=download();payload=json.loads(raw)['config'];assert payload['version']=='2.0' and set(payload['blocks'])=={'RelatedServices'}
    expected={k:v['default'] for k,v in seed['manifest']['RelatedServices']['properties'].items()}
    assert payload['blocks']['RelatedServices']=={'enabled':True,'properties':expected,'list':{'source':'children','value':''}}
    assert payload['mainEntity']=='none'
    if os.environ.get('SS_LEGACY_CATALOG_JS'):
        print(json.dumps(payload,ensure_ascii=False,sort_keys=True));browser.close();raise SystemExit(0)
    oldfile=os.environ.get('SS_LEGACY_EXPECTED_JSON')
    if oldfile:assert json.loads(pathlib.Path(oldfile).read_text())==payload
    print('PASS one catalog entry routes to unchanged legacy defaults, baseline payload parity')
    rows=catalog();assert rows.locator('.ss-graph-row').count()==1 and not rows.locator('details').count();rows.locator('.ss-itemlist-catalog').get_by_role('button',name='Добавить',exact=True).click()
    new=json.loads(download())['config'];assert new['version']=='2.1' and new['blocks']==payload['blocks'] and len(new['instances'])==1
    print('PASS existing legacy config and repeatable universal list coexist unchanged')
    new['blocks']['RelatedServices']['enabled']=False;new['blocks']['RelatedServices']['properties']['listName']={'enabled':True,'source':'tv','value':'team'};new['blocks']['RelatedServices']['list']={'source':'ids','value':'31,32'}
    upload(json.dumps({'format':'schemastudio/config','format_version':2,'scope':'template','config':new}).encode());page.wait_for_selector('.ss-add .ss-btn:enabled')
    rows=catalog('RelatedServices');assert rows.locator('.ss-graph-row').count()==1
    row=rows.locator('.ss-itemlist-catalog');row.locator('summary').click();row.get_by_label('Формат списка').select_option('legacy');row.get_by_role('button',name='Добавить',exact=True).click()
    reenabled=json.loads(download())['config'];new['blocks']['RelatedServices']['enabled']=True;assert reenabled==new
    print('PASS imported disabled legacy list re-enabled without losing TV name, ID selection or universal instance')
    rows=catalog();assert rows.locator('.ss-graph-row').count()==1;rows.locator('.ss-itemlist-catalog').get_by_role('button',name='Добавить',exact=True).click();both=json.loads(download())['config'];assert both['blocks']==new['blocks'] and both['instances'][0]==new['instances'][0] and len(both['instances'])==2
    print('PASS universal list remains repeatable after legacy re-enable')
    subprocess.run(['php','-r',f'require "{config}/configenvelope.class.php";SchemaStudioConfigEnvelope::unpack(stream_get_contents(STDIN),"template");'],input=download(),check=True)
    print('PASS combined legacy and universal export accepted by PHP envelope')
    assert not errors,errors;assert not count('versioned_save');browser.close()
