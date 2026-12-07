'use strict';
// Live DEV only. The licensed synthetic fixture is the sole game/write target.
// No trace, screenshot, response body, cookie or capability is printed.
const {chromium,devices}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {randomBytes}=require('node:crypto');
const logs=require('./dev-mv-ingress-logs.cjs');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const origin='https://dev.rmarchiv.de';
const [mode,ip,credentials,gameArg,fileArg,locale='de-DE',theme='modern',device='desktop',proofPath='']=process.argv.slice(2);
assert.ok(['preflight','probe','live','fault','off','rollback'].includes(mode));
assert.ok(/^\d{1,3}(?:\.\d{1,3}){3}$/.test(ip)&&ip.split('.').every(x=>Number(x)<=255));
assert.ok(['de-DE','en-US','es-ES'].includes(locale)&&['classic','modern'].includes(theme)&&['desktop','mobile'].includes(device));
const game=Number(gameArg),file=Number(fileArg);
assert.ok(mode==='preflight'||Number.isInteger(game)&&game>0&&Number.isInteger(file)&&file>0);
const resource='/mv-player/'+file+'/resource',saves='/mv-player/'+file+'/saves',time='/playtime/data/mv/'+file+'/',launchPath='/playermv/'+file+'/play';
const fixtureTitle='RMArchiv-QA-TEST genuine B1 MV ingress fixture';
async function assertFixture(page){
 assert.equal(await page.getByRole('heading',{name:fixtureTitle,exact:true}).count(),1,'Expected reserved synthetic QA game');
 assert.ok(await page.evaluate(game=>Array.from(document.querySelectorAll('a[href]')).some(a=>new URL(a.href).origin===location.origin&&new URL(a.href).pathname==='/games/'+game),game),'Expected exact QA game link');
 const panel=page.locator('[data-mv-playtime]');
 if(await panel.count()){
  assert.equal(await panel.getAttribute('data-game-id'),String(game));
  assert.equal(await panel.getAttribute('data-file-id'),String(file));
 }
}
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const agent='RMArchiv-DEV-MV-QA-'+randomBytes(8).toString('hex');
const secrets=new Set(), expected=[];
const control=(url,status,method='POST')=>{if(!expected.some(x=>x.url===url&&x.status===status&&x.method===method))expected.push({url,status,method});};
const addSecrets=headers=>{
 for(const name of ['x-mv-ticket','x-mv-bridge','x-csrf-token']){
  const value=headers[name];
  assert.ok(typeof value==='string'&&value.length>=32,'Missing genuine launch header');
  secrets.add(value);
 }
 assert.match(headers['x-mv-ticket'],/^[a-f0-9]{64}$/);assert.match(headers['x-mv-bridge'],/^[a-f0-9]{64}$/);
};
const request=(page,path,headers,body,options={})=>page.evaluate(async({path,headers,body,options})=>{
 const u=new URL(path,location.origin);
 if(u.origin!==location.origin||u.search)throw Error('Request boundary');
 const r=await fetch(u,{method:options.method??'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
  headers:{Accept:'application/json','Content-Type':'application/json',...headers},body:body===null?undefined:JSON.stringify(body)});
 return {status:r.status,headers:{type:r.headers.get('Content-Type'),cache:r.headers.get('Cache-Control'),mime:r.headers.get('X-MV-Resource-Type'),cors:r.headers.get('Access-Control-Allow-Origin')},
  data:options.json?await r.json().catch(()=>null):null};
},{path,headers,body,options});
let stage='preflight',browser,ctx,main,originalLocale,changedLocale=false,auditStart,proofCreated=false,success=false,auditAttempted=false,authenticated=false;
const mobile=device==='mobile';
async function login(page){
 const c=JSON.parse(fs.readFileSync(credentials,'utf8'));
 stage='QA login page';
 const r=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});assert.equal(r.status(),200);
 stage='QA login form';
 await page.locator('#email').fill(c.email??c.username??c.login);
 await page.locator('#password').fill(c.password);
 stage='QA login submit';
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
 assert.notEqual(new URL(page.url()).pathname,'/login');
 authenticated=true;
}
async function logout(page){
 if(!authenticated||page.isClosed())return;
 const form=page.locator('form[action$="/logout"]');
 const response=page.waitForResponse(r=>new URL(r.url()).pathname==='/logout'&&r.request().method()==='POST',{timeout:15000});
 const [result]=await Promise.all([response,form.evaluate(f=>f.requestSubmit())]);
 assert.equal(result.status(),302);
 authenticated=false;
}
async function localeSetting(page){
 stage='QA account settings';
 const r=await page.goto(origin+'/user_settings',{waitUntil:'domcontentloaded'});assert.equal(r.status(),200);
 const select=page.locator('#language');await select.waitFor();
 stage='QA restorable locale';
 const selected=select.locator('option[selected]');
 if(await selected.count()===0){
  // Empty stored preference uses the actual browser Accept-Language. Do not
  // write a language preference that cannot be restored by the UI.
  assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
  return null;
 }
 assert.equal(await selected.count(),1);
 const original=await selected.getAttribute('value');
 assert.ok(['de','en','es'].includes(original),'QA locale preference must be restorable');
 return original;
}
async function setLocale(page,lang){
 await page.locator('#language').selectOption(lang);
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#settings-language input[type=submit]').click()]);
 assert.equal(await page.locator('html').getAttribute('lang'),lang);
 assert.equal(await page.locator('#language').inputValue(),lang);
}
async function layout(page,lang){
 const select=page.locator('#rm-theme-footer');await select.waitFor({state:'visible'});
 await select.selectOption(theme);
 await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
 assert.equal(await page.locator('html').getAttribute('lang'),lang);
 assert.equal(await select.inputValue(),theme);
 assert.equal(await page.evaluate(()=>localStorage.getItem('rmarchiv.theme.v1')),theme);
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
}
const scene=async(frame,name)=>{
 const ready=await frame.waitForFunction(n=>{
  if(window.Graphics?._errorShowed||window.SceneManager?._stopped)return 'stopped';
  return window.SceneManager?._scene?.constructor?.name===n&&SceneManager.isCurrentSceneStarted()&&SceneManager._scene.isActive()?'ready':false;
 },name,{timeout:35000});
 assert.equal(await ready.jsonValue(),'ready');await ready.dispose();
};
const command=(frame,symbol)=>frame.waitForFunction(s=>SceneManager._scene?._commandWindow?.isOpenAndActive()&&SceneManager._scene._commandWindow.currentSymbol()===s,symbol,{timeout:10000});
const pos=frame=>frame.evaluate(()=>[$gamePlayer.x,$gamePlayer.y]);
async function focus(page,frame){
 await page.bringToFront();
 const iframe=page.locator('#mv-frame');await iframe.scrollIntoViewIfNeeded();
 await iframe.focus();
 await page.waitForFunction(()=>document.hasFocus()&&!document.hidden&&document.activeElement===document.getElementById('mv-frame'));
 await frame.waitForFunction(()=>document.hasFocus()&&!document.hidden);
}
async function tapPoint(page,frame,x,y){
 const iframe=page.locator('#mv-frame');await iframe.scrollIntoViewIfNeeded();
 const outer=await iframe.boundingBox();
 const inner=await frame.evaluate(({x,y})=>{const c=Graphics._canvas,r=c.getBoundingClientRect();return {x:r.x+x*r.width/Graphics.width,y:r.y+y*r.height/Graphics.height};},{x,y});
 const result={x:outer.x+inner.x,y:outer.y+inner.y};
 assert.ok(result.x>=0&&result.y>=0&&result.x<page.viewportSize().width&&result.y<page.viewportSize().height,'Touch target outside viewport');
 return result;
}
async function tap(page,frame,x,y){
 const point=await tapPoint(page,frame,x,y);
 // MV map processing requires isPressed during an actual engine frame.
 // Chromium's instantaneous tap can release before that frame. Hold a
 // genuine CDP touch contact for several frames, then release normally.
 const cdp=await ctx.newCDPSession(page);
 try{
  await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:point.x,y:point.y,id:1}]});
  await sleep(180);
  await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
 }finally{await cdp.detach();}
 await sleep(130);
}
async function press(page,key){await page.keyboard.press(key,{delay:100});await sleep(130);}
async function choose(page,frame,symbol){
 await frame.waitForFunction(()=>SceneManager._scene?._commandWindow?.isOpenAndActive(),null,{timeout:15000});
 const w=await frame.evaluate(symbol=>{
  const win=SceneManager._scene._commandWindow,idx=win._list.findIndex(x=>x.symbol===symbol);
  const r=win.itemRect(idx);return {x:win.x+win.padding+r.x+r.width/2,y:win.y+win.padding+r.y+r.height/2,idx,current:win.index()};
 },symbol);
 assert.ok(w.idx>=0);
 if(mobile){
  await tap(page,frame,w.x,w.y);
  if(w.current!==w.idx){await command(frame,symbol);await tap(page,frame,w.x,w.y);}
 }else{
  for(let i=0;i<8;i++){if(await frame.evaluate(s=>SceneManager._scene._commandWindow.currentSymbol()===s,symbol))break;await press(page,'ArrowDown');}
  await command(frame,symbol);await press(page,'Enter');
 }
}
async function slotOne(page,frame){
 await frame.waitForFunction(()=>SceneManager._scene._listWindow?.isOpenAndActive());
 if(mobile){
  const pt=await frame.evaluate(()=>{const w=SceneManager._scene._listWindow,r=w.itemRect(0);return {x:w.x+w.padding+r.x+r.width/2,y:w.y+w.padding+r.y+r.height/2,current:w.index()};});
  await tap(page,frame,pt.x,pt.y);
  if(pt.current!==0){await frame.waitForFunction(()=>SceneManager._scene.savefileId()===1);await tap(page,frame,pt.x,pt.y);}
 }else{
  for(let i=0;i<4;i++){if(await frame.evaluate(()=>SceneManager._scene.savefileId()===1))break;await press(page,'ArrowUp');}
  assert.equal(await frame.evaluate(()=>SceneManager._scene.savefileId()),1);await press(page,'Enter');
 }
}
async function move(page,frame){
 const priorStage=stage;
 stage=priorStage+' focus';await focus(page,frame);
 stage=priorStage+' readiness';await frame.waitForFunction(()=>SceneManager._scene.isActive()&&!SceneManager._scene.isBusy()&&!$gamePlayer.isMoving()&&$gamePlayer.canMove());
 const old=await pos(frame);
 stage=priorStage+' input';
 if(mobile){
  const point=await frame.evaluate(()=>{const x=$gamePlayer.x<17?$gamePlayer.x+1:$gamePlayer.x-1;return {x:($gameMap.adjustX(x)+0.5)*$gameMap.tileWidth(),y:($gameMap.adjustY($gamePlayer.y)+0.5)*$gameMap.tileHeight()};});
  await frame.evaluate(()=>{window.rmQaTouchEvidence=null;window.addEventListener('touchstart',e=>{const t=e.changedTouches[0];window.rmQaTouchEvidence={trusted:e.isTrusted,x:Graphics.pageToCanvasX(t.pageX),y:Graphics.pageToCanvasY(t.pageY)};},{capture:true,once:true});});
  await tap(page,frame,point.x,point.y);
  try{await frame.waitForFunction(old=>$gamePlayer.x!==old[0]||$gamePlayer.y!==old[1],old,{timeout:10000});}
  catch(error){console.error(JSON.stringify({touchDiagnostic:await frame.evaluate(()=>({touch:window.rmQaTouchEvidence,position:[$gamePlayer.x,$gamePlayer.y],destination:[$gameTemp.destinationX(),$gameTemp.destinationY()],touchInput:[TouchInput.x,TouchInput.y],canvas:Graphics._canvas.getBoundingClientRect().toJSON(),frameSize:[innerWidth,innerHeight],canMove:$gamePlayer.canMove(),mapDisplay:[$gameMap.displayX(),$gameMap.displayY()]})),target:point}));throw error;}
 }else{
  await press(page,old[0]<17?'ArrowRight':'ArrowLeft');
  await frame.waitForFunction(old=>$gamePlayer.x!==old[0]||$gamePlayer.y!==old[1],old,{timeout:10000});
 }
 stage=priorStage+' movement completion';
 await frame.waitForFunction(()=>!$gamePlayer.isMoving());
 return pos(frame);
}
async function menu(page,frame){
 if(!mobile){await press(page,'Escape');return;}
 // Chromium can deliver the first of two contacts separately. Place both
 // inside the player's current tile, so a first-contact map trigger does
 // not change the intended saved position before the cancel/menu gesture.
 const tile=await frame.evaluate(()=>({x:($gameMap.adjustX($gamePlayer.x)+0.5)*$gameMap.tileWidth(),y:($gameMap.adjustY($gamePlayer.y)+0.5)*$gameMap.tileHeight()}));
 const p=await tapPoint(page,frame,tile.x,tile.y);
 const cdp=await ctx.newCDPSession(page);
 try{
  await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:p.x-4,y:p.y,id:1},{x:p.x+4,y:p.y,id:2}]});
  await sleep(120);await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
 }finally{await cdp.detach();}
}
async function boot(page,lang){
 stage='real B1 boot';
 const response=page.waitForResponse(r=>new URL(r.url()).pathname===resource&&r.request().method()==='POST'&&r.request().postDataJSON()?.member==='img/system/Window.png',{timeout:35000});
 const load=page.waitForResponse(r=>new URL(r.url()).pathname===saves&&r.request().method()==='POST',{timeout:35000});
 const [entry,skin,list]=await Promise.all([page.goto(origin+launchPath,{waitUntil:'domcontentloaded'}),response,load]);
 assert.equal(entry.status(),200);assert.match(entry.headers()['cache-control'],/no-store/);
 await assertFixture(page);
 assert.equal(skin.status(),200);assert.equal(list.status(),200);
 const headers=await skin.request().allHeaders();addSecrets(headers);
 const launchHeaders={'x-mv-ticket':headers['x-mv-ticket'],'x-mv-bridge':headers['x-mv-bridge'],'x-csrf-token':headers['x-csrf-token']};
 assert.equal(new URL(skin.url()).search,'');assert.equal(skin.headers()['content-type'],'application/octet-stream');
 assert.equal(skin.headers()['x-mv-resource-type'],'image/png');assert.equal(skin.headers()['access-control-allow-origin'],undefined);
 for(const secret of secrets)assert.ok(!skin.url().includes(secret));
 const iframe=page.locator('#mv-frame');assert.equal(await iframe.getAttribute('sandbox'),'allow-scripts');
 const frame=await (await iframe.elementHandle()).contentFrame();
 await page.waitForFunction(()=>document.querySelector('#mv-frame')?.dataset.runtimeState==='initialized',null,{timeout:25000});
 await scene(frame,'Scene_Title');
 assert.equal(await frame.evaluate(()=>Utils.RPGMAKER_ENGINE),'community-1.3b');
 assert.deepEqual(await frame.evaluate(()=>({color:ImageManager.loadSystem('Window').getPixel(102,150),readable:Graphics._canvas.getContext('2d').getImageData(0,0,1,1).data.length})),{color:'#f0f5fa',readable:4});
 assert.deepEqual(await frame.evaluate(()=>{const out={};for(const [k,f] of Object.entries({parent:()=>parent.document.body,cookie:()=>document.cookie,storage:()=>localStorage.length})){try{f();out[k]=false;}catch(_){out[k]=true;}}return out;}),{parent:true,cookie:true,storage:true});
 await layout(page,lang);
 control(resource,200);control(saves,200);control(launchPath,200,'GET');
 return {frame,headers:launchHeaders};
}
async function errors(page,headers,probe){
 stage='authenticated resource error paths';
 for(const [path,h,body,status] of [
  [resource,headers,{member:'missing-qa.js'},404],
  [resource,headers,{member:'../index.html'},404],
  [resource,{...headers,'x-mv-bridge':'0'.repeat(64)},{member:'index.html'},403],
  [resource,{'x-mv-ticket':headers['x-mv-ticket'],'x-mv-bridge':headers['x-mv-bridge']},{member:'index.html'},419],
  [saves+'/0',headers,{global:'{}',save:'synthetic invalid slot'},probe?404:422],
 ]){
  assert.equal((await request(page,path,h,body)).status,status);
  control(path,status);
 }
}
async function storeRollback(headers){
 if(!proofPath)return;
 const payload={game,file,headers,storage:await ctx.storageState(),locale:originalLocale??locale.slice(0,2)};
 fs.writeFileSync(proofPath,JSON.stringify(payload),{flag:'wx',mode:0o600});
 proofCreated=true;
}
(async()=>{
 try{
  stage='log source preflight';
  auditStart=logs.snapshot(logs.liveSources());
  const args=['--disable-webgl','--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de;<-loopback>'];
  browser=await launchReadyChromium(chromium,{args});
  const profile=mobile?{...devices['Pixel 7'],viewport:{width:390,height:844},deviceScaleFactor:1}:{viewport:{width:1440,height:900}};
  const ua=(mobile?profile.userAgent:'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/130.0.0.0 Safari/537.36')+' '+agent;
  const previous=mode==='rollback'?JSON.parse(fs.readFileSync(proofPath,'utf8')):null;
  if(previous)assert.equal(previous.file,file);
  ctx=await browser.newContext({...profile,userAgent:ua,locale,serviceWorkers:'block',reducedMotion:'reduce',acceptDownloads:false,...(previous?{storageState:previous.storage}:{})});
  const forbidden=[], urls=[];
  ctx.on('request',req=>{
   const u=new URL(req.url());urls.push(req.url());
   if(u.origin===origin&&u.pathname.startsWith('/mv-runtime/'))forbidden.push('legacy capability path');
   if(u.origin===origin&&!['GET','HEAD','OPTIONS'].includes(req.method())&&!['/login','/logout','/user_settings/change_language',resource,saves,saves+'/0',saves+'/1',time+'start',time+'event',time+'close'].includes(u.pathname))forbidden.push('unexpected mutation');
   if(u.origin===origin&&[resource,saves].includes(u.pathname)&&req.method()==='POST'){
    const h=req.headers();
    if(/^[a-f0-9]{64}$/.test(h['x-mv-ticket']??'')&&/^[a-f0-9]{64}$/.test(h['x-mv-bridge']??'')&&h['x-mv-bridge']!=='0'.repeat(64)&&typeof h['x-csrf-token']==='string'&&h['x-csrf-token'].length>=32)addSecrets(h);
   }
  });
  main=await ctx.newPage();main.setDefaultTimeout(15000);
  stage='authenticated QA login';
  if(mode==='rollback'){
   addSecrets(previous.headers);
   authenticated=true;
   const disabled=await main.goto(origin+launchPath,{waitUntil:'domcontentloaded'});
   assert.equal(disabled.status(),503);assert.equal(await main.locator('#mv-frame').count(),0);
   await assertFixture(main);
   control(launchPath,503,'GET');
   for(const [url,body] of [[resource,{member:'index.html'}],[saves,null]]){
    assert.equal((await request(main,url,previous.headers,body)).status,404);control(url,404);
   }
   await logout(main);
   await sleep(1500);
   auditAttempted=true;
   const evidence=logs.audit(auditStart,{secrets,agent,expected});
   console.log(JSON.stringify({mode,evidence}));assert.equal(evidence.pass,true);
   fs.unlinkSync(proofPath);success=true;
   return;
  }
  await login(main);
  originalLocale=await localeSetting(main);
  if(mode==='preflight'){await logout(main);console.log(JSON.stringify({mode,locale:originalLocale,logSources:Object.keys(auditStart),status:'PASS'}));success=true;return;}
  if(originalLocale!==null&&originalLocale!==locale.slice(0,2)){
   stage='QA locale selection';
   changedLocale=true;await setLocale(main,locale.slice(0,2));
  }
  const lang=locale.slice(0,2);
  if(mode==='probe'){
   const {frame,headers}=await boot(main,lang);
   assert.equal(await main.locator('[data-mv-playtime]').count(),0);
   await focus(main,frame);await choose(main,frame,'newGame');await scene(frame,'Scene_Map');await move(main,frame);
   await errors(main,headers,true);
   // Real probe credentials in the exact alternate terminal JSON body must be
   // refused while tracking and normal runtime remain globally disabled.
   const key=crypto.randomUUID();secrets.add(key);
   const body={session_key:key,generation:0,_token:headers['x-csrf-token'],ticket:headers['x-mv-ticket'],bridge:headers['x-mv-bridge']};
   assert.equal((await request(main,time+'close',{},body)).status,404);control(time+'close',404);
   await storeRollback(headers);
  }else if(mode==='off'){
   // After normal DEV activation, preserve the pre-existing private tracking
   // switches. Real save-load remains available, no tracking write occurs.
   const tracking=[];
   ctx.on('request',req=>{const u=new URL(req.url());if(u.origin===origin&&req.method()==='POST'&&u.pathname.startsWith(time))tracking.push(u.pathname);});
   const {frame}=await boot(main,lang);
   assert.equal(await main.locator('[data-mv-playtime]').count(),0);
   assert.equal(await frame.evaluate(()=>DataManager.isAnySavefileExists()),true);
   stage='tracking-off real continue';
   await focus(main,frame);await choose(main,frame,'continue');await scene(frame,'Scene_Load');
   await slotOne(main,frame);await scene(frame,'Scene_Map');await move(main,frame);
   await sleep(2200);assert.deepEqual(tracking,[]);
  }else if(mode==='fault'){
   const {frame,headers}=await boot(main,lang);
   stage='runtime fault new game';await focus(main,frame);await choose(main,frame,'newGame');await scene(frame,'Scene_Map');
   stage='runtime fault arm and heartbeat';
   const panel=main.locator('[data-mv-playtime]');await panel.waitFor({state:'visible'});
   const activity=[];
   const monitor=req=>{const u=new URL(req.url());if(u.origin===origin&&req.method()==='POST'&&u.pathname.startsWith(time))activity.push(u.pathname);};
   ctx.on('request',monitor);
   const started=main.waitForResponse(r=>new URL(r.url()).pathname===time+'start'&&r.request().method()==='POST',{timeout:25000});
   await panel.locator('button').click();await main.waitForFunction(()=>{const p=document.querySelector('[data-mv-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset.waitingLabel;});
   await move(main,frame);
   const sr=await started;assert.equal(sr.status(),200);control(time+'start',200);
   const body=sr.request().postDataJSON();secrets.add(body.session_key);
   const initial=(await sr.json()).data;assert.equal(initial.state,'active');assert.equal(initial.seconds,0);
   const beat=await main.waitForResponse(r=>new URL(r.url()).pathname===time+'event'&&r.request().postDataJSON()?.event==='heartbeat',{timeout:25000});
   assert.equal(beat.status(),200);control(time+'event',200);
   const heartbeat=(await beat.json()).data;assert.ok(heartbeat.seconds>=14&&heartbeat.seconds<=25);
   stage='real engine uncaught synthetic QA fault';
   const closed=main.waitForResponse(r=>new URL(r.url()).pathname===time+'close'&&r.request().method()==='POST',{timeout:15000});
   // The engine is real; inject only a QA uncaught exception, never a save,
   // session mutation or synthetic terminal message.
   await frame.evaluate(()=>setTimeout(()=>{throw Error('RMArchiv synthetic QA runtime fault');},0));
   const cr=await closed;assert.equal(cr.status(),200);control(time+'close',200);
   const terminal=(await cr.json()).data;
   assert.equal(terminal.state,'ended');assert.equal(terminal.session_key,heartbeat.session_key);
   assert.equal(terminal.seconds,heartbeat.seconds);assert.equal(terminal.sequence,heartbeat.sequence+1);
   await main.waitForFunction(()=>document.querySelector('#mv-frame')?.dataset.runtimeState==='failed');
   await main.waitForFunction(()=>document.querySelector('[data-mv-playtime] button').disabled);
   const count=activity.length;
   if(mobile)await tap(main,frame,216,168);else await press(main,'ArrowRight');
   await sleep(2200);assert.equal(activity.length,count,'Failed runtime restarted collection');
   const replay=await request(main,time+'start',headers,body,{json:true});
   assert.equal(replay.status,200);assert.deepEqual(replay.data.data,terminal);
   const rejected=await request(main,time+'event',headers,{session_key:body.session_key,generation:body.generation,sequence:terminal.sequence+1,event:'heartbeat'});
   assert.equal(rejected.status,409);control(time+'event',409);
   ctx.off('request',monitor);
  }else{
   stage='open genuine native disposable tab';
   const opened=ctx.waitForEvent('page');
   await main.evaluate(()=>window.open('about:blank','_blank'));
   const page=await opened;page.setDefaultTimeout(15000);
   let {frame,headers}=await boot(page,lang);
   stage='genuine new game focus';await focus(page,frame);
   stage='genuine new game command';await choose(page,frame,'newGame');
   stage='genuine new game map';await scene(frame,'Scene_Map');
   assert.deepEqual(await pos(frame),[3,3]);
   stage='genuine map movement';const savedPosition=await move(page,frame);
   stage='original MV save menu';
   await menu(page,frame);await scene(frame,'Scene_Menu');await choose(page,frame,'save');await scene(frame,'Scene_Save');
   const save=page.waitForResponse(r=>new URL(r.url()).pathname===saves+'/1'&&r.request().method()==='POST',{timeout:20000});
   await slotOne(page,frame);assert.equal((await save).status(),200);control(saves+'/1',200);
   await scene(frame,'Scene_Menu');
   stage='persisted synthetic MV save payload';
   const saved=await request(page,saves,headers,null,{json:true});
   assert.equal(saved.status,200);assert.equal(typeof saved.data[1],'string');
   const proof=await frame.evaluate(raw=>{const p=JSON.parse(raw),d=JsonEx.parse(LZString.decompressFromBase64(p.save));return {position:[d.player.x,d.player.y],map:d.map.mapId(),count:d.system.saveCount()};},saved.data[1]);
   const expectedSave={position:savedPosition,map:1,count:1};
   if(JSON.stringify(proof)!==JSON.stringify(expectedSave))console.error(JSON.stringify({syntheticSaveDiagnostic:{actual:proof,expected:expectedSave}}));
   assert.deepEqual(proof,expectedSave);
   stage='real reload and continue';
   ({frame,headers}=await boot(page,lang));
   assert.equal(await frame.evaluate(()=>DataManager.isAnySavefileExists()),true);
   await focus(page,frame);await choose(page,frame,'continue');await scene(frame,'Scene_Load');
   await slotOne(page,frame);await scene(frame,'Scene_Map');assert.deepEqual(await pos(frame),savedPosition);
   await errors(page,headers,false);
   stage='opt-in tracking and genuine input';
   const panel=page.locator('[data-mv-playtime]');await panel.waitFor({state:'visible'});
   const start=page.waitForResponse(r=>new URL(r.url()).pathname===time+'start'&&r.request().method()==='POST',{timeout:25000});
   await panel.locator('button').click();await page.waitForFunction(()=>{const p=document.querySelector('[data-mv-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset.waitingLabel;});
   await move(page,frame);
   const sr=await start;assert.equal(sr.status(),200);control(time+'start',200);
   const body=sr.request().postDataJSON(),initial=(await sr.json()).data;secrets.add(body.session_key);
   assert.equal(initial.state,'active');assert.equal(initial.seconds,0);
   const beat=page.waitForResponse(r=>new URL(r.url()).pathname===time+'event'&&r.request().postDataJSON()?.event==='heartbeat',{timeout:25000});
   const br=await beat;assert.equal(br.status(),200);control(time+'event',200);
   const heartbeat=(await br.json()).data;assert.ok(heartbeat.seconds>=14&&heartbeat.seconds<=25);
   stage='native tab close and exact server replay';
   const closed=page.waitForEvent('close',{timeout:15000});
   await page.evaluate(()=>setTimeout(()=>window.close(),50));await closed;
   assert.ok(page.isClosed()&&!main.isClosed());
   await main.bringToFront();
   let terminal;
   for(const delay of [1000,2000,4000]){
    await sleep(delay);
    const replay=await request(main,time+'start',headers,body,{json:true});
    assert.equal(replay.status,200);terminal=replay.data.data;
    if(terminal.state==='ended')break;
   }
   assert.equal(terminal.state,'ended');assert.equal(terminal.session_key,heartbeat.session_key);
   assert.equal(terminal.seconds,heartbeat.seconds);assert.equal(terminal.sequence,heartbeat.sequence+1); // terminal close consumes exactly one sequence
   control(time+'close',200);
   await storeRollback(headers);
  }
  stage='restore QA locale and log audit';
  if(changedLocale){await localeSetting(main);await setLocale(main,originalLocale);changedLocale=false;}
  assert.deepEqual(forbidden,[]);
  assert.ok(urls.every(url=>[...secrets].every(secret=>!url.includes(secret))),'Capability found in request URL');
  if(!proofCreated)await logout(main);
  await sleep(1600);
  auditAttempted=true;
  const evidence=logs.audit(auditStart,{secrets,agent,expected});
  console.log(JSON.stringify({mode,locale,theme,device,evidence}));
  assert.equal(evidence.pass,true);success=true;
 }catch(e){const diagnostic=String(e.message).match(/net::ERR_[A-Z_]+|HTTP [0-9]{3}/)?.[0]??'';console.error('DEV MV FAIL '+stage+' '+e.name+' '+diagnostic);process.exitCode=1;}
 finally{
  if(changedLocale&&main&&!main.isClosed())try{await localeSetting(main);await setLocale(main,originalLocale);}catch(_){console.error('QA locale restoration failed');process.exitCode=1;}
  if(!success){
   if(proofCreated)try{fs.unlinkSync(proofPath);}catch(_){console.error('Private rollback proof cleanup failed');}
   if(authenticated&&main&&!main.isClosed())try{await logout(main);}catch(_){console.error('QA logout failed');}
   if(!auditAttempted&&auditStart&&secrets.size>=2)try{const evidence=logs.audit(auditStart,{secrets,agent,expected});console.log(JSON.stringify({mode,failed:true,evidence:{...evidence,pass:false}}));}catch(_){console.error('Incomplete failed-run log audit');}
  }
  if(browser)await browser.close();
 }
})().catch(e=>{console.error('DEV MV setup failed '+e.name);process.exitCode=1;});
