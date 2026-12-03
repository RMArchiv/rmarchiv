// Real downloads only from explicitly marked QA ZIPs.
const {chromium}=require('playwright');
const fs=require('node:fs');
const crypto=require('node:crypto');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3794;
const fixture={old:5116,recommended:5117,demo:5118,missing:5119,forbidden:5120};
const expected='a3c4815618882047dc0bf7c6630f32dfd65b12d47f1d3b833972e2007f8b9282';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,downloads=0;
 for(const role of ['guest','qa']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},acceptDownloads:true,reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin)return r.abort();
    if(u.pathname.startsWith('/games/download/')&&!new RegExp('^/games/download/'+fixture.recommended+'/[0-9]+$').test(u.pathname))return r.abort();
    return m==='GET'||(role==='qa'&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   if(role==='qa'){
    stage='login';await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   stage=role+' marked fixture';
   assert.equal((await page.goto(origin+'/games/'+game)).status(),200);
   assert.ok((await page.locator('main h1').textContent()).includes('RMArchiv-QA-TEST-570 GAME'));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const section=page.locator('#game-downloads');
   const row=id=>section.locator('[data-release-id="'+id+'"]');
   assert.equal(await section.locator('[data-release-id]').count(),5);
   assert.equal(await section.locator('[data-release-recommended]').getAttribute('data-release-id'),String(fixture.recommended));
   assert.equal(await section.locator('[data-release-id]').first().getAttribute('data-release-id'),String(fixture.recommended));
   for(const id of [fixture.old,fixture.recommended,fixture.demo]){
    assert.equal(await row(id).getAttribute('data-release-state'),'available');
    assert.equal(await row(id).locator('[data-release-download]').count(),1);
   }
   for(const [id,state] of [[fixture.missing,'missing'],[fixture.forbidden,'forbidden']]){
    assert.equal(await row(id).getAttribute('data-release-state'),state);
    assert.equal(await row(id).locator('[data-release-download]').count(),0);
   }
   const link=row(fixture.recommended).locator('[data-release-download]');
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage=role+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.locator('.rm-game-heading a[href="#game-downloads"]').click();
     assert.equal(new URL(page.url()).hash,'#game-downloads');
     assert.ok(await link.isVisible());
     assert.ok(await link.evaluate(e=>e.getBoundingClientRect().height>=44));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     if([320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const a=await page.evaluate(async()=>window.axe.run('#game-downloads',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(a.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
   stage=role+' actual QA download';
   const [download]=await Promise.all([page.waitForEvent('download'),link.click()]);
   const bytes=fs.readFileSync(await download.path());
   assert.equal(crypto.createHash('sha256').update(bytes).digest('hex'),expected);
   downloads++;
   assert.equal((await ctx.request.head(origin+'/games/download/'+fixture.missing+'/'+Math.floor(Date.now()/1000))).status(),404);
   assert.equal((await ctx.request.head(origin+'/games/download/'+fixture.forbidden+'/'+Math.floor(Date.now()/1000))).status(),403);
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,audits,downloads,byteIdentical:true,negativeHeads:4}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
