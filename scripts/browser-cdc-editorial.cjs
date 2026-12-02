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
    assert.equal((await page.goto(origin+'/cdc')).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
    assert.equal(await page.locator('main a[href$="/cdc/create"]').count(),0);
    const rows=page.locator('.rm-cdc-history .rm-catalog-row');
    const count=await rows.count();
    assert.ok(count || await page.locator('.rm-cdc-history [data-state="empty"]').count());
    assert.equal(await rows.locator('.rm-cdc-awarded time[datetime]').count(),count);
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'CDC overflow '+width+' '+theme);
     if(count){
      const link=rows.first().locator('.rm-catalog-title a');
      await link.focus();
      assert.ok(await link.evaluate(el=>el===document.activeElement));
      assert.ok(await link.getAttribute('href'));
     }
     console.log(JSON.stringify({width,theme,rows:count,overflow:0}));
    }
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
