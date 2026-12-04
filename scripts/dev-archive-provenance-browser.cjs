// Read-only DEV QA. No archive downloads or provenance mutations.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',path='/preservation/games/3795';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try {
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
   return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='detail';await page.goto(origin+'/games/3795');
  assert.match(await page.locator('main h1').innerText(),/RMArchiv-QA-TEST/);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const link=page.locator('[data-preservation-link]');
  assert.equal(await link.count(),1);
  const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),link.click()]);
  assert.equal(new URL(page.url()).pathname,path);
  assert.equal(response.status(),200);
  assert.match(response.headers()['cache-control'],/no-store/);
  assert.match(response.headers()['x-robots-tag'],/noindex/);
  assert.equal(response.headers()['referrer-policy'],'no-referrer');
  assert.equal(await page.locator('link[rel=canonical]').count(),0);
  assert.equal(await page.locator('[data-archive-criterion]').count(),8);
  let layouts=0,audits=0;
  stage='sources link';
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-provenance-link]').click()]);
  assert.ok(await page.locator('[data-archive-sources]').isVisible());
  assert.equal(await page.locator('[data-source-create]').count(),1);
  const routes=[path+'/sources',path+'/sources/create'];
  for(const target of routes){
  stage='page '+target;
  const sourceResponse=await page.goto(origin+target,{waitUntil:'domcontentloaded'});
  assert.equal(sourceResponse.status(),200);
  assert.match(sourceResponse.headers()['cache-control'],/no-store/);
  assert.equal(sourceResponse.headers()['referrer-policy'],'no-referrer');
  assert.equal(await page.locator('link[rel=canonical]').count(),0);
  if(target.endsWith('/create')){
   assert.ok(await page.locator('[data-archive-source-form]').isVisible());
   await page.locator('#source-kind').selectOption('original_file');
   await page.locator('#source-label').fill('RMArchiv-QA-TEST-608 (unsent)');
   await page.locator('#source-evidence').fill('Synthetic draft only');
   assert.equal(await page.locator('#source-label').inputValue(),'RMArchiv-QA-TEST-608 (unsent)');
  }
  for(const width of [320,390,768,1024,1440]){
   for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    assert.ok(await page.locator('[data-archive-sources], [data-archive-source-form]').isVisible());
    if([320,1440].includes(width)){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
     assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
    }
    layouts++;
   }
  }
  }
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();await pg.goto(origin+path+'/sources');
   assert.equal(new URL(pg.url()).pathname,'/login');
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,staffLink:true,formDraft:true,noSubmit:true,privacyHeaders:true,guestDenied:true,readOnly:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
