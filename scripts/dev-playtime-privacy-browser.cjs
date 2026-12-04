// DEV-only read-only privacy UI and export acceptance. Never submit deletion.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',path='/playtime/privacy';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},acceptDownloads:true,reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='privacy';const response=await page.goto(origin+path);
  assert.equal(response.status(),200);
  assert.match(response.headers()['cache-control'],/no-store/);
  assert.match(response.headers()['x-robots-tag'],/noindex/);
  assert.equal(response.headers()['referrer-policy'],'no-referrer');
  assert.equal(await page.locator('link[rel=canonical]').count(),0);
  assert.equal(await page.locator('#rm-account-menu a[href$="/playtime/privacy"]').count(),1);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  stage='community disabled';
  assert.ok(await page.locator('[data-community-consent]').isVisible());
  assert.equal(await page.locator('[data-community-status]').getAttribute('data-community-status'),'disabled');
  assert.ok(await page.locator('[data-community-unavailable]').isVisible());
  assert.equal(await page.locator('[data-community-form]').count(),0);
  const confirm=page.locator('#playtime-erase-confirm');
  assert.ok(await confirm.isVisible());
  assert.equal(await confirm.isChecked(),false);
  assert.equal(await confirm.getAttribute('required'),'');
  assert.equal(await page.locator('[data-playtime-erase-form]').getAttribute('method'),'POST');
  assert.equal(await page.locator('[data-playtime-erase-form]').getAttribute('action'),origin+path+'/erase');
  let layouts=0,audits=0;
  for(const width of [320,390,768,1024,1440]){
   for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    if([320,1440].includes(width)){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
     assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
    }
    layouts++;
   }
  }
  stage='download';const [download]=await Promise.all([page.waitForEvent('download'),page.locator('[data-playtime-export]').click()]);
  assert.equal(download.suggestedFilename(),'rmarchiv-playtime.json');
  const records=JSON.parse(fs.readFileSync(await download.path(),'utf8'));
  // No fixture times have been recorded on DEV yet. Fail closed, never print the data.
  assert.deepEqual(records,[]);
  const guest=await browser.newContext();
  try{
   const pg=await guest.newPage();await pg.goto(origin+path);
   assert.equal(new URL(pg.url()).pathname,'/login');
   assert.equal((await guest.request.get(origin+'/playtime/data/export')).status(),401);
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,download:true,guestDenied:true,uncheckedConfirmation:true,noDeletionSubmitted:true,communityDisabled:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
