'use strict';
// Read-only public legacy resource URL and download compatibility probe.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const locales=['de-DE','en-US','es-ES'];
assert.ok(locales.includes(locale));
async function gotoStable(page,url){
 for(let attempt=0;attempt<3;attempt++){
  try{return await page.goto(url,{waitUntil:'domcontentloaded'});}
  catch(error){
   if(!/ERR_NETWORK_CHANGED|ERR_CONNECTION_RESET|ERR_TIMED_OUT/.test(String(error.message||''))||attempt===2)throw error;
   await page.waitForTimeout(300*(attempt+1));
  }
 }
 throw new Error('navigation_retry_exhausted');
}
let browser,stage='setup';
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const context=await browser.newContext({locale,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
 let originalGets=0,detailPages=0,downloadHeads=0,missing=0,otherLinks=0,externalRequests=0,writeRequests=0;
 await context.route('**/*',route=>{
  const request=route.request(),url=new URL(request.url());
  if(url.origin!==origin){externalRequests++;return route.abort();}
  if(!['GET','HEAD'].includes(request.method())){writeRequests++;return route.abort();}
  if(url.pathname.startsWith('/storage/resources/')){
   if(request.method()==='GET'){originalGets++;return route.abort();}
   return route.continue();
  }
  if(url.pathname.startsWith('/storage/')){
   if(request.method()==='GET'&&!url.pathname.startsWith('/storage/resource-preview/')&&!url.pathname.startsWith('/storage/resource-audio/'))return route.abort();
  }
  if(request.method()!=='GET'&&request.method()!=='HEAD')return route.abort();
  return route.continue();
 });
 const page=await context.newPage();page.setDefaultTimeout(12000);
 stage='discover public resources';
 const listing=await gotoStable(page,origin+'/resources?view=list');
 if(listing.status()!==200)throw new Error('listing_http_'+listing.status());
 const candidates=await page.locator('tr[data-resource-id]').evaluateAll(rows=>rows.slice(0,40).map(row=>{
  const link=row.querySelector('td:nth-child(5) a');
  return link?link.href:null;
 }).filter(Boolean));
 const seen=new Set(),resourceTypes={gfx:0,sfx:0,scripts:0,tools:0,other:0},previewStates={raster:0,audio:0,source:0,unavailable:0};
 for(const href of candidates){
  const detail=new URL(href);assert.equal(detail.origin,origin);
  assert.match(detail.pathname,/^\/resources\/[a-z0-9_-]+\/[a-z0-9_-]+\/\d+$/);
  if(seen.has(detail.pathname))continue;seen.add(detail.pathname);
  stage='legacy detail';
  const response=await gotoStable(page,href);if(response.status()!==200)throw new Error('detail_http_'+response.status());
  detailPages++;
  const download=page.locator('a[download][href*="/storage/resources/"]');
  if(await download.count()===1){
   const path=new URL(await download.getAttribute('href'),origin);
   assert.equal(path.origin,origin);assert.match(path.pathname,/^\/storage\/resources\/[A-Za-z0-9._%+-]+$/);
   const head=await context.request.head(path.href,{maxRedirects:0});
   if(head.status()===200){downloadHeads++;
    const resourceType=(await page.locator('.rm-resource-main dl dd').nth(0).textContent()).trim().toLowerCase();
    if(Object.hasOwn(resourceTypes,resourceType))resourceTypes[resourceType]++;else resourceTypes.other++;
    if(await page.locator('[data-resource-preview]').count())previewStates.raster++;
    else if(await page.locator('[data-resource-audio-enable],audio[data-resource-audio]').count())previewStates.audio++;
    else if(await page.locator('[data-resource-source-enable],code[data-resource-source]').count())previewStates.source++;
    else previewStates.unavailable++;
   }else if(head.status()===404)missing++;else assert.fail('Unexpected legacy HEAD status');
  }else if(await page.locator('a[rel="noopener noreferrer"][href^="http"]').count())otherLinks++;
 }
 assert.equal(originalGets,0);
 assert.equal(externalRequests,0);
 assert.equal(writeRequests,0);
 console.log(JSON.stringify({locale,candidates:candidates.length,detailPages,downloadHeads,missing,otherLinks,resourceTypes,previewStates,originalMediaGets:originalGets,writeRequests,externalRequests}));
 await context.close();
}catch(error){console.error('FAIL '+stage+' '+error.name+' '+String(error.message||'').replace(/[^a-zA-Z0-9_-]/g,'_').slice(0,48));process.exitCode=1;}finally{if(browser)await browser.close();}})();
