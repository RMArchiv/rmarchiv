// DEV-only: add and sort the two existing synthetic games in marked private list #15.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',id=15,games=[3794,3795];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   if(m==='POST'&&games.some(g=>u.pathname==='/lists/'+id+'/add_game/'+g))return r.continue();
   if(m==='POST'&&games.some(g=>u.pathname==='/lists/'+id+'/move/'+g)){
    const d=new URLSearchParams(r.request().postData()||'');
    if(['up','down'].includes(d.get('direction'))&&/^[a-f0-9]{64}$/.test(d.get('revision')))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture';await page.goto(origin+'/lists/'+id+'/edit');
  assert.equal(await page.locator('[name=title]').inputValue(),'RMArchiv-QA-TEST-589 COLLECTION (synthetic)');
  const detail=new URL(await page.locator('[data-collection-edit] a[href*="/show/"]').first().getAttribute('href'),origin).pathname;
  assert.ok(detail.endsWith('/show/'+id));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  await page.goto(origin+detail);
  assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
  const ids=async()=>page.locator('.rm-user-list-games [data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
  if(!process.argv.includes('--reuse')){
   assert.deepEqual(await ids(),[]);
   for(const game of games){
    stage='add '+game;await page.goto(origin+'/games/'+game);
    assert.ok((await page.locator('main h1').innerText()).includes(game===3794?'RMArchiv-QA-TEST-570 GAME':'RMArchiv-QA-TEST-581 VOTE ONLY'));
    // Submit the existing page's owner-list form, not a crafted mutation.
    const add=page.locator('form[action="'+origin+'/lists/'+id+'/add_game/'+game+'"]');
    assert.equal(await add.count(),1);
    for(let i=0;i<2;i++){
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),add.evaluate(f=>f.requestSubmit())]);
     await page.goto(origin+'/games/'+game);
    }
   }
  }
  stage='sort';await page.goto(origin+detail);assert.deepEqual(await ids(),games);
  const move=page.locator('[data-catalog-game="3795"] [data-collection-move="up"]');
  await move.focus();
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.keyboard.press('Enter')]);
  assert.deepEqual(await ids(),[3795,3794]);assert.ok(await page.locator('[data-collection-order-saved]').isVisible());
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-catalog-game="3795"] [data-collection-move="down"]').click()]);
  assert.deepEqual(await ids(),games);
  let layouts=0,audits=0;
  for(const width of [320,390,768,1024,1440]){
   for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    assert.deepEqual(await ids(),games);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    if([320,1440].includes(width)){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const result=await page.evaluate(async()=>window.axe.run('.rm-user-list-games',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
     assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
    }
    layouts++;
   }
  }
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();assert.equal((await pg.goto(origin+detail)).status(),404);
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,orderRestored:true,guestDenied:true,uniqueGames:2}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
