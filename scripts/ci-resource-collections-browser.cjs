'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='http://127.0.0.1:8002';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin||
 process.env.RMARCHIV_RESOURCE_COLLECTIONS_BROWSER_ENABLED!=='true')
 throw Error('Disposable direct loopback CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const index='/library/resource-collections';
const [a,b]=fixture.resources;
const resource=id=>'/resources/gfx/tiles/'+id;
const titles={'de-DE':'Meine Ressourcensammlungen','en-US':'My resource collections','es-ES':'Mis colecciones de recursos'};
const errorTitles={'de-DE':'Sammlungsanfrage konnte nicht abgeschlossen werden','en-US':'Collection request could not be completed','es-ES':'No se pudo completar la solicitud de colección'};
let stage='setup';
(async()=>{
 const browser=await chromium.launch({headless:true,args:['--no-proxy-server']});
 let layouts=0,journeys=0,noJs=0,isolated=0,errors=0,actor=0;
 try {
  async function context(locale,js=true) {
   const ctx=await browser.newContext({locale,javaScriptEnabled:js,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
   let owned=null;
   await ctx.route('**/*',r=>{
    const q=r.request(),u=new URL(q.url());
    if(u.origin!==origin)return r.abort();
    if(q.method()==='POST'&&!u.search&&(['/login',index].includes(u.pathname)||
     (owned!==null&&[owned+'/rename',owned+'/remove',owned+'/items/'+a].includes(u.pathname))))return r.continue();
    if(!['GET','HEAD'].includes(q.method()))return r.abort();
    if(/\/(?:download|export)(?:\/|$)/.test(u.pathname))return r.abort();
    return r.continue();
   });
   return {ctx,setOwned:path=>{assert.match(path,/^\/library\/resource-collections\/[1-9][0-9]*$/);assert.notEqual(path,index+'/'+fixture.foreign);owned=path;}};
  }
  async function login(ctx,role) {
   const p=await ctx.newPage();
   p.setDefaultTimeout(10000);
   assert.equal((await p.goto(origin+'/login',{waitUntil:'domcontentloaded'})).status(),200);
   await p.locator('#email').fill('ci-resource-collections-'+role+'@example.invalid');
   await p.locator('#password').fill('fixture-password-not-for-deployment');
   await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.locator('form[action$="/login"] button[type=submit]').click()]);
   assert.equal(new URL(p.url()).pathname,'/');
   return p;
  }
  function headers(r,status=200){
   assert.equal(r.status(),status);
   assert.match(r.headers()['cache-control']??'',/no-store/);
   assert.equal(r.headers()['referrer-policy'],'no-referrer');
   assert.match(r.headers()['x-robots-tag']??'',/noindex/);
   assert.equal(r.headers()['etag'],undefined);
   assert.equal(r.headers()['last-modified'],undefined);
  }
  async function layout(p){
   for(const width of [320,390,768,1024,1440]){
    await p.setViewportSize({width,height:900});
    assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow at '+width);
    layouts++;
   }
  }
  async function navigate(p,path,status=200){
   const r=await p.goto(origin+path,{waitUntil:'load'});
   headers(r,status);
   return r;
  }
  async function submit(p,form,path,landing){
   const button=form.locator('button[type=submit]');
   assert.ok(await form.locator('input[name="_token"]').inputValue());
   assert.equal(await form.locator('input[name="generation"]').inputValue(),'0');
   await button.focus();
   assert.ok(await button.evaluate(el=>el===document.activeElement));
   const [post,response]=await Promise.all([
    p.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===path),
    p.waitForNavigation({waitUntil:'load'}),
    button.press('Enter'),
   ]);
   headers(post,303);
   headers(response);
   if(landing)assert.equal(new URL(p.url()).pathname,landing);
   assert.ok(await p.locator('[role=status]').filter({hasText:/aktualisiert|updated|actualizada/i}).isVisible());
  }
  async function rejected(p,form,path,status,locale){
   const [response]=await Promise.all([
    p.waitForNavigation({waitUntil:'load'}),
    form.locator('button[type=submit]').press('Enter'),
   ]);
   assert.equal(new URL(p.url()).pathname,path);
   headers(response,status);
   assert.equal(await p.locator('main h1').innerText(),errorTitles[locale]);
   assert.equal(await p.locator('[data-resource-collection-error]').getAttribute('data-resource-collection-error'),String(status));
   assert.equal(await p.locator('[data-resource-collection-error] a').getAttribute('href'),index);
   assert.ok(!(await p.locator('body').innerText()).includes('CI foreign private collection'));
   errors++;
  }
  async function journey(locale,theme,js){
   const session=await context(locale,js);
   try{
    const p=await login(session.ctx,++actor);
    if(js)await p.locator('#rm-theme-footer').selectOption(theme);
    await navigate(p,index);
    if(js)assert.equal(await p.locator('html').getAttribute('data-rm-theme'),theme);
    assert.equal(await p.locator('main h1').innerText(),titles[locale]);
    assert.ok(await p.locator('[data-resource-collections-empty]').isVisible());
    assert.equal(await p.getByText('CI foreign private collection',{exact:true}).count(),0);
    if(js)await layout(p);
    const create=p.locator('[data-resource-collection-create]');
    const title='CI private '+actor+' '+('A'.repeat(65));
    await create.locator('input[name=title]').fill(title);
    await submit(p,create,index,null);
    const own=new URL(p.url()).pathname;
    session.setOwned(own);
    const id=own.split('/').pop();
    assert.equal(await p.locator('main h1').innerText(),title);
    assert.ok(await p.locator('[data-resource-collection-items-empty]').isVisible());
    if(js)await layout(p);
    const rename=p.locator('[data-resource-collection-rename]');
    const newTitle='CI renamed '+actor+' 🎮';
    await rename.locator('input[name=title]').fill(newTitle);
    await submit(p,rename,own+'/rename',own);
    assert.equal(await p.locator('main h1').innerText(),newTitle);
    await navigate(p,resource(a));
    const choice=p.locator('[data-resource-collection-choice="'+id+'"]');
    assert.equal(await choice.locator('input[name=value]').inputValue(),'1');
    assert.equal(await p.locator('[data-resource-collection-choice="'+fixture.foreign+'"]').count(),0);
    if(js)await layout(p);
    await submit(p,choice,own+'/items/'+a,own);
    assert.ok(await p.locator('[data-resource-collection-item="'+a+'"]').isVisible());
    assert.equal(await p.locator('[data-resource-collection-item="'+b+'"]').count(),0);
    await navigate(p,resource(a));
    assert.equal(await choice.locator('input[name=value]').inputValue(),'0');
    await navigate(p,own);
    if(js)await layout(p);
    // Stale rename uses the real form and server-side revision fence.
    await rename.locator('input[name=title]').fill('CI private rejected payload');
    await rename.locator('input[name=revision]').evaluate(el=>el.value='0');
    await rejected(p,rename,own+'/rename',409,locale);
    assert.ok(!(await p.locator('body').innerText()).includes('CI private rejected payload'));
    if(js)await layout(p);
    await navigate(p,index+'/'+fixture.foreign,404);
    assert.ok(!(await p.locator('body').innerText()).includes('CI foreign private collection'));
    await navigate(p,own);
    await submit(p,p.locator('[data-resource-collection-item="'+a+'"] form'),own+'/items/'+a,own);
    assert.ok(await p.locator('[data-resource-collection-items-empty]').isVisible());
    const del=p.locator('[data-resource-collection-delete]');
    const checkbox=del.locator('input[name=confirm]');
    assert.equal(await checkbox.getAttribute('required'),'');
    assert.equal(await checkbox.isChecked(),false);
    // Native required validation prevents unconfirmed form submission.
    await del.locator('button').press('Enter');
    assert.equal(new URL(p.url()).pathname,own);
    assert.ok(await checkbox.evaluate(el=>!el.validity.valid));
    await checkbox.focus();
    await checkbox.press('Space');
    assert.ok(await checkbox.isChecked());
    await submit(p,del,own+'/remove',index);
    assert.ok(await p.locator('[data-resource-collections-empty]').isVisible());
    if(js)journeys++;else noJs++;
   }finally{await session.ctx.close();}
  }
  for(const locale of Object.keys(titles)){
   for(const theme of ['classic','modern']){
    stage=locale+' '+theme;
    await journey(locale,theme,true);
   }
   stage=locale+' native no JS';
   await journey(locale,'modern',false);
  }
  stage='second account isolation';
  const owner=await context('en-US');
  try{
   const p=await login(owner.ctx,'owner');
   await navigate(p,index);
   assert.equal(await p.locator('[data-resource-collection-row]').count(),1);
   assert.ok(await p.locator('[data-resource-collection-row="'+fixture.foreign+'"]').isVisible());
   await navigate(p,index+'/'+fixture.foreign);
   assert.ok(await p.locator('[data-resource-collection-item="'+b+'"]').isVisible());
   assert.equal(await p.locator('[data-resource-collection-item="'+a+'"]').count(),0);
   await navigate(p,resource(a));
   assert.equal(await p.locator('[data-resource-collection-choice="'+fixture.foreign+'"] input[name=value]').inputValue(),'1');
   isolated++;
  }finally{await owner.ctx.close();}
  stage='guest';
  const guest=await context('en-US');
  try{
   const p=await guest.ctx.newPage();
   await navigate(p,resource(a));
   assert.equal(await p.locator('[data-resource-collection-memberships],[data-resource-collections-nav]').count(),0);
   await navigate(p,index,401);
   assert.equal(await p.locator('[data-resource-collection-error]').getAttribute('data-resource-collection-error'),'401');
   assert.ok(!(await p.locator('body').innerText()).includes('CI foreign private collection'));
  }finally{await guest.ctx.close();}
  assert.deepEqual({journeys,noJs,isolated,errors,actor},{journeys:6,noJs:3,isolated:1,errors:9,actor:9});
  console.log(JSON.stringify({layouts,journeys,noJs,isolated,errors}));
 }catch(error){console.error('Resource collections browser FAIL '+stage+': '+error.message);process.exitCode=1;}
 finally{await browser.close();}
})();
