// DEV-only library test. No removal or non-QA game writes.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3795,edit=origin+'/library/games/'+game;
const note='RMArchiv-QA-TEST-586 🎮 日本語 🧑‍💻 <b>synthetic</b>';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},acceptDownloads:true,reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   if(m==='POST'&&u.pathname==='/library/games/'+game){
    const data=new URLSearchParams(r.request().postData()||'');
    if(data.get('note')===note&&['planned','playing'].includes(data.get('status'))&&data.get('favorite')==='1')return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='marked game';await page.goto(origin+'/games/'+game);
  assert.ok((await page.locator('main h1').innerText()).includes('RMArchiv-QA-TEST-581 VOTE ONLY'));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  assert.equal(await page.locator('[data-library-link]').getAttribute('href'),edit);
  await page.locator('[data-library-link]').click();
  await page.waitForURL(edit);
  const form=page.locator('[data-library-form]');
  assert.ok(await form.isVisible());
  if(!process.argv.includes('--reuse')){
   assert.equal(await form.locator('[name=note]').inputValue(),'');
   for(const status of ['planned','playing']){
    stage='save '+status;
    await form.locator('[name=status]').selectOption(status);
    await form.locator('[name=favorite]').check();
    await form.locator('[name=note]').fill(note);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
    assert.ok(await page.locator('[data-library-saved]').isVisible());
    assert.equal(await form.locator('[name=note]').inputValue(),note);
    assert.equal(await form.locator('[name=status]').inputValue(),status);
   }
  }
  let layouts=0,audits=0;
  for(const path of [edit,origin+'/library']){
   const response=await page.goto(path);
   assert.equal(response.status(),200);
   assert.match(response.headers()['cache-control'],/no-store/);
   assert.match(response.headers()['x-robots-tag'],/noindex/);
   assert.equal(response.headers()['referrer-policy'],'no-referrer');
   assert.equal(await page.locator('link[rel=canonical]').count(),0);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=path.endsWith('/library')?'index':'edit';
     stage+=' '+width+' '+theme;
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     assert.ok(!(await page.locator('main').innerText()).includes('@props('));
     if([320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
  }
  stage='filter';
  const filter=page.locator('[data-library-filter]');
  await filter.locator('[name=status]').selectOption('playing');
  await filter.locator('[name=favorite]').check();
  await filter.locator('[name=q]').fill('RMArchiv-QA-TEST-581 VOTE ONLY');
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),filter.locator('button[type=submit]').click()]);
  assert.equal(await page.locator('[data-library-game="'+game+'"]').count(),1);
  assert.equal(await page.locator('[data-library-note]').innerText(),note);
  assert.equal(await page.locator('[data-library-note] b').count(),0);
  stage='export';
  const [download]=await Promise.all([page.waitForEvent('download'),page.locator('[data-library-export]').click()]);
  const rows=JSON.parse(fs.readFileSync(await download.path(),'utf8'));
  assert.equal(rows.length,1);assert.equal(rows[0].game_id,game);assert.equal(rows[0].status,'playing');assert.equal(rows[0].note,note);assert.equal(rows[0].favorite,true);
  stage='public detail';await page.goto(origin+'/games/'+game);
  assert.ok(!(await page.locator('main').innerText()).includes(note));
  const guest=await browser.newContext();
  try{
   const pg=await guest.newPage();
   await pg.goto(origin+'/library');assert.equal(new URL(pg.url()).pathname,'/login');
   await pg.goto(origin+'/games/'+game);assert.equal(await pg.locator('[data-library-link]').count(),0);
   assert.ok(!(await pg.locator('main').innerText()).includes(note));
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,saveAndUpdate:true,filter:true,export:true,guestDenied:true,publicDetailPrivate:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
