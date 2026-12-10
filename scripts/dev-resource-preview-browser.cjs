'use strict';
// Bounded public preview only, no original resource or external requests.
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
 let originals=0,previews=0;
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname)||q.resourceType()==='media')return r.abort();
  if(u.pathname.startsWith('/storage/resources/')){originals++;return r.abort();}
  if(u.pathname.startsWith('/storage/resource-preview/'))previews++;
  if(u.pathname.startsWith('/storage/')&&!u.pathname.startsWith('/storage/resource-preview/'))return r.abort();
  return r.continue();
 });
 const page=await ctx.newPage();page.setDefaultTimeout(15000);
 stage='discover image resource';
 assert.equal((await page.goto(origin+'/resources?content_type=image&view=list',{waitUntil:'domcontentloaded'})).status(),200);
 const candidates=await page.locator('tr[data-resource-id] td:nth-child(5) a').evaluateAll(es=>es.slice(0,5).map(e=>e.href));
 let selected=null,failed=0;
 for(const candidate of candidates){
  stage='bounded preview detail';
  const u=new URL(candidate);assert.equal(u.origin,origin);assert.match(u.pathname,/^\/resources\/[^/]+\/[^/]+\/\d+$/);
  assert.equal((await page.goto(candidate,{waitUntil:'domcontentloaded'})).status(),200);
  const image=page.locator('[data-resource-preview]');
  if(await image.count()!==1){failed++;continue;}
  const ready=await image.evaluate(e=>new Promise(resolve=>{if(e.complete)return resolve(e.naturalWidth>0);e.addEventListener('load',()=>resolve(true),{once:true});e.addEventListener('error',()=>resolve(false),{once:true});setTimeout(()=>resolve(false),8000);}));
  if(!ready){failed++;continue;}
  selected=candidate;break;
 }
 if(!selected){console.log(JSON.stringify({locale,result:'no-decodable-public-image',candidates:candidates.length,failed,originalRequests:originals,previewRequests:previews}));await ctx.close();return;}
 stage='responsive bounded image';
 const image=page.locator('[data-resource-preview]'),src=new URL(await image.getAttribute('src'),origin);
 assert.match(src.pathname,/^\/storage\/resource-preview\/\d+\/480$/);
 assert.equal(await page.locator('html').getAttribute('lang'),langs[locale]);
 let layouts=0;
 for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
  await page.setViewportSize({width,height:900});
  await page.locator('#rm-theme-footer').selectOption(theme);
  await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
  assert.ok(await image.evaluate(e=>e.naturalWidth>0&&e.naturalWidth<=480&&e.naturalHeight<=480));
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  layouts++;
 }
 stage='larger preview and headers';
 const bigger=page.locator('a[href$="/960"]').filter({hasText:/Vorschau|preview|previa/i});
 assert.equal(await bigger.count(),1);
 const bigUrl=new URL(await bigger.getAttribute('href'),origin);
 assert.equal(bigUrl.origin,origin);
 assert.equal(bigUrl.pathname,src.pathname.replace(/480$/,'960'));
 const response=await ctx.request.head(bigUrl.href,{maxRedirects:0});
 assert.equal(response.status(),200);
 const h=response.headers();
 assert.match(h['content-type'],/^image\/png/);
 assert.match(h['cache-control'],/no-store/);
 assert.equal(h['x-content-type-options'],'nosniff');
 assert.equal(h['referrer-policy'],'no-referrer');
 assert.equal(h.etag,undefined);assert.equal(h['last-modified'],undefined);
 const denied=await ctx.request.head(src.href.replace(/480$/,'999'),{maxRedirects:0});
 assert.equal(denied.status(),404);
 assert.match(denied.headers()['cache-control'],/no-store/);
 assert.equal(originals,0);
 console.log(JSON.stringify({locale,layouts,previewHead:1,invalidSize:1,failedCandidates:failed,originalRequests:originals,previewRequests:previews,contentWrites:0}));
 await ctx.close();
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
