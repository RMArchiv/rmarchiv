// Read-only game share metadata and clipboard checks. Never open external links.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,copies=0,images=0;
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},permissions:['clipboard-read','clipboard-write'],reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&(m==='GET'||(role==='qa'&&m==='POST'&&u.pathname==='/login'))?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   if(role==='qa'){
    stage='login';await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   for(const game of [1,3794]){
    stage=role+' game '+game;
    const canonical=origin+'/games/'+game;
    const response=await page.goto(canonical+'?qa_share=fixture-only');
    assert.equal(response.status(),200);
    assert.equal(response.headers()['x-robots-tag'],'noindex, nofollow');
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    for(const [selector,attr] of [['link[rel=canonical]','href'],['meta[property="og:url"]','content'],['[data-share-url]','value']]){
     assert.equal(await page.locator(selector).count(),1);
     assert.equal(await page.locator(selector).getAttribute(attr),canonical);
    }
    const image=await page.locator('meta[property="og:image"]').getAttribute('content');
    assert.equal(image,canonical+'/screenshot/preview/1/480');
    assert.equal(await page.locator('meta[name="twitter:image"]').getAttribute('content'),image);
    const img=await page.evaluate(async url=>{const r=await fetch(url);return [r.status,r.headers.get('content-type'),(await r.blob()).size];},image);
    assert.equal(img[0],200);assert.equal(img[1],'image/jpeg');assert.ok(img[2]>0);images++;
    const links=page.locator('[data-historical-link]');
    if(game===1)assert.ok(await links.count()>0);
    else assert.ok(await page.locator('[data-historical-empty]').isVisible());
    for(const link of await links.all()){
     assert.match(await link.getAttribute('href'),/^https?:\/\//i);
     assert.equal(await link.getAttribute('rel'),'noopener noreferrer');
     assert.equal(await link.getAttribute('referrerpolicy'),'no-referrer');
     assert.equal(await link.getAttribute('target'),'_blank');
    }
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+game+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      for(const id of ['game-links','game-share']){
       const link=page.locator('.rm-game-section-nav a[href="#'+id+'"]');
       await link.focus();await page.keyboard.press('Enter');
       await page.waitForURL(u=>u.hash==='#'+id);
       await page.waitForFunction(id=>document.activeElement===document.getElementById(id),id);
      }
      const copy=page.locator('[data-share-copy]');
      assert.ok(await copy.isVisible());
      await copy.focus();await page.keyboard.press('Enter');
      await page.waitForFunction(()=>document.querySelector('[data-share-status]').textContent===document.querySelector('[data-game-share]').dataset.copySuccess);
      assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),canonical);
      copies++;
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if([320,1440].includes(width)){
       await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       for(const selector of ['#game-links','#game-share']){
        const a=await page.evaluate(async s=>window.axe.run(s,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}),selector);
        assert.deepEqual(a.violations.map(v=>v.id),[]);audits++;
       }
      }
      layouts++;
     }
    }
   }
  }finally{await ctx.close();}
 }
 stage='no JS';
 const nojs=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:900}});
 await nojs.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
 const page=await nojs.newPage();await page.goto(origin+'/games/1?qa_share=fixture-only#game-share');
 assert.equal(await page.locator('[data-share-url]').inputValue(),origin+'/games/1');
 assert.ok(await page.locator('[data-share-url]').isVisible());
 assert.ok(!(await page.locator('[data-share-copy]').isVisible()));
 await nojs.close();
 console.log(JSON.stringify({layouts,audits,copies,images,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
