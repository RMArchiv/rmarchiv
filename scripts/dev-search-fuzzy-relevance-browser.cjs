// Read-only real DEV relevance/suggestion parity, no synthetic DB writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
// Discover current public positive fixtures, rather than relying on
// historical titles or mutating the live catalog.
const candidates=new Map();
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,parity=0,journeys=0;
 const counts={};
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&['GET','HEAD'].includes(m)?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   page.setDefaultTimeout(15000);
   for(const category of ['games','developers']){
    stage=locale+' '+category;
    const rows=category==='games'?'[data-catalog-game]':'[data-category-result^="developers:"]';
    const resultUrl=term=>origin+'/search?'+new URLSearchParams({term,category});
    if(!candidates.has(category)){
     stage=locale+' '+category+' discover positive fixture';
     for(const seed of ['RMArchiv','studio','team','maker']){
      const response=await ctx.request.get(origin+'/ac_search_new?'+new URLSearchParams({term:seed,category}));
      assert.equal(response.status(),200);
      const found=(await response.json()).filter(x=>/^[\p{L}\p{N}]+(?: [\p{L}\p{N}]+)*$/u.test(x.title)&&[...x.title].length>=5&&[...x.title].length<=32).slice(0,3);
      for(const row of found){
       const chars=[...row.title];
       const position=chars.findIndex((c,i)=>i>0&&i<chars.length-1&&c!==chars[i+1]&&c!==' '&&chars[i+1]!==' ');
       if(position<0)continue;
       [chars[position],chars[position+1]]=[chars[position+1],chars[position]];
       const typo=chars.join('');
       await page.goto(resultUrl(typo),{waitUntil:'domcontentloaded'});
       if(await page.locator('[data-search-fuzzy]').isVisible() && await page.locator(rows).count()){
        candidates.set(category,{term:typo,literal:row.title});break;
       }
      }
      if(candidates.has(category))break;
     }
    }
    assert.ok(candidates.has(category),'No public positive fuzzy fixture found within bounded probe');
    const {term,literal}=candidates.get(category);
    stage=locale+' '+category+' result load';
    if(new URL(page.url()).searchParams.get('term')!==term || new URL(page.url()).searchParams.get('category')!==category){
     assert.equal((await page.goto(resultUrl(term),{waitUntil:'domcontentloaded'})).status(),200);
    }
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    stage=locale+' '+category+' fuzzy indicator';
    assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
    const ids=await page.locator(rows).evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame||e.dataset.categoryResult.split(':')[1])));
    stage=locale+' '+category+' ids';
    assert.ok(ids.length>0);
    const input=page.locator('#rm-page-term');
    await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
    await input.focus();
    await input.fill('');
    const [response]=await Promise.all([
     page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===term),
     input.fill(term)
    ]);
    assert.equal(response.status(),200);
    const suggestions=await response.json();
    stage=locale+' '+category+' endpoint parity';
    assert.deepEqual(suggestions.map(x=>Number(x.id)),ids.slice(0,8));
    counts[category]=ids.length;
    const list=page.locator('#rm-page-results [role=option]');
    await list.first().waitFor();
    stage=locale+' '+category+' list text parity';
    assert.deepEqual(await list.locator('span').allTextContents(),suggestions.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
    parity++;
    await input.press('Escape');
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,category,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.locator(rows).first().isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    await input.fill('');await input.fill(term);
    await list.first().waitFor();
    await input.press('ArrowDown');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,new URL(suggestions[0].url,origin).pathname);
    journeys++;
    await page.goto(resultUrl(literal),{waitUntil:'domcontentloaded'});
    assert.equal(await page.locator('[data-search-fuzzy]').count(),0);
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,parity,journeys,counts,contentWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,200));process.exitCode=1;}finally{if(browser)await browser.close();}})();
