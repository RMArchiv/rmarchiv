// Read-only public DEV smoke; no real user, uploads, or external requests.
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
    assert.equal((await page.goto(origin+'/news')).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const href=await page.locator('main a[href]').evaluateAll(links=>links.map(a=>a.href).find(h=>/\/news\/\d+$/.test(h)));
    assert.ok(href);
    assert.equal((await page.goto(href)).status(),200);
    for(const theme of ['modern','classic']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     // Existing Markdown articles may contain authored headings; check the page chrome separately.
     assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
     assert.ok(await page.locator('.rm-page-heading').isVisible());
     assert.ok(await page.locator('.rm-editorial-prose').first().isVisible());
     assert.equal(await page.locator('main [data-rmarchiv-editor]').count(),0);
     assert.equal(await page.locator('a[href="#news-reply"]').count(),0);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
     console.log(JSON.stringify({width,theme,article:new URL(href).pathname,overflow:0}));
    }
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
