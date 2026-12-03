// Read-only live recommendations; no archive downloads or external requests.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const fixtures=[{source:1,expected:[1211,345,325,371,1235,1868]},{source:3794,expected:[302,536,768,885,1245,1261]}];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,navigations=0,images=0;
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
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
   for(const f of fixtures){
    stage=role+' source '+f.source;
    assert.equal((await page.goto(origin+'/games/'+f.source)).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const section=page.locator('#game-related');
    const ids=await section.locator('[data-related-id]').evaluateAll(es=>es.map(e=>Number(e.dataset.relatedId)));
    if(role==='guest')assert.deepEqual(ids,f.expected);
    assert.ok(ids.length>0&&ids.length<=6&&!ids.includes(f.source)&&new Set(ids).size===ids.length);
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+f.source+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.locator('.rm-game-section-nav a[href="#game-related"]').click();
      assert.equal(new URL(page.url()).hash,'#game-related');
      assert.ok(await section.locator('h3 a').first().isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(await section.locator('h3 a').first().evaluate(e=>e.getBoundingClientRect().height>=44));
      if([320,1440].includes(width)){
       await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       const result=await page.evaluate(async()=>window.axe.run('#game-related',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
       assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
      }
      layouts++;
     }
    }
    const first=section.locator('h3 a').first();
    const media=section.locator('img').first();
    if(await media.count()){
     await media.scrollIntoViewIfNeeded();
     await page.waitForFunction(()=>{const img=document.querySelector('#game-related img');return img?.complete&&img.naturalWidth>0;});
     images++;
    }
    const href=await first.getAttribute('href');
    await first.focus();await Promise.all([page.waitForURL(href),page.keyboard.press('Enter')]);
    assert.ok(await page.locator('main h1').isVisible());navigations++;
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,audits,navigations,images}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
