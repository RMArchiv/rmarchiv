// Read-only live DEV guest check. No real forum submissions or QA writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,navigations=0,checks=0,multipage=false,legacy=0,retained=0,manual=0,noJs=0;
 let target;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='find thread '+locale;
   if(!target){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const category of categories.slice(0,12)){
     await page.goto(category,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic').evaluateAll(es=>es.map(e=>({
      url:e.querySelector('a[href*="/board/thread/"]').href,count:Number(e.querySelector('.badge')?.textContent)
     })));
     const candidate=candidates.find(x=>x.count>25);
     if(candidate){target=candidate.url;multipage=true;break;}
     if(!target&&candidates.length)target=candidates[0].url;
    }
    assert.ok(target);
   }
   stage='load first page '+locale;
   assert.equal((await page.goto(target+'?page=1',{waitUntil:'domcontentloaded'})).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const link=page.locator('[data-forum-post-permalink]').first();
   const id=await link.getAttribute('data-forum-post-permalink');
   const href=await link.getAttribute('href');
   assert.equal(new URL(href).searchParams.get('post'),id);
   assert.ok(multipage);
   await page.goto(target,{waitUntil:'domcontentloaded'});
   const lastPage=new URL(page.url()).searchParams.get('page');
   assert.ok(Number(lastPage)>1);
   stage='legacy bare link '+locale;
   await page.goto(target+'#c'+id,{waitUntil:'domcontentloaded'});
   await page.waitForURL(u=>u.searchParams.get('page')==='1'&&u.searchParams.get('resolved_post')===id&&u.hash==='#c'+id);
   await page.locator('#c'+id).waitFor({state:'visible'});
   assert.equal(await page.locator('[data-forum-legacy-fallback]').isVisible(),false);
   legacy++;
   stage='legacy explicit wrong page '+locale;
   await page.goto(target+'?page='+lastPage+'#c'+id,{waitUntil:'domcontentloaded'});
   await page.waitForURL(u=>u.searchParams.get('page')==='1'&&u.searchParams.get('resolved_post')===id&&u.hash==='#c'+id);
   await page.locator('#c'+id).waitFor({state:'visible'});
   legacy++;
   stage='present anchor '+locale;
   await page.goto(target+'?page=1#c'+id,{waitUntil:'domcontentloaded'});
   assert.equal(new URL(page.url()).searchParams.has('resolved_post'),false);
   assert.equal(await page.locator('#c'+id).count(),1);
   retained++;
   stage='bounded retry '+locale;
   await page.goto(target+'?page='+lastPage+'&resolved_post='+id+'#c'+id,{waitUntil:'domcontentloaded'});
   const retry=page.locator('[data-forum-legacy-retry]');
   await retry.waitFor({state:'visible'});
   assert.equal(new URL(page.url()).searchParams.get('page'),lastPage);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await retry.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   await retry.focus();
   await Promise.all([page.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#c'+id),page.keyboard.press('Enter')]);
   await page.locator('#c'+id).waitFor({state:'visible'});
   manual++;
   stage='resolve permalink '+locale;
   const reply=await ctx.request.head(href,{maxRedirects:0});
   assert.equal(reply.status(),302);
   const location=new URL(reply.headers().location,origin);
   assert.equal(location.searchParams.get('page'),'1');
   assert.equal(location.hash,'#c'+id);
   assert.ok(reply.headers()['cache-control'].includes('no-store'));
   assert.equal((await page.goto(href,{waitUntil:'domcontentloaded'})).status(),200);
   assert.equal(new URL(page.url()).hash,'#c'+id);
   assert.equal(await page.locator('#c'+id).count(),1);
   checks++;
   stage='keyboard '+locale;
   // Start on a plain page URL so the expected anchor cannot be satisfied by
   // the previous navigation while the redirected document is still loading.
   await page.goto(target+'?page=1',{waitUntil:'domcontentloaded'});
   await link.focus();
   await Promise.all([page.waitForURL(u=>u.hash==='#c'+id&&u.searchParams.get('page')==='1',{waitUntil:'domcontentloaded'}),page.keyboard.press('Enter')]);
   await page.locator('#c'+id).waitFor({state:'visible'});
   navigations++;
   const native=await browser.newContext({javaScriptEnabled:false,locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block'});
   try{
    await native.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
    const n=await native.newPage();
    await n.goto(target+'#c'+id,{waitUntil:'domcontentloaded'});
    assert.equal(new URL(n.url()).searchParams.get('page'),lastPage);
    assert.equal(await n.locator('#c'+id).count(),0);
    await n.goto(href,{waitUntil:'domcontentloaded'});
    assert.equal(new URL(n.url()).hash,'#c'+id);
    assert.equal(await n.locator('#c'+id).count(),1);
    noJs++;
   }finally{await native.close();}
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,navigations,checks,multipage,legacy,retained,manual,noJs,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
