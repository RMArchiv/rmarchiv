// Public read-only DEV presentation check. No player launches, downloads, login or writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  const cases={};
  let layouts=0,positive=0,negative=0,discovered=0,transportRetries=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)
      &&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')
      &&!u.pathname.startsWith('/player')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    const navigate=async path=>{
     try{return await page.goto(origin+path,{waitUntil:'domcontentloaded'});}
     catch(e){
      if(!String(e.message).includes('net::ERR_NETWORK_CHANGED'))throw e;
      transportRetries++;
      return await page.goto(origin+path,{waitUntil:'domcontentloaded'});
     }
    };
    if(locale==='de'){
     stage='discover public legacy maker cases';
     for(let n=1;n<=3;n++){
      stage='discover public catalog page '+n;
      const r=await ctx.request.get(origin+'/games?maker=2&page='+n,{maxRedirects:0});
      assert.equal(r.status(),200);
      const ids=[...new Set(Array.from((await r.text()).matchAll(/data-catalog-game="(\d+)"/g),m=>m[1]))].slice(0,10);
      for(const id of ids){
       stage='discover public game '+(discovered+1);
       const response=await ctx.request.get(origin+'/games/'+id,{maxRedirects:0});
       assert.equal(response.status(),200);
       const html=await response.text();
       discovered++;
       if(/\bdata-player-login\b/.test(html))cases.ready??=id;
       if(/\bdata-player-unavailable\b/.test(html))cases.unavailable??=id;
       if(cases.ready&&cases.unavailable)break;
      }
      if(cases.ready&&cases.unavailable)break;
     }
     assert.ok(cases.ready||cases.unavailable,'No public eligible legacy candidate in bounded probe');
    }
    for(const [kind,id] of Object.entries(cases)){
     stage=locale+' '+kind;
     const r=await navigate('/games/'+id);
     assert.equal(r.status(),200);
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     const hint=page.locator(kind==='ready'?'[data-player-login]':'[data-player-unavailable]');
     assert.equal(await page.locator('[data-legacy-player]').count(),0);
     assert.equal(await page.locator(kind==='ready'?'[data-player-unavailable]':'[data-player-login]').count(),0);
     if(kind==='ready')assert.equal(new URL(await hint.getAttribute('href'),origin).pathname,'/login');
     else assert.ok((await hint.innerText()).includes({de:'nicht nachgewiesen',en:'not established',es:'No se han comprobado'}[locale]));
     assert.ok(await page.locator('[data-release-download]').count());
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      stage=[locale,kind,width,theme].join(' ');
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await hint.isVisible());
      assert.ok(await page.locator('[data-release-download]').first().isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if(kind==='ready'){
       await hint.focus();
       assert.ok(await hint.evaluate(e=>document.activeElement===e));
       positive++;
      }else negative++;
      layouts++;
     }
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,positive,negative,discovered,transportRetries,readyCase:!!cases.ready,unavailableCase:!!cases.unavailable,contentWrites:0,launches:0,downloads:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
