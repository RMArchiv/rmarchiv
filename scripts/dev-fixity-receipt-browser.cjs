// Read-only live QA acceptance for one previously verified single-file receipt.
// Arguments: private QA credentials, private preflight backup, verified check timestamp.
// Do not print the source game, file name, hash, credentials, or page contents.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const rows=[];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 const evidence=JSON.parse(fs.readFileSync(process.argv[3],'utf8'));
 const reference=evidence.reference;
 const file=Number(reference.gamefile_id),game=Number(evidence.metadata.game_id);
 const checkedAt=process.argv[4];
 assert.ok(Number.isSafeInteger(file)&&file>0&&Number.isSafeInteger(game)&&game>0);
 assert.match(reference.sha256,/^[a-f0-9]{64}$/);
 assert.match(checkedAt,/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/);
 const path='/preservation/games/'+game;
 const route=async(r,login=false)=>{
  const u=new URL(r.request().url()),m=r.request().method();
  if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
  return m==='GET'||m==='HEAD'||(login&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
 };
 browser=await chromium.launch();
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
  try{
   await ctx.route('**/*',r=>route(r,true));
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
     await page.setViewportSize({width,height});
     const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     assert.match(response.headers()['cache-control'],/no-store/);
     assert.match(response.headers()['x-robots-tag'],/noindex/);
     assert.equal(response.headers()['referrer-policy'],'no-referrer');
     assert.equal(await page.locator('html').getAttribute('lang'),locale);
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.equal(await page.locator('[data-archive-criterion]').count(),8);
     const row=page.locator('[data-fixity-state="matched"]').filter({hasText:new RegExp('#'+file+'(?:\\s|$)')});
     assert.equal(await row.count(),1);
     assert.ok(await row.isVisible());
     assert.equal(await row.locator('span').last().innerText(),checkedAt);
     assert.ok(!(await page.content()).includes(reference.sha256));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     rows.push({locale,device,theme,receipt:'PASS',privateHash:'PASS'});
    }
   }
  }finally{await ctx.close();}
 }
 stage='guest';
 const guest=await browser.newContext({serviceWorkers:'block'});
 try{
  await guest.route('**/*',r=>route(r));
  const page=await guest.newPage();
  await page.goto(origin+path,{waitUntil:'domcontentloaded'});
  assert.equal(new URL(page.url()).pathname,'/login');
 }finally{await guest.close();}
 assert.equal(rows.length,12);
 console.log(JSON.stringify({rows,guestDenied:true,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);console.log(JSON.stringify({rows,readOnly:true}));process.exitCode=1;}finally{if(browser)await browser.close();}})();
