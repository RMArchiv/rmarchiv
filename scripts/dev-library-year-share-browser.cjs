// Read-only DEV QA; no export, archive or save payload requests.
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
   if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export')||u.pathname.startsWith('/library/resume/'))return r.abort();
   return m==='GET'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='library link';await page.goto(origin+'/library');
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const [response]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-library-year-link]').click()]);
  assert.equal(response.status(),200);
  assert.match(response.headers()['cache-control'],/no-store/);
  assert.match(response.headers()['x-robots-tag'],/noindex/);
  assert.equal(response.headers()['referrer-policy'],'no-referrer');
  assert.equal(await page.locator('link[rel=canonical]').count(),0);
  assert.ok(await page.locator('[data-library-year]').isVisible());
  stage='year filter';const year=page.locator('#review-year');
  const current=await year.inputValue();
  const previous=String(Number(current)-1);
  await year.selectOption(previous);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-library-year] form button[type=submit]').click()]);
  assert.equal(await year.inputValue(),previous);
  assert.equal(await page.locator('[data-library-year]').getAttribute('data-library-year'),previous);
  stage='share preview';
  const panel=page.locator('[data-year-share]');
  const preview=panel.locator('[data-year-share-preview]');
  const copy=panel.locator('[data-year-share-copy]');
  const fields=panel.locator('[data-year-share-field]');
  assert.ok(await panel.isVisible());
  assert.equal(await fields.count(),4);
  assert.equal(await panel.locator('input:checked').count(),0);
  assert.equal(await preview.inputValue(),'');
  assert.ok(await copy.isDisabled());
  const added=panel.locator('[data-year-share-field="added"]');
  const time=panel.locator('[data-year-share-field="time"]');
  const addedLine=await added.getAttribute('data-share-line');
  const timeLine=await time.getAttribute('data-share-line');
  const requests=[];
  const onRequest=req=>requests.push(req.url());
  page.on('request',onRequest);
  try{
   await added.check();
   assert.equal(await preview.inputValue(),[await panel.getAttribute('data-heading'),await panel.getAttribute('data-period'),'',addedLine,'',await panel.getAttribute('data-limits')].join('\n'));
   await time.check();
   assert.ok((await preview.inputValue()).split('\n').includes(timeLine));
   await added.uncheck();
   assert.ok(!(await preview.inputValue()).split('\n').includes(addedLine));
   await ctx.grantPermissions(['clipboard-read','clipboard-write'],{origin});
   const expected=await preview.inputValue();
   await copy.click();
   await page.waitForFunction(()=>document.querySelector('[data-year-share-status]').textContent===document.querySelector('[data-year-share]').dataset.copySuccess);
   assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),expected);
   await time.uncheck();
   assert.equal(await preview.inputValue(),'');
   assert.ok(await copy.isDisabled());
   assert.equal(requests.length,0);
  }finally{
   page.off('request',onRequest);
   await page.evaluate(()=>navigator.clipboard?.writeText('')).catch(()=>{});
  }
  let layouts=0,audits=0;
  for(const width of [320,390,768,1024,1440]){
   for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    assert.equal(await page.locator('[data-year-seconds]').count(),1);
    if([320,1440].includes(width)){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
     assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
    }
    layouts++;
   }
  }
  stage='no-js';const nojs=await browser.newContext({javaScriptEnabled:false,storageState:await ctx.storageState()});
  try {
   const pg=await nojs.newPage();
   await pg.goto(origin+'/library/year');
   assert.ok(await pg.locator('[data-year-seconds]').isVisible());
   assert.ok(!(await pg.locator('[data-year-share]').isVisible()));
   assert.ok(await pg.locator('main noscript p').isVisible());
  }finally{await nojs.close();}
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();await pg.goto(origin+'/library/year');
   assert.equal(new URL(pg.url()).pathname,'/login');
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,yearFilter:true,privacyHeaders:true,guestDenied:true,readOnly:true,clipboard:true,selection:true,noShareRequests:true,nojs:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
