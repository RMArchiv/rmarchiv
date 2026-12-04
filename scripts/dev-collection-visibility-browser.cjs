// DEV QA: create and change visibility only for an explicitly marked collection.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const title='RMArchiv-QA-TEST-589 COLLECTION (synthetic)';
const description='RMArchiv-QA-TEST-589 synthetic collection description';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 let ownerPath='',detailPath='',visibilityPath='';
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
   if(m==='POST'&&u.pathname==='/lists/create'){
    const body=r.request().postData()||'';
    if(body.includes(title)&&body.includes(description)&&body.includes('private'))return r.continue();
   }
   if(m==='POST'&&visibilityPath&&u.pathname===visibilityPath){
    const d=new URLSearchParams(r.request().postData()||'');
    if(d.get('visibility')==='private'||(d.get('visibility')==='public'&&d.get('confirm')==='1'))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='owner link';await page.goto(origin+'/lists/create');
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const link=page.locator('a[href*="/lists/"]').filter({hasText:/Benutzerlisten|Listen|User lists/i});
  const candidates=await page.locator('a[href]').evaluateAll(es=>es.map(e=>e.getAttribute('href')).filter(x=>/\/lists\/\d+$/.test(x||'')));
  assert.ok(candidates.length>0);
  ownerPath=new URL(candidates[0],origin).pathname;
  stage='before create';await page.goto(origin+ownerPath);
  const own=page.locator('a').filter({hasText:title});
  if(!process.argv.includes('--reuse')){
   assert.equal(await own.count(),0);
   stage='create';await page.goto(origin+'/lists/create');
   assert.equal(await page.locator('#list-visibility').inputValue(),'private');
   await page.locator('[name=title]').fill(title);
   await page.waitForFunction(()=>window.rmarchivEditors?.desc && document.querySelector('#desc')?.dataset.editorInitialized==='ready');
   await page.evaluate(text=>window.rmarchivEditors.desc.setData(text),description);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form.rm-editorial-form button[type=submit]').click()]);
   await page.goto(origin+ownerPath);
  }
  stage='verify exact fixture';assert.equal(await own.count(),1);
  detailPath=new URL(await own.getAttribute('href'),origin).pathname;
  assert.ok(detailPath.startsWith(ownerPath+'/show/'));
  const id=detailPath.split('/').pop();
  visibilityPath='/lists/'+id+'/visibility';
  await page.goto(origin+detailPath);
  assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
  assert.ok((await page.locator('main h1').innerText()).includes(title));
  const guest=await browser.newContext();
  try{
   const pg=await guest.newPage();
   stage='private guest';assert.equal((await pg.goto(origin+detailPath)).status(),404);
   await pg.goto(origin+ownerPath);assert.ok(!(await pg.locator('main').innerText()).includes(title));
   const api=await pg.request.get(origin+'/api/v3/lists/'+id);assert.equal(api.status(),404);
   stage='publish';if(!process.argv.includes('--reuse')||process.argv.includes('--share')){
    const form=page.locator('[data-list-visibility-form]');
    await form.locator('[name=confirm]').check();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
    try{
    assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'public');
    assert.equal((await pg.goto(origin+detailPath)).status(),200);
    assert.ok((await pg.locator('main').innerText()).includes(title));
    stage='public share';
    const share=pg.locator('[data-collection-share]');
    assert.equal(await share.locator('[data-share-url]').inputValue(),origin+detailPath);
    await guest.grantPermissions(['clipboard-read','clipboard-write'],{origin});
    let shareLayouts=0;
    for(const width of [320,390,768,1024,1440]){
     for(const theme of ['classic','modern']){
      await pg.setViewportSize({width,height:900});
      await pg.locator('#rm-theme-footer').selectOption(theme);
      assert.ok(await pg.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      await share.locator('[data-share-copy]').click();
      assert.equal(await pg.evaluate(()=>navigator.clipboard.readText()),origin+detailPath);
      shareLayouts++;
     }
    }
    const nojs=await browser.newContext({javaScriptEnabled:false});
    try{
     const plain=await nojs.newPage();
     assert.equal((await plain.goto(origin+detailPath)).status(),200);
     assert.equal(await plain.locator('[data-share-url]').inputValue(),origin+detailPath);
     assert.ok(await plain.locator('[data-share-copy]').isHidden());
    }finally{await nojs.close();}
    console.log(JSON.stringify({shareLayouts,clipboard:true,nojs:true}));
    }finally{
     await page.goto(origin+detailPath);
     if(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility')==='public'){
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
     }
     assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
    }
    stage='revoke';
    assert.equal((await pg.goto(origin+detailPath)).status(),404);
    assert.equal(await page.locator('[data-collection-share]').count(),0);
   }
  }finally{await guest.close();}
  let layouts=0,audits=0;
  for(const path of [detailPath,ownerPath,'/lists/create']){
   await page.goto(origin+path);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage='layout '+width+' '+theme;
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     assert.ok(!(await page.locator('main').innerText()).includes('@props('));
     if(path===detailPath&&[320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const result=await page.evaluate(async()=>window.axe.run('[data-list-visibility-form]',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
  }
  console.log(JSON.stringify({layouts,audits,fixtureId:id,privateAtEnd:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
