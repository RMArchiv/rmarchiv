// Read-only live DEV QA. Historical synthetic collection must stay private.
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
 let ownerPath='',detailPath='';
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   if(u.origin!==origin||u.pathname.startsWith('/games/download/'))return r.abort();
   if(m==='GET'||(m==='POST'&&u.pathname==='/login'))return r.continue();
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
  stage='verify exact fixture';assert.equal(await own.count(),1);
  detailPath=new URL(await own.getAttribute('href'),origin).pathname;
  assert.ok(detailPath.startsWith(ownerPath+'/show/'));
  const id=detailPath.split('/').pop();
  assert.equal(id,'15');
  await page.goto(origin+detailPath);
  assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
  assert.ok((await page.locator('main h1').innerText()).includes(title));
  const guest=await browser.newContext();
  try{
   const pg=await guest.newPage();
   stage='private guest';assert.equal((await pg.goto(origin+detailPath)).status(),404);
   await pg.goto(origin+ownerPath);assert.ok(!(await pg.locator('main').innerText()).includes(title));
   const api=await pg.request.get(origin+'/api/v3/lists/'+id);assert.equal(api.status(),404);
   assert.equal(await page.locator('[data-list-visibility-form],[data-collection-share]').count(),0);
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
      const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(result.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
  }
  console.log(JSON.stringify({layouts,audits,fixtureId:id,privateAtEnd:true,readOnly:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
