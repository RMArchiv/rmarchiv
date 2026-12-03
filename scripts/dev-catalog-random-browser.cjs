// Public DEV journey; only same-origin GET requests, no archive mutations.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,draws=0,journeys=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  return ctx;
 };
 let params;
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   stage='choose filtered set '+locale;
   for(const year of [2000,2001,2002,2003,2004,2005,2010,2020]){
    const q='letter=A&year_from='+year+'&year_to='+year+'&file_available=1';
    assert.equal((await page.goto(origin+'/games/index/title/desc?'+q)).status(),200);
    const total=Number(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'));
    if(total>0&&total===await page.locator('[data-catalog-game]').count()){params=q;break;}
   }
   assert.ok(params,'no bounded real result set');
   await page.goto(origin+'/games/index/title/desc?'+params);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const ids=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game')));
   assert.ok(ids.length>0&&ids.length===Number(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total')));
   for(const [index,width] of [320,390,768,1024,1440].entries()){
    await page.setViewportSize({width,height:900});
    const view=index%2===0?'grid':'list';
    if(await page.locator('[data-catalog-layout]').getAttribute('data-catalog-layout')!==view){
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-catalog-view="'+view+'"]').click()]);
    }
    assert.deepEqual(await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game'))),ids);
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await page.locator('[data-catalog-random]').isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='draw '+locale;
   const action=page.locator('[data-catalog-random]');
   const randomUrl=new URL(await action.getAttribute('href'),origin);
   for(const [key,val] of new URLSearchParams(params))assert.equal(randomUrl.searchParams.get(key),val);
   assert.equal(randomUrl.searchParams.get('view'),'grid');
   for(let i=0;i<5;i++){
    const url=new URL(randomUrl);url.searchParams.set('page','9999');
    const result=await ctx.request.get(url.toString(),{maxRedirects:0});
    assert.equal(result.status(),302);
    assert.ok(result.headers()['cache-control'].includes('no-store'));
    assert.equal(result.headers()['x-robots-tag'],'noindex, nofollow');
    const target=new URL(result.headers().location,origin);
    assert.equal(target.origin,origin);assert.ok(ids.includes(target.pathname.split('/').pop()));
    draws++;
   }
   await action.focus();
   await Promise.all([page.waitForURL(/\/games\/\d+$/),page.keyboard.press('Enter')]);
   assert.ok(ids.includes(new URL(page.url()).pathname.split('/').pop()));draws++;
   stage='empty fallback '+locale;
   const empty=await ctx.request.get(origin+'/games/random/title/desc?maker=4294967295&view=grid',{maxRedirects:0});
   assert.equal(empty.status(),302);
   const target=new URL(empty.headers().location,origin);
   assert.equal(target.pathname,'/games/index/title/desc');assert.equal(target.searchParams.get('maker'),'4294967295');
   assert.equal(target.searchParams.get('view'),'grid');
   await page.goto(target.toString());assert.equal(await page.locator('[data-catalog-random]').count(),0);
   assert.equal((await page.goto(origin+'/games/random?min_rating=101')).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const ctx=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await ctx.newPage();await page.goto(origin+'/games?'+params);
  await Promise.all([page.waitForURL(/\/games\/\d+$/),page.locator('[data-catalog-random]').click()]);
 }finally{await ctx.close();}
 console.log(JSON.stringify({layouts,audits,journeys,draws,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
