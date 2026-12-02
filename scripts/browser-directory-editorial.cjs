// Read-only public DEV smoke: directory sorting, pagination and detail links.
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
    const layout=async(label)=>{
     assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
     for(const theme of ['classic','modern']){
      await page.locator('#rm-theme-footer').selectOption(theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),label+' overflow '+width+' '+theme);
     }
    };
    for(const path of ['/developer','/makers']){
     assert.equal((await page.goto(origin+path)).status(),200);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     await layout(path);
     const links=page.locator('.rm-directory-name');
     assert.ok(await links.count(),path+' no entries');
     if(path==='/developer'){
      assert.equal(await page.locator('.rm-directory th[aria-sort]').count(),1);
      const sort=page.locator('.rm-directory-sort').last();
      const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),sort.click()]);
      assert.equal(response.status(),200);
      assert.match(new URL(page.url()).pathname,/gamecount\/asc$/);
      assert.equal(await page.locator('.rm-directory th').last().getAttribute('aria-sort'),'ascending');
     }
     const next=page.locator('.rm-directory a[rel=next]');
     if(await next.count()){
      const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),next.click()]);
      assert.equal(response.status(),200);
      assert.equal(new URL(page.url()).searchParams.get('page'),'2');
      assert.ok(await links.count());
     }
     const detail=await links.first().getAttribute('href');
     assert.equal((await page.goto(new URL(detail,origin).href)).status(),200);
     await layout(path+' detail');
    }
    console.log(JSON.stringify({width,views:4,themes:2,overflow:0}));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
