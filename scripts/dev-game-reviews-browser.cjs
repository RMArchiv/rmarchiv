// DEV QA: write only to explicitly marked game #3794, never delete live records.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3794;
const detail=origin+'/games/'+game;
const reviewText='RMArchiv-QA-TEST-580 REVIEW (synthetic)';
const commentText='RMArchiv-QA-TEST-580 COMMENT (synthetic)';
let stage='setup', expectedComment=commentText;
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   if(m==='POST'&&u.pathname==='/comment'){
    const data=new URLSearchParams(r.request().postData()||'');

    if(data.get('content_id')===String(game)&&data.get('content_type')==='game'&&
       ((data.get('entry_kind')==='review'&&data.get('rating')==='up'&&data.get('msg')===reviewText)||
        (data.get('entry_kind')==='comment'&&data.get('rating')==='neut'&&data.get('msg')?.trim()===expectedComment)))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();

  stage='login';
  await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='marked fixture';
  await page.goto(detail);
  assert.ok((await page.locator('main h1').textContent()).includes('RMArchiv-QA-TEST-570 GAME'));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  if(!process.argv.includes('--reuse')&&!process.argv.includes('--resume-comment')){
   assert.ok(await page.locator('[data-reviews-empty]').isVisible());
   assert.ok(await page.locator('[data-discussion-empty]').isVisible());
   const form=page.locator('[data-review-form]');
   await form.locator('[value=up]').check();
   await form.locator('#rm-review-text').fill(reviewText);
   stage='submit review';
   await Promise.all([page.waitForURL(detail+'#game-reviews'),form.locator('button[type=submit]').click()]);
   assert.equal(await page.locator('[data-review-up]').getAttribute('data-review-up'),'1');
   assert.ok(await page.locator('[data-review-already]').isVisible());
   assert.equal(await page.locator('#game-reviews [data-game-review]').count(),1);
  }
  if(!process.argv.includes('--reuse')){
   stage='submit comment';
   assert.equal(await page.locator('#game-reviews [data-game-review]').count(),1);
   assert.ok((await page.locator('#game-reviews').innerText()).includes(reviewText));
   assert.ok(await page.locator('[data-discussion-empty]').isVisible());
   await page.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
   await page.evaluate(text=>window.rmarchivEditors.msg.setData(text),commentText);
   expectedComment=(await page.evaluate(()=>window.rmarchivEditors.msg.getData())).trim();
   assert.equal(expectedComment.replace(/\\([()_-])/g,'$1'),commentText);
   const commentForm=page.locator('#game-comments form:has(#msg)');
   assert.ok(await commentForm.evaluate(f=>f.checkValidity() && !!f.querySelector('#rm-comment-submit')));
   await Promise.all([page.waitForURL(detail+'#game-comments'),commentForm.locator('#rm-comment-submit').click()]);
  }
  let layouts=0,audits=0,anchors=0;
  for(const role of ['qa','guest']){
   const c=role==='qa'?ctx:await browser.newContext({locale:'de-DE',reducedMotion:'reduce'});
   if(role==='guest')await c.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'&&!new URL(r.request().url()).pathname.startsWith('/games/download/')?r.continue():r.abort());
   const pg=role==='qa'?page:await c.newPage();
   try{
    await pg.goto(detail);
    if(await pg.locator('#cookies .cookies-close').isVisible())await pg.locator('#cookies .cookies-close').click();
    assert.equal(await pg.locator('[data-review-up]').getAttribute('data-review-up'),'1');
    assert.equal(await pg.locator('[data-review-down]').getAttribute('data-review-down'),'0');
    assert.equal(await pg.locator('#game-reviews [data-game-review]').count(),1);
    assert.equal(await pg.locator('#game-comments [data-game-comment]').count(),1);
    assert.ok((await pg.locator('#game-reviews').innerText()).includes(reviewText));
    assert.ok((await pg.locator('#game-comments').innerText()).includes(commentText));
    assert.ok(!(await pg.locator('#game-comments').innerText()).includes(reviewText));
    assert.ok(!(await pg.locator('#game-reviews').innerText()).includes(commentText));
    assert.equal(await pg.locator('[data-review-form]').count(),0);
    if(role==='qa')assert.ok(await pg.locator('[data-review-already]').isVisible());
    const reviewId=await pg.locator('[data-game-review]').getAttribute('id');
    const commentId=await pg.locator('[data-game-comment]').getAttribute('id');
    assert.match(reviewId,/^c\d+$/);assert.match(commentId,/^c\d+$/);
    for(const width of [320,390,768,1024,1440]){
     await pg.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+width+' '+theme;
      await pg.locator('#rm-theme-footer').selectOption(theme);
      for(const id of ['game-reviews','game-comments']){
       const link=pg.locator('.rm-game-section-nav a[href="#'+id+'"]');
       await link.focus();await pg.keyboard.press('Enter');
       await pg.waitForURL(u=>u.hash==='#'+id);
       await pg.waitForFunction(id=>document.activeElement===document.getElementById(id),id);
       anchors++;
      }
      assert.ok(await pg.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      if([320,1440].includes(width)){
       await pg.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       const result=await pg.evaluate(async()=>window.axe.run('#game-reviews',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
       assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
      }
      layouts++;
     }
    }
    await pg.goto(detail+'#'+reviewId);assert.ok(await pg.locator('#'+reviewId).isVisible());
    await pg.goto(detail+'#'+commentId);assert.ok(await pg.locator('#'+commentId).isVisible());
   }finally{if(role==='guest')await c.close();}
  }
  console.log(JSON.stringify({layouts,audits,anchors,review:1,comment:1,up:1,down:0}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
