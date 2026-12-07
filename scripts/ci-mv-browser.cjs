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
const closeReceiptFile=require('node:path').join(process.env.RUNNER_TEMP,'rm-mv-close-receipts');
const policyFile=require('node:path').join(process.env.RUNNER_TEMP,'rm-mv-proxy-policy.json');
assert.ok(Number.isInteger(f.file)&&f.file>0&&f.file<=4294967295);
const policyHeader='x-rmarchiv-test-mv-policy';
const proxyClosed=key=>fs.readFileSync(closeReceiptFile,'ascii').split('\n')
 .includes(createHash('sha256').update(key).digest('hex'));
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
 // Enforce the identical fixture/method restriction at the actual TLS proxy.
 // Playwright's wildcard CDP Fetch interception can lose native beacons even
 // when a route matcher excludes the close URL. Keep the pinned loopback-only
 // Chromium network configuration and never route these browser contexts.
 fs.writeFileSync(policyFile,JSON.stringify({file:f.file}),{flag:'wx',mode:0o600});
 let browser;
 try {
 browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>','--ignore-certificate-errors-spki-list='+pin]});
 try{
  let member;
  const contexts=[];
  for(const role of ['member','admin']){
   stage=mode+' '+role+' login';
   const ctx=await browser.newContext({locale:'en-US',serviceWorkers:'block',viewport:{width:1280,height:960}});
   contexts.push(ctx);
   // No renderer-bound request interception. The origin pin, resolver and
   // dead external proxy plus the TLS proxy's active fixture policy are the
   // network boundary. Attest it before any authenticated mutation.
   const requests=[];
   const closeKeys=new Set();
   ctx.on('request',r=>{
    const url=new URL(r.url());
    if(r.method()!=='POST'||url.origin!==origin||!url.pathname.startsWith(time))return;
    requests.push(url.pathname);
    if(url.pathname===time+'close'){
     // Record only the synthetic session identity, never beacon credentials.
     try{const key=r.postDataJSON()?.session_key;if(typeof key==='string')closeKeys.add(key);}catch(_){}
    }
   });
   const page=await ctx.newPage();
   const loginPage=await page.goto(origin+'/login');
   assert.equal(loginPage.status(),200);
   assert.equal(loginPage.headers()[policyHeader],'fixture-only');
   const blocked=await page.evaluate(async()=>{
    const r=await fetch('/__ci_mv_policy_negative_probe',{method:'POST'});
    return [r.status,r.headers.get('x-rmarchiv-test-mv-policy')];
   });
   assert.deepEqual(blocked,[403,'fixture-only'],'TLS proxy must reject unapproved mutation');
   const wrongFile=await page.evaluate(async file=>{
    const r=await fetch('/mv-runtime/'+file+'/__ci_policy_probe');
    return [r.status,r.headers.get('x-rmarchiv-test-mv-policy')];
   },f.file===1?2:1);
   assert.deepEqual(wrongFile,[403,'fixture-only'],'TLS proxy must reject foreign runtime');
   await page.locator('#email').fill(f.accounts[role].email);
   await page.locator('#password').fill(f.password);
   await Promise.all([page.waitForNavigation(),page.locator('form[action$="/login"] button[type=submit]').click()]);
   stage=mode+' '+role+' launch';
   const launch=async(target=page)=>{
    const r=await target.goto(origin+base,{waitUntil:'domcontentloaded'});
    assert.equal(r.status(),mode==='disabled'?503:200);
    assert.equal(r.headers()[policyHeader],'fixture-only');
    assert.match(r.headers()['cache-control'],/no-store/);
    if(mode==='disabled'){assert.equal(await target.locator('#mv-frame').count(),0);return;}
    assert.equal(await target.locator('#mv-frame').getAttribute('sandbox'),'allow-scripts');
    const frame=target.frameLocator('#mv-frame');
    await frame.locator('#fixture-state').filter({hasText:'synthetic'}).waitFor({timeout:20000});
    assert.deepEqual(JSON.parse(await frame.locator('#fixture-state').textContent()),{checks:{parent:'blocked',cookie:'blocked',storage:'blocked',indexedDB:'blocked',network:'blocked'},asset:{value:'synthetic'}});
    await target.waitForFunction(()=>document.querySelector('#mv-frame')?.dataset.runtimeState==='initialized');
    assert.equal(await frame.locator('#fixture-state').evaluate(n=>getComputedStyle(n).color),'rgb(0, 100, 0)');
    assert.equal(await target.locator('#fixture-state').count(),0);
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
   const creds=await panel.evaluate(p=>({ticket:p.dataset.ticket,bridge:p.dataset.bridge,csrf:p.dataset.csrf}));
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
    // Separate actual sandbox sessions after the original two-account save/erase proof.
    const lifecycle=[];
    const observeOn=(target,kind,event)=>target.waitForResponse(r=>new URL(r.url()).pathname===time+kind&&r.request().method()==='POST'&&(!event||r.request().postDataJSON().event===event),{timeout:25000});
    const armLifecycle=async(target)=>{
     const activeFrame=await launch(target);
     const controls=target.locator('[data-mv-playtime]');
     await target.bringToFront();
     await controls.locator('button').click();
     await target.waitForFunction(()=>{const p=document.querySelector('[data-mv-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset.waitingLabel;});
     const canvas=activeFrame.locator('#fixture-canvas');
     const startPending=observeOn(target,'start');
     await canvas.click();
     await target.waitForFunction(()=>document.hasFocus()&&!document.hidden&&document.activeElement===document.getElementById('mv-frame'));
     assert.equal(await canvas.evaluate(n=>document.hasFocus()&&!document.hidden&&document.activeElement===n),true);
     await canvas.press('ArrowRight');
     const response=await startPending;
     assert.equal(response.status(),200);
     const body=response.request().postDataJSON();
     const initial=(await response.json()).data;
     assert.equal(initial.state,'active');assert.equal(initial.seconds,0);
     const heartbeatResponse=await observeOn(target,'event','heartbeat');
     assert.equal(heartbeatResponse.status(),200);
     const heartbeat=(await heartbeatResponse.json()).data;
     assert.equal(heartbeat.session_key,initial.session_key);
     assert.equal(heartbeat.sequence,1);
     assert.ok(heartbeat.seconds>=14&&heartbeat.seconds<=25);
     const c=await controls.evaluate(p=>({ticket:p.dataset.ticket,bridge:p.dataset.bridge,csrf:p.dataset.csrf}));
     return {canvas,controls,body,heartbeat,headers:{'X-MV-Ticket':c.ticket,'X-MV-Bridge':c.bridge,'X-CSRF-TOKEN':c.csrf}};
    };
    const exactTerminal=(terminal,heartbeat)=>{
     assert.equal(terminal.session_key,heartbeat.session_key);
     assert.equal(terminal.state,'ended');
     assert.equal(terminal.seconds,heartbeat.seconds,'Runtime termination must not credit the unconfirmed tail');
     assert.equal(terminal.sequence,heartbeat.sequence+1);
    };
    const record=(kind,terminal)=>lifecycle.push({kind,key:terminal.session_key,seconds:terminal.seconds,sequence:terminal.sequence});
    stage='admin sandbox observable runtime failure';
    const fault=await armLifecycle(page);
    await sleep(2200);
    const faultClosing=observeOn(page,'close');
    await fault.canvas.press('F8');
    const faultResponse=await faultClosing;
    assert.equal(faultResponse.status(),200);
    const faultTerminal=(await faultResponse.json()).data;
    exactTerminal(faultTerminal,fault.heartbeat);
    await state('failed');
    assert.equal(await page.locator('#mv-frame').getAttribute('data-runtime-state'),'failed');
    await page.waitForFunction(()=>document.querySelector('[data-mv-playtime] button').disabled);
    const faultCount=requests.length;
    await fault.canvas.press('ArrowRight');await sleep(2200);
    assert.equal(requests.length,faultCount,'Failed runtime must not resume or restart');
    assert.deepEqual((await request(page,time+'start','POST',fault.headers,JSON.stringify(fault.body))).data.data,faultTerminal);
    assert.equal((await request(page,time+'event','POST',fault.headers,JSON.stringify({session_key:fault.body.session_key,generation:fault.body.generation,sequence:faultTerminal.sequence+1,event:'heartbeat'}))).status,409);
    record('runtime-fault',faultTerminal);
    console.log('MV sandbox observable uncaught runtime error: zero-credit terminal receipt and no restart PASS');
    stage='admin native tab open';
    const opening=ctx.waitForEvent('page');
    await page.evaluate(()=>{window.open('about:blank','_blank');});
    const popup=await opening;
    assert.equal(await popup.opener(),page);
    stage='admin native tab lifecycle start and heartbeat';
    const tab=await armLifecycle(popup);
    await sleep(2200);
    stage='admin native tab browser disposal';
    // Browser-native unload: no synthetic events, no direct test close mutation.
    const closed=popup.waitForEvent('close',{timeout:15000});
    assert.ok(!proxyClosed(tab.body.session_key),'Tab already reached backend terminal close before native disposal');
    await popup.evaluate(()=>{setTimeout(()=>window.close(),50);});
    await closed;
    assert.ok(popup.isClosed()&&!page.isClosed());
    await page.bringToFront();
    // The real TLS loopback proxy records the exact accepted terminal request
    // even if Chromium discards the closed page's request-body observation.
    // Poll only the private receipt, not the rate-limited POST endpoint.
    stage='admin native tab proxy close receipt';
    const deadline=Date.now()+10000;
    while(!proxyClosed(tab.body.session_key)&&Date.now()<deadline)await sleep(250);
    console.log('MV native tab receipt evidence: browser-observed='+closeKeys.has(tab.body.session_key)+' proxy-accepted='+proxyClosed(tab.body.session_key));
    assert.ok(proxyClosed(tab.body.session_key),'No accepted exact native close at loopback proxy');
    stage='admin native tab terminal replay delivery';
    let terminal;
    // At most three idempotent reads through the original start contract.
    // The test does not send close or relax any rate limit.
    for(const delay of [1000,2000,4000]){
     await sleep(delay);
     const replay=await request(page,time+'start','POST',tab.headers,JSON.stringify(tab.body));
     if(replay.status!==200)throw Error('Native tab terminal replay HTTP '+replay.status);
     terminal=replay.data.data;
     if(terminal.state==='ended')break;
    }
    stage='admin native tab exact terminal receipt';
    exactTerminal(terminal,tab.heartbeat);
    stage='admin native tab independent receipt';
    assert.ok(proxyClosed(tab.body.session_key),'Native close receipt disappeared');
    console.log('MV native tab context body observed: '+(closeKeys.has(tab.body.session_key)?'yes':'no')+' (proxy and server authoritative)');
    record('tab-close',terminal);
    console.log('MV sandbox native tab close: terminal server replay and zero-credit tail PASS');
    const runtime='/mv-player/'+f.file+'/resource';
    const logout=page.waitForResponse(r=>new URL(r.url()).pathname==='/logout'&&r.request().method()==='POST');
    await page.locator('form[action$="/logout"]').evaluate(form=>form.requestSubmit());
    assert.equal((await logout).status(),302);
    await page.waitForURL(origin+'/');
    assert.ok([401,419].includes((await request(page,runtime,'POST',headers,JSON.stringify({member:'index.html'}))).status),'Logged-out request must not receive archive bytes');
    fs.writeFileSync(process.argv[4],JSON.stringify({hash:createHash('sha256').update(saved).digest('hex'),key:receipt.session_key,seconds:receipt.seconds,sequence:receipt.sequence,lifecycle}),{flag:'wx',mode:0o600});
   }
   console.log(role+': original synthetic MV adapter, isolated browser start, save/reload and opt-in tracking PASS (not actual MV engine)');
  }
  for(const ctx of contexts)await ctx.close();
  console.log('MV adapter '+mode+' browser PASS');
 }finally{if(browser)await browser.close();}
 }finally{fs.unlinkSync(policyFile);}
})().catch(e=>{
 // Only the allowlisted numeric status diagnostic is safe to print.
 const status=/^Native tab terminal replay HTTP [0-9]{3}$/.test(e.message)?' '+e.message:'';
 console.error('MV stage: '+stage+' ('+e.name+')'+status);process.exitCode=1;
});
