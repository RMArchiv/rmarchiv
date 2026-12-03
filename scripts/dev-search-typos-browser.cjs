// DEV read-only typo fallback browser and low-volume serial latency probe.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const fixture={games:3794,developers:2579};
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,parity=0,journeys=0;
 const metrics=[];
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&(m==='GET'||(role==='qa'&&m==='POST'&&u.pathname==='/login'))?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   if(role==='qa'){
    stage='QA login';await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   for(const category of ['games','developers']){
    stage=role+' '+category;
    const term='RMArchvi';
    const endpoint=origin+'/ac_search_new/'+term+'?category='+category;
    const r=await ctx.request.get(endpoint);
    assert.equal(r.status(),200);
    const expected=await r.json();
    assert.ok(expected.some(x=>Number(x.id)===fixture[category]));
    assert.ok(expected.length<=8);
    await page.goto(origin+'/search/relevance/asc/'+term+'?category='+category);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
    const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+category+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      await input.fill('');await input.fill(term);
      await list.locator('[role=option]').first().waitFor();
      assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.deepEqual(await list.locator('[role=option] > span').allTextContents(),expected.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
      await input.press('Escape');
      layouts++;parity++;
     }
    }
    await input.fill('');await input.fill(term);
    await list.locator('[role=option]').first().waitFor();
    await input.press('ArrowDown');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,new URL(expected[0].url,origin).pathname);journeys++;
    await page.goto(origin+'/search/relevance/asc/RMArchiv?category='+category);
    assert.equal(await page.locator('[data-search-fuzzy]').count(),0);
   }
   if(role==='guest'){
    for(const category of ['games','developers','resources','forum','all']){
     for(const term of ['RMArchiv','RMArchvi','Qzxvqpmlkjhgfdsaqwertyuiopabcde']){
      const values=[];
      for(let i=0;i<5;i++){
       const start=Date.now();
       const res=await ctx.request.get(origin+'/ac_search_new/'+term+'?category='+category);
       assert.equal(res.status(),200); await res.json();
       values.push(Date.now()-start);
      }
      values.sort((a,b)=>a-b);
      metrics.push({category,kind:term==='RMArchiv'?'literal-query':term==='RMArchvi'?'typo-query':'long-miss',median:values[2],max:values[4]});
     }
    }
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,parity,journeys,metrics}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
