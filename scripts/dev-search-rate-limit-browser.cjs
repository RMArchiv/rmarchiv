// Actual DEV search with an authorized QA login and a browser-local 429 simulation.
// Never exhaust the live quota or emit credentials, cookies, names or response bodies.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;
 try{
  const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
  browser=await chromium.launch();
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return ['GET','HEAD'].includes(m)||(m==='POST'&&['/login','/search'].includes(u.pathname))?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   page.setDefaultTimeout(15000);
   stage='QA login';
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   stage='QA actual result';
   const result=await page.goto(origin+'/search?term=maker&category=resources',{waitUntil:'domcontentloaded'});
   assert.equal(result.status(),200);
   assert.equal(result.headers()['x-ratelimit-limit'],'120');
   assert.ok(result.headers()['cache-control'].includes('no-store'));
   assert.equal(result.headers()['referrer-policy'],'no-referrer');
   assert.equal(result.headers()['x-robots-tag'],'noindex, nofollow');
   assert.equal(await page.locator('link[rel=canonical],meta[property="og:url"]').count(),0);
   const form=page.locator('[data-rm-page-search]');
   const input=form.locator('input[name=term]');
   const list=form.locator('[role=listbox]');
   const status=form.locator('[data-rm-search-status]');
   await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   let layouts=0;
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage='QA layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.ok(await input.isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    layouts++;
   }
   stage='QA actual suggestions';
   await input.focus();
   await input.fill('');
   const [suggestions]=await Promise.all([
    page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')==='maker'),
    input.fill('maker')
   ]);
   assert.equal(suggestions.status(),200);
   assert.equal(suggestions.headers()['x-ratelimit-limit'],'240');
   assert.ok(suggestions.headers()['cache-control'].includes('no-store'));
   assert.ok((await suggestions.json()).length>0);
   await list.locator('[role=option]').first().waitFor();
   stage='QA simulated suggestion throttling';
   await page.route('**/ac_search_new?*',r=>r.fulfill({status:429,contentType:'application/json',headers:{'Retry-After':'60','Cache-Control':'private, no-store'},body:'{"message":"Too Many Requests"}'}));
   await input.fill('');
   await input.fill('maker');
   await page.waitForFunction(()=>{const f=document.querySelector('[data-rm-page-search]');return f.querySelector('[data-rm-search-status]').textContent===f.dataset.unavailable;});
   assert.equal(await list.isVisible(),false);
   assert.equal(await input.getAttribute('aria-expanded'),'false');
   assert.equal(await status.textContent(),await form.getAttribute('data-unavailable'));
   stage='QA normal submit after simulated 429';
   const [navigation]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
   assert.equal(navigation.status(),200);
   assert.equal(navigation.headers()['x-ratelimit-limit'],'120');
   assert.ok(await page.locator('[data-search-count]').isVisible());
   assert.equal(await page.locator('#rm-page-term').inputValue(),'maker');
   console.log(JSON.stringify({qaLogin:1,layouts,actualSuggestion:1,simulated429:1,normalSubmit:1,contentWrites:0}));
  }finally{await ctx.close();}
 }catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
