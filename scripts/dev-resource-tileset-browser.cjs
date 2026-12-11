'use strict';
// Public tileset display only; never request an original or write content.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const {setTimeout:delay}=require('node:timers/promises');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const langs={'de-DE':'de','en-US':'en','es-ES':'es'};
assert.ok(Object.hasOwn(langs,locale));
let browser,stage='setup',originals=0,previews=0;
async function context(js=true){
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},javaScriptEnabled:js,serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname)||q.resourceType()==='media')return r.abort();
  if(u.pathname.startsWith('/storage/resources/')){originals++;return r.abort();}
  if(u.pathname.startsWith('/storage/resource-preview/'))previews++;
  if(u.pathname.startsWith('/storage/')&&!u.pathname.startsWith('/storage/resource-preview/'))return r.abort();
  return r.continue();
 });
 return ctx;
}
async function imageReady(page){
 const image=page.locator('[data-resource-preview]');
 if(await image.count()!==1)return false;
 // Node-side bounded polling also works when page JavaScript is disabled.
 const deadline=Date.now()+8000;
 do{
  const state=await image.evaluate(e=>({complete:e.complete,width:e.naturalWidth}),undefined,{timeout:2000});
  if(state.complete)return state.width>0;
  await delay(100);
 }while(Date.now()<deadline);
 return false;
}
(async()=>{try{
 browser=await launchReadyChromium(chromium,{timeout:8000,args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await context(),page=await ctx.newPage();page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(12000);
 let selected=null,candidates=0;
 stage='discover public tileset';
 for(const category of ['chipset','autotiles','tiles']){
  const list=await page.goto(origin+'/resources/gfx/'+category+'?content_type=image&view=list',{waitUntil:'domcontentloaded'});
  if(list.status()===404)continue;
  assert.equal(list.status(),200);
  const links=await page.locator('tr[data-resource-id] td:nth-child(5) a').evaluateAll(es=>es.slice(0,8).map(e=>e.href));
  for(const candidate of links){
   const u=new URL(candidate);assert.equal(u.origin,origin);assert.match(u.pathname,/^\/resources\/gfx\/(chipset|autotiles|tiles)\/\d+$/);
   candidates++;
   assert.equal((await page.goto(candidate,{waitUntil:'domcontentloaded'})).status(),200);
   if(await page.locator('[data-tileset-controls]').count()===1&&await imageReady(page)){selected=candidate;break;}
  }
  if(selected)break;
 }
 if(!selected){console.log(JSON.stringify({locale,result:'no-decodable-public-tileset',candidates,originalRequests:originals,previewRequests:previews}));await ctx.close();return;}
 const region=page.locator('#tileset-preview'),image=page.locator('[data-resource-preview]');
 const src=await image.getAttribute('src');
 assert.match(new URL(src,origin).pathname,/^\/storage\/resource-preview\/\d+\/480$/);
 assert.equal(await page.locator('html').getAttribute('lang'),langs[locale]);
 let layouts=0;
 stage='native display form';console.log(stage);
 for(const [factor,bg] of [['2','light'],['4','dark'],['1','checker'],['4','checker']]){
  await page.locator('#preview-zoom').selectOption(factor);
  await page.locator('#preview-background').selectOption(bg);
  await Promise.all([page.waitForURL(u=>u.searchParams.get('preview_zoom')===factor&&u.searchParams.get('preview_background')===bg,{waitUntil:'domcontentloaded',timeout:12000}),page.locator('[data-tileset-controls] button').click()]);
  assert.equal(await region.getAttribute('data-tileset-zoom'),factor);
  assert.equal(await region.getAttribute('data-tileset-background'),bg);
  assert.equal(await image.getAttribute('src'),src);
  assert.ok(await imageReady(page));
  assert.equal(await image.evaluate(e=>getComputedStyle(e).imageRendering),'pixelated');
  assert.equal(await image.evaluate(e=>getComputedStyle(e).zoom),factor);
  assert.ok(await image.evaluate(e=>Math.abs(e.getBoundingClientRect().width-e.naturalWidth*Number(getComputedStyle(e).zoom))<1));
  assert.ok(await region.evaluate((e,b)=>b==='checker'?getComputedStyle(e).backgroundImage.includes('repeating-conic-gradient'):getComputedStyle(e).backgroundColor===(b==='light'?'rgb(244, 244, 244)':'rgb(36, 36, 36)'),bg));
 }
 stage='responsive max zoom';console.log(stage);
 for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
  await page.setViewportSize({width,height:900});
  await page.locator('#rm-theme-footer').selectOption(theme);
  await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  assert.ok(await region.evaluate(e=>e.getBoundingClientRect().width<=innerWidth&&e.clientHeight<=400&&getComputedStyle(e).overflowX==='auto'));
  await region.focus();assert.ok(await region.evaluate(e=>e===document.activeElement));
  layouts++;
 }
 stage='no JS native submission';console.log(stage);
 const nojs=await context(false),p=await nojs.newPage();p.setDefaultTimeout(10000);p.setDefaultNavigationTimeout(12000);
 assert.equal((await p.goto(selected,{waitUntil:'domcontentloaded'})).status(),200);
 await p.locator('#preview-zoom').selectOption('2');
 await p.locator('#preview-background').selectOption('dark');
 await Promise.all([p.waitForURL(u=>u.searchParams.get('preview_zoom')==='2'&&u.searchParams.get('preview_background')==='dark',{waitUntil:'domcontentloaded',timeout:12000}),p.locator('[data-tileset-controls] button').click()]);
 assert.equal(await p.locator('#tileset-preview').getAttribute('data-tileset-zoom'),'2');
 assert.equal(await p.locator('#tileset-preview').getAttribute('data-tileset-background'),'dark');
 assert.ok(await imageReady(p));
 assert.equal(originals,0);
 console.log(JSON.stringify({locale,layouts,displayJourneys:4,noJs:1,candidates,originalRequests:originals,previewRequests:previews,contentWrites:0}));
 await nojs.close();await ctx.close();
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+(e.message.match(/net::ERR_[A-Z0-9_]+/)?.[0]??''));process.exitCode=1;}finally{if(browser)await browser.close();}})();
