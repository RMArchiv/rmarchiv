// Read-only live DEV browser verification of an already matched and public file.
// Arguments: private QA credentials, private #609 receipt backup, verified ISO timestamp.
// No archive download, no review POST, no hash, filename or credentials in logs.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const rows=[];
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 const evidence=JSON.parse(fs.readFileSync(process.argv[3],'utf8'));
 const hash=evidence.reference.sha256;
 const file=Number(evidence.reference.gamefile_id),game=Number(evidence.metadata.game_id);
 const checkedAt=process.argv[4];
 assert.ok(Number.isSafeInteger(file)&&file>0&&Number.isSafeInteger(game)&&game>0);
 assert.match(hash,/^[a-f0-9]{64}$/);
 assert.ok(Number.isFinite(Date.parse(checkedAt)));
 const labels={de:['Geprüft am','SHA-256 kopieren','Prüfsumme kopiert.'],en:['Verified on','Copy SHA-256','Checksum copied.'],es:['Verificado el','Copiar SHA-256','Suma de verificación copiada.']};
 browser=await chromium.launch();
 for(const role of ['guest','owner']){
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
   try{
    await ctx.grantPermissions(['clipboard-read','clipboard-write'],{origin});
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
     return m==='GET'||m==='HEAD'||(role==='owner'&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    if(role==='owner'){
     stage='login '+locale;
     await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
     await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
     await page.locator('#password').fill(credentials.password);
     await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
     assert.notEqual(new URL(page.url()).pathname,'/login');
    }
    const surfaces=role==='guest'?['public']:['public','editor'];
    for(const surface of surfaces){
     for(const [device,width,height] of [['desktop',1440,900],['mobile',390,844]]){
      for(const theme of ['classic','modern']){
       stage=[role,surface,locale,device,theme].join(' ');
       await page.setViewportSize({width,height});
       const path='/games/'+game+(surface==='editor'?'/gamefiles':'');
       const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
       assert.equal(response.status(),200);
       assert.match(response.headers()['cache-control'],/no-store/);
       assert.equal(await page.locator('html').getAttribute('lang'),locale);
       if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
       await page.locator('#rm-theme-footer').selectOption(theme);
       await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
       const input=page.locator('#rm-checksum-'+file);
       assert.equal(await input.count(),1);
       assert.equal(await input.inputValue(),hash);
       assert.ok(await input.isVisible());
       const panel=page.locator('[data-checksum-copy-panel]').filter({has:input});
       assert.equal(await panel.locator('time').getAttribute('datetime'),checkedAt);
       assert.ok((await panel.innerText()).includes(labels[locale][0]));
       const button=panel.locator('[data-share-copy]');
       await button.waitFor({state:'visible'});
       assert.equal(await button.innerText(),labels[locale][1]);
       await page.bringToFront();
       await page.evaluate(()=>navigator.clipboard.writeText(''));
       await button.click();
       await page.waitForFunction(({id,label})=>document.getElementById(id).closest('[data-checksum-copy-panel]').querySelector('[data-share-status]').textContent===label,{id:'rm-checksum-'+file,label:labels[locale][2]});
       assert.ok((await page.evaluate(()=>navigator.clipboard.readText()))===hash);
       assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
       rows.push({role,surface,locale,device,theme,checksum:'PASS',copy:'PASS'});
      }
     }
    }
    if(role==='guest'&&locale==='de'){
     stage='public API';
     for(const [path,key] of [['/api/v3/games/'+game,'detail'],['/api/v3/games/'+game+'/gamefiles','files'],['/api/games/'+game,'v1']]){
      const res=await ctx.request.get(origin+path,{headers:{Accept:'application/json'},maxRedirects:0});
      assert.equal(res.status(),200);
      assert.match(res.headers()['cache-control'],/no-store/);
      const body=await res.json();
      const entry=key==='v1'?body.game.gamefiles[file]:(key==='detail'?body.data.gamefiles:body.data).find(x=>Number(x.id)===file);
      assert.ok(entry&&entry.sha256===hash&&entry.checksum_checked_at===checkedAt);
      assert.ok(!('snapshot' in entry)&&!('request_key' in entry)&&!('filename' in entry));
     }
    }
   }finally{await ctx.close();}
  }
 }
 assert.equal(rows.length,36);
 console.log(JSON.stringify({rows,apiEndpoints:3,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);console.log(JSON.stringify({rows,readOnly:true}));process.exitCode=1;}finally{if(browser)await browser.close();}})();
