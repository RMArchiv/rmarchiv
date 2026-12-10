// Read-only resource search result/suggestion parity on actual DEV.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const category='resources';
const url=(path,term)=>origin+path+'?'+new URLSearchParams({term,category});
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let term,layouts=0,parity=0,journeys=0,resultCount=0;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
   });
   if(!term){
    for(const seed of ['tiles','rpg','maker','chip','system']){
     const response=await ctx.request.get(url('/ac_search_new',seed));
     assert.equal(response.status(),200);
     if((await response.json()).length>=2){term=seed;break;}
    }
    assert.ok(term,'No multi-result public resource search in bounded probe');
   }
   const page=await ctx.newPage();
   page.setDefaultTimeout(15000);
   stage=locale+' result load';
   assert.equal((await page.goto(url('/search',term),{waitUntil:'domcontentloaded'})).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const rows=page.locator('[data-category-result^="resources:"]');
   const ids=await rows.evaluateAll(es=>es.map(e=>Number(e.dataset.categoryResult.split(':')[1])));
   assert.ok(ids.length>=2);
   assert.equal(new Set(ids).size,ids.length);
   resultCount=ids.length;
   assert.equal(await page.locator('[data-search-category][aria-current=true]').getAttribute('data-search-category'),category);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const input=page.locator('#rm-page-term');
   await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
   await input.focus();
   await input.fill('');
   stage=locale+' suggestion parity';
   const [response]=await Promise.all([
    page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===term),
    input.fill(term)
   ]);
   assert.equal(response.status(),200);
   const suggestions=await response.json();
   assert.deepEqual(suggestions.map(x=>Number(x.id)),ids.slice(0,8));
   const list=page.locator('#rm-page-results [role=option]');
   await list.first().waitFor();
   assert.deepEqual(await list.locator('span').allTextContents(),suggestions.map(x=>x.title));
   parity++;
   await input.press('Escape');
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage=[locale,width,theme].join(' ');
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.ok(await rows.first().isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
   }
   stage=locale+' keyboard destination';
   await input.fill('');await input.fill(term);
   await list.first().waitFor();
   await input.press('ArrowDown');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
   assert.equal(new URL(page.url()).pathname,new URL(suggestions[0].url,origin).pathname);
   journeys++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,parity,journeys,resultCount,contentWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,200));process.exitCode=1;}finally{if(browser)await browser.close();}})();
