'use strict';
// Public read-only audio UI check, never request original resource files.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const langs={'de-DE':'de','en-US':'en','es-ES':'es'};
assert.ok(Object.hasOwn(langs,locale));
let browser,stage='setup';
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
 let originals=0,previews=0,allowPreview=false;
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname))return r.abort();
  if(u.pathname.startsWith('/storage/resources/')){originals++;return r.abort();}
  if(u.pathname.startsWith('/storage/resource-audio/')){previews++;return allowPreview?r.continue():r.abort();}
  if(u.pathname.startsWith('/storage/')||q.resourceType()==='media')return r.abort();
  return r.continue();
 });
 const page=await ctx.newPage();page.setDefaultTimeout(15000);
 stage='list';
 assert.equal((await page.goto(origin+'/resources?content_type=audio&view=list',{waitUntil:'domcontentloaded'})).status(),200);
 assert.equal(await page.locator('[data-resource-audio]').count(),0);
 const total=Number(await page.locator('[data-resource-total]').getAttribute('data-resource-total'));
 const candidates=await page.locator('tr[data-resource-id] td:nth-child(5) a').evaluateAll(es=>es.slice(0,5).map(e=>e.href));
 let selected=null,fallbacks=0,inspected=0;
 for(const candidate of candidates){
  stage='ordinary detail';
  const u=new URL(candidate);assert.equal(u.origin,origin);assert.match(u.pathname,/^\/resources\/[^/]+\/[^/]+\/\d+$/);
  assert.equal((await page.goto(candidate,{waitUntil:'domcontentloaded'})).status(),200);
  assert.equal(await page.locator('[data-resource-audio]').count(),0);
  assert.equal(previews,0);inspected++;
  const enable=page.locator('[data-resource-audio-enable]');
  if(await enable.count()){
   stage='explicit enable';
   allowPreview=true;
   await enable.press('Enter');
   await page.waitForURL(u=>u.searchParams.get('audio_preview')==='1');
   const audio=page.locator('[data-resource-audio]');
   if(await audio.count()){
    assert.equal(await audio.getAttribute('preload'),'none');
    assert.equal(await audio.getAttribute('autoplay'),null);
    assert.ok(await audio.evaluate(a=>a.paused&&a.currentTime===0));
    selected=candidate;break;
   }
   allowPreview=false;assert.equal(previews,0);
  }
  assert.equal(await page.locator('[data-resource-audio-unavailable]').count(),1);
  fallbacks++;
 }
 let layouts=0;
 if(candidates.length){
  stage='responsive';
  for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
   await page.setViewportSize({width,height:900});
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
   assert.equal(await page.locator('html').getAttribute('lang'),langs[locale]);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
   layouts++;
  }
 }
 if(selected){
  stage='explicit muted decode';
  const audio=page.locator('[data-resource-audio]');
  await audio.evaluate(a=>{a.muted=true;return a.play();});
  await page.waitForFunction(()=>{const a=document.querySelector('[data-resource-audio]');return a&&a.currentTime>0&&!a.paused;});
  assert.ok(await audio.evaluate(a=>Number.isFinite(a.duration)&&a.duration>0&&a.duration<=30));
  await audio.evaluate(a=>a.pause());
  assert.ok(await audio.evaluate(a=>a.paused));
  assert.ok(previews>=1);
 }
 stage='invalid media ID';
 const denied=await ctx.request.head(origin+'/storage/resource-audio/0',{maxRedirects:0});
 assert.equal(denied.status(),404);
 assert.match(denied.headers()['cache-control'],/no-store/);
 assert.equal(originals,0);
 console.log(JSON.stringify({locale,total,inspected,fallbacks,layouts,playback:selected?1:0,originalRequests:originals,previewRequests:previews,invalidId:1,contentWrites:0}));
 await ctx.close();
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
