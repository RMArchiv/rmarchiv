// Credential-free, read-only public DEV journey. No archive GET or player launch.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const filtered=(maker,letter)=>'/games?maker='+maker+'&file_available=1&letter='+letter+'&view=list';
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let selected,journeys=0,layouts=0,heads=0,parity=0,privacy=0,invalid=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     if(u.origin!==origin||u.pathname.startsWith('/player')||u.pathname.includes('/export'))return r.abort();
     if(u.pathname.startsWith('/games/download/'))return m==='HEAD'?r.continue():r.abort();
     if(['GET','HEAD'].includes(m))return r.continue();
     if(m==='POST'&&u.pathname==='/search'&&selected&&new URLSearchParams(r.request().postData()||'').get('term')===selected.term)return r.continue();
     return r.abort();
    });
    const page=await ctx.newPage();page.setDefaultTimeout(15000);
    const ids=()=>page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
    if(!selected){
     stage='discover bounded public filtered fixture';
     for(const [maker,letter] of [['1','R'],['2','R'],['2','A'],['1','A'],['2','D']]){
      stage='discover public filter '+maker+'/'+letter;
      assert.equal((await page.goto(origin+filtered(maker,letter),{waitUntil:'domcontentloaded'})).status(),200);
      const candidates=await page.locator('[data-catalog-game]').evaluateAll(es=>es.slice(0,8).map(e=>({id:Number(e.dataset.catalogGame),term:e.querySelector('.rm-catalog-cover')?.getAttribute('aria-label')?.trim()})));
      for(const c of candidates){
       stage='discover public candidate '+maker+'/'+letter;
      if(!c.term||c.term.length<2||c.term.length>80||!/[\p{L}\p{N}]/u.test(c.term))continue;
      const d=await ctx.request.get(origin+'/games/'+c.id,{maxRedirects:0});
      assert.equal(d.status(),200);
      if(!(await d.text()).includes('data-release-recommended'))continue;
      const q=await ctx.request.get(origin+'/ac_search_new?'+new URLSearchParams({term:c.term,category:'all'}),{maxRedirects:0});
      assert.equal(q.status(),200);
      if(!(await q.json()).some(x=>x.category==='games'&&Number(x.id)===c.id))continue;
      const result=await ctx.request.get(origin+'/search?'+new URLSearchParams({term:c.term,category:'games'}),{maxRedirects:0});
      assert.equal(result.status(),200);
      if(!(await result.text()).includes('data-catalog-game="'+c.id+'"'))continue;
       selected={...c,maker,letter};break;
      }
      if(selected)break;
     }
     stage='eligible public fixture';
     assert.ok(selected,'No bounded public fixture with suggested, listed and recommended release');
    }
    const layout=async()=>{
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     assert.doesNotMatch(await page.locator('main').innerText(),/@props\(|\b(?:catalog_ui|game_share|game_reviews|related_games|game_context|release_overview|gallery|discovery_ui)\.[a-z_][a-z0-9_.-]*\b/);
     layouts++;
    };
    const privateSearch=async r=>{
     assert.equal(r.status(),200);
     assert.match(r.headers()['cache-control'],/no-store/);
     assert.equal(r.headers()['referrer-policy'],'no-referrer');
     assert.equal(r.headers()['x-robots-tag'],'noindex, nofollow');
     privacy++;
    };
    for(const width of [390,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme,'home'].join(' ');
     await page.setViewportSize({width,height:900});
     assert.equal((await page.goto(origin+'/',{waitUntil:'domcontentloaded'})).status(),200);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     await layout();
     stage=[locale,width,theme,'search'].join(' ');
     const input=page.locator('#rm-global-term');
     await input.focus();
     const [suggestions]=await Promise.all([
      page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===selected.term),
      input.fill(selected.term)
     ]);
     await privateSearch(suggestions);
     assert.ok((await suggestions.json()).some(x=>x.category==='games'&&Number(x.id)===selected.id));
     await page.locator('#rm-global-results [role=option]').first().waitFor();
     await input.press('Escape');
     const [search]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-global-search] button[type=submit]').click()]);
     await privateSearch(search);
     assert.equal(await page.locator('link[rel=canonical],meta[property="og:url"]').count(),0);
     assert.ok((await ids()).includes(selected.id));
     await layout();
     stage=[locale,width,theme,'catalog'].join(' ');
     const nav=page.locator('#rm-navigation a[href="'+origin+'/games"]');
     if(!await nav.isVisible())await page.locator('.rm-nav-toggle').click();
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),nav.click()]);
     const drawer=page.locator('[data-catalog-filter-drawer]');
     if(await drawer.getAttribute('open')===null)await drawer.locator('summary').first().click();
     await drawer.locator('#maker-select').selectOption(selected.maker);
     const advanced=drawer.locator('[data-catalog-advanced]');
     if(await advanced.getAttribute('open')===null)await advanced.locator('summary').click();
     await advanced.locator('#catalog-file-available').selectOption('1');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),drawer.locator('[data-catalog-apply]').click()]);
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-catalog-letter="'+selected.letter+'"]').click()]);
     await page.locator('[data-catalog-view=list]').click();
     await page.waitForURL(u=>u.searchParams.get('view')==='list');
     const list=await ids(),total=await page.locator('[data-catalog-total]').getAttribute('data-catalog-total');
     assert.ok(list.includes(selected.id)&&new Set(list).size===list.length);
     for(const [k,v] of Object.entries({maker:selected.maker,file_available:'1',letter:selected.letter}))assert.equal(new URL(page.url()).searchParams.get(k),v);
     await layout();
     await page.locator('[data-catalog-view=grid]').click();
     await page.waitForURL(u=>u.searchParams.get('view')==='grid');
     assert.deepEqual(await ids(),list);
     assert.equal(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'),total);
     parity++;await layout();
     stage=[locale,width,theme,'detail'].join(' ');
     const canonical=origin+'/games/'+selected.id;
     const link=page.locator('[data-catalog-game="'+selected.id+'"] h2 a');
     await link.focus();
     await Promise.all([page.waitForURL(canonical),link.press('Enter')]);
     assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),canonical);
     assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'),canonical);
     const image=await page.locator('meta[property="og:image"]').getAttribute('content');
     assert.ok([canonical+'/screenshot/preview/1/480',origin+'/assets/no_image.png'].includes(image));
     assert.equal(await page.locator('meta[name="twitter:image"]').getAttribute('content'),image);
     assert.equal(await page.locator('[data-related-id="'+selected.id+'"]').count(),0);
     const history=page.locator('[data-full-history]');
     assert.equal(await history.getAttribute('href'),origin+'/history/game/'+selected.id);
     for(const trigger of await page.locator('[data-gallery-trigger]').all())assert.equal(new URL(await trigger.getAttribute('href')).searchParams.get('strict'),'1');
     await layout();
     const target=page.locator('[data-release-recommended][data-release-state=available] [data-release-download]');
     const url=new URL(await target.getAttribute('href'),origin);
     assert.equal(url.origin,origin);assert.match(url.pathname,/^\/games\/download\/\d+\/\d+$/);
     const head=await ctx.request.head(url.href,{maxRedirects:0});
     assert.equal(head.status(),200);assert.match(head.headers()['cache-control'],/private/);assert.match(head.headers()['cache-control'],/no-store/);
     assert.equal(head.headers()['last-modified'],undefined);assert.equal((await head.body()).length,0);
     heads++;journeys++;
    }
    stage=locale+' invalid search pagination';
    const bad=await ctx.request.get(origin+'/search?'+new URLSearchParams({term:selected.term,page:'1000001'}),{maxRedirects:0});
    assert.equal(bad.status(),422);assert.match(bad.headers()['cache-control'],/no-store/);assert.equal(bad.headers()['referrer-policy'],'no-referrer');invalid++;
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({journeys,layouts,parity,heads,privacy,invalid,archiveGets:0,playerLaunches:0,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
