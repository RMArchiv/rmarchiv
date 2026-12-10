// Real public DEV reciprocal navigation. Guest only, no mutations or downloads.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let gameUrl,layouts=0,roundTrips=0,noJs=0;
 const restrict=ctx=>ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&(m==='GET'||m==='HEAD')?r.continue():r.abort();
 });
 const verifyHit=async page=>{
  const hit=page.locator('[data-forum-search-hit]').first();
  await hit.waitFor({state:'visible'});
  const href=new URL(await hit.getAttribute('href'),origin);
  const id=href.searchParams.get('post');
  assert.ok(id&&href.pathname.startsWith('/board/thread/'));
  await Promise.all([page.waitForURL(u=>u.pathname===href.pathname&&u.hash==='#c'+id),hit.click()]);
  await page.locator('#c'+id).waitFor({state:'visible'});
 };
 for(const locale of ['de','en','es']){
  const options={locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'};
  const ctx=await browser.newContext(options);
  try{
   await restrict(ctx);
   const page=await ctx.newPage();
   stage='find public card '+locale;
   if(!gameUrl){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const category of categories.slice(0,6)){
     await page.goto(category,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,4));
     for(const url of candidates){
      const response=await page.goto(url+'?page=1',{waitUntil:'domcontentloaded'});
      const link=page.locator('.board-post-content [data-inline-game] .rm-inline-game-main').first();
      if(response.status()===200&&await link.count()){gameUrl=await link.getAttribute('href');break;}
     }
     if(gameUrl)break;
    }
    assert.ok(gameUrl);
   }
   stage='game detail '+locale;
   assert.equal((await page.goto(gameUrl,{waitUntil:'domcontentloaded'})).status(),200);
   const link=page.locator('[data-game-forum-references]');
   const referenceUrl=await link.getAttribute('href');
   assert.equal(new URL(referenceUrl).searchParams.get('game_id'),new URL(gameUrl).pathname.split('/').pop());
   await link.focus();
   await Promise.all([page.waitForURL(referenceUrl),page.keyboard.press('Enter')]);
   await page.locator('[data-forum-game-reference]').waitFor({state:'visible'});
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const hit=page.locator('[data-forum-search-hit]').first();
   await hit.waitFor({state:'visible'});
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await hit.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   stage='matching post '+locale;
   await verifyHit(page);
   roundTrips++;
  }finally{await ctx.close();}
  const native=await browser.newContext({...options,javaScriptEnabled:false});
  try{
   await restrict(native);
   const page=await native.newPage();
   stage='native '+locale;
   await page.goto(gameUrl,{waitUntil:'domcontentloaded'});
   const link=page.locator('[data-game-forum-references]');
   const url=await link.getAttribute('href');
   await Promise.all([page.waitForURL(url),link.click()]);
   await verifyHit(page);
   noJs++;
  }finally{await native.close();}
 }
 console.log(JSON.stringify({layouts,roundTrips,noJs,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
