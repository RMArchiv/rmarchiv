// Read-only live detail/history navigation; QA login is the only allowed POST.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const fixtures=[{game:1,history:[1376,1375,1374]},{game:3794,history:[7728,7727]}];
const anchors=['overview','downloads','description','contributions','compatibility','related','history','comments'];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,historyJourneys=0,anchorChecks=0;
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
    stage=role+' game '+f.game;
    assert.equal((await page.goto(origin+'/games/'+f.game)).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.deepEqual(await page.locator('[data-history-preview]').evaluateAll(es=>es.map(e=>Number(e.dataset.historyPreview))),f.history);
    assert.equal(await page.locator('[data-compatibility-status="unknown"]').count(),3);
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+f.game+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      for(const name of anchors){
       const id='game-'+name;
       stage=role+' '+f.game+' '+width+' '+theme+' '+id;
       const link=page.locator('.rm-game-section-nav a[href="#'+id+'"]');
       assert.equal(await page.locator('#'+id).count(),1);
       await link.focus();await page.keyboard.press('Enter');
       await page.waitForURL(url=>url.hash==='#'+id);
       await page.waitForFunction(id=>document.activeElement===document.getElementById(id),id);
       anchorChecks++;
      }
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if([320,1440].includes(width)){
       await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       for(const selector of ['#game-history','#game-compatibility']){
        const a=await page.evaluate(async s=>window.axe.run(s,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}),selector);
        assert.deepEqual(a.violations.map(v=>v.id),[]);audits++;
       }
      }
      layouts++;
     }
    }
    const link=page.locator('[data-full-history]');
    const href=await link.getAttribute('href');
    await link.focus();await Promise.all([page.waitForURL(href),page.keyboard.press('Enter')]);
    assert.deepEqual(await page.locator('[data-history-entry]').evaluateAll(es=>es.slice(0,3).map(e=>Number(e.dataset.historyEntry))),f.history);
    assert.ok(await page.locator('a[href="'+origin+'/games/'+f.game+'"]').count());
    historyJourneys++;
   }
   stage=role+' empty';
   await page.goto(origin+'/games/13#game-history');
   assert.ok(await page.locator('[data-history-empty]').isVisible());
   assert.equal(await page.locator('[data-history-preview]').count(),0);
   await page.locator('[data-full-history]').click();
   await page.waitForURL(origin+'/history/game/13');
   assert.equal(await page.locator('[data-history-entry]').count(),0);
  }finally{await ctx.close();}
 }
 stage='no JS';
 const nojs=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:900}});
 await nojs.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
 const page=await nojs.newPage();await page.goto(origin+'/games/1');
 const href=await page.locator('[data-full-history]').getAttribute('href');
 assert.equal(href,origin+'/history/game/1');
 assert.equal((await nojs.request.get(href)).status(),200);
 await nojs.close();
 console.log(JSON.stringify({layouts,audits,historyJourneys,anchorChecks,emptyRoles:2,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
