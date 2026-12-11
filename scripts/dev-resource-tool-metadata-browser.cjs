'use strict';
// Public tool metadata inspection in disabled mode. No original, preview or external fetch.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const labels={'de-DE':['de','Unbekannt (nicht strukturiert erfasst)','Lizenz'],'en-US':['en','Unknown (not recorded as structured metadata)','License'],'es-ES':['es','Desconocido (sin metadatos estructurados)','Licencia']};
assert.ok(Object.hasOwn(labels,locale));
let browser,stage='setup';
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
 let originals=0;
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname))return r.abort();
  if(u.pathname.startsWith('/storage/resources/'))originals++;
  if(u.pathname.startsWith('/storage/')||q.resourceType()==='media')return r.abort();
  return r.continue();
 });
 const page=await ctx.newPage();page.setDefaultTimeout(15000);
 let layouts=0,parity=0,detailChecks=0,target=null;
 const responsive=async(check)=>{
  for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
   await page.setViewportSize({width,height:900});
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
   assert.equal(await page.locator('html').getAttribute('lang'),labels[locale][0]);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
   await check();layouts++;
  }
 };
 for(const mode of ['list','grid']){
  stage='listing '+mode;
  assert.equal((await page.goto(origin+'/resources/tools?view='+mode+'&sort=title&direction=asc',{waitUntil:'domcontentloaded'})).status(),200);
  const items=page.locator('[data-resource-id]');
  assert.ok(await items.count()>0);
  const ids=await items.evaluateAll(es=>es.map(e=>e.dataset.resourceId));
  if(!target){target=new URL(await items.first().locator('a').first().getAttribute('href'),origin);parity=ids;}
  else assert.deepEqual(ids,parity);
  await responsive(async()=>{
   assert.equal(await page.locator('[data-resource-id] [data-resource-license=unknown]').count(),ids.length);
   for(const text of await page.locator('[data-resource-id] [data-resource-license=unknown]').allTextContents())
    assert.equal(text.trim(),labels[locale][2]+': '+labels[locale][1]);
  });
 }
 stage='detail';
 assert.equal(target.origin,origin);assert.match(target.pathname,/^\/resources\/tools\/[^/]+\/\d+$/);
 assert.equal((await page.goto(target.href,{waitUntil:'domcontentloaded'})).status(),200);
 await responsive(async()=>{
  for(const field of ['maker','creator','license','tool-version','tool-compatibility']){
   const value=page.locator('[data-resource-'+field+'=unknown]');
   assert.equal(await value.count(),1);
   assert.equal((await value.innerText()).trim(),labels[locale][1]);
  }
  assert.equal(await page.locator('[data-resource-rights-hint]').count(),1);
  assert.equal(await page.locator('[data-resource-tool-hint]').count(),1);
  assert.ok((await page.locator('[data-resource-tool-hint]').innerText()).trim().length>0);
  detailChecks++;
 });
 assert.equal(originals,0);
 console.log(JSON.stringify({locale,layouts,parity:1,detailChecks,originalRequests:originals,contentWrites:0}));
 await ctx.close();
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
