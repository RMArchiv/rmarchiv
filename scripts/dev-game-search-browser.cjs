// Live DEV search consistency. Only same-origin reads and native search POST redirects.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0,suggestions=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()), method=r.request().method();
   return u.origin===origin&&(method==='GET'||(method==='POST'&&u.pathname==='/search'))?r.continue():r.abort();
  });
  return ctx;
 };
 const term='Mond';
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   stage='search '+locale;
   assert.equal((await page.goto(origin+'/search')).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const query=async(path)=>page.evaluate(async path=>{
    const r=await fetch(path,{headers:{Accept:'application/json'},cache:'no-store'});
    return {status:r.status,cache:r.headers.get('cache-control'),data:await r.json()};
   },path);
   const modern=await query('/ac_search_new/'+term),legacy=await query('/ac_search/'+term);
   assert.equal(modern.status,200);assert.equal(legacy.status,200);
   assert.ok(modern.cache.includes('no-store')&&legacy.cache.includes('no-store'));
   const expected=modern.data.map(g=>String(g.id));
   assert.ok(expected.length>0&&expected.length<=12&&new Set(expected).size===expected.length);
   assert.deepEqual(legacy.data.map(g=>String(g.id)),expected);
   suggestions+=expected.length;
   for(const [inputId,listId] of [['rm-global-term','rm-global-results'],['rm-page-term','rm-page-results']]){
    stage='keyboard '+inputId+' '+locale;
    const input=page.locator('#'+inputId),list=page.locator('#'+listId);
    await input.waitFor();await input.fill(term);
    await list.locator('[role=option]').first().waitFor();
    const mode=inputId==='rm-global-term'?'all':'games';
    const current=await query('/ac_search_new/'+term+'?category='+mode);
    assert.equal(await list.locator('[role=option]').count(),current.data.length);
    assert.ok(current.data.length<=8);
    const label=modern.data[0].title+(modern.data[0].subtitle?' – '+modern.data[0].subtitle:'');
    assert.equal(await list.locator('[role=option] > span').first().innerText(),label);
    await input.press('ArrowDown');assert.ok(await input.getAttribute('aria-activedescendant'));
    await input.press('Escape');assert.equal(await input.getAttribute('aria-expanded'),'false');
   }
   const input=page.locator('#rm-page-term');
   await input.fill(term);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.equal(new URL(page.url()).pathname,'/search/relevance/asc/'+term);
   const ids=async()=>page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game')));
   assert.deepEqual((await ids()).slice(0,expected.length),expected);
   assert.equal(await page.locator('.rm-catalog-sorting a[aria-current=true]').count(),1);
   const titleSort=page.locator('.rm-catalog-sorting a[href*="/search/title/"]');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),titleSort.click()]);
   assert.equal(new URL(page.url()).pathname,'/search/title/asc/'+term);
   await page.locator('.rm-catalog-sorting a[href*="/search/relevance/"]').click();
   await page.waitForURL(origin+'/search/relevance/asc/'+term);
   assert.deepEqual((await ids()).slice(0,expected.length),expected);
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await page.locator('[data-search-count]').isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='empty and limits '+locale;
   const small=await query('/ac_search_new/M');assert.deepEqual(small.data,[]);
   await page.goto(origin+'/search/relevance/asc/rm-no-results-fixture-827364');
   assert.ok(await page.locator('main [data-state="empty"]').isVisible());
   assert.equal((await page.goto(origin+'/ac_search_new/'+('a'.repeat(256)))).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await native.newPage();await page.goto(origin+'/search');
  await page.locator('#rm-page-term').fill(term);
  await Promise.all([page.waitForNavigation(),page.locator('[data-rm-page-search] button[type=submit]').click()]);
  assert.equal(new URL(page.url()).pathname,'/search/relevance/asc/'+term);
  assert.ok(await page.locator('[data-catalog-game]').count()>0);
 }finally{await native.close();}
 console.log(JSON.stringify({layouts,audits,journeys,suggestions,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,300));process.exitCode=1;}finally{if(browser)await browser.close();}})();
