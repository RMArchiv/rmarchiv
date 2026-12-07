'use strict';
// A fresh process/container, one Chromium launch, no retries. A strict
// regression for the startup IP-address notification observed in #712.
// NetLog stays in a private temporary directory and is never emitted.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const assert=require('node:assert/strict');
const ci=process.argv[2]==='--ci-isolated';
if(ci&&(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'))throw Error('Isolated CI only');
const origin=ci?'https://dev.rmarchiv.de:8443':'https://dev.rmarchiv.de';
const ip=ci?'127.0.0.1':process.argv[2];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const runs=12;
let stage='setup';

function summarize(log){
 const names=Object.fromEntries(Object.entries(log.constants.logEventTypes).map(([name,id])=>[id,name]));
 const events={addressChanges:0,networkChanged:0,netError21:0};
 for(const e of log.events){
  const name=names[e.type];
  if(name==='NETWORK_IP_ADDRESSES_CHANGED')events.addressChanges++;
  if(name==='NETWORK_CHANGED')events.networkChanged++;
  if(e.params?.net_error===-21)events.netError21++;
 }
 return events;
}
(async()=>{let browser,dir;let pages=0,layouts=0,problem=null;
 try{
  dir=fs.mkdtempSync(path.join(os.tmpdir(),'rm712-netlog-'));
  const logFile=path.join(dir,'netlog.json');
  browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server','--log-net-log='+logFile,'--net-log-capture-mode=Default']});
  const ctx=await browser.newContext({locale:'en-US',viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block',acceptDownloads:false,ignoreHTTPSErrors:ci});
  try{
   await ctx.route('**/*',r=>{
    const q=r.request(),u=new URL(q.url());
    return u.origin===origin&&['GET','HEAD'].includes(q.method())&&!/\/(?:download|export)(?:\/|$)/.test(u.pathname)&&!/^\/(?:player|playermv|savegames|mv-runtime)\//.test(u.pathname)?r.continue():r.abort();
   });
   const page=await ctx.newPage();page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
   const failures=[],jsErrors=[],responses=[];
   const relevant=q=>new URL(q.url()).origin===origin&&['document','script','stylesheet'].includes(q.resourceType());
   page.on('requestfailed',q=>{if(relevant(q))failures.push(q.failure()?.errorText||'unknown');});
   page.on('response',r=>{if(relevant(r.request()))responses.push(r.status());});
   page.on('pageerror',e=>jsErrors.push(e.name));
   for(let i=0;i<runs;i++){
    const url=['/news','/board','/games'][i%3];
    stage='navigation '+(i+1)+' '+url;
    const r=await page.goto(origin+url,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),200);
    assert.equal(page.url(),origin+url);
    if(ci)assert.equal(r.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    await page.locator('main').waitFor();
    await page.locator('#rm-theme-footer').waitFor({state:'visible'});
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     const state=await page.evaluate(()=>({lang:document.documentElement.lang,theme:document.documentElement.dataset.rmTheme,overflow:document.documentElement.scrollWidth-innerWidth,background:getComputedStyle(document.documentElement).getPropertyValue('--rm-bg').trim()}));
     assert.equal(state.lang,'en');assert.equal(state.theme,theme);
     assert.equal(state.background,theme==='classic'?'#00001a':'#0c1525');
     assert.ok(state.overflow<=1,'Horizontal overflow');
     layouts++;
    }
    assert.deepEqual(failures,[],'Document/script/stylesheet transport failure');
    assert.deepEqual(jsErrors,[],'Uncaught JavaScript error');
    assert.ok(responses.every(n=>n>=200&&n<400),'Critical HTTP error');
    pages++;
   }
  }finally{await ctx.close();}
  await browser.close();browser=null;
  stage='NetLog validation';
  const events=summarize(JSON.parse(fs.readFileSync(logFile,'utf8')));
  assert.deepEqual(events,{addressChanges:0,networkChanged:0,netError21:0},'Network changed after Chromium launch');
  assert.equal(pages,runs);assert.equal(layouts,runs*10);
  console.log(JSON.stringify({result:'PASS',pages,layouts,...events,readOnly:true}));
 }catch(e){problem=e;const transport=String(e.message).match(/net::ERR_[A-Z_]+/)?.[0];console.error('FAIL '+stage+' '+e.name+(transport?' '+transport:''));process.exitCode=1;}
 finally{if(browser)await browser.close();if(dir)fs.rmSync(dir,{recursive:true,force:true});}
})();
