// Small, bounded read-only DEV probe. Never run on production.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='https://dev.rmarchiv.de';
const fixtures={games:3794,developers:2579};
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,parity=0;
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900}});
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
    const res=await ctx.request.get(origin+'/ac_search_new/'+term+'?category='+category);
    assert.equal(res.status(),200);
    const expected=await res.json();
    assert.ok(expected.some(x=>Number(x.id)===fixtures[category]));
    assert.equal((await page.goto(origin+'/search/relevance/asc/'+term+'?category='+category)).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
    const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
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
   }
  }finally{await ctx.close();}
 }
 stage='bounded concurrency probe';
 const request=await browser.newContext();
 const metrics=[];
 try{
  const terms=['RMArchiv','RMArchvi','Qzxvqpmlkjhgfdsaqwertyuiopabcde','ma'];
  for(let batch=0;batch<8;batch++){
   await Promise.all(terms.map(async term=>{
    const t=Date.now();
    const res=await request.request.get(origin+'/ac_search_new/'+term+'?category=all',{timeout:10000});
    assert.equal(res.status(),200);const json=await res.json();assert.ok(json.length<=8);
    metrics.push(Date.now()-t);
   }));
  }
 }finally{await request.close();}
 metrics.sort((a,b)=>a-b);
 console.log(JSON.stringify({layouts,parity,requests:metrics.length,concurrency:4,p50:metrics[15],p95:metrics[30],max:metrics[31]}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
