// Public DEV search smoke. Read-only navigation, no content or account writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 let layouts=0,navigations=0,scoped=0,noJs=0,allForums=0;
 let categoryUrl,term,threadId;
 const restrict=ctx=>ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&(m==='GET'||m==='HEAD')?r.continue():r.abort();
 });
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await restrict(ctx);
   const page=await ctx.newPage();
   stage='find public search '+locale;
   if(!categoryUrl){
    await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
    const categories=await page.locator('[data-forum-overview-category] h3 a').evaluateAll(es=>es.map(e=>e.href));
    for(const category of categories.slice(0,4)){
     await page.goto(category,{waitUntil:'domcontentloaded'});
     const candidates=await page.locator('.rm-forum-topic a[href*="/board/thread/"]').evaluateAll(es=>[...new Set(es.map(e=>e.href))].slice(0,3));
     for(const url of candidates){
      const response=await page.goto(url+'?page=1',{waitUntil:'domcontentloaded'});
      if(response.status()!==200||!await page.locator('.board-post-content').count())continue;
      const body=await page.locator('.board-post-content').first().innerText();
      const tokens=(body.match(/[\p{L}]{7,24}/gu)||[]).slice(0,6);
      const id=new URL(url).pathname.split('/').pop();
      for(const token of tokens.slice(0,3)){
       const search=new URL('/board/search',origin);
       search.searchParams.set('term',token);
       search.searchParams.set('category_id',new URL(category).pathname.split('/').pop());
       const result=await page.goto(search.href,{waitUntil:'domcontentloaded'});
       if(result.status()===200&&await page.locator('[data-category-result="forum:'+id+'"] [data-forum-search-hit]').count()){
        categoryUrl=category;term=token;threadId=id;break;
       }
      }
      if(categoryUrl)break;
     }
     if(categoryUrl)break;
    }
    assert.ok(categoryUrl&&term&&threadId);
   }
   stage='scoped form '+locale;
   await page.goto(categoryUrl,{waitUntil:'domcontentloaded'});
   const form=page.locator('[data-forum-search]');
   const categoryId=new URL(categoryUrl).pathname.split('/').pop();
   assert.equal(await form.locator('[name=category_id]').inputValue(),categoryId);
   await form.locator('[name=term]').fill(term);
   const [result]=await Promise.all([
    page.waitForResponse(r=>r.request().isNavigationRequest()&&new URL(r.url()).pathname==='/board/search'),
    form.locator('[name=term]').press('Enter')
   ]);
   assert.equal(result.status(),200);
   await page.waitForURL(u=>u.pathname==='/board/search'&&u.searchParams.get('category_id')===categoryId);
   assert.ok(result.headers()['cache-control'].includes('no-store'));
   assert.equal(result.headers()['referrer-policy'],'no-referrer');
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   const hit=page.locator('[data-category-result="forum:'+threadId+'"] [data-forum-search-hit]');
   await hit.waitFor({state:'visible'});
   const href=new URL(await hit.getAttribute('href'),origin);
   const id=href.searchParams.get('post');
   assert.equal(href.pathname,'/board/thread/'+threadId);
   assert.ok(id);
   scoped++;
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
   stage='exact keyboard '+locale;
   await hit.focus();
   await Promise.all([page.waitForURL(u=>u.pathname===href.pathname&&u.hash==='#c'+id),page.keyboard.press('Enter')]);
   await page.locator('#c'+id).waitFor({state:'visible'});
   navigations++;
   stage='all forums '+locale;
   await page.goto(origin+'/board',{waitUntil:'domcontentloaded'});
   const all=page.locator('[data-forum-search]');
   assert.equal(await all.locator('[name=category_id]').count(),0);
   await all.locator('[name=term]').fill(term);
   await Promise.all([page.waitForURL(u=>u.pathname==='/board/search'&&!u.searchParams.has('category_id')),all.locator('[name=term]').press('Enter')]);
   await page.locator('[data-forum-search-count]').waitFor();
   allForums++;
  }finally{await ctx.close();}
  const native=await browser.newContext({javaScriptEnabled:false,locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale]});
  try{
   await restrict(native);
   const page=await native.newPage();
   stage='no JS '+locale;
   await page.goto(categoryUrl,{waitUntil:'domcontentloaded'});
   const form=page.locator('[data-forum-search]');
   await form.locator('[name=term]').fill(term);
   await Promise.all([page.waitForURL(u=>u.pathname==='/board/search'),form.locator('button[type=submit]').click()]);
   const hit=page.locator('[data-category-result="forum:'+threadId+'"] [data-forum-search-hit]');
   const id=new URL(await hit.getAttribute('href'),origin).searchParams.get('post');
   await Promise.all([page.waitForURL(u=>u.hash==='#c'+id),hit.click()]);
   await page.locator('#c'+id).waitFor({state:'visible'});
   noJs++;
  }finally{await native.close();}
 }
 console.log(JSON.stringify({layouts,navigations,scoped,allForums,noJs,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
