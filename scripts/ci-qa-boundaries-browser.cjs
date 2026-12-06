// Final isolated CI check. No fixture mutations through the browser.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1')throw new Error('Isolated CI guard');
const origin='https://dev.rmarchiv.de:8443';
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const labels={de:'de-DE',en:'en-US',es:'es-ES'};
const counts={roles:0,layouts:0};
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']});
 for(const locale of ['de','en','es'])for(const role of ['guest','member','owner']){
  const ctx=await browser.newContext({locale:labels[locale],viewport:{width:1440,height:900},ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(role!=='guest'&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage=locale+' '+role+' login';
   if(role!=='guest'){
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c[role]);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   for(const [path,status,marker] of [
    ['/games/'+c.game,role==='owner'?200:404,'RMArchiv-QA-TEST browser boundary game'],
    ['/lists/'+c.ownerId+'/show/'+c.list,role==='owner'?200:404,'RMArchiv-QA-TEST-browser boundary list'],
    ['/shoutbox',200,'Ordinary CI boundary shout']
   ]){
    stage=locale+' '+role+' '+path;
    const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
    assert.equal(response.status(),status);
    assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    if(status!==200)continue;
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    assert.ok((await page.locator('main').innerText()).includes(marker));
    assert.ok(!(await page.locator('main').innerText()).includes('[RMArchiv-QA TEST DEV] browser boundary shout'));
    if(path.startsWith('/lists/')){
     assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
     assert.equal(await page.locator('[data-list-visibility-form],[data-collection-share]').count(),0);
    }
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     counts.layouts++;
    }
   }
   counts.roles++;
  }finally{await ctx.close();}
 }
 assert.equal(counts.roles,9);assert.equal(counts.layouts,150);
 console.log('Isolated QA remaining boundaries browser PASS: '+JSON.stringify(counts));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0]);process.exitCode=1;}finally{if(browser)await browser.close();}})();
