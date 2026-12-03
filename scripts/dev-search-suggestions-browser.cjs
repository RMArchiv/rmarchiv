// Live DEV search suggestions, guest and authorized QA, read-only apart from login.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const modes=['games','developers','resources','forum','all'];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,parity=0,keyboard=0,login=false;
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),method=r.request().method();
    return u.origin===origin&&(method==='GET'||(role==='qa'&&method==='POST'&&u.pathname==='/login'))?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   if(role==='qa'){
    stage='QA login';
    await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    login=true;
   }
   for(const mode of modes){
    stage=role+' '+mode;
    await page.goto(origin+'/search'+(mode==='all'||mode==='games'?'':'?category='+mode));
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const term='ma';
    const endpoint=origin+'/ac_search_new/'+term+'?category='+mode;
    const response=await ctx.request.get(endpoint);
    assert.equal(response.status(),200);
    assert.ok(response.headers()['cache-control'].includes('no-store'));
    const expected=await response.json();
    assert.ok(expected.length>0&&expected.length<=8);
    assert.equal(new Set(expected.map(x=>x.category+':'+x.id)).size,expected.length);
    if(mode==='all')assert.ok(new Set(expected.map(x=>x.category)).size>=3);
    else assert.ok(expected.every(x=>x.category===mode));
    const input=page.locator(mode==='all'?'#rm-global-term':'#rm-page-term');
    const list=page.locator(mode==='all'?'#rm-global-results':'#rm-page-results');
    await input.fill(term);
    await list.locator('[role=option]').first().waitFor();
    assert.deepEqual(await list.locator('[role=option]').evaluateAll(es=>es.map(e=>e.dataset.suggestionCategory)),expected.map(x=>x.category));
    assert.deepEqual(await list.locator('[role=option] > span').allTextContents(),expected.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
    parity++;
    // Use native focus and keyboard; reopen only after changes close the popup.
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+mode+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      await input.fill('');
      await input.fill(term);
      await list.locator('[role=option]').first().waitFor();
      assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'document overflow');
      const bounds=await list.boundingBox();
      assert.ok(bounds&&bounds.x>=-1&&bounds.x+bounds.width<=width+1,'suggestion overflow');
      assert.equal(await list.locator('[role=option]').count(),expected.length);
      await input.press('ArrowDown');
      assert.ok(await input.getAttribute('aria-activedescendant'));
      await input.press('Escape');
      assert.equal(await input.getAttribute('aria-expanded'),'false');
      layouts++;
     }
    }
    await input.fill('');await input.fill(term);
    await list.locator('[role=option]').first().waitFor();
    await input.press('ArrowDown');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,new URL(expected[0].url,origin).pathname);
    keyboard++;
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,parity,keyboard,login}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
