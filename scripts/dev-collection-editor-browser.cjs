// DEV-only: edit exactly the existing marked private collection #15.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',id=15,path='/lists/15/edit';
const title='RMArchiv-QA-TEST-589 COLLECTION (synthetic)';
const changed=title+' EDITED 🎮 𐐷 é';
const description='RMArchiv-QA-TEST-589 synthetic collection description';
const updated='RMArchiv-QA-TEST-590 **synthetic** edited description 👩‍💻 𠮷 é';
const invalidTitle='RMArchiv-QA-TEST-591 INVALID CREATE 🎮';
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
   if(m==='POST'&&u.pathname===path){
    const d=new URLSearchParams(r.request().postData()||'');
    if([title,changed].includes(d.get('title'))&&d.get('desc')?.startsWith('RMArchiv-QA-TEST-')&&/^RMArchiv-QA-TEST-(589|590) /.test(d.get('desc'))&&/^[a-f0-9]{64}$/.test(d.get('revision')))return r.continue();
   }
   if(m==='POST'&&u.pathname==='/lists/create'){
    // Only the marked invalid draft with empty description may be submitted.
    const d=r.request().postData()||'';
    if(d.includes('name="title"\r\n\r\n'+invalidTitle+'\r\n')&&d.includes('name="desc"\r\n\r\n\r\n--')&&d.includes('name="visibility"\r\n\r\nprivate\r\n'))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture';await page.goto(origin+path);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  assert.equal(await page.locator('[name=title]').inputValue(),title);
  const form=page.locator('[data-collection-edit-form]');
  const detail=new URL(await page.locator('[data-collection-edit] a[href*="/show/"]').first().getAttribute('href'),origin).pathname;
  assert.ok(detail.endsWith('/show/'+id));
  async function editorReady(){await page.waitForFunction(()=>window.rmarchivEditors?.desc&&document.querySelector('#desc')?.dataset.editorInitialized==='ready');}
  await editorReady();
  assert.equal((await page.evaluate(()=>window.rmarchivEditors.desc.getData())).trim(),description);
  const revision=await form.locator('[name=revision]').inputValue();
  async function save(t,d){
   await page.locator('[name=title]').fill(t);
   await page.evaluate(v=>window.rmarchivEditors.desc.setData(v),d);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
   assert.equal(new URL(page.url()).pathname,detail);
   assert.ok(await page.locator('[data-collection-saved]').isVisible());
   assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
  }
  stage='update';await save(changed,updated);
  assert.ok((await page.locator('main h1').innerText()).includes(changed));
  assert.ok(await page.locator('main strong').filter({hasText:'synthetic'}).isVisible());
  assert.ok((await page.locator('main').innerText()).includes('👩‍💻 𠮷 é'));
  stage='reopen';await page.locator('[data-collection-edit-link]').click();await editorReady();
  assert.notEqual(await form.locator('[name=revision]').inputValue(),revision);
  assert.equal(await page.locator('[name=title]').inputValue(),changed);
  assert.equal((await page.evaluate(()=>window.rmarchivEditors.desc.getData())).trim(),updated);
  stage='restore';await save(title,description);
  let layouts=0,audits=0;
  for(const url of [origin+detail,origin+path]){
   const response=await page.goto(url);assert.equal(response.status(),200);
   assert.match(response.headers()['cache-control'],/no-store/);
   assert.equal(await page.locator('link[rel=canonical]').count(),0);
   if(url.endsWith(path))await editorReady();
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage='layout '+width+' '+theme;
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     assert.ok(!(await page.locator('main').innerText()).includes('@props('));
     if(url.endsWith(path)&&[320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const result=await page.evaluate(async()=>window.axe.run('[data-collection-edit-form]',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
  }
  let invalidCreates=0;
  for(const theme of ['classic','modern']){
   stage='create validation '+theme;
   assert.equal((await page.goto(origin+'/lists/create')).status(),200);
   await editorReady();
   await page.locator('#rm-theme-footer').selectOption(theme);
   assert.equal(await page.locator('#list-visibility').inputValue(),'private');
   await page.locator('#title').fill(invalidTitle);
   await page.evaluate(()=>window.rmarchivEditors.desc.setData(''));
   const [invalid]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form[action="'+origin+'/lists/create"] button[type=submit]').click()]);
   assert.equal(invalid.status(),422);
   assert.equal(await page.locator('#title').inputValue(),invalidTitle);
   assert.ok(await page.locator('#desc-error').isVisible());
   assert.ok(await page.locator('main [role=alert]').first().isVisible());
   await editorReady();
   invalidCreates++;
   for(const width of [320,390,768,1024,1440]){
    stage='create error layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    layouts++;
   }
   await page.goto(origin+'/lists/create');
   assert.equal(await page.locator('#title').inputValue(),'');
  }
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();await pg.goto(origin+path);assert.equal(new URL(pg.url()).pathname,'/login');
   assert.equal((await pg.goto(origin+detail)).status(),404);
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,invalidCreates,updatedAndRestored:true,privateAtEnd:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
