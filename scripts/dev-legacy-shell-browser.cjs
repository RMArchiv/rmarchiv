'use strict';
// Live DEV shell-only: no engine, archive, save payload, export or mutation requests.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:'Lokale Spielstände',en:'Normal saves',es:'Las partidas normales'};
let stage='setup',layouts=0;
(async()=>{let browser;try{
 const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},acceptDownloads:false,serviceWorkers:'block'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(index\.js|index\.wasm|mv-runtime\/|mv-player\/|player\/\d+\/games\/|savegame[s]?\/|playtime\/data\/)/.test(u.pathname)||/\/download\//.test(u.pathname))return r.abort();
    return ['GET','HEAD'].includes(m)||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='login '+locale;
   const login=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   assert.equal(login.status(),200);
   stage='fill '+locale;
   await page.locator('#email').fill(c.email??c.username??c.login);
   await page.locator('#password').fill(c.password);
   stage='submit '+locale;
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   stage='account '+locale;
   assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
   stage='discover '+locale;
   let launch;
   await page.goto(origin+'/games',{waitUntil:'domcontentloaded'});
   const paths=['/games/2759','/games/3789',...await page.locator('main a[href]').evaluateAll(as=>[...new Set(as.map(a=>a.pathname).filter(p=>/^\/games\/\d+$/.test(p)))].slice(0,20))];
   for(const path of [...new Set(paths)]){
    await page.goto(origin+path,{waitUntil:'domcontentloaded'});
    launch=await page.locator('main a[href]').evaluateAll(as=>as.map(a=>a.href).find(h=>/^https:\/\/dev\.rmarchiv\.de\/player\/\d+\/play$/.test(h)));
    if(launch)break;
   }
   assert.ok(launch);
   stage='shell '+locale;
   const res=await page.goto(launch,{waitUntil:'domcontentloaded'});
   assert.equal(res.status(),200);
   assert.match(res.headers()['cache-control'],/no-store/);
   assert.equal(res.headers()['referrer-policy'],'no-referrer');
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   assert.equal(await page.locator('link[rel=canonical]').count(),0);
   assert.equal(await page.locator('script[src*="stats.rmarchiv.de"]').count(),0);
   assert.ok((await page.locator('[data-legacy-save-notice]').innerText()).length>40);
   assert.equal(await page.locator('#rm-local-save-slot option').count(),15);
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage=locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.locator('[data-local-save-export]').isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
  }finally{await ctx.close();}
 }
 assert.equal(layouts,30);
 console.log('PASS '+layouts+' localized read-only legacy shell layouts');
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].replace(/https?:\/\/[^ ]+/g,'[url]'));process.exitCode=1;}finally{if(browser)await browser.close();}})();
