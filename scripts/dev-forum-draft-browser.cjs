// Authorized QA browser-tab draft acceptance; no forum content is submitted.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const key='rmarchiv.forum-drafts.v1';
const marker='RMArchiv QA local unsent draft';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let threadUrl,layouts=0,editorChecks=0,nativeChecks=0,logoutChecks=0,noJs=0;
 for(const locale of ['de','en','es']){
  const options={locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'};
  const ctx=await browser.newContext(options);
  let blockEditor=false;
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export')||(blockEditor&&/\/build\/assets\/ckeditorSetup-[^/]+\.js$/.test(u.pathname)))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&['/login','/logout'].includes(u.pathname))?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   if(!threadUrl){
    stage='find replyable public thread';
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const cats=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const cat of cats.slice(0,8)){
     await page.goto(cat,{waitUntil:'domcontentloaded'});
     const threads=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,6));
     for(const url of threads){
      const response=await page.goto(url,{waitUntil:'domcontentloaded'});
      if(response.status()===200&&await page.locator('[data-forum-draft^="reply:"]').count()){threadUrl=page.url();break;}
     }
     if(threadUrl)break;
    }
    assert.ok(threadUrl);
   }else await page.goto(threadUrl,{waitUntil:'domcontentloaded'});
   stage='editor '+locale;
   const panel=page.locator('[data-forum-draft^="reply:"]');
   const save=panel.locator('[data-draft-save]'),restore=panel.locator('[data-draft-restore]'),remove=panel.locator('[data-draft-delete]'),status=panel.locator('[data-draft-status]');
   const ready=()=>page.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
   await ready();
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   await page.evaluate(m=>window.rmarchivEditors.msg.setData('**'+m+'**'),marker);
   assert.equal(await page.evaluate(k=>sessionStorage.getItem(k),key),null);
   await save.focus();await page.keyboard.press('Enter');
   assert.equal(await status.innerText(),await panel.getAttribute('data-draft-saved'));
   await page.reload({waitUntil:'domcontentloaded'});await ready();
   assert.equal(await page.evaluate(()=>window.rmarchivEditors.msg.getData()),'');
   await page.evaluate(()=>window.rmarchivEditors.msg.setData('Do not overwrite'));
   await restore.click();
   assert.equal(await page.evaluate(()=>window.rmarchivEditors.msg.getData()),'Do not overwrite');
   assert.equal(await status.innerText(),await panel.getAttribute('data-draft-not-empty'));
   await page.evaluate(()=>window.rmarchivEditors.msg.setData(''));
   await restore.focus();await page.keyboard.press('Enter');
   assert.ok((await page.evaluate(()=>window.rmarchivEditors.msg.getData())).includes('**'+marker+'**'));
   editorChecks++;
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage=[locale,width,theme].join(' ');
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.ok(await save.isVisible()&&await restore.isVisible()&&await remove.isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
   }
   stage='native fallback '+locale;
   blockEditor=true;
   await page.reload({waitUntil:'domcontentloaded'});
   const native=page.locator('#thread-reply textarea');
   await native.waitFor({state:'visible'});
   assert.equal(await native.inputValue(),'');
   await restore.click();
   assert.ok((await native.inputValue()).includes(marker));
   const previous=await native.inputValue();
   await remove.click();
   assert.equal(await native.inputValue(),previous);
   assert.ok(await restore.isDisabled());
   assert.equal(await page.evaluate(k=>sessionStorage.getItem(k),key),null);
   await save.click();
   nativeChecks++;
   stage='no JS '+locale;
   const noScript=await browser.newContext({...options,javaScriptEnabled:false,storageState:await ctx.storageState()});
   try{
    await noScript.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
    const np=await noScript.newPage();
    await np.goto(threadUrl,{waitUntil:'domcontentloaded'});
    assert.equal(await np.locator('[data-forum-draft]').isVisible(),false);
    assert.ok(await np.locator('#thread-reply textarea').isVisible());
    noJs++;
   }finally{await noScript.close();}
   stage='logout '+locale;
   const logout=page.locator('form[action$="/logout"]').first();
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),logout.evaluate(form=>form.requestSubmit())]);
   await page.waitForFunction(k=>sessionStorage.getItem(k)===null,key);
   assert.equal(await page.locator('body').getAttribute('data-forum-draft-scope'),'');
   logoutChecks++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,editorChecks,nativeChecks,logoutChecks,noJs,forumWrites:0,qaReadMarkers:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
