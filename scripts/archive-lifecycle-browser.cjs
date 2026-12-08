'use strict';
// Live DEV is read-only for archive data. All confirmed lifecycle mutations
// require the pinned disposable CI origin and fixture; no production mode.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const {createHash}=require('node:crypto');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const [mode,manifest,...args]=process.argv.slice(2);
assert.ok(['ci','dev'].includes(mode));
const ci=mode==='ci';
if(ci)assert.ok(process.env.GITHUB_ACTIONS==='true'&&process.env.RMARCHIV_TEST_ISOLATED==='1');
const origin=ci?'https://dev.rmarchiv.de:8443':'https://dev.rmarchiv.de';
const secret=JSON.parse(fs.readFileSync(manifest,'utf8'));
const f=ci?secret:{game:Number(args[0]),files:{active:Number(args[1]),blocked:Number(args[2]),missing:Number(args[3])}};
const ip=ci?'127.0.0.1':args[4];
assert.ok(/^\d{1,3}(?:\.\d{1,3}){3}$/.test(ip)&&ip.split('.').every(x=>Number(x)<=255));
const ids=Object.values(f.files);
assert.ok([f.game,...ids].every(x=>Number.isSafeInteger(x)&&x>0)&&new Set(ids).size===3);
const base='/games/'+f.game+'/gamefiles';
const withdraw=id=>base+'/delete/'+id;
const restore=id=>base+'/restore/'+id;
const active=id=>'[data-archive-active="'+id+'"]';
const retired=id=>'[data-archive-withdrawn="'+id+'"]';
const title='RMArchiv-QA-TEST archive lifecycle 462';
const labels={
 de:['Version ausblenden','Version wiederherstellen','Ausgeblendete Archivversionen','Weiterhin gesperrt','Originaldatei fehlt oder ist nicht verfügbar. Wiederherstellung nicht möglich.','Diese Archivversion aus dem öffentlichen Angebot entfernen? Die Originaldatei bleibt erhalten.','Diese Archivversion wiederherstellen? Eine bestehende Sperre bleibt bestehen.','Archivversion wurde ausgeblendet. Originaldatei bleibt erhalten.','Archivversion wurde wiederhergestellt.'],
 en:['Withdraw version','Restore version','Withdrawn archive versions','Still blocked','Original file is missing or unavailable. Restoration is not possible.','Withdraw this archive version from public access? The original file is retained.','Restore this archive version? Existing restrictions remain in effect.','Archive version withdrawn. The original file is retained.','Archive version restored.'],
 es:['Retirar versión','Restaurar versión','Versiones retiradas','Sigue bloqueada','El fichero original no está disponible. No se puede restaurar.','¿Retirar esta versión del acceso público? Se conserva el fichero original.','¿Restaurar esta versión? Las restricciones existentes se mantienen.','Versión retirada. Se conserva el fichero original.','Versión restaurada.']
};
const localeMap={de:'de-DE',en:'en-US',es:'es-ES'};
const counts={layouts:0,cancels:0,cycles:0,negatives:0,byteChecks:0,blockedCycle:0};
let stage='setup',browser;
const postPaths=new Set(['/login','/logout']);
if(!ci)postPaths.add('/user_settings/change_language');
const mutationPaths=new Set(ids.flatMap(id=>[withdraw(id),restore(id)]));
async function context(locale,role){
 const ctx=await browser.newContext({locale:localeMap[locale],viewport:{width:1440,height:900},
  ignoreHTTPSErrors:ci,serviceWorkers:'block',acceptDownloads:ci,reducedMotion:'reduce'});
 ctx.setDefaultTimeout(10000);ctx.setDefaultNavigationTimeout(20000);
 await ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  if(u.origin!==origin)return r.abort();
  if(/^\/(?:games\/download|easyrpg\/download|player|playermv|savegames|mv-runtime)\//.test(u.pathname)){
   const exact=ci&&(!u.search)&&(
    ids.some(id=>new RegExp('^/games/download/'+id+'/[0-9]+$').test(u.pathname))||
    [('/easyrpg/download/'+f.digest),('/player/'+f.files.active+'/games/default/index.json'),
     ('/savegames/'+f.files.active),('/savegames/manager/save/'+f.save+'/download')].includes(u.pathname));
   return exact&&['GET','HEAD'].includes(m)?r.continue():r.abort();
  }
  if(m==='GET'||m==='HEAD')return r.continue();
  return m==='POST'&&!u.search&&(postPaths.has(u.pathname)||(ci&&mutationPaths.has(u.pathname)))?r.continue():r.abort();
 });
 return ctx;
}
async function go(page,path,status=200){
 const r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
 assert.equal(r.status(),status);
 assert.equal(new URL(page.url()).origin,origin);
 if(ci)assert.equal(r.headers()['x-rmarchiv-test-proxy'],'loopback-only');
 return r;
}
async function login(page,role){
 await go(page,'/login');
 await page.locator('#email').fill(ci?secret[role]:(secret.email??secret.username??secret.login));
 await page.locator('#password').fill(secret.password);
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
 const name=ci?'ci-archive-lifecycle-'+role:'RMArchiv-QA';
 assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),name);
}
async function setLocale(page,locale){
 await go(page,'/user_settings');
 await page.locator('#language').selectOption(locale);
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#settings-language input[type=submit]').click()]);
 assert.equal(await page.locator('html').getAttribute('lang'),locale);
}
function form(page,path){return page.locator('form[action="'+origin+path+'"]');}
function button(page,path){return form(page,path).locator('button[type=submit]');}
async function control(page,path,label){
 const b=button(page,path);
 assert.equal(await b.count(),1);assert.equal((await b.innerText()).trim(),label);
 assert.equal(await form(page,path).getAttribute('method'),'POST');
 assert.ok(await form(page,path).locator('input[name=_token]').inputValue());
 await b.scrollIntoViewIfNeeded();assert.ok(await b.isVisible());
 const rect=await b.boundingBox();const width=page.viewportSize().width;
 assert.ok(rect&&rect.x>=-1&&rect.x+rect.width<=width+1);
 return b;
}
async function dialog(page,path,message,accept){
 if(accept)assert.ok(ci);
 const navigation=accept?page.waitForNavigation({waitUntil:'domcontentloaded'}):null;
 const response=accept?page.waitForResponse(r=>r.url()===origin+path&&r.request().method()==='POST'):null;
 const pending=page.waitForEvent('dialog');
 const clicked=button(page,path).click();
 const d=await pending;const actual=d.message();
 if(accept)await d.accept();else await d.dismiss();
 await clicked;
 assert.equal(d.type(),'confirm');assert.equal(actual,message);
 if(accept){const [r]=await Promise.all([response,navigation]);assert.equal(r.status(),302);
  assert.equal(new URL(page.url()).pathname,base);
 }else counts.cancels++;
}
async function inspect(page,locale,isRetired){
 const [w,r,h,b,m]=labels[locale];
 assert.equal(await page.locator('html').getAttribute('lang'),locale);
 assert.ok((await page.locator('main').innerText()).includes(title));
 assert.equal((await page.locator('#withdrawn-archives-title').innerText()).trim(),h);
 assert.equal(await page.locator(active(f.files.active)).count(),isRetired?0:1);
 assert.equal(await page.locator(retired(f.files.active)).count(),isRetired?1:0);
 assert.equal(await page.locator(retired(f.files.blocked)+' [data-archive-still-blocked]').innerText(),b);
 assert.equal(await page.locator(retired(f.files.missing)+' [data-archive-restore-unavailable]').innerText(),m);
 assert.equal(await form(page,restore(f.files.missing)).count(),0);
 assert.equal(await page.locator('[data-archive-withdrawn] a[href*="/games/download/"],[data-archive-withdrawn] a[href*="/player/"]').count(),0);
 for(const t of await page.locator('[data-archive-withdrawn] time').all()){
  assert.ok(Number.isFinite(Date.parse(await t.getAttribute('datetime'))));
  assert.ok((await t.innerText()).trim().length>0);
 }
 assert.equal(await page.locator('[data-archive-withdrawn]').count(),isRetired?3:2);
 assert.equal(await page.locator('[data-archive-active]').count(),isRetired?0:1);
 await control(page,restore(f.files.blocked),r);
 await control(page,isRetired?restore(f.files.active):withdraw(f.files.active),isRetired?r:w);
 assert.equal(await form(page,isRetired?withdraw(f.files.active):restore(f.files.active)).count(),0);
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
}
async function theme(page,value){
 await page.locator('#rm-theme-footer').selectOption(value);
 await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,value);
}
async function request(page,path,status,method='GET',csrf=false,bytes=false){
 assert.ok(ci);
 const token=csrf?await page.locator('input[name=_token]').first().inputValue():'';
 const result=await page.evaluate(async({path,method,token,bytes})=>{
  const response=await fetch(path,{method,redirect:'manual',credentials:'same-origin',cache:'no-store',
   headers:{Accept:'application/json',...(token?{'X-CSRF-TOKEN':token}:{})}});
  return {status:response.status,proxy:response.headers.get('x-rmarchiv-test-proxy'),
   bytes:bytes?Array.from(new Uint8Array(await response.arrayBuffer())):null};
 },{path,method,token,bytes});
 assert.equal(result.status,status);assert.equal(result.proxy,'loopback-only');
 if(status>=400)counts.negatives++;
 return bytes?Buffer.from(result.bytes):null;
}
async function download(page,path){
 const data=await request(page,path,200,'GET',false,true);
 assert.equal(createHash('sha256').update(data).digest('hex'),f.sha256);counts.byteChecks++;
}
(async()=>{
 try{
  browser=await launchReadyChromium(chromium,{args:ci?
   ['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']:
   ['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de;<-loopback>']});
  for(const locale of Object.keys(labels)){
   const ctx=await context(locale,'admin');
   let member,foreign,page,original=null,changed=false,authenticated=false;
   try{
    page=await ctx.newPage();stage=locale+' admin login';await login(page,'admin');authenticated=true;
    if(!ci){
     stage=locale+' QA locale';await go(page,'/user_settings');
     const selected=page.locator('#language option[selected]');
     if(await selected.count()===1){
      original=await selected.getAttribute('value');
      assert.ok(['de','en','es'].includes(original));
      if(original!==locale){changed=true;await setLocale(page,locale);}
     }else assert.equal(await page.locator('html').getAttribute('lang'),locale);
    }
    stage=locale+' fixture management';
    const response=await go(page,base);assert.match(response.headers()['cache-control'],/no-store/);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    assert.ok((await page.locator('main').innerText()).includes(title));
    if(ci){
     member=await context(locale,'member');const mp=await member.newPage();
     stage=locale+' member login';await login(mp,'member');await go(mp,base);
     assert.equal(await mp.locator(active(f.files.active)).count(),1);
     assert.equal(await mp.locator('[data-archive-withdrawn]').count(),0);
     assert.equal(await form(mp,withdraw(f.files.active)).count(),0);
     await request(mp,withdraw(f.files.active),403,'POST',true);
     await request(mp,restore(f.files.blocked),403,'POST',true);
     const url=await page.locator(active(f.files.active)+' a[href*="/games/download/"]').getAttribute('href');
     const old=new URL(url).pathname;
     assert.ok(old.startsWith('/games/download/'+f.files.active+'/'));
     await request(page,withdraw(f.files.active),419,'POST');
     await request(page,restore(f.files.missing),409,'POST',true);
     await download(mp,old);
     for(const width of [390,1440])for(const skin of ['classic','modern']){
      stage=locale+' '+width+' '+skin+' active';
      await page.setViewportSize({width,height:900});await theme(page,skin);await inspect(page,locale,false);counts.layouts++;
      await dialog(page,withdraw(f.files.active),labels[locale][5],false);
      await inspect(page,locale,false);
      await dialog(page,withdraw(f.files.active),labels[locale][5],true);
      assert.equal((await page.locator('.alert[role=status]').innerText()).trim(),labels[locale][7]);
      stage=locale+' '+width+' '+skin+' withdrawn';
      await inspect(page,locale,true);counts.layouts++;
      await request(mp,old,404);
      await request(mp,'/easyrpg/download/'+f.digest,404);
      await request(mp,'/player/'+f.files.active+'/games/default/index.json',404);
      await request(mp,'/savegames/'+f.files.active,404);
      const save=await request(mp,'/savegames/manager/save/'+f.save+'/download',200,'GET',false,true);
      assert.equal(save.toString(),'synthetic-save-data');counts.byteChecks++;
      if(locale==='de'&&width===390&&skin==='classic'){
       foreign=await context(locale,'foreign');const fp=await foreign.newPage();await login(fp,'foreign');
       await request(fp,'/savegames/manager/save/'+f.save+'/download',404);
      }
      await dialog(page,restore(f.files.active),labels[locale][6],false);
      await inspect(page,locale,true);
      await dialog(page,restore(f.files.active),labels[locale][6],true);
      assert.equal((await page.locator('.alert[role=status]').innerText()).trim(),labels[locale][8]);
      await inspect(page,locale,false);await download(mp,old);counts.cycles++;
     }
     if(locale==='de'){
      stage='blocked restore preserves restriction';
      await dialog(page,restore(f.files.blocked),labels[locale][6],true);
      assert.equal(await page.locator(active(f.files.blocked)).count(),1);
      assert.equal(await page.locator(active(f.files.blocked)+' a[href*="/games/download/"]').count(),0);
      await request(mp,'/games/download/'+f.files.blocked+'/'+Math.floor(Date.now()/1000),403);
      await dialog(page,withdraw(f.files.blocked),labels[locale][5],true);
      await inspect(page,locale,false);counts.blockedCycle++;
     }
    }else{
     for(const width of [320,390,768,1024,1440])for(const skin of ['classic','modern']){
      stage=locale+' '+width+' '+skin+' DEV';
      await page.setViewportSize({width,height:900});await theme(page,skin);await inspect(page,locale,false);counts.layouts++;
      if([390,1440].includes(width)){
       await dialog(page,withdraw(f.files.active),labels[locale][5],false);
       await dialog(page,restore(f.files.blocked),labels[locale][6],false);
       await inspect(page,locale,false);
      }
     }
    }
   }finally{
    if(!ci&&page&&authenticated){
     try{if(changed)await setLocale(page,original);}catch(_){console.error('QA locale restore failed');process.exitCode=1;}
     try{
      await go(page,'/');
      const logout=page.locator('form[action$="/logout"]');
      assert.equal(await logout.count(),1);
      await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),logout.evaluate(form=>form.requestSubmit())]);
      assert.equal(await page.locator('#rm-account-menu .rm-account-name').count(),0);
     }catch(_){console.error('QA logout failed');process.exitCode=1;}
    }
    for(const c of [foreign,member,ctx])if(c)await c.close();
   }
   if(!ci){
    const guest=await context(locale,'guest');
    try{stage=locale+' guest private fixture';const page=await guest.newPage();await go(page,'/games/'+f.game,404);counts.negatives++;}
    finally{await guest.close();}
   }
  }
  assert.equal(counts.layouts,ci?24:30);
  assert.equal(counts.cancels,24);
  assert.equal(counts.cycles,ci?12:0);
  assert.equal(counts.blockedCycle,ci?1:0);
  assert.equal(counts.byteChecks,ci?27:0);
  console.log('Archive lifecycle '+mode+' browser PASS '+JSON.stringify(counts));
 }catch(e){const line=String(e.stack).match(/archive-lifecycle-browser\.cjs:(\d+):\d+/)?.[1]??'';console.error('Archive lifecycle FAIL '+stage+' '+e.name+' line '+line);process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
