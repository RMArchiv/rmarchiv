// Read-only bounded DEV pagination probe. No credentials or response body output.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let layouts=0,journeys=0,rejected=0;
  let seed;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    const go=async path=>{
     const r=await page.goto(new URL(path,origin).href,{waitUntil:'domcontentloaded'});
     assert.equal(r.status(),200);
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
    };
    if(!seed){
     stage='discover public multi-page results';
     for(const candidate of ['rpg','the','der','maker','game']){
      await go('/search?term='+candidate);
      if(await page.locator('main a[rel=next]').count()){seed=candidate;break;}
     }
     assert.ok(seed);
    }else await go('/search?term='+seed);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const rows=page.locator('[data-catalog-game]');
    const ids=()=>rows.evaluateAll(es=>es.map(e=>e.dataset.catalogGame));
    const first=await ids();assert.ok(first.length);
    stage=locale+' next page';
    const next=page.locator('main a[rel=next]').first();
    const href=new URL(await next.getAttribute('href'),origin);
    assert.equal(href.searchParams.get('term'),seed);
    assert.equal(href.searchParams.get('page'),'2');
    await next.focus();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),next.press('Enter')]);
    assert.equal(new URL(page.url()).searchParams.get('page'),'2');
    const second=await ids();assert.ok(second.length);assert.ok(second.every(id=>!first.includes(id)));
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.equal(await page.locator('main .pagination .active').first().innerText(),'2');
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    stage=locale+' previous page';
    const prev=page.locator('main a[rel=prev]').first();
    await prev.focus();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),prev.press('Enter')]);
    assert.deepEqual(await ids(),first);
    journeys++;
    stage=locale+' invalid pages';
    for(const base of ['/search?term='+seed,'/search?term=maker&category=resources','/board/search?term=RPG']){
     for(const suffix of ['page=0','page[]=1','page=1000001']){
      const r=await ctx.request.get(origin+base+'&'+suffix);
      assert.equal(r.status(),422);
      assert.equal(r.headers()['referrer-policy'],'no-referrer');
      assert.match(r.headers()['cache-control'],/no-store/);
      assert.equal(r.headers()['x-robots-tag'],'noindex, nofollow');
      rejected++;
     }
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,journeys,rejected,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
