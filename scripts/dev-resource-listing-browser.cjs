'use strict';
// Public read-only metadata listing. Never request resource payloads or follow external links.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const ip=process.argv[2], locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const labels={'de-DE':['de','Liste','Kacheln','Sortieren nach'],'en-US':['en','List','Grid','Sort by'],'es-ES':['es','Lista','Cuadrícula','Ordenar por']};
assert.ok(Object.hasOwn(labels,locale));
let browser,stage='setup';
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const context=async(js)=> {
  const ctx=await browser.newContext({locale,javaScriptEnabled:js,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname)||/\/resources\/[^/]+\/[^/]+\/\d+$/.test(u.pathname)||['media'].includes(q.resourceType()))return r.abort();
   return r.continue();
  });
  return ctx;
 };
 const ctx=await context(true),page=await ctx.newPage();page.setDefaultTimeout(15000);
 let layouts=0,parity=0,journeys=0;
 const read=async(mode)=>{
  assert.equal(await page.locator('html').getAttribute('lang'),labels[locale][0]);
  assert.equal(await page.locator('[data-resource-layout]').getAttribute('data-resource-layout'),mode);
  const control=page.locator('[data-resource-view="'+mode+'"]');
  assert.equal(await control.getAttribute('aria-current'),'true');
  assert.equal(await control.innerText(),labels[locale][mode==='list'?1:2]);
  assert.equal(await page.locator('label[for=resource-sort]').innerText(),labels[locale][3]);
  const ids=await page.locator('[data-resource-id]').evaluateAll(es=>es.map(e=>Number(e.dataset.resourceId)));
  assert.ok(ids.length<=25&&new Set(ids).size===ids.length);
  const total=Number(await page.locator('[data-resource-total]').getAttribute('data-resource-total'));
  if(mode==='grid')assert.equal(await page.locator('[data-resource-layout] img,[data-resource-layout] audio,[data-resource-layout] video,[data-resource-layout] iframe').count(),0);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  return {ids,total};
 };
 stage='overview initial';
 assert.equal((await page.goto(origin+'/resources?sort=title&direction=asc',{waitUntil:'domcontentloaded'})).status(),200);
 const base=await read('list');
 assert.ok(base.ids.length,'No public resource fixture');
 const target=await page.locator('[data-resource-id] a').first().getAttribute('href');
 const detail=new URL(target,origin);
 assert.match(detail.pathname,/^\/resources\/[^/]+\/[^/]+\/\d+$/);
 const scoped=detail.pathname.replace(/\/\d+$/,'');
 const routes=['/resources','/resources/gfx','/resources/sfx','/resources/scripts','/resources/tools',scoped];
 for(const path of new Set(routes)){
  stage='parity '+path;
  assert.equal((await page.goto(origin+path+'?sort=title&direction=asc',{waitUntil:'domcontentloaded'})).status(),200);
  const a=await read('list');
  await page.locator('[data-resource-view=grid]').focus();
  await Promise.all([page.waitForURL(u=>u.searchParams.get('view')==='grid'),page.locator('[data-resource-view=grid]').press('Enter')]);
  assert.deepEqual(await read('grid'),a);
  assert.equal(new URL(page.url()).searchParams.get('sort'),'title');
  assert.equal(new URL(page.url()).searchParams.get('direction'),'asc');
  parity++;journeys++;
 }
 for(const mode of ['list','grid']){
  stage='responsive '+mode;
  await page.goto(origin+'/resources?view='+mode,{waitUntil:'domcontentloaded'});
  for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
   await page.setViewportSize({width,height:900});
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
   await read(mode);layouts++;
  }
 }
 stage='sort form';
 await page.locator('#resource-sort').selectOption('created_at');
 await page.locator('#resource-direction').selectOption('desc');
 await Promise.all([page.waitForURL(u=>u.searchParams.get('sort')==='created_at'&&u.searchParams.get('direction')==='desc'),page.locator('form:has(#resource-sort) button').press('Enter')]);
 assert.equal(new URL(page.url()).searchParams.get('view'),'grid');await read('grid');journeys++;
 await ctx.close();
 stage='native no JS';
 const plain=await context(false),p=await plain.newPage();
 assert.equal((await p.goto(origin+'/resources?view=list',{waitUntil:'domcontentloaded'})).status(),200);
 await Promise.all([p.waitForURL(u=>u.searchParams.get('view')==='grid'),p.locator('[data-resource-view=grid]').press('Enter')]);
 assert.equal(await p.locator('[data-resource-layout]').getAttribute('data-resource-layout'),'grid');
 await plain.close();journeys++;
 console.log(JSON.stringify({locale,layouts,parity,journeys,contentWrites:0,resourcePayloadGets:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,180));process.exitCode=1;}finally{if(browser)await browser.close();}})();
