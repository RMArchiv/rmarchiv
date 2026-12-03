// Read-only DEV QA: no save payload access or save/library mutations.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/')||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname))return r.abort();
   return m==='GET'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture';await page.goto(origin+'/games/3795');
  assert.ok((await page.locator('main h1').innerText()).includes('RMArchiv-QA-TEST-581 VOTE ONLY'));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  stage='library';
  const response=await page.goto(origin+'/library');
  assert.equal(response.status(),200);
  assert.match(response.headers()['cache-control'],/no-store/);
  const card=page.locator('[data-library-game="3795"]');
  assert.ok(await card.locator('[data-library-no-save]').isVisible());
  assert.equal(await card.locator('[data-library-save-summary]').count(),0);
  assert.ok(await page.locator('[data-library-index] a[href="'+origin+'/savegames/manager"]').isVisible());
  let layouts=0,audits=0;
  for(const width of [320,390,768,1024,1440]){
   for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    assert.ok(await card.locator('[data-library-no-save]').isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    if([320,1440].includes(width)){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const result=await page.evaluate(async()=>window.axe.run('[data-library-game="3795"]',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
     assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
    }
    layouts++;
   }
  }
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();await pg.goto(origin+'/library');
   assert.equal(new URL(pg.url()).pathname,'/login');
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,emptyState:true,managerLink:true,guestDenied:true,readOnly:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
