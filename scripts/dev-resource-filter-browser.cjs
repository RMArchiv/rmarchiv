'use strict';
// Public metadata only; no resource detail, payload or external requests.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const labels={'de-DE':['de','Beitragender','Filter zurücksetzen'],'en-US':['en','Contributor','Reset filters'],'es-ES':['es','Colaborador','Restablecer filtros']};
assert.ok(Object.hasOwn(labels,locale));
let browser,stage='setup';
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const context=async(js)=>{
  const ctx=await browser.newContext({locale,javaScriptEnabled:js,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname)||/\/resources\/[^/]+\/[^/]+\/\d+$/.test(u.pathname)||q.resourceType()==='media')return r.abort();
   return r.continue();
  });
  return ctx;
 };
 const ctx=await context(true),page=await ctx.newPage();page.setDefaultTimeout(15000);
 let layouts=0,parity=0,journeys=0;
 const read=async(mode,kind,term)=>{
  assert.equal(await page.locator('html').getAttribute('lang'),labels[locale][0]);
  assert.equal(await page.locator('[data-resource-layout]').getAttribute('data-resource-layout'),mode);
  assert.equal(await page.locator('#resource-content-type').inputValue(),kind);
  assert.equal(await page.locator('#resource-contributor').inputValue(),term);
  assert.equal(await page.locator('label[for=resource-contributor]').innerText(),labels[locale][1]);
  assert.equal(await page.locator('[data-resource-reset]').innerText(),labels[locale][2]);
  const ids=await page.locator('[data-resource-id]').evaluateAll(es=>es.map(e=>Number(e.dataset.resourceId)));
  assert.ok(ids.length<=25&&new Set(ids).size===ids.length);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  return {ids,total:Number(await page.locator('[data-resource-total]').getAttribute('data-resource-total'))};
 };
 stage='discover content type';
 assert.equal((await page.goto(origin+'/resources?view=list&sort=title&direction=asc',{waitUntil:'domcontentloaded'})).status(),200);
 const row=page.locator('tr[data-resource-id]').filter({has:page.locator('td:nth-child(6)',{hasText:/^(url|audio|video|image|archive)$/})}).first();
 const kind=(await row.locator('td').nth(5).innerText()).trim();
 assert.ok(['url','audio','video','image','archive'].includes(kind));
 const target=new URL(await row.locator('a').first().getAttribute('href'),origin);
 const scoped=target.pathname.replace(/\/\d+$/,'');
 const term='rmarchiv-nonexistent-qa-808-%_';
 for(const path of ['/resources',scoped]){
  stage='combined filter '+path;
  await page.goto(origin+path+'?view=list&sort=title&direction=asc',{waitUntil:'domcontentloaded'});
  await page.locator('#resource-content-type').selectOption(kind);
  await Promise.all([page.waitForURL(u=>u.searchParams.get('content_type')===kind),page.locator('form:has(#resource-sort) button').press('Enter')]);
  const a=await read('list',kind,'');assert.ok(a.total>0);
  assert.ok(await page.locator('tr[data-resource-id] td:nth-child(6)').evaluateAll((es,k)=>es.every(e=>e.textContent.trim()===k),kind));
  await Promise.all([page.waitForURL(u=>u.searchParams.get('view')==='grid'),page.locator('[data-resource-view=grid]').press('Enter')]);
  assert.deepEqual(await read('grid',kind,''),a);parity++;
  await page.locator('#resource-contributor').fill(term);
  await Promise.all([page.waitForURL(u=>u.searchParams.get('contributor')===term),page.locator('form:has(#resource-sort) button').press('Enter')]);
  assert.equal((await read('grid',kind,term)).total,0);
  assert.equal(await page.locator('[data-state=empty]').count(),1);
  await Promise.all([page.waitForURL(u=>!u.searchParams.has('contributor')),page.locator('[data-resource-reset]').press('Enter')]);
  assert.equal(new URL(page.url()).pathname,path);
  assert.equal(new URL(page.url()).searchParams.get('sort'),'title');
  assert.equal(new URL(page.url()).searchParams.get('direction'),'asc');
  await read('grid','','');journeys++;
 }
 for(const mode of ['list','grid']){
  stage='responsive '+mode;
  await page.goto(origin+'/resources?view='+mode+'&content_type='+kind,{waitUntil:'domcontentloaded'});
  for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
   await page.setViewportSize({width,height:900});
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
   await read(mode,kind,'');layouts++;
  }
 }
 await ctx.close();
 stage='native no JS';
 const plain=await context(false),p=await plain.newPage();
 assert.equal((await p.goto(origin+'/resources?view=grid',{waitUntil:'domcontentloaded'})).status(),200);
 await p.locator('#resource-content-type').selectOption(kind);
 await p.locator('#resource-contributor').fill(term);
 await Promise.all([p.waitForURL(u=>u.searchParams.get('contributor')===term),p.locator('form:has(#resource-sort) button').press('Enter')]);
 assert.equal(await p.locator('[data-resource-total]').getAttribute('data-resource-total'),'0');
 assert.equal(await p.locator('#resource-content-type').inputValue(),kind);
 await plain.close();journeys++;
 console.log(JSON.stringify({locale,layouts,parity,journeys,contentWrites:0,resourcePayloadGets:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
