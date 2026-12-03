// Live read-only public catalog, list/grid parity and local view preference.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0,images=0;
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  try{
   const page=await ctx.newPage();
   stage='list '+locale;
   assert.equal((await page.goto(origin+'/games/index/title/asc?year_from=2000&year_to=2026')).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const ids=async()=>page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game')));
   const total=async()=>page.locator('[data-catalog-total]').getAttribute('data-catalog-total');
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'list');
   const expected=await ids(), count=await total();
   assert.ok(expected.length>0&&new Set(expected).size===expected.length);
   await page.locator('[data-catalog-view=grid]').focus();
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.keyboard.press('Enter')]);
   stage='grid '+locale;
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
   assert.deepEqual(await ids(),expected);assert.equal(await total(),count);
   assert.equal(new URL(page.url()).searchParams.get('year_from'),'2000');
   const image=page.locator('.rm-catalog-tile-media img').first();
   assert.ok(await image.count());
   await image.scrollIntoViewIfNeeded();
   await image.evaluate(e=>e.decode());assert.ok(await image.evaluate(e=>e.naturalWidth>0));
   assert.equal(await image.getAttribute('loading'),'lazy');images++;
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await page.locator('.rm-catalog-tile').first().isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='preference '+locale;
   const cookie=(await ctx.cookies(origin+'/games')).find(c=>c.name==='rm_catalog_view');
   assert.ok(cookie&&cookie.secure&&cookie.httpOnly&&cookie.path==='/games'&&cookie.sameSite==='Lax');
   await page.goto(origin+'/games/index/title/asc?year_from=2000&year_to=2026');
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
   assert.deepEqual(await ids(),expected);
   await page.locator('.rm-catalog-sorting a[href*="/voteup/"]').first().click();
   await page.waitForURL(/\/games\/index\/voteup\//);
   assert.equal(new URL(page.url()).searchParams.get('view'),'grid');
   assert.equal(await total(),count);
   await page.locator('[data-catalog-view=list]').click();
   await page.waitForURL(u=>u.searchParams.get('view')==='list');
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'list');
   await page.goto(origin+'/games');
   assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'list');
   await page.goto(origin+'/games?view=grid&maker=4294967295');
   assert.equal(await total(),'0');assert.ok(await page.locator('main [data-state=empty]').isVisible());
   assert.equal((await page.goto(origin+'/games?view=bad')).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const ctx=await browser.newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
 try{
  const page=await ctx.newPage();await page.goto(origin+'/games');
  await page.locator('[data-catalog-view=grid]').click();
  await page.waitForURL(u=>u.searchParams.get('view')==='grid');
  assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
  await page.goto(origin+'/games');assert.equal(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
 }finally{await ctx.close();}
 console.log(JSON.stringify({layouts,audits,journeys,decodedImages:images,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
