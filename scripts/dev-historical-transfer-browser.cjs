// DEV-only read-only HTTP/browser acceptance after the operator's #617 transfer.
// Never execute before the atomic inventory and no-op proof. No downloads or content writes.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const ip=process.argv[3];
if(!ip||!/^\d{1,3}(\.\d{1,3}){3}$/.test(ip)||ip.split('.').some(x=>Number(x)>255))throw Error('Explicit verified DEV IPv4 required');
const creds=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const account=creds.email??creds.username??creds.login;
assert.equal(typeof account,'string');
assert.equal(typeof creds.password,'string');
const ids={games:[3794,3795],developers:[2579,2580]};
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
  let pages=0,checks=0,layouts=0;
  for(const [role,locale] of [['guest','de-DE'],['guest','en-US'],['guest','es-ES'],['owner','de-DE']]){
   const owner=role==='owner';
   const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block',acceptDownloads:false});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     if(u.origin!==origin||/^\/(?:games\/download|player|playermv|savegames|mv-runtime)\//.test(u.pathname)||u.pathname.includes('/export'))return r.abort();
     return m==='GET'||m==='HEAD'||(owner&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    const go=async(path,status=200)=>{
     stage=role+' '+locale+' '+path;
     let r;
     for(let attempt=0;attempt<3;attempt++){
      try{r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});break;}
      catch(error){if(attempt===2||!/(ERR_NETWORK_CHANGED|interrupted by another navigation to "chrome-error:\/\/chromewebdata\/")/.test(String(error)))throw error;}
     }
     assert.equal(r.status(),status);
     assert.equal(new URL(page.url()).origin,origin);
     pages++;
     if(status===200)await page.locator('main').waitFor();
     return r;
    };
    const count=async(sel,n)=>{assert.equal(await page.locator(sel).count(),n);checks++;};
    const request=async(path,status=200)=>{
     stage=role+' '+locale+' '+path;
     // APIRequestContext shares the browser session cookies. Avoid an
     // in-page fetch racing Chromium's transient navigation/error page.
     const r=await ctx.request.get(origin+path,{maxRedirects:0,timeout:15000,maxRetries:2});
     assert.equal(r.status(),status);checks++;return await r.text();
    };
    const layout=async()=>{
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(!(await page.locator('main').innerText()).includes('@props('));
      layouts++;
     }
    };
    if(owner){
     await go('/login');
     await page.locator('#email').fill(account);await page.locator('#password').fill(creds.password);
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
     assert.notEqual(new URL(page.url()).pathname,'/login');
    }
    await go('/games');await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',0);await layout();
    await go('/games/302');assert.ok((await page.locator('main h1').innerText()).includes('Frow'));checks++;
    for(const category of ['games','developers']){
     const hits=JSON.parse(await request('/ac_search_new/RMArchiv-QA-TEST?category='+category));
     assert.ok(Array.isArray(hits)&&!hits.some(x=>ids[category].includes(Number(x.id))));checks++;
    }
    for(const id of ids.games){
     await request('/api/games/'+id,404);await request('/api/v3/games/'+id,404);
     await go('/games/'+id,owner?200:404);
    }
    for(const id of ids.developers)await go('/developer/'+id,owner?200:404);
    const staff=await go('/staff/archive?q=RMArchiv-QA-TEST',owner?200:404);
    if(owner){
     assert.match(staff.headers()['cache-control'],/no-store/);
     await count('[data-staff-game="3794"],[data-staff-game="3795"]',2);
     await count('[data-staff-developer="2579"],[data-staff-developer="2580"]',2);
     await count('[data-staff-game="302"]',0);await layout();
    }
    await go('/lists/282/show/15',owner?200:404);
    if(owner){
     assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
     await count('[data-list-visibility-form],[data-collection-share]',0);
    }
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({result:'dev-historical-readonly-pass',roles:['guest','owner'],guestLocales:3,pages,checks,layouts}));
 }catch(e){
  // Never emit Playwright call logs, URLs containing credentials or raw response bodies.
  const message=String(e.message);
  const transport=message.match(/net::ERR_[A-Z_]+/)?.[0]??(message.includes('chrome-error://chromewebdata/')?'chromium-error-navigation':message.includes('Failed to fetch')?'fetch-failed':'');
  console.error('FAIL '+stage+' '+e.name+(transport?' '+transport:''));process.exitCode=1;
 }
 finally{if(browser)await browser.close();}
})();
