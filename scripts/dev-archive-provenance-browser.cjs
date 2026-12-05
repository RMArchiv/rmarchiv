// Read-only live DEV acceptance. No provenance POST, archive download or fixture mutation.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',path='/preservation/games/3795';
const labels={de:'Archivstatus',en:'Archive status',es:'Estado del archivo'};
const rows=[];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   stage='detail '+locale;
   await page.goto(origin+'/games/3795',{waitUntil:'domcontentloaded'});
   assert.match(await page.locator('main h1').innerText(),/RMArchiv-QA-TEST/);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const link=page.locator('[data-preservation-link]');
   assert.equal(await link.count(),1);
   const [statusResponse]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),link.click()]);
   for(const surface of ['status','sources','form']){
    stage=locale+' '+surface;
    const target=path+({status:'',sources:'/sources',form:'/sources/create'}[surface]);
    const response=surface==='status'?statusResponse:await page.goto(origin+target,{waitUntil:'domcontentloaded'});
    assert.equal(new URL(page.url()).pathname,target);
    assert.equal(response.status(),200);
    assert.match(response.headers()['cache-control'],/no-store/);
    assert.match(response.headers()['x-robots-tag'],/noindex/);
    assert.equal(response.headers()['referrer-policy'],'no-referrer');
    assert.equal(await page.locator('link[rel=canonical]').count(),0);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    const root=page.locator({status:'[data-archive-status]',sources:'[data-archive-sources]',form:'[data-archive-source-form]'}[surface]);
    assert.ok(await root.isVisible());
    if(surface==='status'){
     const criteria=await root.locator('[data-archive-criterion]').evaluateAll(es=>es.map(e=>({key:e.dataset.archiveCriterion,state:e.dataset.state})));
     assert.deepEqual(criteria.map(x=>x.key),['original','description','screenshots','developers','release_date','integrity','sources','versions']);
     assert.ok(criteria.every(x=>['fulfilled','missing','unknown','not_applicable'].includes(x.state)));
     assert.equal((await root.locator('[data-archive-score]').innerText()).trim(),criteria.filter(x=>x.state==='fulfilled').length+' / '+criteria.filter(x=>x.state!=='not_applicable').length);
     assert.match(await root.locator('[data-archive-available]').innerText(),/^\d+$/);
     assert.ok(Number.isFinite(Date.parse(await root.locator('time[datetime]').first().getAttribute('datetime'))));
     assert.ok(await root.locator('[data-archive-fixity]').isVisible());
     assert.equal(await root.locator('[data-provenance-link]').count(),1);
    }else if(surface==='sources'){
     assert.equal(await root.locator('[data-source-create]').count(),1);
     assert.ok(await root.locator('[data-source-empty]').isVisible()||await root.locator('[data-archive-source]').count()>0);
    }else{
     await root.locator('#source-kind').selectOption('original_file');
     await root.locator('#source-label').fill('RMArchiv-QA-TEST-608 unsent');
     await root.locator('#source-evidence').fill('Synthetic draft only');
     assert.equal(await root.locator('#source-label').inputValue(),'RMArchiv-QA-TEST-608 unsent');
     assert.equal(await root.locator('form input[name=_token]').count(),1);
    }
    await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
    for(const [device,width,height] of [['desktop',1440,900],['mobile',390,844]]){
     for(const theme of ['classic','modern']){
      stage=[locale,surface,device,theme].join(' ');
      await page.setViewportSize({width,height});
      await page.locator('#rm-theme-footer').selectOption(theme);
      await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await root.isVisible());
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(!(await root.innerText()).includes('@props('));
      assert.ok(!(await root.innerText()).includes('preservation.original_binding_'));
      const audit=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
      assert.deepEqual(audit.violations.map(v=>v.id),[]);
      rows.push({locale,surface,device,theme,result:'PASS',axe:'PASS'});
     }
    }
   }
  }finally{await ctx.close();}
 }
 stage='guest';
 const guest=await browser.newContext({serviceWorkers:'block',acceptDownloads:false});
 try{
  await guest.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
  const pg=await guest.newPage();
  for(const p of [path,path+'/sources',path+'/sources/create']){
   await pg.goto(origin+p,{waitUntil:'domcontentloaded'});
   assert.equal(new URL(pg.url()).pathname,'/login');
  }
 }finally{await guest.close();}
 assert.equal(rows.length,36);
 console.log(JSON.stringify({rows,guestDenied:true,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);console.log(JSON.stringify({rows}));process.exitCode=1;}finally{if(browser)await browser.close();}})();
