// Public read-only DEV gallery acceptance; no uploads, credentials or archive writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let selected,layouts=0,positive=0,errors=0,native=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   const restrict=r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
   };
   try{
    await ctx.route('**/*',restrict);
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    if(!selected){
     stage='discover public gallery';
     await page.goto(origin+'/games',{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('[data-catalog-game]').evaluateAll(es=>es.slice(0,12).map(e=>e.dataset.catalogGame));
     for(const id of candidates){
      const response=await page.goto(origin+'/games/'+id,{waitUntil:'domcontentloaded'});
      if(response.status()!==200)continue;
      const link=page.locator('.carousel-item.active [data-gallery-trigger]');
      if(!await link.count())continue;
      const href=await link.getAttribute('href');
      const slots=await page.locator('[data-gallery-trigger]').evaluateAll(es=>es.map(e=>Number(e.dataset.gallerySlot)));
      const missing=Array.from({length:16},(_,i)=>i+1).find(n=>!slots.includes(n));
      if(!missing)continue;
      const r=await ctx.request.get(href);
      if(r.status()===200&&r.headers()['content-type']==='image/png'){
       selected={id,href,missing};break;
      }
     }
     assert.ok(selected,'No bounded positive public gallery fixture');
    }else await page.goto(origin+'/games/'+selected.id,{waitUntil:'domcontentloaded'});
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    stage=locale+' strict HTTP contract';
    const old=origin+'/games/'+selected.id+'/screenshot/show/'+selected.missing+'/'+selected.missing;
    assert.equal((await ctx.request.get(old)).status(),200);
    assert.equal((await ctx.request.get(old+'?strict=1')).status(),404);
    const trigger=page.locator('.carousel-item.active [data-gallery-trigger]');
    const href=await trigger.getAttribute('href');
    assert.equal(new URL(href).searchParams.get('strict'),'1');
    assert.equal((await ctx.request.get(href)).status(),200);
    const dialog=page.locator('[data-gallery-dialog]');
    const open=async()=>{await trigger.focus();await trigger.press('Enter');await dialog.waitFor({state:'visible'});};
    const close=async()=>{await page.keyboard.press('Escape');await dialog.waitFor({state:'hidden'});await page.waitForFunction(()=>document.activeElement?.matches('[data-gallery-trigger]'));};
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     await open();
     await dialog.locator('[data-gallery-original]').waitFor({state:'visible'});
     assert.ok(await dialog.locator('[data-gallery-original]').evaluate(i=>i.naturalWidth>0));
     assert.equal(await dialog.locator('[data-gallery-error]').isVisible(),false);
     assert.equal(await dialog.locator('[data-gallery-zoom]').isEnabled(),true);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     await close();layouts++;positive++;
    }
    stage=locale+' simulated transport of missing original';
    // No DEV data mutation. The actual missing-slot HTTP check above is real;
    // this local interception exercises the existing dialog error UI.
    const handler=r=>r.fulfill({status:404,contentType:'text/plain',body:''});
    await page.route(href,handler);
    await open();
    await dialog.locator('[data-gallery-error]').waitFor({state:'visible'});
    assert.equal(await dialog.locator('[data-gallery-original]').isVisible(),false);
    assert.equal(await dialog.locator('[data-gallery-zoom]').isEnabled(),false);
    assert.equal(await dialog.locator('[data-gallery-loading]').isVisible(),false);
    await close();
    await page.unroute(href,handler);
    errors++;
   }finally{await ctx.close();}
   const nojs=await browser.newContext({javaScriptEnabled:false,locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],serviceWorkers:'block'});
   try{
    await nojs.route('**/*',restrict);
    const page=await nojs.newPage();
    await page.goto(origin+'/games/'+selected.id,{waitUntil:'domcontentloaded'});
    const link=page.locator('[data-game-gallery] noscript a').first();
    assert.ok(await link.isVisible());
    const href=await link.getAttribute('href');
    assert.equal(new URL(href).searchParams.get('strict'),'1');
    assert.equal((await nojs.request.get(href)).status(),200);
    native++;
   }finally{await nojs.close();}
  }
  console.log(JSON.stringify({layouts,positive,errors,native,actualMissing:3,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
