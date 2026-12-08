'use strict';
const {chromium}=require('playwright');
const {verifyPlayerCapacity}=require('./ci-player-capacity-browser.cjs');
const {verifyPlayerBoundary}=require('./ci-player-boundary-browser.cjs');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {X509Certificate,createHash}=require('node:crypto');
const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin) throw Error('Disposable CI only.');
const f=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const boundary=JSON.parse(fs.readFileSync(process.argv[4],'utf8'));
const allowedFiles=[...f.files,boundary.file,boundary.absent];
const pin=createHash('sha256').update(new X509Certificate(fs.readFileSync(process.env.RMARCHIV_CI_TLS_CERT)).publicKey.export({type:'spki',format:'der'})).digest('base64');
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const sha=bytes=>createHash('sha256').update(bytes).digest('hex');
const proof=[];
let stage='setup';
const authDiagnostics=[];
const networkCode=s=>String(s??'').match(/(?:net::)?ERR_[A-Z_]+/)?.[0]??'unclassified';
(async()=>{
 const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>','--ignore-certificate-errors-spki-list='+pin,'--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader']});
 try {
  // Same browser profile and same archive version across both accounts.
  const ctx=await browser.newContext({locale:'en-US',serviceWorkers:'block',acceptDownloads:true,viewport:{width:1280,height:960}});
  await ctx.route('**/*',r=>{
   const req=r.request(),u=new URL(req.url());
   if(u.origin!==origin) return r.abort();
   if(/^\/player\//.test(u.pathname)&&!allowedFiles.some(id=>u.pathname.startsWith('/player/'+id+'/'))) return r.abort();
   if(req.method()==='POST'&&['/login','/logout','/playtime/data/sessions/start','/playtime/data/sessions/event','/playtime/data/sessions/close','/savegame/manager/save/upload'].includes(u.pathname))return r.continue();
   if(req.method()==='POST'&&u.pathname.startsWith('/savegames/'))return r.continue();
   if(!['GET','HEAD'].includes(req.method()))return r.abort();
   return r.continue();
  });
  const messages=[];
  const newPage=async()=>{
   const tab=await ctx.newPage();
   tab.on('dialog',d=>d.dismiss());
   tab.on('console',m=>{if(/Loaded Map|Loading Save|Saving|Error/.test(m.text()))messages.push(m.text().slice(0,200));});
   tab.on('response',r=>{
    const u=new URL(r.url());
    if(u.origin===origin&&['/login','/logout'].includes(u.pathname)&&authDiagnostics.length<20)authDiagnostics.push([u.pathname,r.request().method(),r.status()]);
   });
   tab.on('requestfailed',r=>{
    const u=new URL(r.url());
    if(u.origin===origin&&['/login','/logout','/'].includes(u.pathname)&&authDiagnostics.length<20)authDiagnostics.push([u.pathname,r.method(),networkCode(r.failure()?.errorText)]);
   });
   return tab;
  };
  let page=await newPage();
  const launch=async(path,map)=>{
   messages.length=0;
   const res=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
   assert.equal(res.status(),200);
   assert.match(res.headers()['cache-control'],/no-store/);
   assert.equal(await page.locator('link[rel=canonical]').count(),0);
   const expected='Loaded Map Map'+String(map).padStart(4,'0')+'.lmu';
   if(!messages.includes(expected))await page.waitForEvent('console',{predicate:m=>m.text()===expected,timeout:35000});
   await page.waitForFunction(()=>window.runtimeInitialized===true&&window.Module?.calledRun===true&&window.rmEasyRpgRenderFrame?.()>10&&!window.ABORT,{},{timeout:20000});
   const frame=await page.evaluate(()=>window.rmEasyRpgRenderFrame());
   await page.waitForFunction(n=>window.rmEasyRpgRenderFrame()>n+20,frame,{timeout:15000});
  };
  const path='/player/'+f.file+'/play';
  const saveExists=()=>page.evaluate(()=>FS.analyzePath('Save/Save01.lsd').exists);
  const bytes=()=>page.evaluate(()=>Array.from(FS.readFile('Save/Save01.lsd')));
  const advance=async count=>{
   const frame=await page.evaluate(()=>window.rmEasyRpgRenderFrame());
   await page.waitForFunction(({frame,count})=>!window.ABORT&&window.rmEasyRpgRenderFrame()>frame+count,{frame,count},{timeout:15000});
  };
  const sceneColors=async()=>{
   const png=await page.locator('#canvas').screenshot({timeout:15000});
   return page.evaluate(async base64=>{
    const img=new Image();
    img.src='data:image/png;base64,'+base64;
    await img.decode();
    const c=document.createElement('canvas');c.width=img.width;c.height=img.height;
    const x=c.getContext('2d');x.drawImage(img,0,0);
    const pixels=x.getImageData(0,0,c.width,c.height).data;
    let green=0,red=0,blue=0;
    for(let i=0;i<pixels.length;i+=4){
     const [r,g,b]=[pixels[i],pixels[i+1],pixels[i+2]];
     if(g>r+40&&g>b+40)green++;
     if(r>g+40&&r>b+40)red++;
     if(b>r+40&&b>g+40)blue++;
    }
    return {green,red,blue,total:c.width*c.height};
   },png.toString('base64'));
  };
  const waitScene=async(predicate,label)=>{
   let colors;
   for(let i=0;i<8;i++){
    colors=await sceneColors();
    if(predicate(colors))return colors;
    await advance(30);
   }
   assert.fail('Expected real '+label+' scene: '+JSON.stringify(colors));
  };
  // Poll the actual persisted IDBFS record; never write/synchronize it from the test.
  const persisted=()=>page.evaluate(async()=>{
   const path='/easyrpg/Save';
   const scope=document.querySelector('#rm-easyrpg-storage').dataset.scope;
   const name=path+'::rmarchiv:'+scope;
   if(!(await indexedDB.databases()).some(d=>d.name===name))return null;
   const db=await new Promise((resolve,reject)=>{
    const req=indexedDB.open(name);req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);
   });
   try {
    const row=await new Promise((resolve,reject)=>{
     const req=db.transaction('FILE_DATA','readonly').objectStore('FILE_DATA').get(path+'/Save01.lsd');
     req.onsuccess=()=>resolve(req.result);req.onerror=()=>reject(req.error);
    });
    return row?.contents?Array.from(row.contents):null;
   } finally {db.close();}
  });
  const state=name=>page.waitForFunction(name=>{const p=document.querySelector('[data-easyrpg-playtime]');return p?.querySelector('[role=status]')?.textContent===p?.dataset[name+'Label'];},name,{timeout:15000});
  const observe=(kind,event)=>page.waitForResponse(r=>new URL(r.url()).pathname==='/playtime/data/sessions/'+kind&&r.request().method()==='POST'&&(!event||r.request().postDataJSON().event===event),{timeout:25000});
  let previousScope,previousHash;
  for(const [role,map] of [['member',4],['admin',5]]){
   stage=role+' login';
   const loginPage=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   assert.equal(loginPage.status(),200);
   await page.locator('#email').fill(f.accounts[role].email);
   await page.locator('#password').fill(f.password);
   stage=role+' login submission';
   const login=page.waitForResponse(r=>new URL(r.url()).origin===origin&&new URL(r.url()).pathname==='/login'&&r.request().method()==='POST');
   const [loginResponse]=await Promise.all([login,page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form[action$="/login"] button[type=submit]').click()]);
   assert.equal(loginResponse.status(),302);
   assert.equal(await page.locator('form[action$="/login"]').count(),0);
   stage=role+' actual new game';
   // Dedicated original synthetic LCF map with ordinary save permission.
   await launch(path+'?new-game&start-map-id='+map,map);
   const scope=await page.locator('#rm-easyrpg-storage').getAttribute('data-scope');
   assert.match(scope,/^[a-f0-9]{64}$/);
   assert.notEqual(scope,previousScope);
   assert.equal(await saveExists(),false,'Other account local save visible');
   const canvas=page.locator('#canvas');
   stage=role+' engine save menu';
   try {
    await page.bringToFront();
    await canvas.click({position:{x:20,y:20}});
    const mapColor=map===4?'green':'red';
    await waitScene(c=>c[mapColor]>c.total/20,'new-game map');
    assert.equal(await saveExists(),false);
    // Native RPG2000 menu order: Item, Skill, Equip, Save.
    await canvas.press('Escape',{delay:120});
    await waitScene(c=>c.blue>c.total/3&&c[mapColor]<c.total/20,'main menu');
    for(let i=0;i<3;i++){await canvas.press('ArrowDown',{delay:90});await advance(12);}
    await canvas.press('Enter',{delay:120});
    await advance(60);
    assert.equal(await saveExists(),false,'Save generated before slot selection');
    await canvas.press('Enter',{delay:120});
    await page.waitForFunction(()=>FS.analyzePath('Save/Save01.lsd').exists,{},{timeout:15000});
    // A real save returns to the native menu; close it and verify map rendering.
    await advance(30);
    await canvas.press('Escape',{delay:120});
    await waitScene(c=>c[mapColor]>c.total/20,'game after save');
   } catch (error) {
    console.error('Synthetic save diagnostics: '+JSON.stringify(await page.evaluate(()=>({aborted:!!window.ABORT,frames:window.rmEasyRpgRenderFrame?.(),files:FS.readdir('Save'),cwd:FS.cwd(),focused:document.activeElement?.id,args:Module.arguments}))));
    console.error('Synthetic scene colors: '+JSON.stringify(await sceneColors().catch(()=>null)));
    console.error('Synthetic engine messages: '+messages.filter(m=>/Loaded Map|Loading Save|Saving|Error/.test(m)).join(' / '));
    throw error;
   }
   const generated=Buffer.from(await bytes());
   assert.equal(generated.subarray(0,12).toString('latin1'),'\x0bLcfSaveData');
   assert.notEqual(sha(generated),previousHash);
   stage=role+' download actual bytes';
   const downloading=page.waitForEvent('download');
   await page.locator('#rm-local-save-download').click();
   const download=await downloading;
   assert.equal(download.suggestedFilename(),'Save01.lsd');
   const downloaded=fs.readFileSync(await download.path());
   assert.deepEqual(downloaded,generated);
   // The engine itself must persist the actual save in the scoped IDBFS.
   stage=role+' engine IDBFS persistence';
   let stored;
   for(let i=0;i<30;i++){
    stored=await persisted();
    if(stored)break;
    await sleep(250);
   }
   assert.ok(stored,'No actual engine-persisted IndexedDB save');
   assert.deepEqual(Buffer.from(stored),generated);
   stage=role+' local reload';
   await launch(path+'?load-game-id=1',map);
   assert.equal(sha(Buffer.from(await bytes())),sha(generated));
   assert.equal(await page.locator('#rm-easyrpg-storage').getAttribute('data-scope'),scope);
   stage=role+' tracking on direct local resume';
   const panel=page.locator('[data-easyrpg-playtime]');
   await panel.waitFor({state:'visible'});
   await panel.locator('button').click();
   await state('waiting');
   const started=observe('start');
   await canvas.focus();
   await canvas.press('ArrowRight',{delay:100});
   const start=await started;
   assert.equal(start.status(),200);
   const beat=await observe('event','heartbeat');
   assert.equal(beat.status(),200);
   const h=(await beat.json()).data;
   assert.ok(h.seconds>=14&&h.seconds<=25);
   const ending=observe('event','end');
   await panel.locator('button').click();
   const end=await ending;
   assert.equal(end.status(),200);
   const receipt=(await end.json()).data;
   assert.equal(receipt.state,'ended');
   stage=role+' historical index version';
   const base='/player/'+f.files[1]+'/games/default/';
   const chosen=f.historical['ChipSet/QA.png'];
   const alternate=f.historical['ChipSet/QA.bmp'];
   assert.ok(chosen.id>alternate.id);
   const assetResponse=page.waitForResponse(r=>new URL(r.url()).origin===origin
     &&new URL(r.url()).pathname===base+chosen.id&&r.status()===200,{timeout:40000});
   const [,asset]=await Promise.all([
     launch('/player/'+f.files[1]+'/play?new-game&start-map-id='+map,map),assetResponse
   ]);
   assert.equal(decodeURIComponent(asset.headers()['x-rm-player-path']),'chipset/qa.png');
   assert.equal(sha(await asset.body()),chosen.sha256);
   assert.notEqual(await page.locator('#rm-easyrpg-storage').getAttribute('data-scope'),scope);
   assert.equal(await saveExists(),false,'Other version local save visible');
   await waitScene(c=>c[map===4?'green':'red']>c.total/20,'historical version map');
   // Direct ID reads must retain both historic alternatives while the
   // actual JSON key selects the existing highest-ID PNG.
   const observed=await page.evaluate(async ({base,alternate,chosen,native,otherFile})=>{
     const idx=await fetch(base+'index.json',{cache:'no-store'});
     const index=await idx.json();
     const reads=[];
     for(const id of [alternate,chosen,native]){
       const response=await fetch(base+id,{cache:'no-store'});
       const digest=await crypto.subtle.digest('SHA-256',await response.arrayBuffer());
       reads.push({status:response.status,path:response.headers.get('x-rm-player-path'),
         sha:Array.from(new Uint8Array(digest),b=>b.toString(16).padStart(2,'0')).join('')});
     }
     const foreign=await fetch('/player/'+otherFile+'/games/default/'+chosen,{cache:'no-store'});
     return {status:idx.status,selected:index['chipset/qa'],reads,foreign:foreign.status};
   },{base,alternate:alternate.id,chosen:chosen.id,native:f.historical['RPG_RT.exe'].id,otherFile:f.files[0]});
   assert.equal(observed.status,200);
   assert.equal(observed.selected,chosen.id);
   for(const [i,entry] of [alternate,chosen,f.historical['RPG_RT.exe']].entries()){
     assert.equal(observed.reads[i].status,200);
     assert.equal(observed.reads[i].sha,entry.sha256);
   }
   assert.equal(decodeURIComponent(observed.reads[0].path),'chipset/qa.bmp');
   assert.equal(decodeURIComponent(observed.reads[1].path),'chipset/qa.png');
   assert.equal(observed.reads[2].path,null,'Inert native extra must have no canonical runtime path');
   assert.equal(observed.foreign,404);
   console.log(role+': historical nested root, duplicate-key PNG selection, exact alternative ID bytes, native extra and actual rendered map PASS');
   if(role==='member'){
    stage='historical player capacity and client retry';
    await verifyPlayerCapacity(page,base,chosen);
    stage='actual HTTPS archive boundary';
    await verifyPlayerBoundary(page,boundary);
   }
   stage=role+' explicit upload and manager resume';
   await page.goto(origin+'/savegames/manager/game/'+f.file);
   await page.locator('#file').setInputFiles({name:'Save01.lsd',mimeType:'application/octet-stream',buffer:downloaded});
   await page.locator('select[name=slot]').selectOption('1');
   const upload=page.waitForResponse(r=>new URL(r.url()).pathname==='/savegame/manager/save/upload'&&r.request().method()==='POST');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#savegame-upload button[type=submit]').click()]);
   assert.equal((await upload).status(),302);
   stage=role+' uploaded slot readback';
   const slot=page.locator('article.rm-savegame-slot').filter({has:page.getByRole('heading',{name:'Save slot 1',exact:true})});
   await slot.waitFor({state:'visible',timeout:10000});
   assert.equal(await slot.count(),1);
   const link=slot.locator('[data-save-manager-resume]');
   stage=role+' uploaded slot resume link';
   const href=await link.getAttribute('href');
   const id=Number(href.split('/').pop());
   assert.ok(Number.isInteger(id)&&id>0);
   const url=new URL(href);
   assert.equal(url.origin,origin);
   stage=role+' actual manager resume';
   await launch(url.pathname,map);
   assert.equal(sha(Buffer.from(await bytes())),sha(generated));
   assert.equal(await page.evaluate(()=>FS.lookupPath('Save',{follow_mount:true}).node.mount.type===MEMFS),true);
   proof.push({role,id,hash:sha(generated),key:receipt.session_key,seconds:receipt.seconds,sequence:receipt.sequence});
   previousScope=scope;previousHash=sha(generated);
   stage=role+' logout';
   const logout=page.waitForResponse(r=>new URL(r.url()).origin===origin&&new URL(r.url()).pathname==='/logout'&&r.request().method()==='POST');
   const redirected=page.waitForURL(origin+'/',{waitUntil:'domcontentloaded'});
   await page.locator('form[action$="/logout"]').evaluate(form=>form.requestSubmit());
   const [logoutResponse]=await Promise.all([logout,redirected]);
   assert.equal(logoutResponse.status(),302);
   console.log(role+': actual engine new game, local save/download, local reload, tracked heartbeat/end, version isolation and explicit server upload/resume PASS');
   // Same context preserves IndexedDB and cookies; do not reuse a completed
   // WASM document with pending navigation/unload work for the next login.
   if(role==='member'){
    stage='member completed tab disposal';
    await page.close();
    page=await newPage();
   }
  }
  await ctx.close();
  fs.writeFileSync(process.argv[3],JSON.stringify(proof),{flag:'wx',mode:0o600});
 } finally {await browser.close();}
})().catch(e=>{console.error('Legacy stage: '+stage+' ('+e.name+', '+networkCode(e.message)+') auth observations '+JSON.stringify(authDiagnostics));process.exitCode=1;});
