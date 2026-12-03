// Public category search, real result links, no archive mutations.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0,links=0,pages=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()), method=r.request().method();
   return u.origin===origin&&(method==='GET'||(method==='POST'&&u.pathname==='/search'))?r.continue():r.abort();
  });
  return ctx;
 };
 const term='a';
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   stage='initial '+locale;
   await page.goto(origin+'/search/relevance/asc/'+term);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   assert.equal(await page.locator('[data-search-category]').count(),4);
   for(const category of ['developers','resources','forum']){
    stage='category '+category+' '+locale;
    await page.locator('[data-search-category="'+category+'"]').click();
    await page.waitForURL(u=>u.searchParams.get('category')===category);
    const rows=page.locator('[data-category-result]'), form=page.locator('main form[role=search]');
    const ids=async()=>rows.evaluateAll(es=>es.map(e=>e.getAttribute('data-category-result')));
    assert.equal(await page.locator('[data-search-category][aria-current=true]').getAttribute('data-search-category'),category);
    assert.equal(await form.locator('[name=term]').inputValue(),term);
    assert.equal(await form.locator('[name=category]').inputValue(),category);
    assert.ok(await rows.count()>0 && await rows.count()<=25);
    const expected=await ids();assert.equal(new Set(expected).size,expected.length);
    assert.ok(expected.every(s=>s.startsWith(category+':')));
    const href=await rows.first().locator('h3 a').getAttribute('href');
    const dest=new URL(href,origin);
    assert.equal(dest.origin,origin);
    assert.ok(dest.pathname.startsWith({developers:'/developer/',resources:'/resources/',forum:'/board/thread/'}[category]));
    const detail=await ctx.request.get(href,{maxRedirects:5});assert.equal(detail.status(),200);links++;
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
    assert.equal(new URL(page.url()).searchParams.get('category'),category);
    assert.deepEqual(await ids(),expected);
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage='layout '+category+' '+locale+' '+width+' '+theme;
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
    const next=page.locator('main .pagination a[rel=next]').first();
    if(await next.count()){
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),next.click()]);
     assert.equal(new URL(page.url()).searchParams.get('category'),category);
     assert.equal(new URL(page.url()).searchParams.get('page'),'2');
     assert.ok((await ids()).every(id=>!expected.includes(id)));pages++;
    }
    journeys++;
   }
   await page.locator('[data-search-category=games]').click();await page.waitForURL(u=>!u.searchParams.has('category'));
   assert.ok(await page.locator('[data-catalog-game]').count());
   for(const category of ['developers','resources','forum']){
    await page.goto(origin+'/search/relevance/asc/rm-no-results-fixture-827364?category='+category);
    assert.ok(await page.locator('main [data-state=empty]').isVisible());
   }
   assert.equal((await page.goto(origin+'/search/relevance/asc/a?category=bad')).status(),422);
  }finally{await ctx.close();}
 }
 const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await native.newPage();await page.goto(origin+'/search');
  await page.locator('[data-search-category=forum]').click();await page.waitForURL(u=>u.searchParams.get('category')==='forum');
  await page.locator('#rm-page-term').fill(term);
  await Promise.all([page.waitForNavigation(),page.locator('main form[role=search] button[type=submit]').click()]);
  assert.equal(new URL(page.url()).searchParams.get('category'),'forum');
  assert.ok(await page.locator('[data-category-result]').count()>0);
 }finally{await native.close();}
 console.log(JSON.stringify({layouts,audits,journeys,links,pages,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
