'use strict';
// Live DEV only, two reserved suspended QA subjects. No secret, payload,
// screenshot, trace or raw response body is printed or retained.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const {randomBytes}=require('node:crypto');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const logs=require('./dev-mv-ingress-logs.cjs');
const origin='https://dev.rmarchiv.de';
const [credentials,aArg,bArg,mode='no-audit',only='all',ip]=process.argv.slice(2);
const a=Number(aArg),b=Number(bArg);
assert.ok(Number.isSafeInteger(a)&&Number.isSafeInteger(b)&&a>0&&b>0&&a!==b);
assert.ok(['audit','no-audit'].includes(mode)&&['all','de','en','es'].includes(only));
assert.ok(/^\d{1,3}(?:\.\d{1,3}){3}$/.test(ip)&&ip.split('.').every(x=>Number(x)<=255));
const matrix=only==='all'?['de','en','es']:[only];
const agent='RMArchiv-DEV-PRIVACY-QA-'+randomBytes(8).toString('hex');
const titles={de:'Datenschutz-Zugang',en:'Privacy access',es:'Acceso de privacidad'};
const locales={de:'de-DE',en:'en-US',es:'es-ES'};
const paths=new Set(['/login','/logout','/user_settings/change_language','/privacy-delivery/login',
 '/privacy-delivery/download','/privacy-delivery/operator/issue','/privacy-delivery/operator/revoke']);
const secrets=new Set(),controls=[];
let stage='setup',browser,layouts=0,flows=0,negative=0;
function control(url,status,method='POST'){if(!controls.some(x=>x.url===url&&x.status===status&&x.method===method))controls.push({url,status,method});}
async function context(locale){
 const ctx=await browser.newContext({locale:locales[locale],viewport:{width:1440,height:900},
  userAgent:agent,acceptDownloads:true,serviceWorkers:'block',reducedMotion:'reduce'});
 ctx.setDefaultTimeout(10000);ctx.setDefaultNavigationTimeout(15000);
 await ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  if(u.origin!==origin||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/','/library/resume/'].some(p=>u.pathname.startsWith(p)))return r.abort();
  return ['GET','HEAD'].includes(m)||(m==='POST'&&paths.has(u.pathname)&&!u.search)?r.continue():r.abort();
 });
 return ctx;
}
async function go(page,path,status=200){
 const r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
 assert.equal(r.status(),status);
 return r;
}
function privateHeaders(r){
 assert.ok((r.headers()['cache-control']??'').includes('no-store'));
 assert.equal(r.headers()['referrer-policy'],'no-referrer');
 // DEV ingress supplies SAMEORIGIN; the enforced CSP still forbids all framing.
 assert.ok(['DENY','SAMEORIGIN'].includes(r.headers()['x-frame-options']));
 assert.ok((r.headers()['content-security-policy']??'').includes("frame-ancestors 'none'"));
}
async function layout(page,locale,selector){
 assert.equal(await page.locator('html').getAttribute('lang'),locale);
 assert.equal(await page.locator('h1').innerText(),titles[locale]);
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});
  for(const theme of ['classic','modern']){
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
   assert.ok(await page.locator(selector).isVisible());
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   assert.ok(await page.evaluate(()=>[...document.querySelectorAll('input:not([type=hidden]),select,button')].filter(x=>x.getBoundingClientRect().width>0).every(x=>x.getBoundingClientRect().right<=innerWidth+1)));
   layouts++;
  }
 }
}
async function ownerLogin(page,c){
 stage+=' page';await go(page,'/login');
 stage+=' form';await page.locator('#email').fill(c.email??c.username??c.login);
 await page.locator('#password').fill(c.password);
 stage+=' submit';await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
 stage+=' identity';assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
}
async function setLocale(page,locale){
 await go(page,'/user_settings');
 const select=page.locator('#language');
 await select.selectOption(locale);
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('#settings-language input[type=submit]').click()]);
 assert.equal(await page.locator('html').getAttribute('lang'),locale);
}
async function post(page,path,values,csrf=true){
 const token=csrf?await page.locator('input[name="_token"]').first().inputValue():'';
 if(token)secrets.add(token);
 // Use actual same-origin form navigation; the privacy CSP denies fetch.
 const [r]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.evaluate(({path,values,token})=>{
  const form=document.createElement('form');form.method='POST';form.action=path;
  for(const [name,value] of Object.entries(token?{...values,_token:token}:values)){
   const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);
  }
  document.body.append(form);form.submit();
 },{path,values,token})]);
 return {status:r.status()};
}
(async()=>{
 let before;
 try{
  const c=JSON.parse(fs.readFileSync(credentials,'utf8'));
  if(typeof c.password==='string'&&c.password.length>=24)secrets.add(c.password);
  if(mode==='audit')before=logs.snapshot(logs.liveSources());
  browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de;<-loopback>']});
  for(const locale of matrix){
   const owner=await context(locale),guest=await context(locale);
   let op,original=null,changed=false,authenticated=false,pendingId=null;
   try{
    op=await owner.newPage();
    stage='owner login '+locale;await ownerLogin(op,c);authenticated=true;
    stage='owner locale '+locale;await go(op,'/user_settings');
    const selected=op.locator('#language option[selected]');
    if(await selected.count()===1){
     original=await selected.getAttribute('value');
     assert.ok(['de','en','es'].includes(original));
     if(original!==locale){await setLocale(op,locale);changed=true;}
    }else assert.equal(await op.locator('html').getAttribute('lang'),locale);
    stage='operator layout '+locale;
    privateHeaders(await go(op,'/privacy-delivery/operator'));
    await layout(op,locale,'[data-privacy-issue]');
    const id=locale==='en'?b:a,own=locale==='en'?'b':'a',foreign=own==='a'?'b':'a';
    stage='operator issue '+locale;
    await op.locator('#issue-subject').fill(String(id));
    await op.locator('#issue-name').fill('RMArchiv-QA-TEST-privacy-'+own+'-734');
    await op.locator('#issue-case').fill('qa-734-'+locale+'-'+randomBytes(4).toString('hex'));
    await op.locator('#issue-method').selectOption(locale==='es'?'alternative-community':'known-contact');
    await op.locator('[data-privacy-issue] input[name=verified]').check();
    await op.locator('#issue-password').fill(c.password);
    secrets.add(await op.locator('[data-privacy-issue] input[name=_token]').inputValue());
    pendingId=id; // A lost response can still have created a grant.
    const [issued]=await Promise.all([op.waitForNavigation({waitUntil:'domcontentloaded'}),op.locator('[data-privacy-issue] button').click()]);
    assert.equal(issued.status(),200);privateHeaders(issued);control('/privacy-delivery/operator/issue',200);
    assert.ok(await op.locator('[data-privacy-issued]').isVisible());
    assert.equal(await op.locator('[data-privacy-subject]').innerText(),String(id));
    const code=(await op.locator('[data-privacy-code]').innerText()).trim();
    assert.ok(/^[a-f0-9]{64}$/.test(code));secrets.add(code);
    await layout(op,locale,'[data-privacy-code]');
    // Leave the only response containing the cleartext code before logout.
    await go(op,'/privacy-delivery/operator');
    assert.equal(await op.locator('[data-privacy-code]').count(),0);
    const page=await guest.newPage();
    stage='guest layout '+locale;
    privateHeaders(await go(page,'/privacy-delivery'));
    await layout(page,locale,'[data-privacy-login]');
    if(locale==='de'){
     stage='foreign and csrf negatives';
     assert.equal((await post(page,'/privacy-delivery/login',{subject:String(b),password:code})).status,403);
     control('/privacy-delivery/login',403);negative++;
     await go(page,'/privacy-delivery');
     assert.equal((await post(page,'/privacy-delivery/login',{subject:String(a),password:code},false)).status,419);
     control('/privacy-delivery/login',419);negative++;
     await go(page,'/privacy-delivery');
    }
    stage='restricted login '+locale;
    await page.locator('#privacy-subject').fill(String(id));
    await page.locator('#privacy-code').fill(code);
    secrets.add(await page.locator('[data-privacy-login] input[name=_token]').inputValue());
    const [ready]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-privacy-login] button').click()]);
    assert.equal(ready.status(),200);privateHeaders(ready);control('/privacy-delivery/login',302);
    assert.equal(new URL(page.url()).pathname,'/privacy-delivery/download');
    await layout(page,locale,'[data-privacy-download]');
    stage='normal rights denied '+locale;
    for(const path of ['/library/privacy/all','/user_settings','/privacy-delivery/operator']){
     const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
     assert.ok(response.status()===403||(response.status()===200&&new URL(page.url()).pathname==='/login'));negative++;
     await go(page,'/privacy-delivery/download');
    }
    stage='actual download '+locale;
    secrets.add(await page.locator('[data-privacy-download] input[name=_token]').inputValue());
    const [download]=await Promise.all([page.waitForEvent('download',{timeout:15000}),page.locator('[data-privacy-download] button').click()]);
    assert.equal(download.suggestedFilename(),'rmarchiv-privacy.ndjson');
    assert.equal(await download.failure(),null);
    const stream=await download.createReadStream();
    let data='';
    for await(const chunk of stream){data+=chunk.toString();assert.ok(data.length<=16*1024*1024);}
    await download.delete();
    const records=data.trimEnd().split('\n').map(line=>JSON.parse(line));
    assert.equal(records[0].kind,'manifest');
    assert.equal(records.at(-1).kind,'end');
    assert.ok(records.some(row=>row.kind==='library'&&row.note==='RMArchiv-QA-TEST-privacy-note-'+own+'-734'));
    assert.ok(!data.includes('RMArchiv-QA-TEST-privacy-note-'+foreign+'-734'));
    assert.ok(records.some(row=>row.kind==='manual'&&row.seconds===(own==='a'?101:102)));
    control('/privacy-delivery/download',200);flows++;pendingId=null;
    stage='replay denied '+locale;
    await go(page,'/privacy-delivery');
    if(locale==='de'){
     assert.equal((await post(page,'/privacy-delivery/login',{subject:String(id),password:code})).status,403);negative++;
     assert.ok([403,422].includes((await post(page,'/privacy-delivery/download',{})).status));negative++;
    }
   }finally{
    if(op&&authenticated){
     if(pendingId!==null){
      try{
       await go(op,'/privacy-delivery/operator');
       await op.locator('#revoke-subject').fill(String(pendingId));
       await op.locator('#revoke-password').fill(c.password);
       secrets.add(await op.locator('[data-privacy-revoke] input[name=_token]').inputValue());
       const [revoked]=await Promise.all([op.waitForNavigation({waitUntil:'domcontentloaded'}),op.locator('[data-privacy-revoke] button').click()]);
       assert.equal(revoked.status(),200);privateHeaders(revoked);
       control('/privacy-delivery/operator/revoke',200);
      }catch(_){console.error('QA pending grant revocation failed');process.exitCode=1;}
     }
     try{if(changed)await setLocale(op,original);}catch(_){console.error('QA locale restoration failed');process.exitCode=1;}
     try{
      // POST logout from the normal web session, never the restricted session.
      await go(op,'/');
      const form=op.locator('form[action$="/logout"]');
      if(await form.count())await Promise.all([op.waitForNavigation({waitUntil:'domcontentloaded'}),form.evaluate(f=>f.requestSubmit())]);
     }catch(_){console.error('QA logout failed');process.exitCode=1;}
    }
    for(const ctx of [guest,owner])try{await ctx.close();}catch(_){console.error('QA browser context cleanup failed');process.exitCode=1;}
   }
  }
  assert.equal(flows,matrix.length);assert.equal(layouts,16*matrix.length);
  let audit=null;
  if(before){
   // Logs are local append-only receipts, never print the underlying lines.
   await new Promise(r=>setTimeout(r,1500));
   audit=logs.audit(before,{secrets,agent,expected:controls});
   assert.ok(audit.pass);
  }
  console.log(JSON.stringify({layouts,flows,negative,actualDownload:true,noNormalAuth:true,
   audit:audit?{pass:audit.pass,logSources:Object.keys(audit.counters).length,controls:audit.controls}:null}));
 }catch(error){const diagnostic=String(error.message).match(/net::ERR_[A-Z_]+|HTTP [0-9]{3}/)?.[0]??'';const line=String(error.stack).match(/dev-privacy-delivery-browser\.cjs:(\d+):\d+/)?.[1]??'';console.error('Privacy delivery FAIL '+stage+' '+error.name+' '+diagnostic+' line '+line);process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
