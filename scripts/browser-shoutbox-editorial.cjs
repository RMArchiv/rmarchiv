// Read-only public DEV smoke; no posts or authentication on DEV.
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
    assert.equal((await page.goto(origin+'/shoutbox')).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
    const entries=await page.locator('.rm-shout-history .rm-shout-entry').count();
    assert.ok(entries || await page.locator('main [data-state="empty"]').count(), 'no history entries or empty state at '+width);
    assert.equal(await page.locator('main .rm-shout-form').count(),0);
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'history overflow '+width+' '+theme);
    }
    const next=page.locator('.rm-shout-history a[rel=next]');
    if(await next.count()){
     const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),next.click()]);
     assert.equal(response.status(),200);
     assert.equal(new URL(page.url()).searchParams.get('page'),'2');
     assert.ok(await page.locator('.rm-shout-history .rm-shout-entry').count(), 'no entries on page 2 at '+width);
    }
    assert.equal((await page.goto(origin+'/')).status(),200);
    const widget=page.locator('.rm-shout-widget');
    if(await widget.count()){
     const disclosure=page.locator('details.rm-landing-disclosure').filter({has:widget});
     await disclosure.locator('summary').focus();
     await page.keyboard.press('Enter');
     assert.ok(await widget.isVisible());
     assert.equal(await widget.locator('.rm-shout-form').count(),0);
     for(const theme of ['classic','modern']){
      await page.locator('#rm-theme-footer').selectOption(theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'home widget overflow '+width+' '+theme);
     }
    }
    console.log(JSON.stringify({width,entries,homeWidget:await widget.count(),themes:2,overflow:0}));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack);process.exitCode=1;});
