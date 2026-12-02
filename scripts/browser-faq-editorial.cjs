// Read-only public DEV FAQ smoke; no account or external requests.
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
    assert.equal((await page.goto(origin+'/faq')).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
    assert.equal(await page.locator('main .rm-faq-edit').count(),0);
    const question=page.locator('.rm-faq-item summary').first();
    assert.ok(await question.count() || await page.locator('main [data-state="empty"]').count());
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     if(await question.count()){
      await question.focus();
      await page.keyboard.press('Enter');
      assert.ok(await question.locator('..').locator('.rm-faq-answer').isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'expanded FAQ overflow '+width+' '+theme);
      await page.keyboard.press('Enter');
      assert.equal(await question.locator('..').locator('.rm-faq-answer').isVisible(),false);
     }
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
     console.log(JSON.stringify({width,theme,questions:await page.locator('.rm-faq-item').count(),overflow:0}));
    }
   }finally{await context.close();}
  }
  const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
  await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  try{
   const page=await context.newPage();
   assert.equal((await page.goto(origin+'/faq')).status(),200);
   const question=page.locator('.rm-faq-item summary').first();
   if(await question.count()){
    await question.evaluate(el=>el.focus());
    await page.keyboard.press('Enter');
    assert.ok(await question.locator('..').locator('.rm-faq-answer').isVisible());
   }
   console.log('No-JS FAQ native disclosure passed.');
  }finally{await context.close();}
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
