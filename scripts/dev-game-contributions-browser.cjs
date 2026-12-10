// Public read-only contribution detail acceptance. No login, external requests or writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  const cases={};let layouts=0,awards=0,credits=0,discovered=0,fallbacks=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&!u.pathname.startsWith('/player')?r.continue():r.abort();
    });
    const read=async path=>{const r=await ctx.request.get(origin+path,{maxRedirects:0});assert.equal(r.status(),200);return r.text();};
    const idsOf=html=>[...new Set(Array.from(html.matchAll(/data-catalog-game="(\d+)"/g),m=>m[1]))];
    if(locale==='de'){
     stage='discover public award and credit pages';
     const candidates=idsOf(await read('/games')).slice(0,12);
     const awardList=await read('/awards');
     const categories=[...new Set(Array.from(awardList.matchAll(/href="[^"]*\/awards\/(\d+)"/g),m=>m[1]))].slice(0,4);
     for(const id of categories)candidates.push(...idsOf(await read('/awards/'+id)).slice(0,5));
     for(const id of [...new Set(candidates)]){
      const html=await read('/games/'+id);discovered++;
      if(/data-context-award="\d+"/.test(html)&&!html.includes('data-context-award-unavailable'))cases.awards??=id;
      if(/data-context-credit="\d+"/.test(html)&&!html.includes('data-context-credit-unknown'))cases.credits??=id;
      if(html.includes('data-context-award-unavailable')||html.includes('data-context-credit-unknown'))cases.fallback??=id;
      if(cases.awards&&cases.credits)break;
     }
     assert.ok(cases.awards||cases.credits,'No positive public contribution fixture');
    }
    const page=await ctx.newPage();page.setDefaultTimeout(15000);
    for(const id of [...new Set(Object.values(cases))]){
     stage=locale+' detail';
     assert.equal((await page.goto(origin+'/games/'+id,{waitUntil:'domcontentloaded'})).status(),200);
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     const section=page.locator('#game-contributions');
     const awardRows=section.locator('[data-context-award]');
     const creditRows=section.locator('[data-context-credit]');
     if(id===cases.awards)assert.ok(await awardRows.locator('a').count());
     if(id===cases.credits)assert.ok(await creditRows.locator('a').count());
     for(const row of await awardRows.all()){
      if(await row.locator('[data-context-award-unavailable]').count()){
       assert.equal(await row.locator('a').count(),0);
       assert.ok((await row.innerText()).includes({de:'Auszeichnungsdetails nicht verfügbar',en:'Award details unavailable',es:'Detalles del premio no disponibles'}[locale]));
      }else assert.equal(await row.locator('a').count(),1);
     }
     for(const row of await creditRows.all()){
      if(await row.locator('[data-context-credit-unknown]').count())assert.equal(await row.locator('a,img').count(),0);
      else assert.equal(await row.locator('a').count(),1);
     }
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      stage=[locale,width,theme].join(' ');
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      const jump=page.locator('.rm-game-section-nav a[href="#game-contributions"]');
      await jump.focus();await jump.press('Enter');
      assert.equal(new URL(page.url()).hash,'#game-contributions');
      assert.ok(await section.isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if(await awardRows.count())awards++;
      if(await creditRows.count())credits++;
      if(await section.locator('[data-context-award-unavailable],[data-context-credit-unknown]').count())fallbacks++;
      layouts++;
     }
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,awards,credits,fallbacks,discovered,awardCase:!!cases.awards,creditCase:!!cases.credits,fallbackCase:!!cases.fallback,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
