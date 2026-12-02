// Read-only public DEV smoke; no real user accounts or mutations.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
(async()=>{
 const browser=await chromium.launch();
 try{
  for(const width of [320,390,768,1024,1440]){
   const context=await browser.newContext({viewport:{width,height:900},locale:'de-DE',serviceWorkers:'block',reducedMotion:'reduce'});
   await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
   try{
    const page=await context.newPage();
    assert.equal((await page.goto(origin+'/awards')).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const check=async()=>{
     assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
     assert.equal(await page.locator('main a[href$="/awards/create"], main a[href*="/awards/gameadd/"]').count(),0);
     for(const theme of ['classic','modern']){
      await page.locator('#rm-theme-footer').selectOption(theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Awards overflow '+width+' '+theme);
     }
    };
    await check();
    const entries=page.locator('.rm-award-index-row a');
    assert.ok(await entries.count());
    const href=await entries.first().getAttribute('href');
    assert.equal((await page.goto(new URL(href,origin).href)).status(),200);
    await check();
    console.log(JSON.stringify({width,views:2,themes:2,rows:await page.locator('.rm-catalog-row').count(),overflow:0}));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
