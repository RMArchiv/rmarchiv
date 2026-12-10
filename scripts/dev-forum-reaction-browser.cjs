// Guest and authorized QA UI checks only. All reaction POSTs blocked.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let target,layouts=0,guestChecks=0,qaChecks=0,noJs=0,audits=0;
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
    for(const category of categories.slice(0,8)){
     await page.goto(category,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,5));
     for(const url of candidates){
      const response=await page.goto(url+'?page=1',{waitUntil:'domcontentloaded'});
      if(response.status()===200&&await page.locator('[data-forum-thread-state="open"]').count()&&await page.locator('[data-forum-reaction]').count()){target=page.url();break;}
     }
     if(target)break;
    }
    assert.ok(target);
   }
   await page.goto(target,{waitUntil:'domcontentloaded'});
   const row=page.locator('[data-forum-reaction]').first();
   await row.waitFor({state:'visible'});
   const count=await row.locator('[data-reaction-count]').getAttribute('data-reaction-count');
   assert.match(count,/^\d+$/);
   assert.equal(await row.locator('button').count(),0);
   guestChecks++;
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   stage='QA controls '+locale;
   const response=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(response.status(),200);
   assert.ok(response.headers()['cache-control'].includes('no-store'));
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const button=row.locator('button'),form=row.locator('form');
   assert.equal(await row.locator('[data-reaction-count]').getAttribute('data-reaction-count'),count);
   assert.equal(await form.getAttribute('method'),'POST');
   assert.equal(await form.locator('input[name="_token"]').count(),1);
   assert.match(await button.getAttribute('aria-pressed'),/^(true|false)$/);
   await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage=[locale,width,theme].join(' ');
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    await button.focus();
    assert.ok(await button.evaluate(e=>document.activeElement===e));
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
    if(locale==='de'&&[320,1440].includes(width)){
     await button.blur();
     await button.scrollIntoViewIfNeeded();
     const audit=await page.evaluate(async()=>{
      const r=await axe.run('[data-forum-reaction] button',{runOnly:{type:'rule',values:['color-contrast']}});
      return {violations:r.violations.length,passes:r.passes.length,incomplete:r.incomplete.length};
     });
     assert.equal(audit.violations,0);
     assert.equal(audit.passes,1);
     assert.equal(audit.incomplete,0);
     audits++;
    }
   }
   qaChecks++;
   stage='no JS '+locale;
   const native=await browser.newContext({...options,javaScriptEnabled:false,storageState:await ctx.storageState()});
   try{
    await restrict(native);
    const np=await native.newPage();
    await np.goto(target,{waitUntil:'domcontentloaded'});
    assert.ok(await np.locator('[data-forum-reaction] button').first().isVisible());
    noJs++;
   }finally{await native.close();}
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,guestChecks,qaChecks,noJs,audits,reactionWrites:0,qaReadMarkers:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
