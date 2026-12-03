// Real DEV guest navigation, no sign-in or account mutation.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const sizes=process.argv.slice(2).map(Number);
(async()=>{
 const browser=await chromium.launch({headless:true});
 try {
  for(const width of sizes.length?sizes:[320,390,768,1024,1440]){
   const context=await browser.newContext({viewport:{width,height:900},locale:'de-DE',reducedMotion:'reduce',serviceWorkers:'block'});
   await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
   try {
    const page=await context.newPage();
    const visit=async path=>{const response=await page.goto(origin+path,{waitUntil:'load',timeout:30000});assert.equal(response.status(),200,path);await page.locator('.rm-nav-ready').waitFor();};
    const overflow=async()=>await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
    const check=async()=>{const n=await overflow();if(n>1)throw Error(JSON.stringify({width,overflow:n,path:page.url(),offenders:await page.evaluate(()=>[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1&&e.getClientRects().length).slice(0,12).map(e=>[e.tagName,e.id,typeof e.className==='string'?e.className:'']))}));};
    await visit('/games');
    if(await page.locator('#cookies .cookies-close').isVisible()) await page.locator('#cookies .cookies-close').click();
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     await check();
     const nav=page.locator('#rm-navigation'), toggle=page.locator('.rm-nav-toggle');
     assert.equal(await page.locator('#rm-global-term').count(),1);
     assert.equal(await page.locator('.rm-site-header [id]').evaluateAll(nodes=>nodes.length===new Set(nodes.map(n=>n.id)).size),true);
     assert.equal(await nav.locator('a[href$="/games"]').getAttribute('aria-current'),'page');
     if(width<992){
      await toggle.click(); await nav.waitFor({state:'visible'}); await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='true');
     }
     const discover=nav.locator('details').nth(0), community=nav.locator('details').nth(1);
     await discover.locator('summary').focus();await page.keyboard.press('Enter');
     assert.ok(await discover.locator('a[href$="/tags"]').isVisible());
     if(width>=992){
      const panel=discover.locator('.rm-nav-panel');
      const geometry=await panel.evaluate(e=>{const r=e.getBoundingClientRect(),s=e.previousElementSibling.getBoundingClientRect();return {width:r.width,left:r.left,right:r.right,top:r.top,anchorBottom:s.bottom,columns:getComputedStyle(e).gridTemplateColumns.split(' ').length};});
      assert.ok(geometry.width<=360 && geometry.left>=0 && geometry.right<=width && Math.abs(geometry.top-geometry.anchorBottom)<=1 && geometry.columns===1,JSON.stringify(geometry));
     }
     await check();
     await page.keyboard.press('Escape');
     assert.equal(await discover.getAttribute('open'),null);
     assert.equal(await discover.locator('summary').evaluate(e=>e===document.activeElement),true);
     await community.locator('summary').click();
     for(const path of ['/news','/board','/users','/faq'])assert.ok(await community.locator('a[href$="'+path+'"]').isVisible());
     await page.keyboard.press('Escape');
     if(width<992){
      await page.keyboard.press('Escape');await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='false');
      assert.equal(await toggle.evaluate(e=>document.activeElement===e),true);
     }
     await page.keyboard.press('Control+k');
     const search=page.locator('#rm-global-term');
     assert.ok(await search.evaluate(e=>e===document.activeElement));
     await search.fill('Mond');
     await page.waitForFunction(()=>document.querySelector('#rm-global-term').getAttribute('aria-expanded')==='true',{},{timeout:20000});
     const suggestions=page.locator('#rm-global-results [role=option]');
     assert.ok(await suggestions.count()>0 && await suggestions.count()<=8);
     await page.keyboard.press('ArrowDown'); assert.ok(await search.getAttribute('aria-activedescendant'));
     await page.keyboard.press('Escape'); assert.equal(await search.getAttribute('aria-expanded'),'false');
     assert.ok(await search.evaluate(e=>e===document.activeElement));
     assert.equal(await search.inputValue(),'Mond');
     const searchResponse=await Promise.all([page.waitForResponse(r=>r.request().method()==='POST' && new URL(r.url()).pathname==='/search'),page.locator('.rm-global-search button[type=submit]').click()]);
     assert.equal(searchResponse[0].status(),302);
     await page.waitForURL(url=>url.pathname.startsWith('/search/relevance/asc/Mond'));
     await check();
     await visit('/games');
     if(width===390){
       const search=page.locator('#rm-global-term');await search.focus();await search.fill('Mond');
       await page.waitForFunction(()=>document.querySelector('#rm-global-term').getAttribute('aria-expanded')==='true');
       await page.keyboard.press('ArrowDown');await Promise.all([page.waitForURL(url=>/^\/games\/\d+$/.test(url.pathname)),page.keyboard.press('Enter')]);await visit('/games');
     }
     if(width===1440){
      await page.evaluate(()=>document.documentElement.style.zoom='2');await page.waitForTimeout(100);
      assert.ok(await overflow()<=1,JSON.stringify({theme,zoomOverflow:await overflow()}));
      await page.evaluate(()=>document.documentElement.style.zoom='');
     }
     console.log(JSON.stringify({width,theme,menu:true,search:true,cssZoom:width===1440}));
    }
   }finally{await context.close();}
  }
  const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:320,height:900},serviceWorkers:'block'});
  await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  try{const page=await context.newPage();await page.goto(origin+'/games');if(await page.locator('#cookies .cookies-close').isVisible()) await page.locator('#cookies .cookies-close').click();assert.ok(await page.locator('#rm-navigation a[href$="/games"]').isVisible());await page.locator('#rm-navigation details').first().locator('summary').click();assert.ok(await page.locator('#rm-navigation a[href$="/tags"]').isVisible());await page.locator('#rm-global-term').fill('Mond');await Promise.all([page.waitForURL(url=>url.pathname.startsWith('/search/relevance/asc/Mond')),page.locator('#rm-global-term').press('Enter')]);console.log('no-JS navigation and search passed');}finally{await context.close();}
 }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
