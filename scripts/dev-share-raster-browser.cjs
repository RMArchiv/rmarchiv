// Read-only public DEV: share metadata and image reachability, no login or archive downloads.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  const cases={};let discovered=0,layouts=0,images=0,copies=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},permissions:['clipboard-read','clipboard-write'],serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&!u.pathname.startsWith('/player')?r.continue():r.abort();
    });
    const read=async path=>{const r=await ctx.request.get(origin+path,{maxRedirects:0});assert.equal(r.status(),200);return r.text();};
    if(locale==='de'){
     stage='discover public preview and fallback';
     for(let n=1;n<=3;n++){
      const html=await read('/games?page='+n);
      const ids=[...new Set(Array.from(html.matchAll(/data-catalog-game="(\d+)"/g),m=>m[1]))].slice(0,12);
      for(const id of ids){
       const detail=await read('/games/'+id);discovered++;
       const match=detail.match(/<meta[^>]*property="og:image"[^>]*content="([^"]+)"/);
       if(!match)continue;
       if(match[1]===origin+'/assets/no_image.png')cases.fallback??=id;
       if(match[1]===origin+'/games/'+id+'/screenshot/preview/1/480')cases.preview??=id;
       if(cases.preview&&cases.fallback)break;
      }
      if(cases.preview&&cases.fallback)break;
     }
     assert.ok(cases.preview&&cases.fallback,'Both public share image states required');
    }
    const page=await ctx.newPage();page.setDefaultTimeout(15000);
    for(const [kind,id] of Object.entries(cases)){
     stage=locale+' '+kind;
     const canonical=origin+'/games/'+id;
     const response=await page.goto(canonical+'?share_probe=1',{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     const image=kind==='preview'?canonical+'/screenshot/preview/1/480':origin+'/assets/no_image.png';
     assert.equal(await page.locator('meta[property="og:image"]').getAttribute('content'),image);
     assert.equal(await page.locator('meta[name="twitter:image"]').getAttribute('content'),image);
     assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),canonical);
     assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'),canonical);
     const img=await ctx.request.get(image,{maxRedirects:0});
     assert.equal(img.status(),200);assert.match(img.headers()['content-type'],/^image\//);assert.ok((await img.body()).length>0);images++;
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      stage=[locale,kind,width,theme].join(' ');
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      const jump=page.locator('.rm-game-section-nav a[href="#game-share"]');
      await jump.focus();await jump.press('Enter');
      await page.waitForURL(u=>u.hash==='#game-share');
      const copy=page.locator('[data-share-copy]');await copy.focus();await copy.press('Enter');
      await page.waitForFunction(()=>document.querySelector('[data-share-status]').textContent===document.querySelector('[data-game-share]').dataset.copySuccess);
      assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),canonical);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      copies++;layouts++;
     }
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,images,copies,discovered,previewCase:true,fallbackCase:true,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
