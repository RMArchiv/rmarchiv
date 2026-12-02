// Read-only guest DEV checks. No download requests, login or account changes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
(async()=>{
 const browser=await chromium.launch();
 try {
  for(const width of [320,390,768,1024,1440]){
   const context=await browser.newContext({viewport:{width,height:900},locale:'de-DE',serviceWorkers:'block',reducedMotion:'reduce'});
   await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
   try{
    const page=await context.newPage();
    assert.equal((await page.goto(origin+'/games/2759')).status(),200);
    await page.locator('#rm-theme-footer').waitFor();
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    for(const theme of ['modern','classic']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.equal(await page.locator('main h1').count(),1);
     assert.ok(await page.locator('.rm-game-heading').isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
     const links=await page.locator('.rm-game-section-nav a').evaluateAll(nodes=>nodes.map(a=>a.getAttribute('href')));
     for(const link of links)assert.equal(await page.locator(link).count(),1);
     await page.locator('.rm-game-heading a[href="#game-downloads"]').click();
     assert.equal(new URL(page.url()).hash,'#game-downloads');
     await page.locator('.rm-game-section-nav a[href="#game-overview"]').click();
     assert.equal(new URL(page.url()).hash,'#game-overview');
     await page.goBack();
     assert.equal(new URL(page.url()).hash,'#game-downloads');
     const prev=page.locator('#screenshot-carousel-fade .carousel-control-prev');
     if(await prev.count()){
      await prev.focus();
      assert.ok(await prev.evaluate(e=>document.activeElement===e));
      await page.keyboard.press('Enter');
      await page.waitForFunction(()=>!document.querySelector('.carousel-item-next,.carousel-item-prev'));
     }
     assert.ok(await page.locator('.rm-feature-preview').first().count());
     assert.equal(await page.locator('a[href$="/games/2759/edit"]').count(),0);
     console.log(JSON.stringify({width,theme,sections:links.length,overflow:0}));
    }
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
