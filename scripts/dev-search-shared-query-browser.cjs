// Read-only DEV parity probe, no login, no content writes, no catalog output.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let seed,layouts=0,parity=0,journeys=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    const get=async path=>{
     const r=await ctx.request.get(origin+path);assert.equal(r.status(),200);return r.json();
    };
    const ids=rows=>rows.map(x=>Number(x.id));
    if(!seed){
     stage='discover bounded public result set';
     for(const candidate of ['rpg','the','der','maker','adventure','game']){
      const rows=await get('/ac_search_new/'+candidate);
      if(rows.length===12){seed=candidate;break;}
     }
     assert.ok(seed,'No public twelve-result fixture');
    }
    stage=locale+' endpoint parity';
    const term=encodeURIComponent(seed);
    stage=locale+' legacy endpoint';
    const legacy=await get('/ac_search/'+term);
    stage=locale+' compatibility endpoint';
    const oldModern=await get('/ac_search_new/'+term);
    stage=locale+' category endpoint';
    const modern=await get('/ac_search_new?term='+term+'&category=games');
    stage=locale+' mixed endpoint';
    const mixed=await get('/ac_search_new?term='+term+'&category=all');
    assert.equal(legacy.length,12);assert.equal(oldModern.length,12);assert.equal(modern.length,8);
    assert.deepEqual(ids(legacy),ids(oldModern));
    assert.deepEqual(ids(modern),ids(legacy).slice(0,8));
    assert.ok(mixed.length<=8);
    const mixedGames=ids(mixed.filter(x=>x.category==='games'));
    assert.deepEqual(mixedGames,ids(modern).slice(0,mixedGames.length));
    stage=locale+' result navigation';
    const r=await page.goto(origin+'/search?term='+term,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),200);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    const results=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
    assert.deepEqual(results.slice(0,12),ids(legacy));
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    stage=locale+' suggestion UI';
    const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
    await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
    await input.focus();await input.fill('');
    const [response]=await Promise.all([
     page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===seed),
     input.fill(seed)
    ]);
    assert.equal(response.status(),200);
    assert.deepEqual(ids(await response.json()),ids(modern));
    await list.locator('[role=option]').first().waitFor();
    assert.equal(await list.locator('[role=option]').count(),8);
    assert.deepEqual(await list.locator('[role=option] > span').allTextContents(),modern.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
    parity++;
    await input.press('Escape');
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.locator('[data-catalog-game]').first().isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    stage=locale+' keyboard destination';
    await input.fill('');await input.fill(seed);
    await list.locator('[role=option]').first().waitFor();
    await input.press('ArrowDown');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,new URL(modern[0].url,origin).pathname);
    journeys++;
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,parity,journeys,legacy:12,modern:8,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
