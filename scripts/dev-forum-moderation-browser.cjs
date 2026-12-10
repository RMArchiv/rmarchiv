// DEV authorized QA + guest smoke. No moderation POSTs or forum content writes.
// Displayed QA GETs can record that QA account's private read receipts.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let target,layouts=0,guestChecks=0,keyboardChecks=0,noJs=0,moderatorChecks=0;
 const restrict=(ctx,login=false)=>ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
  return m==='GET'||m==='HEAD'||(login&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
 });
 for(const locale of ['de','en','es']){
  const options={locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'};
  const ctx=await browser.newContext(options);
  try{
   await restrict(ctx,true);
   const page=await ctx.newPage();
   stage='guest '+locale;
   if(!target){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const url of categories.slice(0,8)){
     await page.goto(url,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,4));
     for(const link of candidates){
      const response=await page.goto(link+'?page=1',{waitUntil:'domcontentloaded'});
      if(response.status()===200&&await page.locator('[data-forum-thread-state]').count()){target=page.url();break;}
     }
     if(target)break;
    }
    assert.ok(target);
   }
   await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(await page.locator('[data-forum-thread-state]').count(),1);
   assert.equal(await page.locator('[data-forum-moderation]').count(),0);
   guestChecks++;
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   stage='moderation '+locale;
   const response=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(response.status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const details=page.locator('[data-forum-moderation]');
   assert.equal(await details.count(),1,'QA account lacks existing moderation permission');
   const summary=details.locator('summary');
   assert.equal(await details.evaluate(e=>e.open),false);
   await summary.focus();
   await page.keyboard.press('Enter');
   assert.ok(await details.evaluate(e=>e.open));
   const state=details.locator('[data-forum-state-form]');
   const move=details.locator('[data-forum-move-form]');
   assert.equal(await state.getAttribute('method'),'POST');
   assert.equal(await state.locator('input[name="_token"]').count(),1);
   assert.equal(await move.getAttribute('method'),'POST');
   assert.equal(await move.locator('select').inputValue(),'');
   assert.equal(await move.locator('select').getAttribute('required'),'');
   assert.ok(await move.locator('label[for="new_cat_id"]').isVisible());
   keyboardChecks++;
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await state.isVisible());
     assert.ok(await move.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   moderatorChecks++;
   stage='native '+locale;
   const native=await browser.newContext({...options,javaScriptEnabled:false,storageState:await ctx.storageState()});
   try{
    await restrict(native);
    const nativePage=await native.newPage();
    await nativePage.goto(target,{waitUntil:'domcontentloaded'});
    const control=nativePage.locator('[data-forum-moderation]');
    await control.locator('summary').focus();
    await nativePage.keyboard.press('Enter');
    assert.ok(await control.evaluate(e=>e.open));
    assert.ok(await control.locator('[data-forum-state-form] button').isVisible());
    assert.equal(await control.locator('[data-forum-move-form] select').inputValue(),'');
    assert.ok(await control.locator('[data-forum-move-form] button').isVisible());
    noJs++;
   }finally{await native.close();}
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,guestChecks,keyboardChecks,noJs,moderatorChecks,moderationWrites:0,qaReadMarkers:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
