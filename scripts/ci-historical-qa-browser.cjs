// Consolidated historical fixture matrix; never run against DEV or production.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1')throw Error('Isolated CI only');
const origin='https://dev.rmarchiv.de:8443';
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8')), mode=process.argv[3];
assert.ok(['before','after'].includes(mode));
const locales={de:'de-DE',en:'en-US',es:'es-ES'}, counts={roles:0,layouts:0,checks:0};
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']});
 for(const locale of (mode==='before'?['de']:Object.keys(locales)))for(const role of (mode==='before'?['guest']:['guest','member','owner'])){
  const owner=role==='owner', guest=role==='guest';
  const ctx=await browser.newContext({locale:locales[locale],viewport:{width:1440,height:900},ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(!guest&&m==='POST'&&u.pathname==='/login')||(m==='POST'&&u.pathname==='/search')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   const label=locale+' '+role+' ';
   const go=async(path,status=200)=>{
    stage=label+path;
    const r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),status,stage);
    assert.equal(r.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    counts.checks++;
    if(status===200)assert.equal(await page.locator('html').getAttribute('lang'),locale);
    return r;
   };
   const layout=async()=>{
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),stage+' '+width+' '+theme);
     counts.layouts++;
    }
   };
   const count=async(sel,n)=>assert.equal(await page.locator(sel).count(),n,stage+' '+sel);
   const main=async()=>page.locator('main').innerText();
   const contains=async(str)=>assert.ok((await main()).includes(str),stage+' expected '+str);
   const excludes=async(str)=>assert.ok(!(await main()).includes(str),stage+' unexpected '+str);
   const request=async(path,status=200,method='GET')=>{
    stage=label+method+' '+path;
    // Chromium resolves the pinned loopback host; the Node HTTP client does not.
    const r=await page.evaluate(async({path,method})=>{
     const r=await fetch(path,{method,redirect:'manual',credentials:'same-origin'});
     return {status:r.status,proxy:r.headers.get('x-rmarchiv-test-proxy'),body:method==='HEAD'?'':await r.text()};
    },{path,method});
    assert.equal(r.status,status,stage);assert.equal(r.proxy,'loopback-only');counts.checks++;return r.body;
   };
   if(!guest){
    await go('/login');
    await page.locator('#email').fill(c[role]);await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
   }
   if(mode==='before'){
    await go('/games/3794');await contains('RMArchiv-QA-TEST-570 GAME');
    await go('/developer/2579');await contains('RMArchiv-QA-TEST-570 TEAM');
    assert.ok((await request('/api/games/3794')).includes('RMArchiv-QA-TEST-570 GAME'));
    continue;
   }
   // Discovery / share / related / gallery: ordinary archive remains public.
   await go('/games/'+c.publicGame);await contains('FrowFixture');
   await count('[data-game-share]',1);await count('[data-gallery-trigger]',1);
   await count('[data-related-id="'+c.publicRelated+'"]',1);
   await count('[data-related-id="3794"],[data-related-id="3795"]',0);
   await layout();
   // Historical releases / reviews / history / gallery, private owner only.
   await go('/games/3794',owner?200:404);
   if(owner){
    await contains('RMArchiv-QA-TEST-570 GAME');
    await count('[data-release-id]',5);
    assert.equal(await page.locator('[data-release-recommended]').getAttribute('data-release-id'),'5117');
    for(const [id,state] of [[5116,'available'],[5117,'available'],[5118,'available'],[5119,'missing'],[5120,'forbidden']])
     assert.equal(await page.locator('[data-release-id="'+id+'"]').getAttribute('data-release-state'),state);
    await count('#game-comments [data-game-comment]',2);await count('#game-reviews [data-game-review]',1);
    await count('[data-gallery-trigger]',2);await count('[data-history-preview]',2);
    await count('[data-share-restricted]',1);await count('[data-game-share],link[rel=canonical],meta[property="og:image"]',0);
    await layout();
   }
   await go('/games/3795',owner?200:404);
   if(owner){
    await contains('RMArchiv-QA-TEST-581 VOTE ONLY');await count('#game-reviews [data-game-review]',1);
    await count('#game-comments [data-game-comment]',0);
    await count('[data-library-markers="3795"]',1);await layout();
   }
   await go('/history/game/3794',owner?200:404);
   if(owner){await count('[data-history-entry]',2);await layout();}
   await go('/developer/2579',owner?200:404);
   if(owner){await contains('RMArchiv-QA-TEST-570 TEAM');await layout();}
   await go('/developer/'+c.publicDeveloper);await contains('MoonForgeFixture');
   // Exact and fuzzy discovery; staff web search is role-scoped, public API never exposes QA.
   for(const [category,term,id] of [['games','FrowFixture',c.publicGame],['developers','MoonForgeFixture',c.publicDeveloper]]){
    const hits=JSON.parse(await request('/ac_search_new/'+term+'?category='+category));
    assert.ok(hits.some(x=>Number(x.id)===id));
    // Actual historical typo contract uses an adjacent transposition.
    const fuzzyTerm=term.slice(0,2)+term[3]+term[2]+term.slice(4);
    await go('/search/relevance/asc/'+fuzzyTerm+'?category='+category);
    await count('[data-search-fuzzy]',1);
    const fuzzy=JSON.parse(await request('/ac_search_new/'+fuzzyTerm+'?category='+category));
    assert.ok(fuzzy.some(x=>Number(x.id)===id),stage+' fuzzy result');
    await layout();
   }
   for(const [category,id] of [['games',3794],['developers',2579]]){
    const hits=JSON.parse(await request('/ac_search_new/RMArchiv?category='+category));
    assert.equal(hits.some(x=>Number(x.id)===id),owner);
   }
   // API boundary tested once per role, avoiding cross-role shared rate-limit exhaustion.
   if(locale==='de'){
    await request('/api/games/3794',404);await request('/api/v3/games/3794',404);
    assert.ok((await request('/api/games/'+c.publicGame)).includes('FrowFixture'));
    await request('/games/3794/screenshot/preview/1/240',owner?200:404);
    await request('/games/3794/screenshot/show/2/1',owner?200:404);
   }
   // Alias audit, private collection, library and manual playtime.
   if(owner){
    for(const [kind,id] of [['game',3794],['developer',2579]]){
     await go('/archive-aliases/'+kind+'/'+id);await count('[data-alias-row="1"]',1);
     await count('[data-alias-audit]',5);await layout();
    }
   }else if(!guest){await go('/archive-aliases/game/3794',404);await go('/archive-aliases/developer/2579',404);}
   await go('/lists/'+c.ownerId+'/show/15',owner?200:404);
   if(owner){
    await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',2);
    assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
    await count('[data-list-visibility-form],[data-collection-share]',0);await layout();
    await go('/lists/15/edit');await count('[data-collection-edit-form]',1);await layout();
   }
   if(!guest){
    await go('/library');
    await count('[data-library-game="3795"]',owner?1:0);
    if(owner){await contains('Historical private note fixture');await count('[data-library-no-save]',1);}
    else await excludes('Historical private note fixture');
    await layout();
    await go('/library/games/3795',owner?200:404);
    if(owner){await count('[data-library-edit]',1);await layout();}
    await go('/playtime/game/3795',owner?200:404);
    if(owner){await count('[data-playtime-form]',1);assert.equal(await page.locator('[name=seconds]').inputValue(),'0');await layout();}
    await go('/preservation/games/3795',owner?200:403);
    if(owner){await count('[data-archive-status]',1);await count('[data-archive-criterion]',8);await layout();
     await go('/preservation/games/3795/sources');await count('[data-archive-sources]',1);await layout();
     await go('/preservation/games/3795/sources/create');await count('[data-archive-source-form]',1);await layout();
    }
   }
   await go('/shoutbox');await contains('Ordinary historical public shout');await excludes('Historical synthetic shout');await layout();
   // Local search history: opt-in, actual form submission, persisted term.
   await go('/search');await count('[data-rm-search-history]',1);
   await page.locator('#rm-history-enable').check();
   await page.locator('#rm-page-term').fill('FrowFixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.ok((await page.locator('[data-rm-search-history]').innerText()).includes('FrowFixture'));
   await layout();
   counts.roles++;
  }finally{await ctx.close();}
 }
 if(mode==='after'){assert.equal(counts.roles,9);assert.ok(counts.layouts>=800);}
 console.log('Historical QA '+mode+' browser PASS '+JSON.stringify(counts));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0]);process.exitCode=1;}finally{if(browser)await browser.close();}})();
