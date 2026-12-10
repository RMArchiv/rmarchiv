// Read-only live DEV search privacy and navigation. Never print terms or body content.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let layouts=0,pages=0,journeys=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    for(const path of ['/search?term=maker&category=resources','/board/search?term=RPG']){
     stage=locale+' search privacy';
     const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     const h=response.headers();
     assert.equal(h['referrer-policy'],'no-referrer');
     assert.equal(h['x-robots-tag'],'noindex, nofollow');
     assert.match(h['cache-control'],/no-store/);
     assert.equal(h.etag,undefined);
     assert.equal(h['last-modified'],undefined);
     assert.equal(await page.locator('link[rel=canonical],meta[property="og:url"]').count(),0);
     assert.equal(await page.locator('meta[name=robots]').getAttribute('content'),'noindex, nofollow');
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     assert.ok(!(await page.content()).includes('stats.rmarchiv.de/'));
     pages++;
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      stage=[locale,width,theme].join(' ');
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await page.locator('main').isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      layouts++;
     }
     if(path.startsWith('/search')){
      stage=locale+' no-referrer detail navigation';
      const link=page.locator('[data-category-result^="resources:"] a[href*="/resources/"]').first();
      await link.waitFor();
      const href=await link.getAttribute('href');
      await link.focus();
      const [request]=await Promise.all([
       page.waitForRequest(r=>r.isNavigationRequest()&&new URL(r.url()).pathname===new URL(href,origin).pathname),
       link.press('Enter')
      ]);
      const headers=await request.allHeaders();
      assert.equal(headers.referer,undefined);
      await page.waitForLoadState('domcontentloaded');
      assert.equal(new URL(page.url()).pathname,new URL(href,origin).pathname);
      assert.equal(await page.locator('link[rel=canonical]').count(),1);
      journeys++;
     }
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,pages,journeys,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
