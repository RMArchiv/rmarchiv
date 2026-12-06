'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {X509Certificate,createHash}=require('node:crypto');
const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)throw Error('Disposable CI only.');
const f=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const mode=process.argv[3];
assert.ok(['disabled','off','on'].includes(mode));
const pin=createHash('sha256').update(new X509Certificate(fs.readFileSync(process.env.RMARCHIV_CI_TLS_CERT)).publicKey.export({type:'spki',format:'der'})).digest('base64');
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
// All traffic must use the Chromium loopback proxy/pinned TLS, never APIRequestContext.
const request=(page,path,method='GET',headers={},body=null)=>page.evaluate(async({path,method,headers,body})=>{
 if(new URL(path,location.origin).origin!==location.origin)throw Error('origin');
 const r=await fetch(path,{method,headers:{Accept:'application/json','Content-Type':'application/json',...headers},body,credentials:'same-origin',cache:'no-store',redirect:'error'});
 return {status:r.status,data:await r.json().catch(()=>null)};
},{path,method,headers,body});
const base='/playermv/'+f.file+'/play';
const saves='/mv-player/'+f.file+'/saves';
const time='/playtime/data/mv/'+f.file+'/';
let stage='setup';
(async()=>{
 const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>','--ignore-certificate-errors-spki-list='+pin]});
 try{
  let member;
  const contexts=[];
  for(const role of ['member','admin']){
   stage=mode+' '+role+' login';
   const ctx=await browser.newContext({locale:'en-US',serviceWorkers:'block',viewport:{width:1280,height:960}});
   contexts.push(ctx);
   await ctx.route(u=>u.origin!==origin||u.pathname!==time+'close'||u.search!=='',r=>{
    const req=r.request(),u=new URL(req.url());
    if(u.origin!==origin)return r.abort();
    if(u.pathname.startsWith('/mv-runtime/')&&!u.pathname.startsWith('/mv-runtime/'+f.file+'/'))return r.abort();
    if(req.method()==='POST'&&['/login','/logout','/library/privacy/all/erase',saves,saves+'/2',time+'start',time+'event',time+'close'].includes(u.pathname))return r.continue();
    if(!['GET','HEAD'].includes(req.method()))return r.abort();
    return r.continue();
   });
   const requests=[];
   ctx.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname.startsWith(time))requests.push(new URL(r.url()).pathname);});
   const page=await ctx.newPage();
   await page.goto(origin+'/login');
   await page.locator('#email').fill(f.accounts[role].email);
   await page.locator('#password').fill(f.password);
   await Promise.all([page.waitForNavigation(),page.locator('form[action$="/login"] button[type=submit]').click()]);
   stage=mode+' '+role+' launch';
   const launch=async()=>{
    const r=await page.goto(origin+base,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),mode==='disabled'?503:200);
    assert.match(r.headers()['cache-control'],/no-store/);
    if(mode==='disabled'){assert.equal(await page.locator('#mv-frame').count(),0);return;}
    assert.equal(await page.locator('#mv-frame').getAttribute('sandbox'),'allow-scripts');
    const frame=page.frameLocator('#mv-frame');
    await frame.locator('#fixture-state').filter({hasText:'synthetic'}).waitFor({timeout:20000});
    assert.deepEqual(JSON.parse(await frame.locator('#fixture-state').textContent()),{checks:{parent:'blocked',cookie:'blocked',storage:'blocked',indexedDB:'blocked',network:'blocked'},asset:{value:'synthetic'}});
    await page.waitForFunction(()=>document.querySelector('#mv-frame')?.dataset.runtimeState==='initialized');
    assert.equal(await frame.locator('#fixture-state').evaluate(n=>getComputedStyle(n).color),'rgb(0, 100, 0)');
    assert.equal(await page.locator('#fixture-state').count(),0);
    const n=await frame.locator('#fixture-canvas').evaluate(()=>Graphics.frameCount);
    await frame.locator('#fixture-canvas').evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
    assert.ok(await frame.locator('#fixture-canvas').evaluate(()=>Graphics.frameCount)>n);
    return frame;
   };
   let frame=await launch();
   if(mode==='disabled'){await ctx.close();continue;}
   assert.equal(await frame.locator('#fixture-save').textContent(),'empty');
   const panel=page.locator('[data-mv-playtime]');
   if(mode==='off'){
    assert.equal(await panel.count(),0);
    await frame.locator('#fixture-canvas').click();
    await sleep(2200);
    assert.equal(requests.length,0);
    await ctx.close();continue;
   }
   stage=role+' actual sandbox bridge save';
   const payload=JSON.stringify({fixture:role+' original'});
   await frame.locator('#fixture-input').fill(role+' original');
   const saving=page.waitForResponse(r=>new URL(r.url()).pathname===saves+'/2'&&r.request().method()==='POST');
   await frame.locator('#fixture-save-button').click();
   assert.equal((await saving).status(),200);
   assert.equal(await frame.locator('#fixture-save').textContent(),payload);
   stage=role+' persisted save readback';
   const getSaves=async()=>{const r=await request(page,'/savegames/'+f.file);assert.equal(r.status,200);return r.data;};
   const saved=(await getSaves())[2];
   assert.equal(JSON.parse(saved).save,Buffer.from(payload).toString('base64'));
   stage=role+' actual sandbox bridge reload';
   frame=await launch();
   assert.equal(await frame.locator('#fixture-save').textContent(),payload);
   stage=role+' sandbox tracking opt-in';
   const state=name=>page.waitForFunction(name=>{const p=document.querySelector('[data-mv-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset[name+'Label'];},name,{timeout:15000});
   const observe=(kind,event)=>page.waitForResponse(r=>new URL(r.url()).pathname===time+kind&&r.request().method()==='POST'&&(!event||r.request().postDataJSON().event===event),{timeout:25000});
   const before=requests.length;
   await frame.locator('#fixture-canvas').click();await sleep(2200);assert.equal(requests.length,before);
   await panel.locator('button').click();await state('waiting');await sleep(2200);assert.equal(requests.length,before);
   stage=role+' sandbox tracking focus';
   await page.bringToFront();
   const canvas=frame.locator('#fixture-canvas');
   const starting=observe('start');
   await canvas.click();
   await page.waitForFunction(()=>document.hasFocus()&&!document.hidden&&document.activeElement===document.getElementById('mv-frame'),{},{timeout:10000});
   assert.equal(await canvas.evaluate(n=>document.hasFocus()&&!document.hidden&&document.activeElement===n),true);
   stage=role+' sandbox tracking trusted input/start';
   // The pointerdown which transfers focus may precede the focus transition.
   // Send another real input only once both documents have verified focus.
   await canvas.press('ArrowRight');
   const started=await starting;assert.equal(started.status(),200);
   const start=(await started.json()).data;
   assert.equal(start.state,'active');
   assert.equal(start.seconds,0);
   stage=role+' sandbox tracking heartbeat';
   const beat=await observe('event','heartbeat');assert.equal(beat.status(),200);
   const heartbeat=(await beat.json()).data;assert.ok(heartbeat.seconds>=14&&heartbeat.seconds<=25);
   stage=role+' sandbox tracking end';
   const ending=observe('event','end');await panel.locator('button').click();
   const ended=await ending;assert.equal(ended.status(),200);
   const receipt=(await ended.json()).data;assert.equal(receipt.state,'ended');assert.ok(receipt.seconds>=heartbeat.seconds);
   const creds=await panel.evaluate(p=>({ticket:p.dataset.ticket,bridge:p.dataset.channel,csrf:p.dataset.csrf}));
   const headers={'X-MV-Ticket':creds.ticket,'X-MV-Bridge':creds.bridge,'X-CSRF-TOKEN':creds.csrf};
   if(role==='member') {
    member={ctx,page,frame,headers,start,receipt,saved};
   } else {
    stage='foreign capabilities and member erasure';
    assert.notEqual(saved,member.saved);
    assert.equal((await request(page,saves,'POST',{...member.headers,'X-CSRF-TOKEN':creds.csrf})).status,403);
    const erasure=await member.ctx.newPage();
    await erasure.goto(origin+'/library/privacy/all');
    const form=erasure.locator('form[action$="/library/privacy/all/erase"]');
    const generation=await form.locator('input[name="generation"]').inputValue();
    const eraseResponse=erasure.waitForResponse(r=>new URL(r.url()).pathname==='/library/privacy/all/erase'&&r.request().method()==='POST');
    await form.locator('input[name=confirm]').check();
    await form.locator('button[type=submit]').click();
    assert.equal((await eraseResponse).status(),302);
    await erasure.locator('[role=status].alert-success').waitFor();
    assert.equal((await request(member.page,saves+'/2','POST',member.headers,member.saved)).status,409);
    assert.equal((await request(member.page,time+'start','POST',member.headers,JSON.stringify({game_id:f.game,gamefile_id:f.file,session_key:'00000000-0000-4000-8000-000000000057',generation:Number(generation)+1}))).status,409);
    assert.deepEqual((await request(member.page,'/savegames/'+f.file)).data,[]);
    assert.equal((await getSaves())[2],saved);
    // New launch has the new generation and reads an empty save map.
    await member.page.reload();
    await member.page.frameLocator('#mv-frame').locator('#fixture-save').filter({hasText:'empty'}).waitFor({timeout:20000});
    const runtime=await page.locator('#mv-frame').getAttribute('src');
    const logout=page.waitForResponse(r=>new URL(r.url()).pathname==='/logout'&&r.request().method()==='POST');
    await page.locator('form[action$="/logout"]').evaluate(form=>form.requestSubmit());
    assert.equal((await logout).status(),302);
    await page.waitForURL(origin+'/');
    assert.equal((await request(page,runtime)).status,404);
    fs.writeFileSync(process.argv[4],JSON.stringify({hash:createHash('sha256').update(saved).digest('hex'),key:receipt.session_key,seconds:receipt.seconds,sequence:receipt.sequence}),{flag:'wx',mode:0o600});
   }
   console.log(role+': original synthetic MV adapter, isolated browser start, save/reload and opt-in tracking PASS (not actual MV engine)');
  }
  for(const ctx of contexts)await ctx.close();
  console.log('MV adapter '+mode+' browser PASS');
 }finally{await browser.close();}
})().catch(e=>{console.error('MV stage: '+stage+' ('+e.name+')');process.exitCode=1;});
