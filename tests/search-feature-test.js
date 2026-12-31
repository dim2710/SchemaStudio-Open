'use strict';
const fs=require('fs'),vm=require('vm'),path=require('path'),assert=require('assert/strict');
const src=fs.readFileSync(path.join(__dirname,'../assets/components/schemastudio/mgr/js/studio.js'),'utf8');
const ctx=vm.createContext({});vm.runInContext(src.slice(src.indexOf(' function showPriceDependent('),src.indexOf(' function propertyLabel('))+src.slice(src.indexOf(' function searchFeatureFindings('),src.indexOf(' function renderSearchFeatureFindings(')),ctx);
function test(name,fn){fn();console.log('PASS '+name);}
const f=(...nodes)=>JSON.parse(JSON.stringify(ctx.searchFeatureFindings(nodes)));
const product={'@type':'Product',name:'P',description:'D',brand:'B',image:'https://example.test/a.jpg',offers:{'@type':'Offer',price:100,priceCurrency:'RUB',availability:'https://schema.org/InStock'}};
test('valid product example',()=>assert.deepEqual(f(product),{}));
test('product alternative rating without offer',()=>{let p={...product,offers:undefined,aggregateRating:{'@type':'AggregateRating',ratingValue:4,ratingCount:1}};assert.deepEqual(f(p),{yandex_product:1});});
test('missing product alternatives',()=>assert.equal(f({'@type':'Product',name:'P'}).product,1));
test('free software price zero',()=>{let a={'@type':'SoftwareApplication',name:'A',description:'D',operatingSystem:'Linux',offers:{'@type':'Offer',price:0},aggregateRating:{'@type':'AggregateRating',ratingValue:5,reviewCount:1}};assert.deepEqual(f(a),{});assert.equal(f({...a,offers:{'@type':'Offer',price:''}}).software,1);});
test('local profile reference resolves, no implicit global substitution',()=>{let p={'@type':'Person','@id':'#page-person',name:'Local'};let page={'@type':'ProfilePage',mainEntity:{'@id':'#page-person'}};assert.deepEqual(f(p,page),{});assert.equal(f({'@type':'Person','@id':'#person',name:'Global'},page).profile,1);});
test('ambiguous reference fails closed',()=>{let p={'@type':'Person','@id':'#page-person',name:'Local'};let a=f(p,{...p,name:'Other'},{'@type':'ProfilePage',mainEntity:{'@id':'#page-person'}});assert.equal(a.profile,1);assert.equal(a.limited,1);});
test('business and site checks',()=>{let b=f({'@type':'LocalBusiness',name:'B'},{'@type':'WebSite',name:'W'});assert.equal(b.business,1);assert.equal(b.website,1);});
test('breadcrumb last URL optional',()=>assert.deepEqual(f({'@type':'BreadcrumbList',itemListElement:[{'@type':'ListItem',position:1,name:'A',item:'https://example.test/'},{'@type':'ListItem',position:2,name:'B'}]}),{}));
test('ordinary image metadata advisory only',()=>assert.equal(f({'@type':'ImageObject',contentUrl:'https://example.test/a.jpg'}).image,1));
test('review and aggregate nested checks',()=>{let b=f({'@type':'Product',name:'P',review:{'@type':'Review',author:{'@type':'Person',name:'A'}},aggregateRating:{'@type':'AggregateRating',ratingValue:5,ratingCount:0}});assert.equal(b.review,1);assert.equal(b.aggregate,1);});
test('graph stays immutable and repeated nodes bounded',()=>{let graph=[product];let before=JSON.stringify(graph);f(...graph);assert.equal(JSON.stringify(graph),before);assert.equal(f({'@type':'Thing',nested:Array.from({length:10001},()=>({}))}).limited,1);});
test('dependent price flags preserve values and imported active flags remain visible',()=>{let p={'offers.price':{enabled:false,value:'0'},'offers.priceCurrency':{enabled:true,value:'RUB'},name:{enabled:true,value:'A'}};assert(ctx.showPriceDependent('offers.priceCurrency',p));ctx.deactivatePriceDependents(p);assert(!ctx.showPriceDependent('offers.priceCurrency',p));assert.equal(p['offers.priceCurrency'].value,'RUB');assert(p.name.enabled);});
