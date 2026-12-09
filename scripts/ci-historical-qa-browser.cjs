// Consolidated historical fixture matrix; never run against DEV or production.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const crypto=require('node:crypto');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1')throw Error('Isolated CI only');
const origin='https://dev.rmarchiv.de:8443';
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8')), mode=process.argv[3];
assert.ok(['before','after'].includes(mode));
const locales={de:'de-DE',en:'en-US',es:'es-ES'}, counts={roles:0,layouts:0,checks:0,downloads:0,parity:0,mutations:0,audits:0,noJs:0};
const contract=require('./historical-qa-script-matrix.json');
const matrix={};
const pass=(name)=>{matrix[name]=(matrix[name]||0)+1;};
let stage='setup';
(async()=>{let browser;try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']});
 for(const locale of (mode==='before'?['de']:Object.keys(locales)))for(const role of (mode==='before'?['guest']:['guest','member','owner','admin'])){
  const owner=role==='owner', guest=role==='guest', admin=role==='admin';
  const ctx=await browser.newContext({locale:locales[locale],viewport:{width:1440,height:900},ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:owner,permissions:['clipboard-read','clipboard-write'],reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||(u.pathname.includes('/export')&&!(mode==='after'&&!guest&&m==='GET'&&u.pathname==='/library/export')))return r.abort();
    if(u.pathname.startsWith('/games/download/')){
     const exact=/^\/games\/download\/(511[6-9]|5120)\/[0-9]+$/.test(u.pathname);
     return exact&&(m==='HEAD'||(owner&&locale==='de'&&mode==='after'&&m==='GET'&&u.pathname.startsWith('/games/download/5117/')))?r.continue():r.abort();
    }
    if(owner&&locale==='de'&&mode==='after'&&m==='POST'&&['/lists/15/move/3795','/lists/15/edit','/library/games/3795','/library/games/3795/mark','/library/games/'+c.publicGame+'/mark','/playtime/game/3795/store'].includes(u.pathname))return r.continue();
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
     const geometry=await page.evaluate(()=>({viewport:innerWidth,document:document.documentElement.scrollWidth,overflow:[...document.querySelectorAll('main *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(e=>({tag:e.tagName,cls:String(e.className),right:Math.round(e.getBoundingClientRect().right)}))}));
     assert.ok(geometry.document<=geometry.viewport+1,stage+' overflow '+width+' '+theme+' '+JSON.stringify(geometry));
     assert.ok(!(await main()).includes('@props('),stage+' raw props');
     assert.ok(!(await main()).match(/\b(?:catalog_ui|game_share|game_reviews|related_games|game_context|release_overview|gallery|discovery_ui|staff_archive)\.[a-z_][a-z0-9_.-]*\b/),stage+' untranslated key');
     counts.layouts++;
     if(locale==='de'&&[320,1440].includes(width)&&(
      stage.endsWith('/games/'+c.publicGame)||stage.endsWith('/library/games/3795')||
      stage.endsWith('/playtime/game/3795')||stage.endsWith('/lists/'+c.ownerId+'/show/15'))){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const violations=await page.evaluate(async()=> (await axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}})).violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>({target:n.target,summary:n.failureSummary}))})));
      assert.equal(violations.length,0,stage+' axe '+width+' '+theme+' '+JSON.stringify(violations));counts.audits++;
     }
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
    await go('/games');await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',2);
    for(const [category,id] of [['games',3794],['developers',2579]]){
     const hits=JSON.parse(await request('/ac_search_new/RMArchiv?category='+category));
     assert.ok(hits.some(x=>Number(x.id)===id),stage+' unclassified search baseline');
    }
    await go('/staff/archive',404);
    continue;
   }
   // Separate staff catalogue, including the admin role without owner-only mutations.
   if(admin){
    const response=await go('/staff/archive');
    assert.match(response.headers()['cache-control'],/no-store/);
    await count('[data-staff-game="3794"],[data-staff-game="3795"]',2);
    await count('[data-staff-developer="2579"],[data-staff-developer="2580"]',2);
    await count('[data-staff-game="'+c.publicGame+'"]',0);await layout();
    await go('/staff/archive?q=RMArchiv-QA-TEST-581');await count('[data-staff-game="3795"]',1);await count('[data-staff-game="3794"]',0);
    await go('/games');await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',0);await count('[data-catalog-game="'+c.publicGame+'"]',1);await layout();
    await go('/developer');await excludes('RMArchiv-QA-TEST-570 TEAM');await contains('MoonForgeFixture');await layout();
    for(const category of ['games','developers']){
     assert.equal(JSON.parse(await request('/ac_search_new/RMArchiv?category='+category)).length,0);
     await go('/search/relevance/asc/RMArchiv?category='+category);await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',0);await layout();
    }
    await go('/games/3794');await contains('RMArchiv-QA-TEST-570 GAME');
    continue;
   }
   // Discovery / catalogue parity / share / related / gallery: ordinary archive remains public.
   await go('/');await excludes('RMArchiv-QA-TEST-570 GAME');await excludes('RMArchiv-QA-TEST-581 VOTE ONLY');
   await excludes('Historical synthetic shout');await count('[data-home-random-action]',1);await layout();
   if(locale==='de'){
    const global=page.locator('#rm-global-term'),results=page.locator('#rm-global-results');
    await global.fill('FrowFixture');await results.locator('[role=option]').first().waitFor();
    assert.ok((await results.innerText()).includes('FrowFixture'));
    await global.press('ArrowDown');await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),global.press('Enter')]);
    assert.equal(new URL(page.url()).pathname,'/games/'+c.publicGame);
    await go('/');const random=page.locator('[data-home-random-action]');await random.focus();
    const [redirect]=await Promise.all([page.waitForResponse(r=>new URL(r.url()).pathname==='/discover/random'),page.keyboard.press('Enter')]);
    assert.equal(redirect.status(),302);assert.match(redirect.headers()['cache-control'],/no-store/);
    await page.waitForURL(/\/games\/\d+$/);assert.ok([c.publicGame,c.publicRelated].includes(Number(new URL(page.url()).pathname.split('/').pop())));
   }
   await go('/games');await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',0);await count('[data-catalog-game="'+c.publicGame+'"]',1);
   const filter='maker='+c.publicMaker+'&language='+c.publicLanguage+'&letter=F&file_available=1';
   await go('/games?'+filter+'&view=list');
   const catalogIds=()=>page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
   const listIds=await catalogIds();assert.deepEqual(listIds,[c.publicGame]);await layout();
   await go('/games?'+filter+'&view=grid');assert.deepEqual(await catalogIds(),listIds);counts.parity++;await layout();
   if(owner&&locale==='de'){
    const marker=page.locator('[data-library-markers="'+c.publicGame+'"]');
    assert.equal(await marker.getAttribute('data-library-favorite'),'0');
    const before=new URL(page.url());
    for(const favorite of ['1','0']){
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),marker.locator('[data-library-favorite-button]').click()]);
     assert.equal(await marker.getAttribute('data-library-favorite'),favorite);
     const after=new URL(page.url());assert.equal(after.pathname,before.pathname);
     for(const [key,value] of before.searchParams)assert.equal(after.searchParams.get(key),value);
     assert.equal(after.hash,'#library-marker-'+c.publicGame);counts.mutations++;
    }
   }
   await go('/games/'+c.publicGame);await contains('FrowFixture');
   const publicCanonical=origin+'/games/'+c.publicGame;
   assert.equal(await page.locator('link[rel=canonical]').getAttribute('href'),publicCanonical);
   assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'),publicCanonical);
   assert.equal(await page.locator('[data-share-url]').inputValue(),publicCanonical);
   assert.equal(await page.locator('meta[property="og:image"]').getAttribute('content'),publicCanonical+'/screenshot/preview/1/480');
   if(locale==='de'){
    const copy=page.locator('[data-share-copy]');await copy.waitFor({state:'visible'});await copy.focus();await page.keyboard.press('Enter');
    await page.waitForFunction(()=>document.querySelector('[data-share-status]').textContent===document.querySelector('[data-game-share]').dataset.copySuccess);
    assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),publicCanonical);
    const image=await page.evaluate(async url=>{const r=await fetch(url);return [r.status,r.headers.get('content-type'),(await r.blob()).size];},publicCanonical+'/screenshot/preview/1/480');
    assert.equal(image[0],200);assert.equal(image[1],'image/jpeg');assert.ok(image[2]>0);
   }
   pass('dev-game-share-browser.cjs');
   await count('[data-game-share]',1);await count('[data-gallery-trigger]',1);
   await count('[data-related-id="'+c.publicRelated+'"]',1);
   await count('[data-related-id="3794"],[data-related-id="3795"]',0);
   const related=await page.locator('[data-related-id]').evaluateAll(es=>es.map(e=>Number(e.dataset.relatedId)));
   assert.ok(related.length<=6&&!related.includes(c.publicGame)&&new Set(related).size===related.length);
   pass('dev-related-games-browser.cjs');
   await layout();
   if(locale==='de'){
    const relatedLink=page.locator('[data-related-id="'+c.publicRelated+'"] h3 a');
    assert.ok(await relatedLink.isVisible());
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),relatedLink.click()]);
    assert.equal(new URL(page.url()).pathname,'/games/'+c.publicRelated);
   }
   // Historical releases / reviews / history / gallery, private owner only.
   await go('/games/3794',owner?200:404);
   if(owner){
    await contains('RMArchiv-QA-TEST-570 GAME');
    await count('[data-release-id]',5);
    assert.equal(await page.locator('[data-release-recommended]').getAttribute('data-release-id'),'5117');
    assert.equal(await page.locator('[data-release-id]').first().getAttribute('data-release-id'),'5117');
    for(const [id,state] of [[5116,'available'],[5117,'available'],[5118,'available'],[5119,'missing'],[5120,'forbidden']]){
     const row=page.locator('[data-release-id="'+id+'"]');assert.equal(await row.getAttribute('data-release-state'),state);
     assert.equal(await row.locator('[data-release-download]').count(),state==='available'?1:0);
    }
    pass('dev-release-overview-browser.cjs');
    await count('#game-comments [data-game-comment]',2);await count('#game-reviews [data-game-review]',1);
    await count('#game-comments #c966',1);await count('#game-reviews #v966',1);
    await count('#game-reviews .rm-discussion-body',0);
    assert.equal(await page.locator('[data-review-up]').getAttribute('data-review-up'),'1');
    assert.equal(await page.locator('[data-review-down]').getAttribute('data-review-down'),'0');
    await count('[data-compatibility-status="unknown"]',3);
    await count('[data-gallery-trigger]',2);await count('[data-history-preview]',2);
    if(locale==='de'){
     const trigger=page.locator('.carousel-item.active [data-gallery-trigger]');
     await trigger.focus();await page.keyboard.press('Enter');
     const dialog=page.locator('[data-gallery-dialog]');await dialog.waitFor({state:'visible'});
     const image=dialog.locator('[data-gallery-original]');
     await page.waitForFunction(()=>document.querySelector('[data-gallery-original]')?.naturalWidth===320);
     assert.ok(await image.evaluate(e=>e.clientWidth<=e.naturalWidth));
     assert.ok(await dialog.locator('[data-gallery-close]').evaluate(e=>e===document.activeElement));
     await page.keyboard.press('ArrowRight');
     await page.waitForFunction(()=>document.querySelector('[data-gallery-original]')?.naturalWidth===1280&&!document.querySelector('[data-gallery-original]').hidden);
     await dialog.locator('[data-gallery-zoom]').click();assert.equal(await dialog.locator('[data-gallery-zoom]').getAttribute('aria-pressed'),'true');
     assert.equal(await image.evaluate(e=>e.clientWidth),1280);
     await page.keyboard.press('Escape');await dialog.waitFor({state:'hidden'});
     assert.ok(await trigger.evaluate(e=>e===document.activeElement));
    }
    pass('dev-game-gallery-browser.cjs');
    await count('[data-share-restricted]',1);await count('[data-game-share],link[rel=canonical],meta[property="og:image"]',0);
    if(locale==='de'){
     const jump=page.locator('.rm-game-section-nav a[href="#game-downloads"]');await jump.focus();await page.keyboard.press('Enter');
     await page.waitForURL(u=>u.hash==='#game-downloads');
     const download=page.locator('[data-release-id="5117"] [data-release-download]');
     assert.ok(await download.isVisible());assert.ok(await download.evaluate(e=>e.getBoundingClientRect().height>=44));
     const [file]=await Promise.all([page.waitForEvent('download'),download.click()]);
     assert.equal(crypto.createHash('sha256').update(fs.readFileSync(await file.path())).digest('hex'),c.hashes['5117']);
     counts.downloads++;
    }
    await layout();
   }
   await go('/games/3795',owner?200:404);
   if(owner){
    await contains('RMArchiv-QA-TEST-581 VOTE ONLY');await count('#game-reviews [data-game-review]',1);
    await count('#game-comments [data-game-comment]',0);
    await count('[data-library-markers="3795"]',1);
    await count('[data-discussion-empty]',1);
    assert.equal(await page.locator('[data-review-down]').getAttribute('data-review-down'),'1');
    assert.equal(await page.locator('[data-library-markers="3795"]').getAttribute('data-library-status'),'playing');
    assert.equal(await page.locator('[data-library-markers="3795"]').getAttribute('data-library-favorite'),'1');
    await excludes('Historical private note fixture');
    if(locale==='de'){
     const marker=page.locator('[data-library-markers="3795"]');
     for(const favorite of ['0','1']){
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),marker.locator('[data-library-favorite-button]').click()]);
      assert.equal(await marker.getAttribute('data-library-favorite'),favorite);
      assert.equal(await marker.getAttribute('data-library-status'),'playing');
      assert.equal(new URL(page.url()).hash,'#library-marker-3795');counts.mutations++;
     }
    }
    pass('dev-game-reviews-browser.cjs');pass('dev-library-markers-browser.cjs');await layout();
   }
   await go('/history/game/3794',owner?200:404);
   if(owner){await count('[data-history-entry]',2);assert.deepEqual((await page.locator('[data-history-entry]').evaluateAll(es=>es.map(e=>Number(e.dataset.historyEntry)))).sort((a,b)=>a-b),[7727,7728]);pass('dev-game-context-browser.cjs');await layout();}
   await go('/developer/2579',owner?200:404);
   if(owner){await contains('RMArchiv-QA-TEST-570 TEAM');await layout();}
   await go('/developer/'+c.publicDeveloper);await contains('MoonForgeFixture');
   // Exact and fuzzy public discovery; staff archive is the separate QA entry point.
   for(const [category,term,id] of [['games','FrowFixture',c.publicGame],['developers','MoonForgeFixture',c.publicDeveloper]]){
    const hits=JSON.parse(await request('/ac_search_new/'+term+'?category='+category));
    assert.ok(hits.some(x=>Number(x.id)===id));
    // Actual historical typo contract uses an adjacent transposition.
    const fuzzyTerm=term.slice(0,2)+term[3]+term[2]+term.slice(4);
    await go('/search/relevance/asc/'+fuzzyTerm+'?category='+category);
    await count('[data-search-fuzzy]',1);
    const fuzzy=JSON.parse(await request('/ac_search_new/'+fuzzyTerm+'?category='+category));
    assert.ok(fuzzy.some(x=>Number(x.id)===id),stage+' fuzzy result');assert.ok(fuzzy.length<=8);
    if(locale==='de'){
     const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
     await input.fill('');await input.fill(fuzzyTerm);await list.locator('[role=option]').first().waitFor();
     assert.deepEqual(await list.locator('[role=option] > span').allTextContents(),fuzzy.map(x=>x.title+(x.subtitle?' – '+x.subtitle:'')));
     await input.press('Escape');
    }
    await layout();
    if(locale==='de'){
     const input=page.locator('#rm-page-term'),list=page.locator('#rm-page-results');
     await input.fill('');await input.fill(fuzzyTerm);await list.locator('[role=option]').first().waitFor();
     await input.press('ArrowDown');await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),input.press('Enter')]);
     assert.equal(new URL(page.url()).pathname,new URL(fuzzy[0].url,origin).pathname);
     await go('/search/relevance/asc/'+term+'?category='+category);await count('[data-search-fuzzy]',0);
    }
   }
   for(const [category,id] of [['games',3794],['developers',2579]]){
    const hits=JSON.parse(await request('/ac_search_new/RMArchiv?category='+category));
    assert.equal(hits.some(x=>Number(x.id)===id),false);
   }
   pass('dev-discovery-journey.cjs');pass('dev-search-typos-browser.cjs');pass('dev-search-index-independence.cjs');pass('dev-legacy-index-browser.cjs');
   await go('/staff/archive',owner?200:404);
   if(owner){
    await count('[data-staff-game="3794"],[data-staff-game="3795"]',2);
    await count('[data-staff-developer="2579"],[data-staff-developer="2580"]',2);
    await count('[data-staff-game="'+c.publicGame+'"]',0);
    await layout();
   }
   // API boundary tested once per role, avoiding cross-role shared rate-limit exhaustion.
   if(locale==='de'){
    await request('/api/games/3794',404);await request('/api/v3/games/3794',404);
    assert.ok((await request('/api/games/'+c.publicGame)).includes('FrowFixture'));
    await request('/games/3794/screenshot/preview/1/240',owner?200:404);
    await request('/games/3794/screenshot/show/2/1',owner?200:404);
    const ts=Math.floor(Date.now()/1000);
    for(const [id,status] of [[5117,200],[5119,404],[5120,403]])
     await request('/games/download/'+id+'/'+ts,owner?status:404,'HEAD');
   }
   // Alias audit, private collection, library and manual playtime.
   if(owner){
    for(const [kind,id] of [['game',3794],['developer',2579]]){
     await go('/archive-aliases/'+kind+'/'+id);await count('[data-alias-row="1"]',1);
     await count('[data-alias-audit]',5);await layout();
     const category=kind==='game'?'games':'developers',alias=kind==='game'?'HistoricalGameAliasFixture':'HistoricalTeamAliasFixture';
     assert.deepEqual(JSON.parse(await request('/ac_search_new/'+alias+'?category='+category)),[]);
    }
    pass('dev-alias-curation-browser.cjs');
   }else if(!guest){await go('/archive-aliases/game/3794',404);await go('/archive-aliases/developer/2579',404);}
   await go('/lists/'+c.ownerId+'/show/15',owner?200:404);
   if(owner){
    await count('[data-catalog-game="3794"],[data-catalog-game="3795"]',2);
    assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
    await count('[data-list-visibility-form],[data-collection-share]',0);
    if(locale==='de'){
     const ids=()=>page.locator('.rm-user-list-games [data-catalog-game]').evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
     assert.deepEqual(await ids(),[3794,3795]);
     for(const [direction,expected] of [['up',[3795,3794]],['down',[3794,3795]]]){
      const move=page.locator('[data-catalog-game="3795"] [data-collection-move="'+direction+'"]');
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),move.click()]);
      assert.deepEqual(await ids(),expected);counts.mutations++;
     }
    }
    await layout();
    pass('dev-collection-order-browser.cjs');pass('dev-collection-visibility-browser.cjs');
    await go('/lists/15/edit');await count('[data-collection-edit-form]',1);
    const originalTitle='RMArchiv-QA-TEST-589 COLLECTION (synthetic)';
    assert.equal(await page.locator('[name=title]').inputValue(),originalTitle);
    assert.ok((await page.locator('[name=revision]').inputValue()).length>0);
    if(locale==='de'){
     const form=page.locator('[data-collection-edit-form]');
     for(const title of [originalTitle+' – 👩‍💻 𠮷 é',originalTitle]){
      await form.locator('[name=title]').fill(title);
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
      assert.equal(new URL(page.url()).pathname,'/lists/'+c.ownerId+'/show/15');
      await contains(title);await count('[data-list-visibility-form],[data-collection-share]',0);counts.mutations++;
      await go('/lists/15/edit');assert.equal(await page.locator('[name=title]').inputValue(),title);
     }
    }
    pass('dev-collection-editor-browser.cjs');await layout();
   }
   if(!guest){
    const libraryResponse=await go('/library');
    assert.match(libraryResponse.headers()['cache-control'],/no-store/);assert.equal(libraryResponse.headers()['referrer-policy'],'no-referrer');
    await count('[data-library-game="3795"]',owner?1:0);
    if(owner){await contains('Historical private note fixture');await count('[data-library-no-save]',1);await count('[data-library-save-summary]',0);await count('[data-library-index] a[href="'+origin+'/savegames/manager"]',1);pass('dev-library-saves-browser.cjs');}
    else await excludes('Historical private note fixture');
    await layout();
    if(locale==='de'){
     const rows=JSON.parse(await request('/library/export'));
     if(owner){assert.equal(rows.length,1);assert.equal(rows[0].game_id,3795);assert.equal(rows[0].status,'playing');assert.equal(rows[0].favorite,true);assert.equal(rows[0].note,'Historical private note fixture');
      await go('/library?status=playing&favorite=1&q=RMArchiv-QA-TEST-581');await count('[data-library-game="3795"]',1);
     }else assert.deepEqual(rows,[]);
    }
    await go('/library/games/3795',owner?200:404);
    if(owner){
     await count('[data-library-edit]',1);
     assert.equal(await page.locator('[data-playtime-link]').getAttribute('href'),origin+'/playtime/game/3795');
     assert.equal(await page.locator('[name=note]').inputValue(),'Historical private note fixture');pass('dev-library-browser.cjs');
     if(locale==='de'){
      const form=page.locator('[data-library-form]');
      assert.equal(await form.locator('[name=note]').inputValue(),'Historical private note fixture');
      for(const value of ['planned','playing']){
       await form.locator('[name=status]').selectOption(value);
       await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
       assert.equal(await form.locator('[name=status]').inputValue(),value);
       assert.equal(await form.locator('[name=note]').inputValue(),'Historical private note fixture');counts.mutations++;
      }
     }
     await layout();
    }
    await go('/playtime/game/3795',owner?200:404);
    if(owner){
     await count('[data-playtime-form]',1);for(const field of ['hours','minutes','seconds'])assert.equal(await page.locator('[name='+field+']').inputValue(),'0');pass('dev-playtime-ui-browser.cjs');
     if(locale==='de'){
      const form=page.locator('[data-playtime-form]');
      for(const seconds of ['17','0']){
       await form.locator('[name=seconds]').fill(seconds);
       await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('button[type=submit]').click()]);
       assert.equal(await form.locator('[name=seconds]').inputValue(),seconds);counts.mutations++;
       await page.reload({waitUntil:'domcontentloaded'});assert.equal(await form.locator('[name=seconds]').inputValue(),seconds);
      }
     }
     await layout();
    }
    await go('/preservation/games/3795',owner?200:403);
    if(owner){await count('[data-archive-status]',1);await count('[data-archive-criterion]',8);
     const criteria=await page.locator('[data-archive-criterion]').evaluateAll(es=>es.map(e=>({key:e.dataset.archiveCriterion,state:e.dataset.state})));
     assert.deepEqual(criteria.map(x=>x.key),['original','description','screenshots','developers','release_date','integrity','sources','versions']);
     assert.ok(criteria.every(x=>['fulfilled','missing','unknown','not_applicable'].includes(x.state)));
     assert.equal((await page.locator('[data-archive-score]').innerText()).trim(),criteria.filter(x=>x.state==='fulfilled').length+' / '+criteria.filter(x=>x.state!=='not_applicable').length);
     await count('[data-archive-fixity]',1);await count('[data-provenance-link]',1);pass('dev-archive-status-browser.cjs');await layout();
     await go('/preservation/games/3795/sources');await count('[data-archive-sources]',1);await layout();
     const sourceResponse=await go('/preservation/games/3795/sources/create');await count('[data-archive-source-form]',1);
     assert.match(sourceResponse.headers()['cache-control'],/no-store/);assert.equal(sourceResponse.headers()['referrer-policy'],'no-referrer');await count('link[rel=canonical]',0);
     await page.locator('#source-label').fill('RMArchiv-QA-TEST-608 unsent');assert.equal(await page.locator('#source-label').inputValue(),'RMArchiv-QA-TEST-608 unsent');
     pass('dev-archive-provenance-browser.cjs');await layout();
    }
   }
   await go('/shoutbox');await contains('Ordinary historical public shout');await excludes('Historical synthetic shout');pass('dev-home-discovery-browser.cjs');await layout();
   // Local search history: opt-in, actual form submission, persisted term.
   // The panel is revealed by the application module. DOMContentLoaded alone
   // is not a proof that a subsequent renderer event has finished rendering.
   const historyReady=async(p)=>{
    await p.locator('[data-rm-search-history]').waitFor({state:'visible',timeout:5000});
   };
   const historyCount=async(p,n,phase)=>{
    stage=label+'/search history '+phase;
    await historyReady(p);
    try{
     await p.waitForFunction(expected=>document.querySelectorAll('[data-history-replay]').length===expected,n,{timeout:5000});
    }catch(error){
     const actual=await p.locator('[data-history-replay]').count();
     throw Error('Expected '+n+' history entries, got '+actual+' after readiness ('+error.name+')');
    }
    assert.equal(await p.locator('[data-history-replay]').count(),n,stage);
   };
   await go('/search');await count('[data-rm-search-history]',1);await historyReady(page);
   const history=()=>page.evaluate(()=>JSON.parse(localStorage.getItem('rmarchiv.search-history.v1')));
   assert.equal(await page.locator('#rm-history-enable').isChecked(),false);assert.equal(await history(),null);
   await page.locator('#rm-history-enable').check();
   assert.equal((await history()).enabled,true);
   await page.locator('#rm-page-term').fill('UnsubmittedSyntheticHistory');assert.deepEqual((await history()).items,[]);
   await page.locator('#rm-page-term').fill('FrowFixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   await historyCount(page,1,'first submission');
   assert.ok((await page.locator('[data-rm-search-history]').innerText()).includes('FrowFixture'));
   assert.equal((await history()).enabled,true);assert.ok((await history()).items.some(x=>x.term==='FrowFixture'));
   if(locale==='de'){
    const term=page.locator('#rm-page-term');await term.fill('FrowFixture');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
    assert.equal((await history()).items.length,1);
    await page.evaluate(()=>localStorage.setItem('rmarchiv.search-history.v1',JSON.stringify({enabled:true,items:[{term:'<img src=x onerror=alert(1)>',category:'games'},{term:'ignored',category:'messages'},...Array.from({length:12},(_,i)=>({term:'Synthetic history '+i,category:'developers'}))]})));
    stage=label+'/search history reload';
    const reloaded=await page.reload({waitUntil:'domcontentloaded'});
    assert.equal(reloaded.status(),200,stage);
    assert.equal(reloaded.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    await historyCount(page,10,'bounded reload');await count('[data-rm-search-history] img',0);
    assert.ok((await page.locator('[data-history-replay]').first().textContent()).includes('<img src=x onerror=alert(1)>'));
    stage=label+'/search history keyboard removal';
    await page.locator('[data-history-remove]').first().focus();await page.keyboard.press('Enter');
    await historyCount(page,9,'keyboard removal');
    assert.equal((await history()).items.length,9,stage+' persisted count');
    assert.ok(!(await history()).items.some(x=>x.term.startsWith('<img')),stage+' persisted removal');
   }
   await layout();
   if(locale==='de'){
    const other=await ctx.newPage();
    try{
     stage=label+'/search history second tab navigation';
     const response=await other.goto(origin+'/search',{waitUntil:'domcontentloaded'});
     assert.equal(response.status(),200);
     assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
     await historyCount(other,9,'second tab');
     await page.locator('[data-rm-history-clear]').click();assert.deepEqual((await history()).items,[]);
     await other.waitForFunction(()=>document.querySelectorAll('[data-history-replay]').length===0);
    }finally{await other.close();}
   }else{await page.locator('[data-rm-history-clear]').click();assert.deepEqual((await history()).items,[]);}
   await page.locator('#rm-history-enable').uncheck();assert.equal(await history(),null);pass('dev-search-history-browser.cjs');
   counts.roles++;
  }finally{await ctx.close();}
 }
 if(mode==='after'){
  const ctx=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,locale:'de-DE'});
  try{
   await ctx.route('**/*',r=>{const u=new URL(r.request().url()),m=r.request().method();return u.origin===origin&&(m==='GET'||(m==='POST'&&u.pathname==='/search'))?r.continue():r.abort();});
   const page=await ctx.newPage();
   stage='No-JS public and negative controls';
   assert.equal((await page.goto(origin+'/games/'+c.publicGame)).status(),200);
   assert.equal(await page.locator('[data-game-share]').count(),1);
   assert.equal(await page.locator('[data-share-url]').inputValue(),origin+'/games/'+c.publicGame);
   assert.equal(await page.locator('[data-share-copy]').isVisible(),false);
   assert.equal((await page.goto(origin+'/games/3794')).status(),404);
   assert.equal((await page.goto(origin+'/search/relevance/asc/FrowFixture')).status(),200);
   assert.equal(await page.locator('[data-catalog-game="'+c.publicGame+'"]').count(),1);
   assert.equal(await page.locator('[data-rm-search-history]').isVisible(),false);
   await page.locator('#rm-page-term').fill('FrowFixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.equal(await page.locator('[data-catalog-game="'+c.publicGame+'"]').count(),1);
   counts.noJs=4;
  }finally{await ctx.close();}
  const blocked=await browser.newContext({ignoreHTTPSErrors:true,locale:'de-DE'});
  try{
   await blocked.route('**/*',r=>{const u=new URL(r.request().url()),m=r.request().method();return u.origin===origin&&(m==='GET'||(m==='POST'&&u.pathname==='/search'))?r.continue():r.abort();});
   await blocked.addInitScript(()=>{Object.defineProperty(window,'localStorage',{get(){throw new Error('Blocked synthetic storage')}})});
   const page=await blocked.newPage();stage='blocked local search history';
   assert.equal((await page.goto(origin+'/search')).status(),200);
   assert.ok((await page.locator('[data-rm-history-status]').textContent()).length);
   await page.locator('#rm-history-enable').click();assert.equal(await page.locator('#rm-history-enable').isChecked(),false);
   await page.locator('#rm-page-term').fill('FrowFixture');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
   assert.equal(await page.locator('[data-catalog-game="'+c.publicGame+'"]').count(),1);counts.historyBlocked=1;
  }finally{await blocked.close();}
  assert.equal(counts.roles,9);assert.ok(counts.layouts>=800);assert.equal(counts.downloads,1);assert.equal(counts.parity,9);
  assert.equal(counts.mutations,12);assert.ok(counts.audits>=20);assert.equal(counts.noJs,4);assert.equal(counts.historyBlocked,1);
  assert.deepEqual(Object.keys(matrix).sort(),Object.keys(contract).sort());
  for(const [name,entry] of Object.entries(contract))assert.equal(matrix[name],entry.minimum,name+' locale/role coverage');
  console.log('Historical script-family matrix PASS '+JSON.stringify(matrix));
 }
 console.log('Historical QA '+mode+' browser PASS '+JSON.stringify(counts));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0]);process.exitCode=1;}finally{if(browser)await browser.close();}})();
