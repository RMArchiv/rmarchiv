// Read-only live DEV: mobile disclosure, desktop, native fallback and applied count.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  return ctx;
 };
 for(const locale of ['de-DE','en-US','es-ES']){
  for(const width of [320,390,768,1024,1440]){
   const ctx=await newContext({locale,viewport:{width,height:900},reducedMotion:'reduce'});
   try{
    const page=await ctx.newPage(),mobile=width<768;
    const drawer=page.locator('[data-catalog-filter-drawer]'),summary=drawer.locator(':scope > summary');
    const form=drawer.locator('form'),count=drawer.locator('[data-catalog-active-count]');
    const open=async()=>{if(await drawer.getAttribute('open')===null){await summary.focus();await page.keyboard.press('Enter');}};
    for(const theme of ['classic','modern']){
     stage='initial '+locale+' '+width+' '+theme;
     assert.equal((await page.goto(origin+'/games/index/title/desc?view=grid&year_from=2000&year_to=2026')).status(),200);
     await page.locator('#rm-theme-footer').selectOption(theme);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
     assert.equal(await count.getAttribute('data-catalog-active-count'),'2');
     assert.equal(await form.count(),1);
     assert.equal(await drawer.getAttribute('open')!==null,!mobile);
     assert.ok(await summary.isVisible());
     if(mobile){
      assert.ok(await form.isHidden());assert.ok(await page.locator('[data-catalog-mobile-reset]').isVisible());
      await page.locator('[data-catalog-results-jump]').focus();await page.keyboard.press('Enter');
      await page.waitForURL(u=>u.hash==='#catalog-results');
      assert.ok(await page.locator('#catalog-results').evaluate(e=>e===document.activeElement));
     }
     await open();
     assert.ok(await form.locator('#maker-select').isVisible());
     await form.locator('[data-catalog-advanced] summary').evaluate(e=>{e.parentElement.open=true;});
     assert.equal(await form.locator('[name=year_from]').inputValue(),'2000');
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     if(width===390||width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
     layouts++;
     if(mobile){
      await summary.focus();await page.keyboard.press('Enter');assert.ok(await form.isHidden());
      assert.ok(await summary.evaluate(e=>document.activeElement===e));
     }
    }
    if(width===390){
     stage='mobile submit '+locale;
     await open();
     await form.locator('[name=year_to]').fill('2020');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[data-catalog-apply]').click()]);
     assert.equal(new URL(page.url()).searchParams.get('year_to'),'2020');
     assert.ok(await form.isHidden());assert.equal(await count.getAttribute('data-catalog-active-count'),'2');
     await open();await form.locator('[data-catalog-tags] summary').click();
     await form.locator('#catalog-tag-query').fill('RPG');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[data-catalog-find-tags]').click()]);
     assert.ok(await form.isVisible());assert.ok(await form.locator('#catalog-tag-query').isVisible());
     assert.equal(await form.locator('#catalog-tag-query').inputValue(),'RPG');
     assert.equal(await count.getAttribute('data-catalog-active-count'),'2');
     // Resizing wider or narrower must not hide a focused filter.
     await form.locator('#catalog-tag-query').focus();
     await page.setViewportSize({width:1024,height:900});await page.setViewportSize({width:320,height:900});
     assert.ok(await form.locator('#catalog-tag-query').evaluate(e=>document.activeElement===e));
     assert.ok(await form.isVisible());
     await page.locator('[data-catalog-mobile-reset]').click();await page.waitForURL(u=>u.pathname==='/games'&&u.searchParams.get('view')==='grid');
     assert.equal(await count.getAttribute('data-catalog-active-count'),'0');
     assert.ok(await form.isHidden());journeys++;
    }
   }finally{await ctx.close();}
  }
 }
 const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await native.newPage();await page.goto(origin+'/games');
  const drawer=page.locator('[data-catalog-filter-drawer]'),form=drawer.locator('form');
  assert.ok(await form.isVisible());await drawer.locator(':scope > summary').click();assert.ok(await form.isHidden());
  await drawer.locator(':scope > summary').click();
  await form.locator('[data-catalog-advanced] summary').click();
  await form.locator('[name=year_from]').fill('2000');
  await Promise.all([page.waitForNavigation(),form.locator('[data-catalog-apply]').click()]);
  assert.equal(new URL(page.url()).searchParams.get('year_from'),'2000');
 }finally{await native.close();}
 console.log(JSON.stringify({layouts,audits,journeys,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,300));process.exitCode=1;}finally{if(browser)await browser.close();}})();
