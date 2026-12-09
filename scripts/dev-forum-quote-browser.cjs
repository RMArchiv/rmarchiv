// Read-only live DEV quote acceptance. Only authorized QA login POST permitted.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:'Zitieren',en:'Quote',es:'Citar'};
const marker='RMArchiv QA unsent quote draft';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let layouts=0,quotes=0,fallbacks=0;
 let threadUrl;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  let blockEditor=false;
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export')
       ||(blockEditor&&/\/build\/assets\/ckeditorSetup-[^/]+\.js$/.test(u.pathname)))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   if(!threadUrl){
    stage='find public replyable thread';
    await page.goto(origin+'/board');
    const cats=await page.locator('main a[href*="/board/cat/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))]);
    for(const cat of cats.slice(0,8)){
     await page.goto(cat,{waitUntil:'domcontentloaded'});
     const threads=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))]);
     for(const url of threads.slice(0,6)){
      const response=await page.goto(url,{waitUntil:'domcontentloaded'});
      if(response.status()!==200)continue;
      if(await page.locator('button.quote-post-button').count()){
       threadUrl=page.url();break;
      }
     }
     if(threadUrl)break;
    }
    assert.ok(threadUrl);
   }else assert.equal((await page.goto(threadUrl,{waitUntil:'domcontentloaded'})).status(),200);
   stage='editor readiness '+locale;
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const button=page.locator('button.quote-post-button').first();
   await page.waitForFunction(()=>document.querySelector('#thread-reply textarea')?.dataset.editorInitialized==='ready');
   await button.waitFor({state:'visible'});
   assert.equal(await button.innerText(),labels[locale]);
   await page.evaluate(m=>window.rmarchivEditors.msg.setData(m),marker);
   await button.focus();
   await page.keyboard.press('Enter');
   await page.waitForFunction(m=>{const e=window.rmarchivEditors.msg;
    return e.getData().includes(m)&&!!e.editing.view.document.getRoot().getChild(1);},marker);
   const status=page.locator('[data-forum-quote-status]');
   assert.equal(await status.innerText(),await status.getAttribute('data-quote-success'));
   assert.ok(await page.locator('#thread-reply .ck-content blockquote').count());
   assert.ok(await page.evaluate(()=>document.activeElement?.classList.contains('ck-content')));
   quotes++;
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await button.isVisible());
     assert.ok(await page.locator('#thread-reply .ck-content blockquote').isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   stage='native fallback '+locale;
   blockEditor=true;
   await page.reload({waitUntil:'domcontentloaded'});
   const native=page.locator('#thread-reply textarea');
   await native.waitFor({state:'visible'});
   await native.fill(marker);
   await button.focus();await page.keyboard.press('Enter');
   assert.ok((await native.inputValue()).startsWith(marker+'\n\n> **'));
   assert.ok(await native.evaluate(e=>document.activeElement===e&&e.selectionStart===e.value.length));
   assert.equal(await status.innerText(),await status.getAttribute('data-quote-success'));
   fallbacks++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,quotes,fallbacks,submitted:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
