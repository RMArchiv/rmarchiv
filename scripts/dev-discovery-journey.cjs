// Integrated DEV discovery journey. Only the marked QA ZIP may be downloaded.
const {chromium}=require('playwright');
const fs=require('node:fs');
const crypto=require('node:crypto');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3794,release=5117;
const term='RMArchiv-QA-TEST-570 GAME';
const hash='a3c4815618882047dc0bf7c6630f32dfd65b12d47f1d3b833972e2007f8b9282';
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let journeys=0,downloads=0,heads=0,layouts=0,parity=0;
 const languages=new Set();
 for(const [role,locale] of [['guest','de-DE'],['guest','en-US'],['guest','es-ES'],['qa','de-DE']]){
  const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},acceptDownloads:true,reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin)return r.abort();
    if(u.pathname.startsWith('/games/download/')&&!new RegExp('^/games/download/'+release+'/[0-9]+$').test(u.pathname))return r.abort();
    if(m==='GET'||m==='HEAD'||(role==='qa'&&m==='POST'&&u.pathname==='/login'))return r.continue();
    if(m==='POST'&&u.pathname==='/search'&&new URLSearchParams(r.request().postData()||'').get('term')===term)return r.continue();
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
   const layout=async()=>{
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'document overflow');
    assert.ok(!(await page.locator('main').innerText()).includes('@props('));
    assert.ok(!(await page.locator('main').innerText()).match(/\b(?:catalog_ui|game_share|game_reviews|related_games|game_context|release_overview|gallery|discovery_ui)\.[a-z_][a-z0-9_.-]*\b/),'untranslated UI key');
    layouts++;
   };
   for(const width of [390,1440]){
    for(const theme of ['classic','modern']){
     stage=role+' '+locale+' '+width+' '+theme+' home';
     await page.setViewportSize({width,height:900});
     assert.equal((await page.goto(origin+'/')).status(),200);
     if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
     await page.locator('#rm-theme-footer').selectOption(theme);
     const lang=await page.locator('html').getAttribute('lang');
     if(role==='guest')assert.equal(lang,locale.slice(0,2));
     languages.add(lang);
     await layout();
     stage=role+' '+locale+' '+width+' '+theme+' search';
     const input=page.locator('#rm-global-term');
     await input.fill(term);
     const options=page.locator('#rm-global-results [role=option]');
     await options.first().waitFor();
     assert.ok((await options.allTextContents()).some(t=>t.includes(term)));
     await input.press('Escape');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-global-search] button[type=submit]').click()]);
     assert.ok(await page.locator('[data-search-count]').isVisible());
     assert.equal(await page.locator('[data-catalog-game="'+game+'"]').count(),1);
     await layout();
     stage=role+' '+locale+' '+width+' '+theme+' catalog';
     if(!(await page.locator('#rm-navigation a[href="'+origin+'/games"]').isVisible())){
      await page.locator('.rm-nav-toggle').click();
     }
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#rm-navigation a[href="'+origin+'/games"]').click()]);
     const drawer=page.locator('[data-catalog-filter-drawer]');
     if(!(await drawer.getAttribute('open')!==null))await drawer.locator('summary').first().click();
     await drawer.locator('#maker-select').selectOption('1');
     await drawer.locator('#language-select').selectOption('1');
     const advanced=drawer.locator('[data-catalog-advanced]');
     if(await advanced.getAttribute('open')===null)await advanced.locator('summary').click();
     await advanced.locator('#catalog-file-available').selectOption('1');
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),drawer.locator('[data-catalog-apply]').click()]);
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-catalog-letter="R"]').click()]);
     assert.equal(new URL(page.url()).searchParams.get('maker'),'1');
     assert.equal(new URL(page.url()).searchParams.get('language'),'1');
     assert.equal(new URL(page.url()).searchParams.get('file_available'),'1');
     assert.equal(new URL(page.url()).searchParams.get('letter'),'R');
     await page.locator('[data-catalog-view=list]').click();
     await page.waitForURL(u=>u.searchParams.get('view')==='list');
     const ids=async()=>page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
     const expected=await ids(),total=await page.locator('[data-catalog-total]').getAttribute('data-catalog-total');
     assert.ok(expected.includes(game)&&new Set(expected).size===expected.length);
     assert.ok(!expected.includes(3795));
     await layout();
     await page.locator('[data-catalog-view=grid]').click();
     await page.waitForURL(u=>u.searchParams.get('view')==='grid');
     assert.deepEqual(await ids(),expected);
     assert.equal(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'),total);
     parity++;await layout();
     stage=role+' '+locale+' '+width+' '+theme+' detail';
     const link=page.locator('[data-catalog-game="'+game+'"] h2 a');
     await link.focus();
     await Promise.all([page.waitForURL(origin+'/games/'+game),page.keyboard.press('Enter')]);
     assert.ok((await page.locator('main h1').innerText()).includes(term));
     assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),origin+'/games/'+game);
     assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'),origin+'/games/'+game);
     assert.equal(await page.locator('[data-release-recommended]').getAttribute('data-release-id'),String(release));
     assert.equal(await page.locator('#game-comments [data-game-comment]').count(),2);
     await layout();
     const target=page.locator('[data-release-id="'+release+'"] [data-release-download]');
     const head=await target.evaluate(async a=>{if(a.origin!==location.origin)throw Error('wrong origin');return (await fetch(a.href,{method:'HEAD',credentials:'same-origin',redirect:'error'})).status;});
     assert.equal(head,200);heads++;
     if(locale==='de-DE'&&width===1440&&theme==='modern'){
      const [download]=await Promise.all([page.waitForEvent('download'),target.click()]);
      const bytes=fs.readFileSync(await download.path());
      assert.equal(crypto.createHash('sha256').update(bytes).digest('hex'),hash);
      downloads++;
     }
     journeys++;
    }
   }
  }finally{await ctx.close();}
 }
 console.log(JSON.stringify({journeys,layouts,parity,heads,downloads,byteIdentical:true,languages:[...languages].sort()}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,160));process.exitCode=1;}finally{if(browser)await browser.close();}})();
