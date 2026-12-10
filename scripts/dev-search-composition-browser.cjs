// Actual DEV guest browser, synthetic input only. All writes blocked.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {checkSearchComposition}=require('./search-composition-browser.cjs');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let journeys=0,layouts=0;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&['GET','HEAD'].includes(m)?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   page.setDefaultTimeout(15000);
   await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   for(const theme of ['classic','modern']){
    await page.setViewportSize({width:1440,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    for(const selector of ['[data-rm-page-search]','[data-rm-global-search]']){
     stage=[locale,theme,selector].join(' ');
     await checkSearchComposition(page,origin,selector);
     journeys++;
    }
    for(const width of [320,390,768,1024,1440]){
     stage=[locale,theme,width].join(' ');
     await page.setViewportSize({width,height:900});
     assert.ok(await page.locator('#rm-page-term').isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({journeys,layouts,contentWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,200));process.exitCode=1;}finally{if(browser)await browser.close();}})();
