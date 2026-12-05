// Read-only live DEV QA. Only login POST is permitted. Never submit a review.
// Usage: node scripts/dev-duplicate-review-browser.cjs /private/credentials.json
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const isolated=process.argv.includes('--ci-isolated');
if(isolated&&(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'))throw new Error('Isolated CI guard');
const origin=isolated?'https://dev.rmarchiv.de:8443':'https://dev.rmarchiv.de',path='/preservation/duplicates';
const labels={de:['Duplikatkandidaten','Review-Verlauf'],en:['Duplicate candidates','Review history'],es:['Candidatos duplicados','Historial de revisiones']};
const rows=[];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 const expectedPair=credentials.pair??null;
 if(expectedPair!==null)assert.match(expectedPair,/^[1-9]\d*-[1-9]\d*$/);
 if(isolated)assert.ok(expectedPair,'CI fixture pair required');
 browser=await chromium.launch(isolated?{args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']}:{});
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block',ignoreHTTPSErrors:isolated});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   for(const [device,width,height] of [['desktop',1440,900],['mobile',390,844]]){
    for(const theme of ['classic','modern']){
     stage=[locale,device,theme].join(' ');
     const row={locale,device,theme,list:'FAIL',pair:'NOT_TESTED',history:'NOT_TESTED'};
     rows.push(row);
     try{
      await page.setViewportSize({width,height});
      const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
      assert.equal(response.status(),200);
      if(isolated)assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
      assert.match(response.headers()['cache-control'],/no-store/);
      assert.match(response.headers()['x-robots-tag'],/noindex/);
      assert.equal(response.headers()['referrer-policy'],'no-referrer');
      assert.equal(await page.locator('link[rel=canonical]').count(),0);
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      row.actualLocale=await page.locator('html').getAttribute('lang');
      assert.equal(row.actualLocale,locale,'actual server locale');
      assert.equal(await page.locator('main h1').innerText(),labels[locale][0]);
      assert.equal(await page.locator('[data-duplicate-review]').count(),1);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(!(await page.locator('main').innerText()).includes('@props('));
      row.list='PASS';
      let foundPair=false,foundHistory=false,pages=0;
      const seen=new Set();
      while(true){
       pages++;
       const pairs=page.locator(expectedPair?'[data-duplicate-pair="'+expectedPair+'"]':'[data-duplicate-pair]');
       if(await pairs.count()){
        foundPair=true;
        const pair=pairs.first();
        assert.equal(await pair.locator('h3 a').count(),2);
        for(const link of await pair.locator('h3 a').all())assert.match(new URL(await link.getAttribute('href'),origin).pathname,/^\/preservation\/games\/\d+$/);
        const form=pair.locator('form');
        await pair.locator('details:has(> form) > summary').click();
        assert.ok(await form.isVisible());
        const options=await form.locator('select[name=decision] option').evaluateAll(es=>es.map(e=>e.value));
        assert.ok(options.includes('needs_investigation')&&options.includes('distinct_release'));
        assert.match(await form.locator('[name=revision]').inputValue(),/^\d+$/);
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
        await pair.locator('details:has(> form) > summary').click();
        assert.ok(!(await form.isVisible()));
        row.pair='PASS';
       }
       const history=(expectedPair?pairs:page).locator('[data-review-history]').first();
       if(await history.count()){
        foundHistory=true;
        const summary=history.locator('summary'),entries=history.locator('[data-review-revision]');
        assert.ok((await summary.innerText()).includes(labels[locale][1]));
        assert.equal(await history.getAttribute('open'),null);
        assert.ok(await entries.count()>0);
        assert.ok(!(await entries.first().isVisible()));
        await summary.click();
        assert.notEqual(await history.getAttribute('open'),null);
        assert.ok(await entries.first().isVisible());
        const revisions=await entries.evaluateAll(es=>es.map(e=>Number(e.dataset.reviewRevision)));
        assert.ok(revisions.every((v,i)=>Number.isInteger(v)&&v>0&&(i===0||v<revisions[i-1])));
        if(isolated){assert.deepEqual(revisions,[1]);assert.ok((await entries.first().innerText()).includes('RMArchiv-QA-TEST browser acceptance #612'));}
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
        await summary.click();
        assert.equal(await history.getAttribute('open'),null);
        assert.ok(!(await entries.first().isVisible()));
        row.history='PASS';
       }
       if(foundPair&&foundHistory)break;
       const next=page.locator('a[rel=next]').first();
       if(!await next.count())break;
       const href=new URL(await next.getAttribute('href'),origin);
       assert.equal(href.origin,origin);assert.equal(href.pathname,path);
       assert.ok(!seen.has(href.href)&&pages<100);seen.add(href.href);
       assert.equal((await page.goto(href.href,{waitUntil:'domcontentloaded'})).status(),200);
      }
      if(!foundPair)row.pair='BLOCKED_NO_PAIR';
      if(!foundHistory)row.history='BLOCKED_NO_HISTORY';
      row.pages=pages;
     }catch(e){row.error=e.name;if(isolated)row.errorDetail=String(e.message).slice(0,200);process.exitCode=1;}
    }
   }
  }finally{await ctx.close();}
 }
 stage='guest';const guest=await browser.newContext({ignoreHTTPSErrors:isolated});try{
  await guest.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
  const pg=await guest.newPage();await pg.goto(origin+path);
  assert.equal(new URL(pg.url()).pathname,'/login');
 }finally{await guest.close();}
 // Exit 0: complete; 1: assertion/runtime failure; 2: missing live fixture.
 if(!process.exitCode&&rows.some(r=>r.pair==='BLOCKED_NO_PAIR'||r.history==='BLOCKED_NO_HISTORY'))process.exitCode=2;
 if(rows.length!==12||rows.some(r=>r.list!=='PASS'))process.exitCode=1;
 console.log(JSON.stringify({rows,guestDenied:true,readOnly:true,isolated}));
}catch(e){console.error('FAIL '+stage+' '+e.name);console.log(JSON.stringify({rows,readOnly:true}));process.exitCode=1;}finally{if(browser)await browser.close();}})();
