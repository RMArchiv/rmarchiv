// Read-only live DEV check; classification/positive fixture writes are isolated CI only.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0, checks=0, audits=0;
 const actualLocales=new Set();
 let ownerStorage;
 for(const locale of ['de-DE','en-US','es-ES']){
  for(const staff of [false,true]){
   const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block',acceptDownloads:false,storageState:staff?ownerStorage:undefined});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     if(u.origin!==origin||/^\/(?:games\/download|player|playermv|savegames|mv-runtime)\//.test(u.pathname)||u.pathname.includes('/export'))return r.abort();
     return m==='GET'||m==='HEAD'||(staff&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    const go=async(path,status=200)=>{
     stage=(staff?'owner':'guest')+' '+locale+' '+path;
     let r;
     for(let attempt=0;attempt<3;attempt++){
      try{r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});break;}
      catch(error){if(attempt===2||!String(error).includes('ERR_NETWORK_CHANGED'))throw error;}
     }
     assert.equal(r.status(),status);checks++;
     assert.equal(new URL(page.url()).origin,origin);
     return r;
    };
    if(staff&&!ownerStorage){
     await go('/login');
     await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
     await page.locator('#password').fill(credentials.password);
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
     assert.notEqual(new URL(page.url()).pathname,'/login');
     ownerStorage=await ctx.storageState();
    }
    const response=await go('/staff/archive',staff?200:404);
    if(staff){
     assert.match(response.headers()['cache-control'],/no-store/);
     assert.match(response.headers()['x-robots-tag'],/noindex/);
     assert.equal(response.headers()['referrer-policy'],'no-referrer');
     assert.equal(await page.locator('link[rel=canonical]').count(),0);
     assert.equal(await page.locator('[data-staff-archive]').count(),1);
     assert.equal(await page.locator('#rm-admin-menu a[href$="/staff/archive"]').count(),1);
     actualLocales.add(await page.locator('html').getAttribute('lang'));
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
      stage='owner '+locale+' staff archive '+width+' '+theme;
      await page.setViewportSize({width,height:900});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(!(await page.locator('main').innerText()).includes('@props('));
      if([320,1440].includes(width)){
       await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       const violations=await page.evaluate(async()=> (await axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>v.id));
       assert.deepEqual(violations,[]);audits++;
      }
      layouts++;
     }
    }
    await go('/games?letter=F&view=list');
    assert.ok(await page.locator('main [data-catalog-game]').count()>0);
    await go('/search/relevance/asc/Frow?category=games');
    assert.equal(await page.locator('main [data-catalog-game="302"]').count(),1);
    assert.equal(await page.locator('#rm-admin-menu a[href$="/staff/archive"]').count(),staff?1:0);
   }finally{await ctx.close();}
  }
 }
 console.log(JSON.stringify({layouts,checks,audits,ownerLocales:[...actualLocales].sort(),readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0]);process.exitCode=1;}finally{if(browser)await browser.close();}})();
