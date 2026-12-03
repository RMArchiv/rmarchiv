// DEV QA: historic combined fixture #3794 and new text-free vote on marked #3795.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3795;
const detail=origin+'/games/'+game;
const historical=origin+'/games/3794';
const oldText='RMArchiv-QA-TEST-580 REVIEW (synthetic)';
const commentText='RMArchiv-QA-TEST-580 COMMENT (synthetic)';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,anchors=0;
 for(const role of ['qa','guest']){
  const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
    if(m==='GET'||(role==='qa'&&m==='POST'&&u.pathname==='/login'))return r.continue();
    if(role==='qa'&&m==='POST'&&u.pathname==='/comment'){
     const data=new URLSearchParams(r.request().postData()||'');
     if(data.get('content_id')===String(game)&&data.get('content_type')==='game'&&data.get('entry_kind')==='review'&&data.get('rating')==='down'&&!data.has('msg'))return r.continue();
    }
    return r.abort();
   });
   const page=await ctx.newPage();
   if(role==='qa'){
    stage='login';
    await page.goto(origin+'/login');
    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   for(const kind of ['historical','pure']){
    stage=role+' '+kind;
    assert.equal((await page.goto(kind==='historical'?historical:detail)).status(),200);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.ok((await page.locator('main h1').innerText()).includes(kind==='historical'?'RMArchiv-QA-TEST-570 GAME':'RMArchiv-QA-TEST-581 VOTE ONLY'));
    if(kind==='pure'&&role==='qa'&&!process.argv.includes('--reuse')){
     assert.ok(await page.locator('[data-reviews-empty]').isVisible());
     assert.ok(await page.locator('[data-discussion-empty]').isVisible());
     const form=page.locator('[data-review-form]');
     assert.equal(await form.locator('textarea,input[name=msg]').count(),0);
     assert.equal(await form.locator('button[name=rating]').count(),2);
     stage='pure vote submit';
     await Promise.all([page.waitForURL(detail+'#game-reviews'),form.locator('button[value=down]').click()]);
    }
    assert.equal(await page.locator('[data-review-up]').getAttribute('data-review-up'),kind==='historical'?'1':'0');
    assert.equal(await page.locator('[data-review-down]').getAttribute('data-review-down'),kind==='historical'?'0':'1');
    assert.equal(await page.locator('#game-reviews [data-game-review]').count(),1);
    assert.equal(await page.locator('#game-reviews .rm-discussion-body').count(),0);
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    if(role==='qa')assert.ok(await page.locator('[data-review-already]').isVisible());
    if(kind==='historical'){
     assert.equal(await page.locator('#game-comments [data-game-comment]').count(),2);
     assert.equal(await page.locator('#game-comments #c966').count(),1);
     assert.equal(await page.locator('#game-reviews #v966').count(),1);
     const comments=await page.locator('#game-comments').innerText();
     const ratings=await page.locator('#game-reviews').innerText();
     for(const msg of [oldText,commentText]){
      assert.equal(comments.split(msg).length-1,1);
      assert.ok(!ratings.includes(msg));
     }
    }else{
     assert.ok(await page.locator('[data-discussion-empty]').isVisible());
     assert.equal(await page.locator('#game-comments [data-game-comment]').count(),0);
    }
    for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+kind+' '+width+' '+theme;
      await page.locator('#rm-theme-footer').selectOption(theme);
      for(const id of ['game-reviews','game-comments']){
       const link=page.locator('.rm-game-section-nav a[href="#'+id+'"]');
       await link.focus();await page.keyboard.press('Enter');
       await page.waitForURL(u=>u.hash==='#'+id);
       await page.waitForFunction(id=>document.activeElement===document.getElementById(id),id);
       anchors++;
      }
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if([320,1440].includes(width)){
       await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       const result=await page.evaluate(async()=>window.axe.run('#game-reviews',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
       assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
      }
      layouts++;
     }
    }
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({layouts,audits,anchors,pureVote:1,historicalComments:2}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
