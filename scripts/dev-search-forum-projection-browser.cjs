// Public read-only DEV global forum search parity, no response body output.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let term,layouts=0,parity=0,journeys=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
    });
    const path=(route,t)=>origin+route+'?'+new URLSearchParams({term:t,category:'forum'});
    if(!term){
     stage='discover public body match';
     for(const candidate of ['rpg','maker','spiel','download','projekt','version','update']){
      const r=await ctx.request.get(path('/ac_search_new',candidate));
      assert.equal(r.status(),200);
      const rows=await r.json();
      if(rows.some(x=>new URL(x.url,origin).searchParams.has('post'))){term=candidate;break;}
     }
     assert.ok(term,'No bounded public body-match suggestion');
    }
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    stage=locale+' result page';
    assert.equal((await page.goto(path('/search',term),{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    const rows=page.locator('[data-category-result^="forum:"]');
    const ids=await rows.evaluateAll(es=>es.map(e=>Number(e.dataset.categoryResult.split(':')[1])));
    assert.ok(ids.length);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results [role=option]');
    await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
    await input.focus();await input.fill('');
    stage=locale+' suggestions';
    const [response]=await Promise.all([
     page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===term),
     input.fill(term)
    ]);
    assert.equal(response.status(),200);
    const suggestions=await response.json();
    assert.deepEqual(suggestions.map(x=>Number(x.id)),ids.slice(0,8));
    for(const row of suggestions)assert.deepEqual(Object.keys(row).sort(),['category','detail','id','title','url']);
    await list.first().waitFor();
    assert.deepEqual(await list.locator('span').allTextContents(),suggestions.map(x=>x.title));
    const index=suggestions.findIndex(x=>new URL(x.url,origin).searchParams.has('post'));
    assert.ok(index>=0);
    const target=new URL(suggestions[index].url,origin),post=target.searchParams.get('post');
    const hit=rows.filter({has:page.locator('a[data-forum-search-hit][href*="post='+post+'"]')});
    assert.equal(await hit.count(),1);
    assert.ok(await hit.locator('[data-forum-search-excerpt]').isVisible());
    parity++;
    await input.press('Escape');
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await hit.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    stage=locale+' exact reply keyboard destination';
    await input.fill('');await input.fill(term);
    await list.first().waitFor();
    for(let i=0;i<=index;i++)await input.press('ArrowDown');
    await Promise.all([page.waitForURL(u=>u.pathname===target.pathname&&u.hash==='#c'+post),input.press('Enter')]);
    await page.locator('#c'+post).waitFor({state:'visible'});
    journeys++;
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,parity,journeys,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
