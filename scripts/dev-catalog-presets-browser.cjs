// All presets and deletion tests are confined to disposable browser storage.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de',key='rmarchiv.catalog.presets.v1';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  return ctx;
 };
 const path='/games/index/title/desc?year_from=2000&year_to=2026&view=grid&tag_q=RPG';
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   stage='initial '+locale;
   assert.equal((await page.goto(origin+path)).status(),200);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const panel=page.locator('[data-catalog-presets]'), input=panel.locator('#catalog-preset-name');
   const links=panel.locator('[data-preset-link]'), status=panel.locator('[data-preset-status]');
   const open=async()=>{if(await panel.getAttribute('open')===null)await panel.locator(':scope > summary').click();};
   await open();await input.fill('QA <fixture> & '+locale);
   await panel.locator('form button[type=submit]').click();
   assert.equal(await links.count(),1);
   assert.equal(await links.first().innerText(),'QA <fixture> & '+locale);
   const target=new URL(await links.first().getAttribute('href'),origin);
   assert.equal(target.pathname,'/games/index/title/desc');assert.equal(target.searchParams.get('view'),'grid');
   assert.equal(target.searchParams.get('year_from'),'2000');assert.equal(target.searchParams.get('tag_q'),null);
   await input.fill('QA <fixture> & '+locale);await panel.locator('form button[type=submit]').click();
   assert.equal(await links.count(),1);assert.equal(await status.innerText(),await panel.getAttribute('data-duplicate'));
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await links.first().isVisible());layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='restore '+locale;
   await page.goto(origin+'/games?view=list');await open();
   assert.equal(await links.count(),1);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),links.first().click()]);
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
   assert.equal(new URL(page.url()).searchParams.get('year_to'),'2026');
   await open();
   await panel.locator('[data-preset-list] summary').click();
   assert.equal(await links.count(),1);
   await panel.locator('[data-preset-delete]').click();
   assert.equal(await links.count(),0);assert.equal(await status.innerText(),await panel.getAttribute('data-removed'));
   assert.ok(await input.evaluate(e=>document.activeElement===e));
   await page.reload();await open();assert.equal(await links.count(),0);
   stage='limit '+locale;
   for(let n=0;n<12;n++){await input.fill('QA fixture '+n);await panel.locator('form button[type=submit]').click();}
   await input.fill('QA overflow');await panel.locator('form button[type=submit]').click();
   assert.equal(await links.count(),12);assert.equal(await status.innerText(),await panel.getAttribute('data-limit'));
   // Malformed local data cannot create an external or script link.
   stage='invalid storage '+locale;
   await page.evaluate(k=>localStorage.setItem(k,JSON.stringify([{name:'QA invalid',path:'javascript:alert(1)'}])),key);
   await page.reload();await open();
   assert.ok(await panel.locator('[data-preset-controls]').isHidden());
   assert.ok(await panel.locator('[data-preset-fallback]').isVisible());
   assert.equal(await links.count(),0);
   journeys++;
  }finally{await ctx.close();}
 }
 const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await native.newPage();await page.goto(origin+path);
  const panel=page.locator('[data-catalog-presets]');await panel.locator(':scope > summary').click();
  assert.ok(await panel.locator('[data-preset-controls]').isHidden());
  assert.ok(await panel.locator('[data-preset-fallback] a').isVisible());
  await Promise.all([page.waitForNavigation(),panel.locator('[data-preset-fallback] a').click()]);
  assert.equal(new URL(page.url()).searchParams.get('view'),'grid');
 }finally{await native.close();}
 const denied=await newContext({viewport:{width:390,height:900}});
 try{
  await denied.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw new DOMException('Denied','SecurityError')}}));
  const page=await denied.newPage();await page.goto(origin+path);
  const panel=page.locator('[data-catalog-presets]');await panel.locator(':scope > summary').click();
  assert.ok(await panel.locator('[data-preset-controls]').isHidden());
  assert.ok(await panel.locator('[data-preset-fallback] a').isVisible());
 }finally{await denied.close();}
 console.log(JSON.stringify({layouts,audits,journeys,noJs:true,blockedStorage:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
