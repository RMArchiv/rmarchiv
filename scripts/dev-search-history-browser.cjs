// DEV: local browser state only, normal search POST and authorized QA login.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de',key='rmarchiv.search-history.v1';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),method=r.request().method();
   return u.origin===origin&&(method==='GET'||(method==='POST'&&['/login','/search'].includes(u.pathname)))?r.continue():r.abort();
  });
  return ctx;
 };
 for(const [role,locale] of [['guest','de-DE'],['guest','en-US'],['guest','es-ES'],['qa','de-DE']]){
  stage=role+' '+locale;
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   if(role==='qa'){
    await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   await page.goto(origin+'/search?category=forum');
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   const panel=page.locator('[data-rm-search-history]'),toggle=page.locator('#rm-history-enable');
   const entries=panel.locator('[data-history-replay]'),removes=panel.locator('[data-history-remove]');
   const state=()=>page.evaluate(k=>JSON.parse(localStorage.getItem(k)),key);
   const submit=async(input,term)=>{
    await input.fill(term);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.locator('xpath=ancestor::form').locator('button[type=submit]').click()]);
   };
   await panel.waitFor();assert.equal(await toggle.isChecked(),false);
   await submit(page.locator('#rm-page-term'),'RMArchiv-QA-TEST-OFF');
   assert.equal(await state(),null);
   await toggle.check();assert.equal((await state()).enabled,true);
   await page.locator('#rm-page-term').fill('RMArchiv-QA-TEST-TYPED');
   assert.deepEqual((await state()).items,[]);
   await submit(page.locator('#rm-page-term'),'RMArchiv-QA-TEST-FORUM');
   assert.deepEqual((await state()).items,[{term:'RMArchiv-QA-TEST-FORUM',category:'forum'}]);
   await submit(page.locator('#rm-global-term'),'RMArchiv-QA-TEST-GAME');
   assert.equal((await state()).items[0].category,'games');
   await submit(page.locator('#rm-global-term'),'RMArchiv-QA-TEST-GAME');
   assert.equal((await state()).items.length,2);
   await page.reload();assert.equal(await entries.count(),2);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),entries.nth(1).click()]);
   assert.equal(new URL(page.url()).searchParams.get('category'),'forum');
   assert.equal((await state()).items[0].category,'forum');
   // Only synthetic local entries. Exercise corrupt rows and bounded rendering.
   await page.evaluate(k=>localStorage.setItem(k,JSON.stringify({enabled:true,items:[
    {term:'<img src=x onerror=alert(1)>',category:'games'},
    {term:'x'.repeat(255),category:'resources'},
    {term:'ignored',category:'messages'}, {term:'ignored\ncontrol',category:'games'},
    ...Array.from({length:12},(_,i)=>({term:'RMArchiv-QA-TEST-'+i,category:'developers'}))
   ]})),key);
   await page.reload();assert.equal(await entries.count(),10);
   assert.equal(await panel.locator('img').count(),0);
   assert.ok((await entries.first().textContent()).includes('<img src=x onerror=alert(1)>'));
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage=role+' '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await entries.first().isVisible());layouts++;
     if(width===320||width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('[data-rm-search-history]'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   await removes.first().focus();await page.keyboard.press('Enter');
   assert.equal(await entries.count(),9);
   assert.ok(await removes.first().evaluate(e=>e===document.activeElement));
   assert.ok(!(await state()).items.some(x=>x.term.startsWith('<img')));
   const other=await ctx.newPage();await other.goto(origin+'/search');
   assert.equal(await other.locator('[data-history-replay]').count(),9);
   await panel.locator('[data-rm-history-clear]').click();
   assert.deepEqual((await state()).items,[]);
   await other.waitForFunction(()=>document.querySelectorAll('[data-history-replay]').length===0);
   await other.close();
   await submit(page.locator('#rm-page-term'),'RMArchiv-QA-TEST-CLEAR');
   await toggle.uncheck();assert.equal(await state(),null);
   assert.equal(await entries.count(),0);
   await page.reload();assert.equal(await toggle.isChecked(),false);
   journeys++;
  }finally{await ctx.close();}
 }
 stage='blocked storage';
 const blocked=await newContext({});
 try{
  await blocked.addInitScript(()=>{Object.defineProperty(window,'localStorage',{get(){throw new Error('Blocked')}})});
  const page=await blocked.newPage();await page.goto(origin+'/search');
  await page.locator('[data-rm-search-history]').waitFor();
  assert.ok((await page.locator('[data-rm-history-status]').textContent()).length);
  await page.locator('#rm-history-enable').click();assert.equal(await page.locator('#rm-history-enable').isChecked(),false);
  await page.locator('#rm-page-term').fill('RMArchiv-QA-TEST-BLOCKED');
  await Promise.all([page.waitForNavigation(),page.locator('[data-rm-page-search] button[type=submit]').click()]);
  assert.ok(await page.locator('[data-search-count]').isVisible());
 }finally{await blocked.close();}
 stage='no JS';
 const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await native.newPage();await page.goto(origin+'/search');
  assert.equal(await page.locator('[data-rm-search-history]').isVisible(),false);
  await page.locator('#rm-page-term').fill('RMArchiv-QA-TEST-NOJS');
  await Promise.all([page.waitForNavigation(),page.locator('[data-rm-page-search] button[type=submit]').click()]);
  assert.ok(await page.locator('[data-search-count]').isVisible());
 }finally{await native.close();}
 console.log(JSON.stringify({layouts,audits,journeys,blocked:true,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,140));process.exitCode=1;}finally{if(browser)await browser.close();}})();
