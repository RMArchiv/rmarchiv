// Live DEV guest and authorized QA read-state checks. No forum mutations.
// Explicit displayed GET requests update only the QA account's private read markers.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let layouts=0,privateChecks=0,guestChecks=0;
 let target,category;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='guest '+locale;
   if(!target){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const url of categories.slice(0,12)){
     await page.goto(url,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic').evaluateAll(es=>es.map(e=>({
      url:e.querySelector('a[href*="/board/thread/"]').href,count:Number(e.querySelector('.badge')?.textContent)
     })));
     const candidate=candidates.find(x=>x.count>25);
     if(candidate){target=candidate.url;category=url;break;}
    }
    assert.ok(target&&category);
   }
   await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.ok(Number(new URL(page.url()).searchParams.get('page'))>1);
   assert.equal(await page.locator('[data-forum-first-unread],[data-forum-all-read]').count(),0);
   guestChecks++;
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   stage='private read '+locale;
   const response=await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(response.status(),200);
   assert.ok(response.headers()['cache-control'].includes('private')&&response.headers()['cache-control'].includes('no-store'));
   const next=page.locator('[data-forum-first-unread]');
   const all=page.locator('[data-forum-all-read]');
   const nextCount=await next.count();
   assert.equal(nextCount+await all.count(),1);
   if(nextCount){
    const href=new URL(await next.getAttribute('href'),origin);
    assert.equal(href.pathname,new URL(target).pathname);
    const id=href.searchParams.get('post');
    assert.ok(id&&await page.locator('#c'+id).count()===0);
   }
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await (nextCount?next:all).isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   const cat=await page.goto(category,{waitUntil:'domcontentloaded'});
   assert.ok(cat.headers()['cache-control'].includes('no-store'));
   const row=page.locator('.rm-forum-topic').filter({has:page.locator('a[href="'+target+'"]')});
   assert.equal(await row.count(),1);
   assert.equal(await row.locator('[data-forum-first-unread]').count(),nextCount);
   privateChecks++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,privateChecks,guestChecks,forumContentWrites:0,qaReadMarkers:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
