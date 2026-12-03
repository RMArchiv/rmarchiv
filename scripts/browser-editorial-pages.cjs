// Read-only DEV browser checks; external requests blocked, no account mutations.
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
    await page.goto(origin+'/');
    await page.locator('#rm-theme-footer').waitFor();
    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),'modern');
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    for(const theme of ['modern','classic']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     for(const path of ['/games','/resources','/resources/gfx','/resources/sfx','/resources/scripts','/resources/tools','/news','/board']){
      assert.equal((await page.goto(origin+path)).status(),200,path);
      const metrics=await page.evaluate(()=>{
       const h=document.querySelector('.rm-page-heading'),nav=document.querySelector('.rm-nav-shell');
       return {overflow:document.documentElement.scrollWidth-innerWidth,heading:!!h,h1:document.querySelectorAll('main h1').length,alignment:h&&Math.abs(h.getBoundingClientRect().left-nav.getBoundingClientRect().left),ids:[...document.querySelectorAll('main [id]')].map(e=>e.id)};
      });
      assert.ok(metrics.overflow<=1&&metrics.heading&&metrics.h1===1&&metrics.alignment<=1,JSON.stringify({width,theme,path,...metrics}));
      if(path==='/games'){
       assert.ok(await page.locator('.rm-catalog-row').count()>0);
       assert.equal(await page.locator('.rm-catalog-sorting a[aria-current=true]').count(),1);
       const drawer=page.locator('[data-catalog-filter-drawer]');
       if(await drawer.getAttribute('open')===null)await drawer.locator(':scope > summary').click();
       await page.locator('#maker-select').focus();
       assert.ok(await page.locator('#maker-select').evaluate(e=>e===document.activeElement));
      }
      if(path.startsWith('/resources')){
       const scroll=page.locator('.rm-scroll-table');
       assert.equal(await scroll.count(),1);
       assert.ok(await scroll.evaluate(e=>e.scrollWidth>=e.clientWidth));
       assert.ok(await scroll.getAttribute('aria-label'));
       await scroll.focus();
       assert.ok(await scroll.evaluate(e=>e===document.activeElement));
      }
     }
     console.log(JSON.stringify({width,theme,pages:8,overflow:0}));
    }
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
