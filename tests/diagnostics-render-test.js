'use strict';
const fs=require('fs'),vm=require('vm'),path=require('path'),assert=require('assert/strict');
const file=process.argv[2]||path.join(__dirname,'../assets/components/schemastudio/mgr/js/studio.js');
const src=fs.readFileSync(file,'utf8'),start=src.indexOf(' function diagnosticText('),end=src.indexOf('  // Extended Service price editor.',start);
assert(start>=0&&end>start,'diagnostic functions found in real source');
function el(tag,cls,text){return {tag,cls,text:text===undefined?'':String(text),children:[]};}
function append(parent,...children){parent.children.push(...children);return parent;}
const ctx=vm.createContext({el,append,S:{manifest:{RelatedServices:{label:'Связанные услуги'}}},instanceById:id=>id==='list'?{name:'Товары',properties:{name:{source:'manual',value:'SECRET-MANUAL'}}}:null});
vm.runInContext(src.slice(start,end),ctx);
let count=0;function ck(ok,msg){assert(ok,msg);count++;console.log('PASS '+msg);}
const flatten=n=>[n,...n.children.flatMap(flatten)];const texts=n=>flatten(n).map(x=>x.text).join('\n');
const body=el('div'),levels={error:'Ошибка',warning:'Предупреждение',info:'Информация',success:'Успешно'};
const item={id:22,name:'<img onerror=alert(1)>',edit_resource_id:22};
const a={level:'error',block:'RelatedServices',message:'Нет названия',item,source_type:'tv',source_key:'title'};
const b={level:'warning',block:'RelatedServices',message:'Нет цены',item,source_type:'manual',source_key:'SECRET-MANUAL'};
ctx.renderDiagnosticMessages([a,b,{level:'info',block:'RelatedServices',message:'Итого'}],body,'all',levels);
let nodes=flatten(body);ck(nodes.filter(n=>n.tag==='h3'&&n.text.includes('ресурс #22')).length===1,'same resource grouped across severity');
ck(nodes.filter(n=>n.tag==='a').length===1&&nodes.find(n=>n.tag==='a').href==='?a=resource/update&id=22','only relative authorized resource link');
ck(texts(body).includes('TV title')&&texts(body).includes('Ручное значение')&&!texts(body).includes('SECRET-MANUAL'),'configured source without manual value');
ck(nodes.some(n=>n.text.includes('<img onerror'))&&nodes.every(n=>n.tag!=='img'),'name remains text, not markup');
let filtered=el('div');ctx.renderDiagnosticMessages([a,b],filtered,'warning',levels);ck(texts(filtered).includes('Нет цены')&&!texts(filtered).includes('Нет названия'),'severity filter retained');
let invalid=el('div');ctx.diagnosticHeading(invalid,'row',{id:33,edit_resource_id:34},2);ck(!flatten(invalid).some(n=>n.tag==='a')&&texts(invalid).includes('строка 2'),'mismatched edit target rejected');
let readonly=el('div');ctx.diagnosticHeading(readonly,'row',{id:33},2);ck(!flatten(readonly).some(n=>n.tag==='a'),'readonly resource has no link');
let ext=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',instance:'list',item:{id:21,name:'Родитель',edit_resource_id:21},row:2,property:'name',reason:'required_missing',source_type:'row',source_key:'label',source_tv:'team'},{stage:'ItemList',instance:'list',item:{id:21},row:2,property:'other',reason:'invalid_value'}],issuesTruncated:true},ext,true);
ck(flatten(ext).filter(n=>n.tag==='h3'&&n.text.includes('строка 2')).length===1&&texts(ext).includes('ресурс #21'),'MIGX issues grouped by actual parent and row');
ck(texts(ext).includes('Ключ JSON label · TV team')&&texts(ext).includes('Часть замечаний сокращена.'),'MIGX source and truncation visible');
let legacy=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',instance:'list',row:2,property:'name',reason:'required_missing'}]},legacy,true);ck(texts(legacy).includes('строка 2')&&!texts(legacy).includes('SECRET-MANUAL'),'old response remains readable without leaking manual value');
let problems=el('div');ctx.renderDiagnosticMessages([a,b,{level:'info',block:'RelatedServices',message:'Скрытая сводка'},{level:'success',block:'RelatedServices',message:'Скрытый успех'}],problems,'problems',levels);ck(texts(problems).includes('Нет цены')&&texts(problems).includes('Нет названия')&&!texts(problems).includes('Скрытая сводка')&&!texts(problems).includes('Скрытый успех'),'001B actionable severity default filter');
let slots=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'Service',slot:'a',item:{id:21},effect:'property_omitted',property:'previousPrice',reason:'invalid_previous_price'},{stage:'Service',slot:'b',item:{id:21},effect:'item_omitted',reason:'invalid_price'}]},slots,true);ck(flatten(slots).filter(n=>n.tag==='h3'&&n.text.includes('Тариф ')).length===2,'001B separate slots same resource');
ck(texts(slots).includes('Свойство пропущено')&&texts(slots).includes('Элемент исключён'),'001B omission effects distinct');
let subjects=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'Review',review_subject:'ServicePage',item:{id:21},row:3,reason:'invalid_review_date'},{stage:'Review',review_subject:'Product',item:{id:21},row:3,reason:'invalid_review_values'}]},subjects,true);ck(flatten(subjects).filter(n=>n.tag==='h3'&&n.text.includes('строка 3')).length===2,'001B separate review subjects');

let effects=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',instance:'list',item:{id:21},property:'description',reason:'missing',effect:'property_omitted'},{stage:'ItemList',instance:'list',item:{id:22},property:'image',reason:'partial',effect:'property_partial'},{stage:'ItemList',instance:'list',item:{id:23},property:'description',reason:'missing',effect:'mapping_omitted'}]},effects,true);
ck(texts(effects).includes('Свойство пропущено')&&texts(effects).includes('Часть значений свойства пропущена')&&texts(effects).includes('Значение этого источника пропущено'),'001C distinct final property and source effects');
let agg=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'Review',review_subject:'ServicePage',item:{id:21},effect:'aggregate_omitted',property:'ratingCount',reason:'invalid_authoritative_aggregate',source_type:'tv',source_key:'diagCount'},{stage:'Review',review_subject:'ServicePage',item:{id:21},effect:'item_omitted',reason:'invalid_review_values'}]},agg,true);
ck(flatten(agg).filter(n=>n.tag==='h3'&&n.text.includes('ServicePage')).length===2&&texts(agg).includes('AggregateRating')&&texts(agg).includes('Суммарная оценка исключена')&&texts(agg).includes('TV diagCount'),'001C aggregate separated from individual review and exact source visible');

let gallery=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',instance:'list',item:{id:21,edit_resource_id:21},gallery_item_id:1,reason:'missing',property:'thumbnailUrl',effect:'property_omitted',source_type:'gallery',source_key:'thumbnail',source_tv:'album_id'},{stage:'ItemList',instance:'list',item:{id:21},gallery_item_id:2,reason:'invalid',property:'name',effect:'property_omitted'},{stage:'ItemList',instance:'list',reason:'gallery_membership_denied'}]},gallery,true);
ck(flatten(gallery).filter(n=>n.tag==='h3'&&n.text.includes('Изображение Gallery #')).length===2&&texts(gallery).includes('Gallery thumbnail · TV album_id'),'001D separate Gallery images and configured source');
ck(flatten(gallery).filter(n=>n.tag==='a').length===1&&flatten(gallery).filter(n=>n.tag==='a')[0].href==='?a=resource/update&id=21'&&!texts(gallery).includes('строка '),'001D only authorized parent edit link, no fictitious Gallery resource');
let rawGallery=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',gallery_item_id:99,reason:'gallery_item_unavailable'}]},rawGallery,true);ck(!texts(rawGallery).includes('Gallery #99'),'001D Gallery identity without parent not displayed');

let legacyProblems=el('div'),legacyMessages=[{level:'info',block:'RelatedServices',message:'source counters',context:{source:'ids',found:4,accepted:3,excluded:1}},{level:'success',block:'RelatedServices',message:'block built',context:{status:'generated',count:2}},{level:'info',block:'RelatedServices',message:'Missing optional description',item:{id:22},effect:'property_omitted'},{level:'info',block:'RelatedServices',message:'Missing separate currency mapping',item:{id:22},effect:'mapping_omitted'},{level:'info',block:'RelatedServices',message:'ordinary info'}];
ctx.renderDiagnosticMessages(legacyMessages,legacyProblems,'problems',levels);
ck(texts(legacyProblems).includes('Свойство пропущено')&&texts(legacyProblems).includes('Значение этого источника пропущено')&&!texts(legacyProblems).includes('ordinary info'),'001E enabled optional omission shown in problems filter');
ck(texts(legacyProblems).includes('Найдено: 4')&&texts(legacyProblems).includes('Сформировано: 2')&&texts(legacyProblems).includes('Не вошло: 2')&&!texts(legacyProblems).includes('source counters'),'001E legacy final and source summary retained separately');
let incompleteSummary=el('div');ctx.renderDiagnosticMessages([{level:'info',block:'FAQPage',message:'raw count',context:{source:'migx',found:201}}],incompleteSummary,'problems',levels);
ck(texts(incompleteSummary).includes('Сформировано: не установлено')&&!texts(incompleteSummary).includes('Не вошло: 201'),'001E missing final count not invented');
let legacyWarning=el('div');ctx.renderDiagnosticMessages(legacyMessages,legacyWarning,'warning',levels);ck(!texts(legacyWarning).includes('Missing optional description')&&!texts(legacyWarning).includes('Найдено: 4'),'001E explicit severity filter stays exact');

let late=el('div');ctx.itemPreviewDetails({previewOnly:true,issues:[{stage:'ItemList',instance:'list',item:{id:22},reason:'entity_identity_conflict',effect:'item_omitted'},{stage:'ItemList',instance:'list',item:{id:21},row:4,reason:'legacy_identity_conflict',effect:'item_omitted',source_type:'migx',source_key:'rows'},{stage:'ItemList',instance:'list',item:{id:21},gallery_item_id:7,reason:'merged_entity_size',effect:'item_omitted'},{stage:'ItemList',instance:'list',item:{id:23},reason:'entity_size',effect:'item_omitted'}]},late,true);
ck(texts(late).includes('несовместимые определения')&&texts(late).includes('уже существующей сущностью')&&texts(late).includes('Совместные свойства')&&texts(late).includes('размер элемента')&&!texts(late).includes('Причина: entity_'),'001F specific late conflict and size explanations');
ck(texts(late).includes('строка 4')&&texts(late).includes('Gallery #7')&&texts(late).includes('ресурс #22')&&texts(late).includes('Элемент исключён'),'001F late findings retain separate resource, MIGX and Gallery identity');

// Use actual shipped topic files; the bootstrap accepts only the finite dictionary.
function diagTopic(language){const php=fs.readFileSync(path.join(__dirname,'../schemastudio/lexicon',language,'diagnostics.inc.php'),'utf8'),out=Object.create(null);for(const m of php.matchAll(/^\$_lang\['schemastudio\.diagnostic\.([a-z0-9_]+)'\] = '((?:\\.|[^'\\])*)';$/gm)){assert(!Object.prototype.hasOwnProperty.call(out,m[1]));out[m[1]]=m[2].replace(/\\(['\\])/g,'$1');}return out;}
const langRU=diagTopic('ru'),langEN=diagTopic('en'),usedKeys=[...new Set([...src.matchAll(/diagnosticText\('([a-z0-9_]+)',/g)].map(m=>m[1]))].sort();
ck(usedKeys.length>100&&JSON.stringify(usedKeys)===JSON.stringify(Object.keys(langRU).sort())&&JSON.stringify(usedKeys)===JSON.stringify(Object.keys(langEN).sort()),'I18N-A every preview key exists in both topics');
ctx.app={diagnosticLexicon:langEN};
let translated=el('div');const sourceResult={previewOnly:true,issues:[{stage:'ItemList',instance:'list',item:{id:21,name:'Название клиента',edit_resource_id:21},row:3,property:'name',reason:'entity_identity_conflict',effect:'item_omitted',source_type:'row',source_key:'title',source_tv:'team'}]};const beforeTranslation=JSON.stringify(sourceResult);
ctx.itemPreviewDetails(sourceResult,translated,true);
ck(texts(translated).includes('Item excluded')&&texts(translated).includes('incompatible definitions')&&texts(translated).includes('resource #21')&&texts(translated).includes('row 3')&&texts(translated).includes('JSON key title')&&texts(translated).includes('Название клиента')&&texts(translated).includes('Open resource'),'I18N-A English diagnostics with original member data');
ck(JSON.stringify(sourceResult)===beforeTranslation&&flatten(translated).filter(n=>n.tag==='a').every(n=>n.href==='?a=resource/update&id=21'),'I18N-A translation preserves payload and authorized link');
let statsEN=el('div');ctx.itemPreviewDetails({previewOnly:true,listStats:{list:{found:3,accepted:2,generated:1,excluded:2,truncated:true}}},statsEN,false);ck(texts(statsEN).includes('Found: 3 · Available: 2 · In graph: 1 · Excluded: 2 · Limited'),'I18N-A English counters retain numeric values');
ctx.app={diagnosticLexicon:langRU};let russian=el('div');ctx.itemPreviewDetails(sourceResult,russian,true);ck(texts(russian).includes('Элемент исключён')&&texts(russian).includes('строка 3'),'I18N-A Russian dictionary retains existing UI');
ctx.app={diagnosticLexicon:{preview_title:'',reason_prefix:123}};ck(ctx.diagnosticText('preview_title','Предпросмотр JSON-LD')==='Предпросмотр JSON-LD'&&ctx.diagnosticText('reason_prefix','Причина: ')==='Причина: ','I18N-A missing and malformed lexicon entries use safe fallback');
// Exercise the real preview function separately with a DOM double, including its tab callback.
const previewFunction=src.match(/^ function showPreview\([^\r\n]*$/m);assert(previewFunction);
ctx.r5Enabled=()=>false; // Exercise the previous metadata contract without new feature diagnostics.
vm.runInContext(previewFunction[0],ctx);
const previewEl=(tag,cls,text)=>Object.assign(el(tag,cls,text),{setAttribute(k,v){this[k]=v;},showModal(){this.open=true;},close(){this.open=false;},remove(){}});
ctx.el=previewEl;ctx.button=(text,fn)=>Object.assign(previewEl('button','',text),{onclick:fn});
ctx.labeled=(label,node)=>append(previewEl('label','',label),node);
ctx.select=(opts,value,fn)=>append(previewEl('select'),...opts.map(o=>previewEl('option','',o.label)));
ctx.root=previewEl('div');ctx.S.resource=21;ctx.S.resources=[];ctx.S.config={enabled:true,blocks:{}};ctx.S.dirty=false;ctx.pageTypes=[];
ctx.app={diagnosticLexicon:langEN};const graphInput={graph:{'@context':'https://schema.org','@graph':[{'@type':'Service','@id':'https://example.test/21/#service',name:'Исходное имя'}]},resource:{id:21,name:'Имя ресурса',url:'https://example.test/21/'}};const graphBefore=JSON.stringify(graphInput);
ctx.showPreview(graphInput,false);let shell=ctx.root.children[0];ck(shell['aria-label']==='JSON-LD preview'&&shell.open&&texts(shell).includes('Graph structure')&&texts(shell).includes('Copy JSON-LD')&&texts(shell).includes('Исходное имя'),'I18N-A English preview chrome with untranslated graph content');
flatten(shell).find(n=>n.tag==='button'&&n.text==='Diagnostics').onclick();ck(texts(shell).includes('Problems only')&&texts(shell).includes('Severity')&&texts(shell).includes('No messages at the selected severity.'),'I18N-A English diagnostic tab and severity options');
ck(JSON.stringify(graphInput)===graphBefore,'I18N-A preview language leaves JSON-LD unchanged');

console.log('DIAGNOSTICS RENDER '+count+'/'+count+' PASS (DOM double; not native browser)');
