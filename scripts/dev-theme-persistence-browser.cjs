'use strict';
// Same strict guest theme-persistence contract in isolated CI and live DEV.
// Live runs use one explicitly selected locale per browser process, so a tool
// deadline or a failed browser never produces a partial-matrix success.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');

const ci=process.argv[2]==='--ci-isolated';
if(ci&&(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'))throw Error('Isolated CI only');
const origin=ci?'https://dev.rmarchiv.de:8443':'https://dev.rmarchiv.de';
const ip=ci?'127.0.0.1':process.argv[2];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255),'Explicit verified DEV IPv4 required');
const labels={
 'de-DE':['de','Klassisch','Modern','Erscheinungsbild'],
 'en-US':['en','Classic','Modern','Appearance'],
 'es-ES':['es','Clásico','Moderno','Apariencia'],
};
const locale=process.argv[3];
assert.ok(Object.hasOwn(labels,locale),'Select exactly one supported locale');
const [lang,classicLabel,modernLabel,appearance]=labels[locale];
const widths=[320,390,768,1024,1440];
const paths=['/','/games','/login'];
const themeColors={classic:'#00001a',modern:'#0c1525'};
const stats={pages:0,layouts:0,assetResponses:0,themeChecks:0};
let stage='setup';

async function makeContext(browser,blockEntry=false){
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block',acceptDownloads:false,ignoreHTTPSErrors:ci});
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin||!['GET','HEAD'].includes(q.method())||/^\/(?:games\/download|player|playermv|savegames|mv-runtime)\//.test(u.pathname)||u.pathname.includes('/export'))return r.abort();
  if(blockEntry&&q.resourceType()==='script'&&/^\/build\/assets\/app-[^/]+\.js$/.test(u.pathname))return r.abort('failed');
  return r.continue();
 });
 return ctx;
}

function trackPage(page){
 const requested=new Set(),responses=new Map(),failures=[],jsErrors=[];
 const relevant=q=>new URL(q.url()).origin===origin&&['document','script','stylesheet'].includes(q.resourceType());
 const pathname=q=>new URL(q.url()).pathname;
 page.on('request',q=>{if(relevant(q))requested.add(q);});
 page.on('response',r=>{if(requested.has(r.request()))responses.set(pathname(r.request()),r.status());});
 page.on('requestfailed',q=>{if(requested.has(q))failures.push(pathname(q)+' '+q.failure()?.errorText);});
 page.on('pageerror',e=>jsErrors.push(e.name));
 return {requested,responses,failures,jsErrors,reset(){requested.clear();responses.clear();failures.length=0;jsErrors.length=0;}};
}

async function verifyAssets(page,trace){
 assert.deepEqual(trace.failures,[],'Critical asset/document transport failure');
 assert.deepEqual(trace.jsErrors,[],'Uncaught browser JavaScript error');
 const expected=await page.evaluate(()=>[...new Set([...document.querySelectorAll('script[type="module"][src],link[rel="modulepreload"][href],link[rel="stylesheet"][href]')].map(e=>new URL(e.src||e.href)).filter(u=>u.origin===location.origin).map(u=>u.pathname))]);
 assert.ok(expected.some(p=>/^\/build\/assets\/app-.*\.js$/.test(p)),'Missing Vite application module in HTML');
 assert.ok(expected.some(p=>/^\/build\/assets\/app-.*\.css$/.test(p)),'Missing Vite application stylesheet in HTML');
 for(const path of expected){
  assert.ok([200,304].includes(trace.responses.get(path)),'Missing or failed browser asset response: '+path);
 }
 for(const [path,status] of trace.responses)assert.ok(status>=200&&status<400,'Critical response '+path+' HTTP '+status);
 return expected.length;
}

async function themeState(page,expected,stored){
 // The production module applies its theme before unhiding the native control.
 // Waiting for that explicit readiness signal is distinct from guessing whether
 // an arbitrary animation-frame poll has observed the right theme.
 const control=page.locator('#rm-theme-footer');
 await control.waitFor({state:'visible'});
 const actual=await page.evaluate(()=>{
  const select=document.querySelector('#rm-theme-footer');
  return {lang:document.documentElement.lang,theme:document.documentElement.dataset.rmTheme,stored:localStorage.getItem('rmarchiv.theme.v1'),selected:select.value,
    options:[...select.options].map(e=>[e.value,e.textContent.trim()]),label:select.labels[0]?.textContent.trim(),
    background:getComputedStyle(document.documentElement).getPropertyValue('--rm-bg').trim()};
 });
 assert.deepEqual(actual,{lang,theme:expected,stored,selected:expected,options:[['classic',classicLabel],['modern',modernLabel]],label:appearance,background:themeColors[expected]},'Theme/locale/persistence/CSS contract');
 stats.themeChecks++;
}

async function navigate(page,trace,path){
 stage=locale+' '+path+' navigation';
 trace.reset();
 // No retry on HTTP, asset, script, persistence, locale or layout failure.
 const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
 assert.equal(response.status(),200);
 assert.equal(page.url(),origin+path);
 if(ci)assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
 await page.locator('main').waitFor();
 stage=locale+' '+path+' assets';
 stats.assetResponses+=await verifyAssets(page,trace);
 stats.pages++;
}

(async()=>{let browser;
 try{
  browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
  const ctx=await makeContext(browser);
  try{
   const page=await ctx.newPage();
   page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
   const trace=trackPage(page);
   await navigate(page,trace,'/');
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   await themeState(page,'modern',null);
   for(const theme of ['classic','modern']){
    stage=locale+' switch '+theme;
    await page.locator('#rm-theme-footer').selectOption(theme);
    await themeState(page,theme,theme);
    for(const path of paths){
     await navigate(page,trace,path);
     stage=locale+' '+theme+' '+path+' persisted';
     await themeState(page,theme,theme);
     for(const width of widths){
      stage=locale+' '+theme+' '+path+' '+width;
      await page.setViewportSize({width,height:900});
      // Read layout directly after the viewport change; Chromium computes style
      // and geometry synchronously. No unbounded requestAnimationFrame promise.
      const geometry=await page.evaluate(()=>({document:document.documentElement.scrollWidth,viewport:innerWidth,theme:document.documentElement.dataset.rmTheme,background:getComputedStyle(document.documentElement).getPropertyValue('--rm-bg').trim()}));
      assert.ok(geometry.document<=geometry.viewport+1,'Horizontal overflow');
      assert.equal(geometry.theme,theme);
      assert.equal(geometry.background,themeColors[theme]);
      assert.ok(!(await page.locator('main').innerText()).includes('@props('));
      stats.layouts++;
     }
     assert.deepEqual(trace.failures,[],'Critical asset/document transport failure');
     assert.deepEqual(trace.jsErrors,[],'Uncaught browser JavaScript error');
    }
   }
   assert.equal(stats.pages,7);assert.equal(stats.layouts,30);assert.equal(stats.themeChecks,9);
  }finally{await ctx.close();}

  // Deterministic negative regression only on the disposable CI application:
  // a missing JS module must be reported as a transport failure, not a vague
  // theme mismatch or a successful rendering check.
  if(ci&&locale==='es-ES'){
   stage='isolated missing application asset negative';
   const negative=await makeContext(browser,true);
   try{
    const page=await negative.newPage();page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
    const trace=trackPage(page);
    const r=await page.goto(origin+'/',{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),200);assert.equal(r.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    assert.ok(trace.failures.some(f=>/^\/build\/assets\/app-.*\.js /.test(f)),'Deliberately missing module not detected');
    await assert.rejects(verifyAssets(page,trace),/Critical asset\/document transport failure/);
    assert.equal(await page.locator('[data-rm-theme-control]').getAttribute('hidden'),'');
    console.log('Isolated missing application asset rejected before theme assertion');
   }finally{await negative.close();}
  }
  console.log(JSON.stringify({result:'PASS',locale,...stats,viewportWidths:widths,readOnly:true}));
 }catch(e){
  // Error text is limited to our own static stage and failure category. No
  // arbitrary response body, browser call logs or private data.
  console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].replace(/https?:\/\/[^ ]+/g,'[url]'));
  process.exitCode=1;
 }finally{if(browser)await browser.close();}
})();
