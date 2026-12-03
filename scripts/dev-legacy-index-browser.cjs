// Real DEV UI mutation, restricted to the marked game and a marked synthetic team.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const game=3794;
const editPath='/games/'+game+'/edit';
const writePaths=['/login','/games/'+game,'/games/'+game+'/developer'];
const title='RMArchiv-QA-TEST-570 GAME (synthetic)';
const changed=title+' RMQACatalogRevision573';
const team='RMArchiv-QA-TEST-573 TEAM (synthetic)';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 const guest=await browser.newContext();
 let layouts=0;
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   return u.origin===origin&&(m==='GET'||(m==='POST'&&writePaths.includes(u.pathname)))?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='QA login';
  await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture precondition';
  assert.equal((await page.goto(origin+editPath)).status(),200);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  assert.equal(await page.locator('#title').inputValue(),title);
  const api=async(term,category)=>{
   const response=await guest.request.get(origin+'/ac_search_new/'+encodeURIComponent(term)+'?category='+category);
   assert.equal(response.status(),200);return response.json();
  };
  assert.deepEqual(await api(team,'developers'),[]);
  const layout=async()=>{
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));layouts++;
    }
   }
  };
  const editorReady=()=>page.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
  const save=async value=>{
   await editorReady();
   await page.locator('#title').fill(value);
   const form=page.locator('form[action="'+origin+'/games/'+game+'"]');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('input[type=submit]').click()]);
   assert.equal(new URL(page.url()).pathname,editPath);
   assert.equal(await page.locator('#title').inputValue(),value);
   assert.equal(await page.locator('main [data-state=error]').count(),0);
  };
  stage='edit layout';
  await editorReady();await layout();
  stage='save marked title';
  await save(changed);
  const updated=await api('RMQACatalogRevision573','games');
  assert.equal(updated.length,1);assert.equal(Number(updated[0].id),game);assert.equal(updated[0].title,changed);
  assert.equal((await page.goto(origin+'/search/relevance/asc/RMQACatalogRevision573')).status(),200);
  assert.ok(await page.locator('[data-catalog-game]').filter({hasText:changed}).count());
  await layout();
  stage='restore marked title';
  await page.goto(origin+editPath);await save(title);
  assert.deepEqual(await api('RMQACatalogRevision573','games'),[]);
  assert.ok((await api(title,'games')).some(r=>Number(r.id)===game&&r.title===title));
  stage='create marked developer';
  const devForm=page.locator('form[action="'+origin+'/games/'+game+'/developer"]');
  assert.equal(await devForm.count(),1);
  await devForm.locator('[name=developer]').fill(team);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),devForm.locator('button[type=submit]').click()]);
  assert.equal(new URL(page.url()).pathname,editPath);
  assert.ok(await page.locator('.rm-edit-relation-list').filter({hasText:team}).count());
  const developers=await api(team,'developers');
  assert.equal(developers.length,1);assert.equal(developers[0].title,team);
  const devId=Number(developers[0].id);
  assert.ok(Number.isSafeInteger(devId)&&devId>0);
  assert.ok((await api(team,'games')).some(r=>Number(r.id)===game));
  assert.equal((await page.goto(origin+'/developer/'+devId)).status(),200);
  assert.ok((await page.locator('main').textContent()).includes(team));
  await layout();
  console.log(JSON.stringify({layouts,game,developer:devId,titleRestored:true,gameSearchFresh:true,developerSearchFresh:true}));
 }finally{await ctx.close();await guest.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
