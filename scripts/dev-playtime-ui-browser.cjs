// DEV-only reversible manual time test, no automatic sessions.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3795,path='/playtime/game/'+game;
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   if(m==='POST'&&u.pathname===path+'/store'){
    const d=new URLSearchParams(r.request().postData()||'');
    if(d.get('hours')==='0'&&d.get('minutes')==='0'&&['0','17'].includes(d.get('seconds'))&&/^\d+$/.test(d.get('revision')||''))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture';await page.goto(origin+'/games/'+game);
  assert.ok((await page.locator('main h1').innerText()).includes('RMArchiv-QA-TEST-581 VOTE ONLY'));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  await page.locator('[data-playtime-link]').click();await page.waitForURL(origin+path);
  const form=page.locator('[data-playtime-form]');
  assert.ok(await form.isVisible());
  for(const field of ['hours','minutes','seconds'])assert.equal(await form.locator('[name='+field+']').inputValue(),'0');
  stage='manual save';
  try {
   await form.locator('[name=seconds]').fill('17');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
   assert.ok(await page.locator('[data-playtime-saved]').isVisible());
   assert.equal(await form.locator('[name=seconds]').inputValue(),'17');
   await page.reload();assert.equal(await form.locator('[name=seconds]').inputValue(),'17');
   let layouts=0,audits=0;
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage='layout '+width+' '+theme;
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     assert.ok(!(await page.locator('main').innerText()).includes('@props('));
     assert.equal(await page.locator('link[rel=canonical]').count(),0);
     if([320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
   console.log(JSON.stringify({layouts,audits,savedAndReloaded:true}));
  }finally{
   stage='restore';await page.goto(origin+path);
   if(await form.locator('[name=seconds]').inputValue()==='17'){
    await form.locator('[name=seconds]').fill('0');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
   }
   assert.equal(await form.locator('[name=seconds]').inputValue(),'0');
  }
  stage='library link';await page.goto(origin+'/library/games/'+game);
  assert.equal(await page.locator('[data-playtime-link]').getAttribute('href'),origin+path);
  const guest=await browser.newContext();
  try{
   const pg=await guest.newPage();await pg.goto(origin+path);assert.equal(new URL(pg.url()).pathname,'/login');
   await pg.goto(origin+'/games/'+game);assert.equal(await pg.locator('[data-playtime-link]').count(),0);
  }finally{await guest.close();}
  console.log(JSON.stringify({restored:true,guestDenied:true,libraryLink:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
