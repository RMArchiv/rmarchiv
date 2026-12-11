'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='http://127.0.0.1:8001';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)
    throw Error('Disposable direct loopback CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const index='/library/resource-favorites';
const detail=id=>'/resources/gfx/tiles/'+id;
const [a,b]=fixture.resources;
const titles={'de-DE':'Meine Ressourcenfavoriten','en-US':'My resource favorites','es-ES':'Mis recursos favoritos'};
let stage='setup';
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-proxy-server']});
 let layouts=0,journeys=0,noJs=0,isolated=0;
 try {
  async function context(locale,js=true) {
   const ctx=await browser.newContext({locale,javaScriptEnabled:js,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   await ctx.route('**/*',r=>{
    const q=r.request(),u=new URL(q.url());
    if(u.origin!==origin)return r.abort();
    if(q.method()==='POST'&&['/login',index+'/'+a].includes(u.pathname)&&!u.search)return r.continue();
    if(!['GET','HEAD'].includes(q.method()))return r.abort();
    if(/\/(?:download|export)(?:\/|$)/.test(u.pathname))return r.abort();
    return r.continue();
   });
   return ctx;
  }
  async function login(ctx,role) {
   const p=await ctx.newPage();
   p.setDefaultTimeout(10000);
   assert.equal((await p.goto(origin+'/login',{waitUntil:'domcontentloaded'})).status(),200);
   await p.locator('#email').fill('ci-resource-favorites-'+role+'@example.invalid');
   await p.locator('#password').fill('fixture-password-not-for-deployment');
   await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.locator('form[action$="/login"] button[type=submit]').click()]);
   assert.equal(new URL(p.url()).pathname,'/');
   return p;
  }
  function headers(r){
   assert.equal(r.status(),200);
   assert.match(r.headers()['cache-control']??'',/no-store/);
   assert.equal(r.headers()['referrer-policy'],'no-referrer');
   assert.equal(r.headers()['etag'],undefined);
  }
  async function layout(p){
   for(const width of [320,390,768,1024,1440]){
    await p.setViewportSize({width,height:900});
    assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow at '+width);
    layouts++;
   }
  }
  async function navigate(p,path){
   const r=await p.goto(origin+path,{waitUntil:'load'});
   headers(r);
   return r;
  }
  async function submit(p,state){
   const form=p.locator('[data-resource-favorite-form="'+a+'"]');
   const button=form.locator('button[type=submit]');
   assert.equal(await button.getAttribute('data-resource-favorite-state'),state);
   assert.ok((await button.getAttribute('aria-label')).includes('CI Resource favorite A'));
   assert.ok(await form.locator('input[name="_token"]').inputValue());
   assert.equal(await form.locator('input[name="generation"]').inputValue(),'0');
   await button.focus();
   assert.ok(await button.evaluate(el=>el===document.activeElement));
   const [post,landing]=await Promise.all([
    p.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===index+'/'+a),
    p.waitForNavigation({waitUntil:'load'}),
    button.press('Enter'),
   ]);
   headers(landing);
   assert.equal(post.status(),303);
   assert.match(post.headers()['cache-control']??'',/no-store/);
   await p.waitForURL(origin+index,{waitUntil:'load'});
   assert.ok(await p.locator('[data-resource-favorites-index] [role=status]').isVisible());
  }
  for(const locale of Object.keys(titles)){
   for(const theme of ['classic','modern']){
    stage=locale+' '+theme;
    const ctx=await context(locale);
    try{
     const p=await login(ctx,'a');
     await p.locator('#rm-theme-footer').selectOption(theme);
     await navigate(p,detail(a));
     assert.equal(await p.locator('html').getAttribute('data-rm-theme'),theme);
     await layout(p);
     await submit(p,'unsaved');
     assert.equal(await p.locator('main h1').innerText(),titles[locale]);
     assert.ok(await p.locator('[data-resource-favorite-row="'+a+'"]').isVisible());
     assert.equal(await p.locator('[data-resource-favorite-row="'+b+'"]').count(),0);
     await layout(p);
     await navigate(p,detail(a));
     assert.equal(await p.locator('[data-resource-favorite-state]').getAttribute('data-resource-favorite-state'),'saved');
     await navigate(p,index);
     await submit(p,'saved');
     assert.ok(await p.locator('[data-resource-favorites-empty]').isVisible());
     journeys++;
    }finally{await ctx.close();}
   }
   stage=locale+' native no JS';
   const ctx=await context(locale,false);
   try{
    const p=await login(ctx,'a');
    await navigate(p,detail(a));
    await submit(p,'unsaved');
    assert.equal(await p.locator('main h1').innerText(),titles[locale]);
    await submit(p,'saved');
    assert.ok(await p.locator('[data-resource-favorites-empty]').isVisible());
    noJs++;
   }finally{await ctx.close();}
  }
  stage='second account isolation';
  const ctx=await context('en-US');
  try{
   const p=await login(ctx,'b');
   await navigate(p,index);
   assert.ok(await p.locator('[data-resource-favorite-row="'+b+'"]').isVisible());
   assert.equal(await p.locator('[data-resource-favorite-row="'+a+'"]').count(),0);
   await navigate(p,detail(a));
   assert.equal(await p.locator('[data-resource-favorite-state]').getAttribute('data-resource-favorite-state'),'unsaved');
   isolated++;
  }finally{await ctx.close();}
  stage='guest';
  const guest=await context('en-US');
  try{
   const p=await guest.newPage();
   assert.equal((await p.goto(origin+detail(a),{waitUntil:'load'})).status(),200);
   assert.equal(await p.locator('[data-resource-favorite-form],[data-resource-favorites-nav]').count(),0);
   const r=await p.goto(origin+index,{waitUntil:'domcontentloaded'});
   assert.equal(r.status(),401);
   assert.match(r.headers()['cache-control']??'',/no-store/);
  }finally{await guest.close();}
  console.log(JSON.stringify({layouts,journeys,noJs,isolated}));
 }catch(error){console.error('Resource favorites browser FAIL '+stage+': '+error.message);process.exitCode=1;}
 finally{await browser.close();}
})();
