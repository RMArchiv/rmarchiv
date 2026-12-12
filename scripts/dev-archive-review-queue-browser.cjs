'use strict';
// Staff QA: read-only queue navigation; login is the only permitted POST.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='https://dev.rmarchiv.de',path='/preservation/review-queue';
const ip=process.argv[2];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
let browser,stage='setup';
(async()=>{try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[3],'utf8'));
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   return u.origin===origin&&(!/\/(download|export)(\/|$)/.test(u.pathname))&&q.resourceType()!=='media'&&(['GET','HEAD'].includes(q.method())||(q.method()==='POST'&&u.pathname==='/login'))?r.continue():r.abort();
  });
  const page=await ctx.newPage();page.setDefaultTimeout(15000);
  stage='login';
  await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='entry';
  await page.goto(origin+'/missing',{waitUntil:'domcontentloaded'});
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const link=page.locator('main a[href="'+origin+path+'"]').first();
  const [initial]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),link.press('Enter')]);
  const checkHeaders=r=>{
   assert.equal(r.status(),200);
   assert.match(r.headers()['cache-control'],/no-store/);
   assert.match(r.headers()['x-robots-tag'],/noindex/);
   assert.equal(r.headers()['referrer-policy'],'no-referrer');
  };
  checkHeaders(initial);
  let filters=0,layouts=0,audits=0,pagination=0;
  const selector=page.locator('#preservation-filter');
  const read=async()=>{
   assert.equal(await page.locator('link[rel=canonical]').count(),0);
   assert.equal(await page.locator('main [data-preservation-queue]').count(),1);
   const ids=await page.locator('[data-queue-game]').evaluateAll(es=>es.map(e=>e.dataset.queueGame));
   assert.ok(ids.length<=25&&new Set(ids).size===ids.length);
   for(const id of ids)assert.equal(await page.locator('[data-queue-game="'+id+'"] a').getAttribute('href'),origin+'/preservation/games/'+id);
   return ids;
  };
  for(const filter of ['sources','unchecked','not_matched']){
   stage='filter '+filter;
   await selector.selectOption(filter);
   const [r]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form:has(#preservation-filter) button').press('Enter')]);
   checkHeaders(r);assert.equal(new URL(page.url()).searchParams.get('filter'),filter);
   assert.equal(await selector.inputValue(),filter);
   const ids=await read();filters++;
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage='layout '+filter+' '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
    if(width===320||width===1440){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const violations=await page.evaluate(async()=> (await axe.run('[data-preservation-queue]',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
     assert.deepEqual(violations,[]);audits++;
    }
   }
   const next=page.locator('main .pagination a[href*="page=2"]').first();
   if(await next.count()){
    stage='pagination '+filter;
    const [r]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),next.press('Enter')]);
    checkHeaders(r);
    assert.equal(new URL(page.url()).searchParams.get('filter'),filter);
    assert.ok((await read()).every(id=>!ids.includes(id)));pagination++;
   }
  }
  stage='guest';
  const guest=await browser.newContext({serviceWorkers:'block'});
  try{
   const r=await guest.request.get(origin+path,{maxRedirects:0});
   assert.equal(r.status(),302);assert.match(r.headers().location,/\/login$/);
   assert.match(r.headers()['cache-control'],/no-store/);
  }finally{await guest.close();}
  console.log(JSON.stringify({locale:await page.locator('html').getAttribute('lang'),filters,layouts,audits,pagination,guestDenied:true,contentWrites:0,originalDownloads:0}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
