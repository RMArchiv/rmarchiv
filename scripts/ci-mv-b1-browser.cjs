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
const base='/playermv/'+f.file+'/play', saves='/mv-player/'+f.file+'/saves', time='/playtime/data/mv/'+f.file+'/';
const proof={};
let stage='setup', currentFrame=null;
const diagnostics=[], resourceErrors=[];
const bootMembers=[...['Actors','Classes','Skills','Items','Weapons','Armors','Enemies','Troops','States','Animations','Tilesets','CommonEvents','System','MapInfos'].map(n=>'data/'+n+'.json'),...['Window','Loading','IconSet','Balloon','Shadow1','Shadow2','Damage','States','Weapons1','Weapons2','Weapons3','ButtonSet'].map(n=>'img/system/'+n+'.png'),'img/titles1/B1Title.png'];
// Never log the launch capability or an arbitrary request URL.
const fixtureMember=req=>{
 const u=new URL(req.url());
 if(req.method()!=='POST'||u.origin!==origin||u.pathname!=='/mv-player/'+f.file+'/resource'||u.search)return null;
 let member;
 try{member=req.postDataJSON().member;}catch(_){return null;}
 return /^(?:data\/[A-Za-z0-9]+\.json|img\/[A-Za-z0-9]+\/[A-Za-z0-9_$.-]+\.png|js\/[A-Za-z0-9_./-]+\.js|audio\/[A-Za-z0-9]+\/[A-Za-z0-9_.-]+\.(?:ogg|m4a|wav|mp3)|fonts\/[A-Za-z0-9_.-]+\.(?:ttf|otf|woff2?))$/.test(member)?member:null;
};
const scrub=s=>String(s).replace(/https?:\/\/[^\s<>"']+/g,'[url]').replace(/\/mv-runtime\/[^\s<>"']+/g,'[runtime]').replace(/[a-f0-9]{24,}/gi,'[redacted]').slice(0,250);
const scene=async(frame,name)=>{
 const result=await frame.waitForFunction(name=>{
  if(window.Graphics?._errorShowed||window.SceneManager?._stopped)return 'engine stopped';
  return window.SceneManager?._scene?.constructor?.name===name&&SceneManager.isCurrentSceneStarted()&&SceneManager._scene.isActive()?'ready':false;
 },name,{timeout:35000});
 assert.equal(await result.jsonValue(),'ready','Real MV engine must not stop before '+name);
 await result.dispose();
};
const command=(frame,symbol)=>frame.waitForFunction(symbol=>SceneManager._scene?._commandWindow?.isOpenAndActive()&&SceneManager._scene._commandWindow.currentSymbol()===symbol,symbol,{timeout:10000});
const position=frame=>frame.evaluate(()=>[$gamePlayer.x,$gamePlayer.y]);
const readSaves=page=>page.evaluate(async path=>{
 const r=await fetch(path,{headers:{Accept:'application/json'},cache:'no-store',credentials:'same-origin',redirect:'error'});
 if(!r.ok)throw Error('Save read status '+r.status);
 return r.json();
},'/savegames/'+f.file);
(async()=>{
 const browser=await chromium.launch({args:['--disable-webgl','--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>','--ignore-certificate-errors-spki-list='+pin]});
 try{
  const contexts=[], retained={};
  for(const role of ['member','admin']){
   stage=mode+' '+role+' login';
   const ctx=await browser.newContext({locale:'en-US',serviceWorkers:'block',viewport:{width:1280,height:960}});
   contexts.push(ctx);
   await ctx.route(u=>u.origin!==origin||u.pathname!==time+'close'||u.search!=='',r=>{
    const req=r.request(),u=new URL(req.url());
    if(u.origin!==origin)return r.abort();
    if(u.pathname.startsWith('/mv-runtime/'))return r.abort();
    // The parent must complete the exact version-bound save-load handshake before MV boot.
    if(req.method()==='POST'&&u.search===''&&['/login','/logout',saves,saves+'/1','/mv-player/'+f.file+'/resource',time+'start',time+'event',time+'close'].includes(u.pathname))return r.continue();
    if(!['GET','HEAD'].includes(req.method()))return r.abort();
    return r.continue();
   });
   const requests=[];
   ctx.on('request',r=>{const u=new URL(r.url());if(r.method()==='POST'&&u.origin===origin&&u.pathname.startsWith(time))requests.push(u.pathname);});
   const page=await ctx.newPage();
   const seen=new Set();
   page.on('response',r=>{const member=fixtureMember(r.request());if(!member)return;if(r.status()===200)seen.add(member);else if(r.status()>=400&&resourceErrors.length<20)resourceErrors.push([member,r.status()]);});
   page.on('console',m=>{if(['error','warning'].includes(m.type())&&diagnostics.length<30)diagnostics.push(scrub(m.type()+': '+m.text()));});
   page.on('requestfailed',r=>{const member=fixtureMember(r);if(member&&resourceErrors.length<20)resourceErrors.push([member,'request failed']);});
   page.on('pageerror',e=>{if(diagnostics.length<30)diagnostics.push(scrub(e.name+': '+e.message));});
   await page.goto(origin+'/login');
   await page.locator('#email').fill(f.accounts[role].email);
   await page.locator('#password').fill(f.password);
   await Promise.all([page.waitForNavigation(),page.locator('form[action$="/login"] button[type=submit]').click()]);
   const key=role==='member'?'ArrowRight':'ArrowDown';
   const press=async k=>{await page.keyboard.press(k,{delay:100});await sleep(100);};
   const launch=async()=>{
    stage=mode+' '+role+' launch';
    seen.clear();resourceErrors.length=0;diagnostics.length=0;currentFrame=null;
    const skinResponse=mode==='disabled'?null:page.waitForResponse(r=>fixtureMember(r.request())==='img/system/Window.png',{timeout:25000});
    const loadingImage=mode==='disabled'?null:page.waitForResponse(r=>fixtureMember(r.request())==='img/system/Loading.png',{timeout:25000});
    const load=mode==='disabled'?null:page.waitForResponse(r=>{
     const u=new URL(r.url());
     return u.origin===origin&&u.pathname===saves&&u.search===''&&r.request().method()==='POST';
    },{timeout:25000});
    // Register before navigation so a fast handshake cannot escape observation.
    const [r,loaded,loading,skin]=await Promise.all([page.goto(origin+base,{waitUntil:'domcontentloaded'}),load,loadingImage,skinResponse]);
    assert.equal(r.status(),mode==='disabled'?503:200);
    assert.match(r.headers()['cache-control'],/no-store/);
    if(mode==='disabled'){assert.equal(await page.locator('#mv-frame').count(),0);return null;}
    stage=mode+' '+role+' save-load handshake';
    const iframe=page.locator('#mv-frame');
    assert.equal(await iframe.getAttribute('sandbox'),'allow-scripts');
    const frame=await (await iframe.elementHandle()).contentFrame();
    currentFrame=frame;
    assert.equal(loaded.status(),200,'Expected real version-bound save-load response');
    assert.equal(loading.status(),200,'Expected original fixture loading image');
    assert.equal(skin.status(),200,'Expected real window skin response');
    for(const response of [loading,skin]){
     assert.equal(response.headers()['content-type'],'application/octet-stream');
     assert.equal(response.headers()['x-mv-resource-type'],'image/png');
     assert.ok(!('access-control-allow-origin' in response.headers()));
     assert.equal(response.headers()['x-rmarchiv-test-resource-bridge'],'parent-post-no-url-capability');
     const headers=await response.request().allHeaders();
     assert.ok(headers['x-mv-ticket']&&headers['x-mv-bridge']&&headers['x-csrf-token']);
     assert.ok(!response.url().includes(headers['x-mv-ticket'])&&!response.url().includes(headers['x-mv-bridge']));
     assert.equal(new URL(response.url()).search,'');
    }
    await frame.waitForFunction(()=>window.Utils?.RPGMAKER_NAME==='MV'&&window.Utils?.RPGMAKER_ENGINE==='community-1.3b'&&window.PIXI?.VERSION==='4.5.4',null,{timeout:25000});
    await page.waitForFunction(()=>document.querySelector('#mv-frame')?.dataset.runtimeState==='initialized',null,{timeout:15000});
    stage=mode+' '+role+' real title';
    await scene(frame,'Scene_Title');
    // Do not stub Utils.canReadGameFiles. Its actual last-script Blob must
    // remain readable through the same XHR adapter, with the original bytes.
    assert.equal(await frame.evaluate(()=>Utils.canReadGameFiles()),true);
    const scriptProof=await frame.evaluate(async()=>{
     const scripts=document.getElementsByTagName('script'), src=scripts[scripts.length-1].src;
     if(!src.startsWith('blob:'))throw Error('Missing local script object URL');
     const expected=await (await fetch(src)).text();
     const actual=await new Promise((resolve,reject)=>{
      const xhr=new XMLHttpRequest();
      xhr.open('GET',src);xhr.overrideMimeType('text/javascript');
      xhr.onload=()=>resolve({status:xhr.status,text:xhr.responseText});xhr.onerror=()=>reject(Error('Script XHR failed'));xhr.send();
     });
     return {status:actual.status,identical:actual.text===expected,nonempty:expected.length>0,original:/SceneManager\.run/.test(expected)};
    });
    assert.deepEqual(scriptProof,{status:200,identical:true,nonempty:true,original:true});
    assert.deepEqual(await frame.evaluate(()=>[Graphics._loadingImage.naturalWidth,Graphics._loadingImage.naturalHeight]),[192,48]);
    await frame.waitForFunction(()=>SceneManager._scene._commandWindow?.isOpenAndActive(),null,{timeout:12000});
    assert.equal(await frame.evaluate(()=>Graphics.isWebGL()),false,'Expected genuine MV canvas renderer');
    const first=await frame.evaluate(()=>Graphics.frameCount);
    await frame.waitForFunction(n=>Graphics.frameCount>n+3,first);
    // Real core reads the window skin and draws the title, not a simulated canvas.
    assert.deepEqual(await frame.evaluate(()=>({color:ImageManager.loadSystem('Window').getPixel(102,150),anonymous:Graphics._loadingImage.crossOrigin,readable:Graphics._canvas.getContext('2d').getImageData(0,0,1,1).data.length,font:Graphics.isFontLoaded('GameFont')})),{color:'#f0f5fa',anonymous:'anonymous',readable:4,font:true});
    assert.deepEqual(bootMembers.filter(n=>!seen.has(n)),[],'Missing actual boot resource responses');
    assert.deepEqual(diagnostics.filter(d=>/Refused to connect|Fetch API cannot load/.test(d)),[],
     'Unexpected CSP connect-src refusal or blocked game fetch');
    assert.deepEqual(await frame.evaluate(async()=>{
      const checks={};
      for(const [name,fn] of Object.entries({parent:()=>parent.document.body,cookie:()=>document.cookie,storage:()=>localStorage.length,indexedDB:()=>indexedDB.open('forbidden')})){
       try{fn();checks[name]='accessible';}catch(_){checks[name]='blocked';}
      }
      return checks;
    }),{parent:'blocked',cookie:'blocked',storage:'blocked',indexedDB:'blocked'});
    return frame;
   };
   const focus=async(frame)=>{
    await page.bringToFront();
    const iframe=page.locator('#mv-frame');
    await iframe.waitFor({state:'visible'});
    const outer=await iframe.evaluate(el=>{
     const r=el.getBoundingClientRect(),s=getComputedStyle(el),x=r.left+r.width/2,y=r.top+r.height/2,hit=document.elementFromPoint(x,y);
     return {width:r.width,height:r.height,display:s.display,visibility:s.visibility,opacity:s.opacity,hitTag:hit?.tagName||null,hitId:hit?.id||null,hitIsFrame:hit===el};
    });
    assert.ok(outer.width>0&&outer.height>0&&outer.display!=='none'&&outer.visibility!=='hidden'&&Number(outer.opacity)>0,
     'MV parent iframe is not visibly laid out: '+JSON.stringify(outer));
    assert.ok(outer.hitIsFrame,'MV parent iframe is covered by another page element: '+JSON.stringify(outer));
    const inner=await frame.evaluate(()=>{
     const canvas=window.Graphics?._canvas||document.getElementById('GameCanvas');
     if(!canvas)return {exists:false};
     const r=canvas.getBoundingClientRect(),s=getComputedStyle(canvas),x=r.left+r.width/2,y=r.top+r.height/2,hit=document.elementFromPoint(x,y);
     const errorPrinter=window.Graphics?._errorPrinter;
     const hitStyle=hit?getComputedStyle(hit):null;
     // The pinned MIT CoreScript always places its empty ErrorPrinter above
     // the centered canvas (z-index 99, 90% width, 40px high). It is safe only
     // while the engine reports no error and the actual engine-owned node is empty.
     const hitIsEmptyEngineErrorPrinter=hit===errorPrinter&&errorPrinter?.id==='ErrorPrinter'
      &&!window.Graphics?._errorShowed&&errorPrinter.textContent.trim()===''&&errorPrinter.childElementCount===0
      &&hitStyle?.position==='absolute'&&hitStyle?.zIndex==='99';
     return {exists:true,connected:canvas.isConnected,id:canvas.id,x:r.x,y:r.y,width:r.width,height:r.height,centerVisible:x>=0&&y>=0&&x<innerWidth&&y<innerHeight,
      display:s.display,visibility:s.visibility,opacity:s.opacity,pointerEvents:s.pointerEvents,
      hitTag:hit?.tagName||null,hitId:hit?.id||null,hitIsCanvas:hit===canvas,hitIsEmptyEngineErrorPrinter,
      errorShown:!!window.Graphics?._errorShowed,viewportWidth:innerWidth,viewportHeight:innerHeight};
    });
    assert.ok(inner.exists&&inner.connected&&inner.id==='GameCanvas'&&inner.width>0&&inner.height>0&&inner.centerVisible&&inner.display!=='none'&&inner.visibility!=='hidden'&&Number(inner.opacity)>0,
     'MV GameCanvas is not visibly laid out in its own frame: '+JSON.stringify(inner));
    assert.ok(inner.hitIsCanvas||inner.hitId==='UpperCanvas'||inner.hitTag==='BODY'||inner.hitIsEmptyEngineErrorPrinter,
     'MV GameCanvas center has an unexpected in-frame overlay: '+JSON.stringify({
      hitTag:inner.hitTag,hitId:inner.hitId,emptyEngineErrorPrinter:inner.hitIsEmptyEngineErrorPrinter,errorShown:inner.errorShown
     }));
    if(inner.hitIsEmptyEngineErrorPrinter)console.log('B1 GameCanvas center overlay: exact empty CoreScript ErrorPrinter (no engine error) PASS');
    else console.log('B1 GameCanvas center target: '+JSON.stringify({hitTag:inner.hitTag,hitId:inner.hitId}));
    // Focus the iframe browsing context and use trusted keyboard input. Do not
    // rely on a canvas click at a coordinate which may be covered or stale.
    await iframe.focus();
    await page.waitForFunction(()=>document.hasFocus()&&!document.hidden&&document.activeElement===document.getElementById('mv-frame'));
    await frame.waitForFunction(()=>document.hasFocus()&&!document.hidden);
    assert.equal(await frame.evaluate(()=>document.hasFocus()&&!document.hidden),true);
   };
   const move=async(frame)=>{
    await frame.waitForFunction(()=>SceneManager._scene.isActive()&&!SceneManager._scene.isBusy()&&!$gamePlayer.isMoving()&&$gamePlayer.canMove());
    const old=await position(frame);
    await press(key);
    await frame.waitForFunction(old=>$gamePlayer.x!==old[0]||$gamePlayer.y!==old[1],old,{timeout:10000});
    await frame.waitForFunction(()=>!$gamePlayer.isMoving());
    return position(frame);
   };
   let frame=await launch();
   if(mode==='disabled'){await ctx.close();continue;}
   stage=mode+' '+role+' new game';
   assert.equal(await frame.evaluate(()=>DataManager.isAnySavefileExists()),false);
   await focus(frame);
   await command(frame,'newGame');
   await press('Enter');
   await scene(frame,'Scene_Map');
   assert.equal(await frame.evaluate(()=>$gameMap.mapId()),1);
   assert.deepEqual(await position(frame),[3,3]);
   await move(frame);
   assert.deepEqual(['data/Map001.json','img/tilesets/B1Ground.png','img/characters/$B1Hero.png'].filter(n=>!seen.has(n)),[],'Missing actual map resource responses');
   assert.ok(!Array.from(seen).some(n=>/^(audio|fonts)\//.test(n)),'Silent fixture must use no audio or font network files');
   assert.deepEqual(resourceErrors,[],'Unexpected fixture resource errors');
   assert.deepEqual(diagnostics.filter(d=>/Refused to connect|Fetch API cannot load/.test(d)),[],
    'Unexpected CSP connect-src refusal or blocked game fetch');
   const panel=page.locator('[data-mv-playtime]');
   if(mode==='off'){
    assert.equal(await panel.count(),0);
    await sleep(2200);
    assert.equal(requests.length,0);
    await ctx.close();continue;
   }
   stage=role+' actual engine playtime opt-in';
   assert.equal(requests.length,0);
   const state=name=>page.waitForFunction(name=>{const p=document.querySelector('[data-mv-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset[name+'Label'];},name,{timeout:15000});
   const observe=(kind,event)=>page.waitForResponse(r=>new URL(r.url()).pathname===time+kind&&r.request().method()==='POST'&&(!event||r.request().postDataJSON().event===event),{timeout:25000});
   await panel.locator('button').click();await state('waiting');
   await sleep(2200);assert.equal(requests.length,0);
   const starting=observe('start');
   await focus(frame);
   await press(key);
   const started=await starting;assert.equal(started.status(),200);
   const initial=(await started.json()).data;assert.equal(initial.state,'active');assert.equal(initial.seconds,0);
   stage=role+' actual engine heartbeat';
   const beat=await observe('event','heartbeat');assert.equal(beat.status(),200);
   const heartbeat=(await beat.json()).data;assert.ok(heartbeat.seconds>=14&&heartbeat.seconds<=25);
   const ending=observe('event','end');await panel.locator('button').click();
   const ended=await ending;assert.equal(ended.status(),200);
   const receipt=(await ended.json()).data;assert.equal(receipt.session_key,initial.session_key);assert.equal(receipt.state,'ended');assert.ok(receipt.seconds>=heartbeat.seconds);
   stage=role+' actual engine save menu';
   await focus(frame,true);
   // Distinct coordinates by actual directional input, not a game-state write.
   const savedPosition=await move(frame);
   await press('Escape');
   await scene(frame,'Scene_Menu');
   await frame.waitForFunction(()=>SceneManager._scene._commandWindow?.isOpenAndActive());
   for(let i=0;i<8;i++){
    if(await frame.evaluate(()=>SceneManager._scene._commandWindow.currentSymbol())==='save')break;
    await press('ArrowDown');
   }
   await command(frame,'save');await press('Enter');
   assert.ok(seen.has('img/faces/B1Face.png'),'Expected actual actor face response');
   assert.deepEqual(resourceErrors,[],'Unexpected fixture resource errors during save menu');
   await scene(frame,'Scene_Save');
   await frame.waitForFunction(()=>SceneManager._scene._listWindow?.isOpenAndActive()&&SceneManager._scene.savefileId()===1);
   const saving=page.waitForResponse(r=>new URL(r.url()).pathname===saves+'/1'&&r.request().method()==='POST',{timeout:20000});
   await press('Enter');
   assert.equal((await saving).status(),200);
   await scene(frame,'Scene_Menu');
   stage=role+' actual compressed engine save';
   const saved=(await readSaves(page))[1];
   assert.equal(typeof saved,'string');
   const decoded=await frame.evaluate(raw=>{
    const payload=JSON.parse(raw), info=JSON.parse(payload.global), json=LZString.decompressFromBase64(payload.save);
    const data=JsonEx.parse(json);
    return {title:info.title,global:info.globalId,position:[data.player.x,data.player.y],map:data.map.mapId(),saveCount:data.system.saveCount()};
   },saved);
   assert.deepEqual(decoded,{title:'RMArchiv B1 - Green Room',global:'RPGMV',position:savedPosition,map:1,saveCount:1});
   stage=role+' actual engine reload continue';
   frame=await launch();
   assert.equal(await frame.evaluate(()=>DataManager.isAnySavefileExists()),true);
   await focus(frame);await command(frame,'continue');await press('Enter');
   await scene(frame,'Scene_Load');
   await frame.waitForFunction(()=>SceneManager._scene._listWindow?.isOpenAndActive()&&SceneManager._scene.savefileId()===1);
   await press('Enter');await scene(frame,'Scene_Map');
   assert.deepEqual(await position(frame),savedPosition);
   assert.equal(await frame.evaluate(()=>$gameSystem.saveCount()),1);
   assert.equal((await readSaves(page))[1],saved);
   assert.deepEqual(['data/Map001.json','img/tilesets/B1Ground.png','img/characters/$B1Hero.png','img/faces/B1Face.png'].filter(n=>!seen.has(n)),[],'Missing actual continue resource responses');
   assert.ok(!Array.from(seen).some(n=>/^(audio|fonts)\//.test(n)));
   assert.deepEqual(resourceErrors,[],'Unexpected fixture resource errors during continue');
   proof[role]={position:savedPosition,hash:createHash('sha256').update(saved).digest('hex'),key:receipt.session_key,seconds:receipt.seconds,sequence:receipt.sequence};
   retained[role]={page,saved};
   console.log('B1 '+role+': actual MV new game, movement, heartbeat, save menu, LZString/JsonEx, reload/continue PASS');
  }
  if(mode==='on'){
   stage='two-account separation';
   assert.notDeepEqual(proof.member.position,proof.admin.position);
   assert.notEqual(retained.member.saved,retained.admin.saved);
   for(const role of ['member','admin'])assert.equal((await readSaves(retained[role].page))[1],retained[role].saved);
   fs.writeFileSync(process.argv[4],JSON.stringify(proof),{flag:'wx',mode:0o600});
  }
  for(const ctx of contexts)await ctx.close();
  console.log('B1 '+mode+' genuine isolated MV engine PASS');
 }catch(e){
  let runtime='unavailable';
  if(currentFrame)try{runtime=await currentFrame.evaluate(()=>({scene:window.SceneManager?._scene?.constructor?.name||null,engine:window.Utils?.RPGMAKER_ENGINE||null,error:document.querySelector('#ErrorPrinter')?.textContent||null}));if(runtime.error)runtime.error=scrub(runtime.error);}catch(_){}
  console.error('B1 failed at '+stage+' ('+e.name+'): '+scrub(e.message));
  console.error('B1 safe runtime diagnostic: '+JSON.stringify(runtime)+' '+JSON.stringify(diagnostics)+' fixture resource failures '+JSON.stringify(resourceErrors));
  process.exitCode=1;
 }finally{await browser.close();}
})().catch(e=>{console.error('B1 browser setup failed: '+e.name);process.exitCode=1;});
