// Public, read-only DEV smoke for archive gaps.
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
    for(const kind of ['gamescreens','gamefiles','gamedesc','notags']){
     const path='/missing/'+kind;
     assert.equal((await page.goto(origin+path)).status(),200);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
     assert.equal(await page.locator('.rm-gap-navigation a').count(),4);
     assert.equal(await page.locator('.rm-gap-navigation a[aria-current=page]').count(),1);
     assert.equal(new URL(await page.locator('.rm-gap-navigation a[aria-current=page]').getAttribute('href')).pathname,path);
     for(const theme of ['classic','modern']){
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),path+' overflow '+width+' '+theme);
     }
    }
    console.log(JSON.stringify({width,views:4,themes:2,overflow:0}));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
