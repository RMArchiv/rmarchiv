// DEV: mutate only existing marked QA library entry; keep note and restore markers.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3795,detail=origin+'/games/'+game;
const note='RMArchiv-QA-TEST-586 🎮 日本語 🧑‍💻 <b>synthetic</b>';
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
   if(m==='POST'&&u.pathname==='/library/games/'+game+'/mark'){
    const data=new URLSearchParams(r.request().postData()||'');
    if(!data.has('note')&&((data.get('field')==='favorite'&&['0','1'].includes(data.get('value')))||(data.get('field')==='status'&&['playing','completed'].includes(data.get('value')))))return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  stage='login';await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='fixture';await page.goto(detail);
  assert.ok((await page.locator('main h1').innerText()).includes('RMArchiv-QA-TEST-581 VOTE ONLY'));
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const marker=page.locator('[data-library-markers="'+game+'"]');
  const edit=origin+'/library/games/'+game;
  await page.goto(edit);assert.equal(await page.locator('#library-edit-note').inputValue(),note);
  let layouts=0,audits=0,mutations=0;
  const catalog=mode=>origin+'/games/index/title/desc?maker=1&language=1&letter=R&view='+mode;
  async function check(status,favorite){
   assert.equal(await marker.getAttribute('data-library-status'),status);
   assert.equal(await marker.getAttribute('data-library-favorite'),String(favorite));
   assert.ok(!(await page.locator('main').innerText()).includes(note));
  }
  async function act(field,value){
   const before=new URL(page.url());
   if(field==='status')await marker.locator('[data-library-status-select]').selectOption(value);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),marker.locator(field==='status'?'[data-library-status-save]':'[data-library-favorite-button]').click()]);
   const after=new URL(page.url());
   assert.equal(after.pathname,before.pathname);
   for(const [key,val] of before.searchParams)assert.equal(after.searchParams.get(key),val);
   assert.equal(after.hash,'#library-marker-'+game);mutations++;
  }
  stage='list favorite';await page.goto(catalog('list'));await check('playing',1);
  await act('favorite','0');await check('playing',0);
  stage='grid status';await page.goto(catalog('grid'));await check('playing',0);
  await act('status','completed');await check('completed',0);
  stage='detail restore';await page.goto(detail);await check('completed',0);
  await act('favorite','1');await check('completed',1);
  await act('status','playing');await check('playing',1);
  for(const path of [catalog('list'),catalog('grid'),detail]){
   const response=await page.goto(path);
   assert.equal(response.status(),200);
   assert.match(response.headers()['cache-control'],/no-store/);
   await check('playing',1);
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=path+' '+width+' '+theme;
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     assert.ok(await marker.isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(!(await page.locator('main').innerText()).includes('@props('));
     if([320,1440].includes(width)){
      await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
      const a=await page.evaluate(async id=>window.axe.run('#library-marker-'+id,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}),game);
      assert.deepEqual(a.violations.map(v=>v.id),[]);audits++;
     }
     layouts++;
    }
   }
  }
  stage='note unchanged';await page.goto(edit);assert.equal(await page.locator('#library-edit-note').inputValue(),note);
  stage='guest';const guest=await browser.newContext();try{
   const pg=await guest.newPage();
   for(const path of [catalog('list'),catalog('grid'),detail]){
    await pg.goto(path);assert.equal(await pg.locator('[data-library-markers]').count(),0);
   }
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,audits,mutations,noteIdentical:true,filtersPreserved:true,markersRestored:true,guestDenied:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,120));process.exitCode=1;}finally{if(browser)await browser.close();}})();
