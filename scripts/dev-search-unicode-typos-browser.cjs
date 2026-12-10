// Read-only live DEV probe. Discover a public accented title and test NFC/NFD
// typo parity without printing catalog content or creating fixture records.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',category='games';
const url=(path,term)=>origin+path+'?'+new URLSearchParams({term,category});
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let candidate,layouts=0,parity=0,journeys=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    page.setDefaultTimeout(15000);
    const ids=async term=>{
     const response=await ctx.request.get(url('/ac_search_new',term));
     assert.equal(response.status(),200);
     return (await response.json()).map(x=>Number(x.id));
    };
    if(!candidate){
     stage='discover public accented game';
     for(const seed of ['Märchen','Über','König','Träume','für','Hölle','Wächter','Schätze']){
      const res=await ctx.request.get(url('/ac_search_new',seed));
      assert.equal(res.status(),200);
      for(const row of (await res.json()).slice(0,4)){
       const title=row.title.normalize('NFC');
       if(title===title.normalize('NFD')||!/^[\p{L}\p{N}]+(?: [\p{L}\p{N}]+)*$/u.test(title)||[...title].length<5||[...title.normalize('NFD')].length>32)continue;
       const chars=[...title];
       const position=chars.findIndex((c,i)=>i>0&&i<chars.length-1&&c!==chars[i+1]&&c!==' '&&chars[i+1]!==' ');
       if(position<0)continue;
       [chars[position],chars[position+1]]=[chars[position+1],chars[position]];
       const nfc=chars.join(''),nfd=nfc.normalize('NFD');
       const expected=await ids(nfc);
       if(!expected.includes(Number(row.id)))continue;
       await page.goto(url('/search',nfc),{waitUntil:'domcontentloaded'});
       if(await page.locator('[data-search-fuzzy]').isVisible()){
        candidate={nfc,nfd,expected};break;
       }
      }
      if(candidate)break;
     }
     assert.ok(candidate,'No positive public Unicode typo fixture in bounded probe');
    }
    const {nfc,nfd,expected}=candidate;
    stage=locale+' Unicode result';
    for(const term of [nfc,nfd]){
     const response=await page.goto(url('/search',term),{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     assert.equal(await page.locator('#rm-page-term').inputValue(),term);
     assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
     assert.deepEqual(await ids(term),expected);
     assert.deepEqual((await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)))).slice(0,8),expected);
    }
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
    await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
    await input.focus();await input.fill('');
    const [response]=await Promise.all([
     page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===nfd),
     input.fill(nfd)
    ]);
    assert.equal(response.status(),200);
    const suggestions=await response.json();
    assert.deepEqual(suggestions.map(x=>Number(x.id)),expected);
    await list.locator('[role=option]').first().waitFor();
    assert.deepEqual(await list.locator('[role=option] > span').allTextContents(),suggestions.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
    parity++;
    await input.press('Escape');
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    stage=locale+' keyboard destination';
    await input.fill('');await input.fill(nfd);
    await list.locator('[role=option]').first().waitFor();
    await input.press('ArrowDown');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,new URL(suggestions[0].url,origin).pathname);
    journeys++;
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,parity,journeys,resultCount:candidate.expected.length,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
