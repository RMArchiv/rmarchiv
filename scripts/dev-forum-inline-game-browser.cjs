// Guest-only public DEV smoke. No login, content mutation or file downloads.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,navigations=0,actualForumCard=false;
 let target,publicGame,term;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='find public card '+locale;
   if(!target){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const category of categories.slice(0,6)){
     await page.goto(category,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,4));
     for(const url of candidates){
      const response=await page.goto(url+'?page=1',{waitUntil:'domcontentloaded'});
      if(response.status()===200&&await page.locator('.board-post-content [data-inline-game]').count()){
       target=page.url();actualForumCard=true;break;
      }
     }
     if(target)break;
    }
    // If bounded discovery finds no historical embed, test the actual shared
    // renderer via its existing public autocomplete endpoint on a forum page.
    if(!target){
     target=page.url();
     await page.goto(origin+'/games',{waitUntil:'domcontentloaded'});
     const link=page.locator('main a[href*="/games/"]').filter({hasText:/\S.{2}/}).first();
     publicGame=await link.getAttribute('href');
     term=(await link.innerText()).trim().split(/\s+/).find(s=>s.length>=3&&s.length<=40);
     assert.ok(term&&publicGame);
    }
   }
   stage='render '+locale;
   await page.goto(target,{waitUntil:'domcontentloaded'});
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   if(!actualForumCard){
    const fixture=await page.evaluate(async term=>{
     const response=await fetch('/ac_search/'+encodeURIComponent(term),{cache:'no-store'});
     if(!response.ok)throw Error('preview request failed');
     const data=await response.json();
     const entry=data.find(x=>x.value.includes('data-inline-game='));
     if(!entry)throw Error('no public preview');
     const host=document.querySelector('.board-post-content');
     if(!host)throw Error('no forum post');
     const p=document.createElement('p');
     p.innerHTML='Preview before '+entry.value+' after.';
     host.append(p);
     return !!p.querySelector('[data-inline-game]');
    },term);
    assert.ok(fixture);
   }
   const card=page.locator('.board-post-content [data-inline-game]').first();
   const link=card.locator('.rm-inline-game-main');
   const href=await link.getAttribute('href');
   assert.equal(new URL(href).origin,origin);
   assert.equal(await card.locator('a a').count(),0);
   assert.equal(await card.locator('xpath=ancestor::p').count(),1);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await card.isVisible());
     assert.ok(await card.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
   }
   stage='keyboard '+locale;
   await link.focus();
   await Promise.all([page.waitForURL(href),page.keyboard.press('Enter')]);
   await page.locator('main h1').waitFor({state:'visible'});
   navigations++;
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,navigations,actualForumCard,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
