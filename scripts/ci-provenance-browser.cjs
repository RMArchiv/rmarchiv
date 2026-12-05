// Real browser form submissions, separate sessions, disposable loopback CI ONLY.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!=='https://dev.rmarchiv.de:8443')throw new Error('Disposable CI only');
const origin='https://dev.rmarchiv.de:8443';
const label='CI private provenance source 608';
const evidence=['CI PRIVATE 608 first <script>','CI PRIVATE 608 correction rejected','CI PRIVATE 608 final correction'];
let stage='setup';
(async()=>{
 const f=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 assert.ok(Number.isSafeInteger(f.game)&&f.game>0&&Number.isSafeInteger(f.file)&&f.file>0);
 const base='/preservation/games/'+f.game, sources=base+'/sources';
 const publicPath='/games/'+f.game;
 const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']});
 const contexts=[];
 const results=[];
 let posts=0;
 try{
  async function session(role,locale='en'){
   const ctx=await browser.newContext({locale:{en:'en-US',de:'de-DE',es:'es-ES'}[locale],ignoreHTTPSErrors:true,acceptDownloads:false,serviceWorkers:'block',viewport:{width:1440,height:900}});
   contexts.push(ctx);
   const state={role,ctx,page:await ctx.newPage(),armed:null};
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    if(m==='GET'||m==='HEAD'||(role!=='guest'&&m==='POST'&&u.pathname==='/login'))return r.continue();
    if(state.armed&&m==='POST'&&u.pathname===state.armed.path){
     const data=new URLSearchParams(r.request().postData()??'');
     if(!data.get('_token')||!Object.entries(state.armed.fields).every(([k,v])=>data.get(k)===String(v)))return r.abort();
     if(state.armed.positive!==false)posts++;
     state.armed=null;return r.continue();
    }
    return r.abort();
   });
   const login=await state.page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   assert.equal(login.headers()['x-rmarchiv-test-proxy'],'loopback-only');
   if(role!=='guest'){
    await state.page.locator('#email').fill(f.accounts[role].email);
    await state.page.locator('#password').fill(f.password);
    await Promise.all([state.page.waitForNavigation({waitUntil:'domcontentloaded'}),state.page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(state.page.url()).pathname,'/login');
   }
   if(await state.page.locator('#cookies .cookies-close').isVisible())await state.page.locator('#cookies .cookies-close').click();
   return state;
  }
  async function go(s,path,code=200){
   const response=await s.page.goto(origin+path,{waitUntil:'domcontentloaded'});
   assert.equal(response.status(),code);
   assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
   if(path.startsWith(base)&&code===200){
    assert.match(response.headers()['cache-control'],/no-store/);
    assert.match(response.headers()['x-robots-tag'],/noindex/);
    assert.equal(response.headers()['referrer-policy'],'no-referrer');
    assert.equal(await s.page.locator('link[rel=canonical]').count(),0);
   }
   return response;
  }
  async function score(s,original){
   await go(s,base);
   assert.equal(await s.page.locator('[data-archive-criterion=original]').getAttribute('data-state'),original);
   assert.equal(await s.page.locator('[data-archive-criterion=integrity]').getAttribute('data-state'),'fulfilled');
   assert.equal((await s.page.locator('[data-archive-available]').innerText()).trim(),'1');
   const states=await s.page.locator('[data-archive-criterion]').evaluateAll(es=>es.map(e=>e.dataset.state));
   assert.equal(states.length,8);
   assert.equal((await s.page.locator('[data-archive-score]').innerText()).trim(),states.filter(x=>x==='fulfilled').length+' / '+states.filter(x=>x!=='not_applicable').length);
   assert.ok(!(await s.page.locator('main').innerText()).includes('CI PRIVATE 608'));
  }
  async function submit(s,form,button,path,fields){
   assert.equal(new URL(await form.getAttribute('action'),origin).pathname,path);
   s.armed={path,fields};
   const before=posts;
   const [response]=await Promise.all([
    s.page.waitForResponse(r=>new URL(r.url()).pathname===path&&r.request().method()==='POST'),
    s.page.waitForNavigation({waitUntil:'domcontentloaded'}),
    button.click()
   ]);
   assert.equal(response.status(),302);
   assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
   assert.equal(s.armed,null);
   assert.equal(posts,before+1);
   await s.page.waitForURL(origin+sources);
  }
  function card(s,id){return s.page.locator('[data-archive-source="'+id+'"]');}
  async function newest(s){
   const id=await s.page.locator('[data-archive-source]').first().getAttribute('data-archive-source');
   assert.match(id,/^[1-9]\d*$/);
   return id;
  }
  async function state(s,id,want){
   assert.equal(await card(s,id).locator('[data-source-state]').getAttribute('data-source-state'),want);
   assert.equal(await card(s,id).locator('[data-original-binding]').getAttribute('data-original-binding'),'bound');
  }
  async function enter(s,i,previous=null,revision=null){
   if(previous===null){
    await go(s,sources+'/create');
   }else{
    await go(s,sources);
    const link=card(s,previous).locator('[data-source-correct]');
    await Promise.all([s.page.waitForNavigation({waitUntil:'domcontentloaded'}),link.click()]);
    assert.equal(new URL(s.page.url()).pathname,sources+'/'+previous+'/correct');
   }
   const form=s.page.locator('[data-archive-source-form] form');
   await form.locator('#source-kind').selectOption('original_file');
   await form.locator('#source-file').selectOption(String(f.file));
   await form.locator('#source-label').fill(label);
   await form.locator('#source-date').fill('2000-01-01');
   await form.locator('#source-url').fill('https://example.invalid/ci-provenance-608');
   await form.locator('#source-original').fill('synthetic-original.zip');
   await form.locator('#source-evidence').fill(evidence[i]);
   const fields={kind:'original_file',gamefile_id:f.file,source_label:label,source_date:'2000-01-01',source_url:'https://example.invalid/ci-provenance-608',original_name:'synthetic-original.zip',evidence:evidence[i]};
   if(previous!==null){
    assert.equal(await form.locator('[name=revision]').inputValue(),String(revision));
    await form.locator('#source-confirm').check();
    fields.revision=revision;fields.confirm='1';
   }
   await submit(s,form,form.locator('button[type=submit]'),previous===null?sources:sources+'/'+previous+'/correct',fields);
   const id=await newest(s);
   await state(s,id,'pending');
   assert.equal(await card(s,id).locator('button[name=decision]').count(),0);
   assert.ok((await card(s,id).innerText()).includes(evidence[i]));
   assert.equal(await card(s,id).locator('script').count(),0);
   if(previous!==null)await state(s,previous,'withdrawn');
   return id;
  }
  async function review(s,id,decision){
   await go(s,sources);
   const form=card(s,id).locator('form[action$="/review"]');
   assert.equal(await form.locator('[name=revision]').inputValue(),'1');
   await submit(s,form,form.locator('button[value="'+decision+'"]'),sources+'/'+id+'/review',{revision:'1',decision});
   await state(s,id,decision==='approve'?'approved':'rejected');
  }
  async function csrf(s){
   // Obtain the session's actual CSRF token from the rendered login/logout or other native form.
   await go(s,s.role==='guest'?'/login':publicPath);
   const input=s.page.locator('input[name=_token]').first();
   assert.ok(await input.count()>0);
   const token=await input.getAttribute('value');
   assert.ok(token&&token.length>=32);
   return token;
  }
  async function rejectedPost(s,path,fields,status){
   const token=await csrf(s);
   // Forge only this exact synthetic negative action as a native form.
   // Native navigation preserves the HTTP redirect chain even for guests;
   // fetch redirect:manual may hide the intermediate response from Playwright.
   s.armed={path,fields,positive:false};
   await s.page.evaluate(({path,fields,token})=>{
    const form=document.createElement('form');
    form.method='POST';form.action=path;form.id='ci-denied-provenance-form';
    for(const [name,value] of Object.entries({...fields,_token:token})){
     const input=document.createElement('input');
     input.type='hidden';input.name=name;input.value=String(value);form.append(input);
    }
    const button=document.createElement('button');
    button.type='submit';button.textContent='CI forbidden action';form.append(button);
    document.querySelector('main').prepend(form);
   },{path,fields,token});
   const [navigation]=await Promise.all([
    s.page.waitForNavigation({waitUntil:'domcontentloaded'}),
    s.page.locator('#ci-denied-provenance-form button').click()
   ]);
   assert.equal(s.armed,null);
   const request=status===302?navigation.request().redirectedFrom():navigation.request();
   assert.ok(request);
   assert.equal(request.method(),'POST');
   assert.equal(new URL(request.url()).pathname,path);
   const res=await request.response();
   assert.equal(res.headers()['x-rmarchiv-test-proxy'],'loopback-only');
   assert.equal(res.status(),status);
   if(status===302)assert.equal(new URL(s.page.url()).pathname,'/login');
  }
  async function privacy(s){
   const response=await go(s,publicPath);
   const body=await response.text();
   assert.ok(!body.includes(label)&&!body.includes('CI PRIVATE 608')&&!body.includes('ci-provenance-608')&&!body.includes('original_check_id'));
   for(const p of ['/api/games/'+f.game,'/api/v3/games/'+f.game,'/api/v3/games/'+f.game+'/gamefiles']){
    const result=await s.page.evaluate(async ({p,label})=>{
     const res=await fetch(p,{headers:{Accept:'application/json'},redirect:'manual'});
     const body=await res.text();
     return {status:res.status,proxy:res.headers.get('x-rmarchiv-test-proxy'),private:body.includes(label)||body.includes('CI PRIVATE 608')||body.includes('ci-provenance-608')||body.includes('original_check_id')};
    },{p,label});
    assert.deepEqual(result,{status:200,proxy:'loopback-only',private:false});
   }
  }
  stage='independent logins';
  const owner=await session('owner'),admin=await session('admin'),moderator=await session('moderator'),member=await session('member'),guest=await session('guest');
  stage='initial score';
  await score(owner,'unknown');
  await go(owner,sources);
  assert.ok(await owner.page.locator('[data-source-empty]').isVisible());
  stage='owner record';
  const first=await enter(owner,0);
  await score(owner,'unknown');
  stage='forbidden roles';
  for(const s of [moderator,member,guest]){
   stage='forbidden read '+s.role;
   for(const p of [base,sources,sources+'/create',sources+'/'+first+'/correct']){
    const response=await s.page.goto(origin+p,{waitUntil:'domcontentloaded'});
    if(s.role==='guest'){
     assert.equal(new URL(s.page.url()).pathname,'/login');
     const prior=await response.request().redirectedFrom().response();
     assert.equal(prior.status(),302);
     assert.equal(prior.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    }else{
     assert.equal(response.status(),403);
    }
    assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    assert.ok(!(await response.text()).includes('CI PRIVATE 608'));
   }
   stage='forbidden review '+s.role;
   await rejectedPost(s,sources+'/'+first+'/review',{revision:'1',decision:'approve'},s.role==='guest'?302:403);
   stage='public privacy '+s.role;
   await privacy(s);
   results.push({role:s.role,read:'DENIED',write:'DENIED',publicPrivacy:'PASS'});
  }
  stage='self review denied';
  await rejectedPost(owner,sources+'/'+first+'/review',{revision:'1',decision:'approve'},403);
  stage='independent approval';
  await review(admin,first,'approve');
  await score(owner,'fulfilled');
  await privacy(owner);await privacy(admin);
  stage='stale review conflict';
  await rejectedPost(admin,sources+'/'+first+'/review',{revision:'1',decision:'approve'},409);
  stage='owner correction';
  const second=await enter(owner,1,first,2);
  assert.notEqual(second,first);
  await score(owner,'unknown');
  stage='independent rejection';
  await review(admin,second,'reject');
  await score(owner,'unknown');
  stage='second correction';
  const third=await enter(owner,2,second,2);
  assert.notEqual(third,second);
  stage='second approval';
  await review(admin,third,'approve');
  await score(owner,'fulfilled');
  stage='explicit withdrawal';
  await go(admin,sources);
  const c=card(admin,third);
  await c.locator('details > summary').click();
  const form=c.locator('form[action$="/withdraw"]');
  assert.equal(await form.locator('[name=revision]').inputValue(),'2');
  await form.locator('[name=reason]').fill('CI synthetic withdrawal 608');
  await form.locator('[name=confirm]').check();
  await submit(admin,form,form.locator('button[type=submit]'),sources+'/'+third+'/withdraw',{revision:'2',reason:'CI synthetic withdrawal 608',confirm:'1'});
  for(const id of [first,second,third])await state(admin,id,'withdrawn');
  assert.equal(await admin.page.locator('[data-archive-source]').count(),3);
  assert.equal(await admin.page.locator('[data-source-correct]').count(),0);
  await score(owner,'unknown');
  assert.equal(posts,7);
  results.push({role:'owner',read:'PASS',recordAndCorrect:'PASS',selfReview:'DENIED'});
  results.push({role:'admin',read:'PASS',approveRejectWithdraw:'PASS',staleRevision:'DENIED'});
  stage='history matrix';
  const rows=[];
  for(const locale of ['de','en','es']){
   // Reuse independent identities to keep the shared read throttle bounded.
   const s=await session(locale==='en'?'admin':'owner',locale);
   for(const surface of ['status','sources','form']){
    await go(s,{status:base,sources,form:sources+'/create'}[surface]);
    assert.equal(await s.page.locator('html').getAttribute('lang'),locale);
    const root=s.page.locator({status:'[data-archive-status]',sources:'[data-archive-sources]',form:'[data-archive-source-form]'}[surface]);
    assert.ok(await root.isVisible());
    if(surface==='sources'){
     assert.equal(await root.locator('[data-source-state=withdrawn]').count(),3);
     assert.equal(await root.locator('[data-original-binding=bound]').count(),3);
    }
    for(const [device,width,height] of [['desktop',1440,900],['mobile',390,844]]){
     for(const theme of ['classic','modern']){
      stage=[locale,surface,device,theme].join(' ');
      await s.page.setViewportSize({width,height});
      await s.page.locator('#rm-theme-footer').selectOption(theme);
      await s.page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
      assert.ok(await root.isVisible());
      assert.ok(await s.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      assert.ok(!(await root.innerText()).includes('preservation.original_binding_'));
      rows.push({locale,surface,device,theme,result:'PASS'});
     }
    }
   }
   await s.ctx.close();
  }
  assert.equal(rows.length,36);
  console.log(JSON.stringify({posts,roles:results,rows,isolated:true}));
 }catch(e){console.error('Isolated provenance UI failed at '+stage+': '+e.name+' '+String(e.message).slice(0,200));process.exitCode=1;}
 finally{await browser.close();}
})();
