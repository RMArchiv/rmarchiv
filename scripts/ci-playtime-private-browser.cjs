'use strict';
// Private manual-time form and overview: disposable HTTPS CI fixture only.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {X509Certificate,createHash}=require('node:crypto');
const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)throw new Error('Disposable CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const expected=JSON.parse(fs.readFileSync(process.argv[3],'utf8'));
const cert=new X509Certificate(fs.readFileSync(process.env.RMARCHIV_CI_TLS_CERT));
const pin=createHash('sha256').update(cert.publicKey.export({type:'spki',format:'der'})).digest('base64');
const locales={de:'de-DE',en:'en-US',es:'es-ES'};
const manual={member:3723,admin:1800};
if(expected.game!==fixture.game||expected.sessions!==10||!expected.accounts
 ||!Number.isInteger(expected.accounts.member)||!Number.isInteger(expected.accounts.admin)
 ||!expected.accounts.member||!expected.accounts.admin)throw new Error('Incomplete exact synthetic overview evidence.');
const automatic=expected.accounts;
const automaticFiles=expected.files;
if(!automaticFiles?.member||!automaticFiles?.admin
 ||!fixture.accounts?.member?.email||!fixture.accounts?.admin?.email||!Number.isInteger(fixture.game))
 throw new Error('Incomplete exact synthetic account/file fixture.');
const assertFileTotals=async(page,role)=>{
 const files=automaticFiles[role];
 const rows=page.locator('[data-playtime-file]');
 assert.equal(await rows.count(),Object.keys(files).length,role+' exact automatic file-total row count');
 for(const [file,seconds] of Object.entries(files)){
  const row=page.locator('[data-playtime-file="'+file+'"]');
  assert.equal(await row.count(),1,role+' exact automatic file total '+file);
  assert.equal(await row.getAttribute('data-playtime-file-seconds'),String(seconds),role+' automatic seconds for file '+file);
 }
};
const storePath='/playtime/game/'+fixture.game+'/store';
const privateResponse=response=>{
 assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
 assert.match(response.headers()['cache-control']??'',/no-store/);
 assert.equal(response.headers()['referrer-policy'],'no-referrer');
 assert.match(response.headers()['x-robots-tag']??'',/noindex/);
};
const noOverflow=async(page,where)=>{
 const metrics=await page.evaluate(()=>({html:document.documentElement.scrollWidth,body:document.body.scrollWidth,width:innerWidth}));
 assert.ok(metrics.html<=metrics.width+1&&metrics.body<=metrics.width+1,where+' overflow '+JSON.stringify(metrics));
};
(async()=>{
 const browser=await chromium.launch({headless:true,args:[
  '--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND',
  '--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>',
  '--ignore-certificate-errors-spki-list='+pin,
 ]});
 let layouts=0;
 try{
  for(const role of ['member','admin'])for(const [locale,localeTag] of Object.entries(locales)){
   const ctx=await browser.newContext({locale:localeTag,ignoreHTTPSErrors:false,serviceWorkers:'block',
    acceptDownloads:false,reducedMotion:'reduce',viewport:{width:1280,height:900}});
   try{
    await ctx.route('**/*',route=>{
     const request=route.request(),url=new URL(request.url()),method=request.method();
     if(url.origin!==origin)return route.abort();
     if(['/player/','/playermv/','/mv-runtime/','/mv-player/','/games/download/'].some(prefix=>url.pathname.startsWith(prefix))
       ||url.pathname.includes('/export'))return route.abort();
     if(['GET','HEAD'].includes(method))return route.continue();
     if(method==='POST'&&(url.pathname==='/login'||url.pathname===storePath)&&url.search==='')return route.continue();
     return route.abort();
    });
    const page=await ctx.newPage();
    page.on('dialog',dialog=>dialog.dismiss());
    const login=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    assert.equal(login.status(),200);
    assert.equal(login.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    await page.locator('#email').fill(fixture.accounts[role].email);
    await page.locator('#password').fill(fixture.password);
    const [loginResponse]=await Promise.all([
     page.waitForNavigation({waitUntil:'domcontentloaded'}),
     page.locator('.rm-auth-form button[type=submit]').click(),
    ]);
    assert.ok(loginResponse&&loginResponse.status()>=200&&loginResponse.status()<400);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    const detailUrl=origin+'/playtime/game/'+fixture.game;
    let detail=await page.goto(detailUrl,{waitUntil:'domcontentloaded'});
    assert.equal(detail.status(),200);privateResponse(detail);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    assert.equal(await page.locator('[data-playtime]').count(),1);
    assert.equal(await page.locator('[data-playtime-form]').count(),1);
    assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(locale==='de'?0:manual[role]),role+' '+locale+' initial correction-form manual total');
    assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]),role+' '+locale+' initial correction-form automatic total');
    await assertFileTotals(page,role);
    assert.equal(await page.locator('link[rel=canonical]').count(),0);
    for(const field of ['hours','minutes','seconds']){
     assert.equal(await page.locator('label[for=playtime-'+field+']').count(),1);
    }
    const expected=role==='member'?{hours:'1',minutes:'2',seconds:'3'}:{hours:'0',minutes:'30',seconds:'0'};
    if(locale==='de'){
     assert.equal(await page.locator('input[name=revision]').inputValue(),'0');
     for(const [field,value] of Object.entries(expected))await page.locator('#playtime-'+field).fill(value);
     const storeResponsePromise=page.waitForResponse(response=>
      new URL(response.url()).pathname===storePath&&response.request().method()==='POST');
     await Promise.all([
      page.waitForNavigation({waitUntil:'domcontentloaded'}),
      page.locator('[data-playtime-form] button[type=submit]').click(),
     ]);
     const saved=await storeResponsePromise;
     assert.equal(saved.status(),302);privateResponse(saved);
     assert.equal(await page.locator('[data-playtime-saved]').count(),1);
     assert.equal(await page.locator('input[name=revision]').inputValue(),'1');
     assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
     assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]));
     await assertFileTotals(page,role);
     // A stale form must not overwrite the accepted value.
     await page.locator('input[name=revision]').evaluate(el=>{el.value='0';});
     await page.locator('#playtime-hours').fill('2');
     const [conflict]=await Promise.all([
      page.waitForNavigation({waitUntil:'domcontentloaded'}),
      page.locator('[data-playtime-form] button[type=submit]').click(),
     ]);
     assert.equal(conflict.status(),409);privateResponse(conflict);
     assert.equal(await page.locator('[data-playtime-error]').count(),1);
     assert.equal(await page.locator('input[name=revision]').inputValue(),'1');
     assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
     assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]));
     await assertFileTotals(page,role);
     for(const [field,value] of Object.entries(expected))assert.equal(await page.locator('#playtime-'+field).inputValue(),value);
    }else{
     for(const [field,value] of Object.entries(expected))assert.equal(await page.locator('#playtime-'+field).inputValue(),value);
    }
    // Exercise every responsive/theme combination on the already-loaded page.
    // Re-navigation per combination would exceed the application's real 60/minute
    // web throttle and would test request volume rather than layout behavior.
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.equal(await page.locator('[data-playtime-form]').count(),1);
     assert.equal(await page.locator('input[name=revision]').inputValue(),'1');
     assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
     assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]));
     await assertFileTotals(page,role);
     await noOverflow(page,role+' '+locale+' '+theme+' '+width+' correction');
     layouts++;
    }
    // Both entry points must lead to the same private correction form.
    for(const path of ['/games/'+fixture.game,'/library/games/'+fixture.game]){
     const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     assert.equal(await page.locator('[data-playtime-link]').count(),1);
     assert.ok((await page.locator('[data-playtime-link]').getAttribute('href')).includes('/playtime/game/'+fixture.game));
    }
    let overview=await page.goto(origin+'/playtime',{waitUntil:'domcontentloaded'});
    assert.equal(overview.status(),200);privateResponse(overview);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    assert.equal(await page.locator('[data-playtime-overview]').count(),1);
    assert.equal(await page.locator('[data-playtime-games]').getAttribute('data-playtime-games'),'1');
    assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
    assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]),role+' '+locale+' overview automatic total must include every exact fixture session');
    const row=page.locator('[data-playtime-game="'+fixture.game+'"]');
    assert.equal(await row.count(),1);
    assert.equal(await row.locator('[data-row-manual]').getAttribute('data-row-manual'),String(manual[role]));
    assert.equal(await row.locator('[data-row-automatic]').getAttribute('data-row-automatic'),String(automatic[role]),role+' '+locale+' row automatic total must include every exact fixture session');
    assert.equal(await page.locator('link[rel=canonical]').count(),0);
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.equal(await page.locator('[data-playtime-overview]').count(),1);
     assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
     assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]));
     await noOverflow(page,role+' '+locale+' '+theme+' '+width+' overview');
     layouts++;
    }
    // Search/sort are private and retain the independent manual/automatic totals.
    overview=await page.goto(origin+'/playtime?q=RMArchiv-QA-TEST%20EasyRPG%20resume%20603&sort=title',{waitUntil:'domcontentloaded'});
    assert.equal(overview.status(),200);privateResponse(overview);
    assert.equal(await page.locator('[data-playtime-results]').getAttribute('data-playtime-results'),'1');
    assert.equal(await page.locator('[data-manual-total]').getAttribute('data-manual-total'),String(manual[role]));
    assert.equal(await page.locator('[data-automatic-total]').getAttribute('data-automatic-total'),String(automatic[role]));
    assert.equal(await page.locator('#playtime-q').inputValue(),'RMArchiv-QA-TEST EasyRPG resume 603');
    assert.equal(await page.locator('#playtime-sort').inputValue(),'title');
    console.log(role+' '+locale+': private manual correction, stale revision, separated overview totals and responsive layouts PASS.');
   }finally{await ctx.close();}
  }
  assert.equal(layouts,120);
  console.log('Private playtime browser PASS: two accounts, three locales, two themes, five viewports, 120 layouts.');
 }finally{await browser.close();}
})().catch(error=>{console.error(error.stack??error.message);process.exitCode=1;});
