// Guest-only search transport test. Only search form POSTs permitted.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const term='RMArchiv QA no match / ? # %_ + %2F & Über 漢字';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,journeys=0,native=0;
 for(const locale of ['de','en','es']){
  const options={locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],serviceWorkers:'block',reducedMotion:'reduce'};
  const restrict=ctx=>ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&(m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/search'))?r.continue():r.abort();
  });
  const ctx=await browser.newContext(options);
  try{
   await restrict(ctx);
   const page=await ctx.newPage();
   page.setDefaultTimeout(15000);
   stage='suggestions '+locale;
   await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
   const field=page.locator('#rm-page-term');
   await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
   const [suggestion]=await Promise.all([page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===term),field.fill(term)]);
   assert.equal(suggestion.status(),200);
   assert.deepEqual(await suggestion.json(),[]);
   stage='submit '+locale;
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.equal(new URL(page.url()).searchParams.get('term'),term);
   assert.equal(await field.inputValue(),term);
   const sort=page.locator('.rm-catalog-sorting a[href*="/search/title/"]').first();
   await Promise.all([page.waitForURL(u=>u.pathname.startsWith('/search/title/')&&u.searchParams.get('term')===term),sort.click()]);
   await Promise.all([page.waitForURL(u=>u.searchParams.get('category')==='forum'&&u.searchParams.get('term')===term),page.locator('[data-search-category=forum]').click()]);
   assert.equal(await field.inputValue(),term);
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   journeys++;
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage=locale+' '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.ok(await field.isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
   }
  }finally{await ctx.close();}
  const nc=await browser.newContext({...options,javaScriptEnabled:false});
  try{
   await restrict(nc);
   const page=await nc.newPage();
   stage='native '+locale;
   await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
   await page.locator('#rm-page-term').fill(term);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.equal(new URL(page.url()).searchParams.get('term'),term);
   assert.equal(await page.locator('#rm-page-term').inputValue(),term);
   native++;
  }finally{await nc.close();}
 }
 console.log(JSON.stringify({layouts,journeys,native,contentWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
