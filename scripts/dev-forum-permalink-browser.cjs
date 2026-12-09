// Read-only live DEV guest check. No real forum submissions or QA writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,navigations=0,checks=0,multipage=false;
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
   if(multipage){
    await page.goto(target,{waitUntil:'domcontentloaded'});
    assert.ok(Number(new URL(page.url()).searchParams.get('page'))>1);
   }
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
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await link.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   stage='keyboard '+locale;
   // Start on a plain page URL so the expected anchor cannot be satisfied by
   // the previous navigation while the redirected document is still loading.
   await page.goto(target+'?page=1',{waitUntil:'domcontentloaded'});
   await link.focus();
   await Promise.all([page.waitForURL(u=>u.hash==='#c'+id&&u.searchParams.get('page')==='1',{waitUntil:'domcontentloaded'}),page.keyboard.press('Enter')]);
   await page.locator('#c'+id).waitFor({state:'visible'});
   navigations++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,navigations,checks,multipage,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
