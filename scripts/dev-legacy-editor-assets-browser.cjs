'use strict';
// Live DEV only: no content submissions, uploads, downloads, flag or account settings changes.
const {chromium}=require('playwright');
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const {gitBlob}=require('./check-legacy-editor-assets.cjs');
const origin='https://dev.rmarchiv.de';
const ip=process.argv[2], locale=process.argv[3], role=process.argv[4];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const locales={'de-DE':'de','en-US':'en','es-ES':'es'};
assert.ok(Object.hasOwn(locales,locale));
assert.ok(['guest','owner'].includes(role));
const stats={pages:0,layouts:0,editorChecks:0,assetChecks:0,negativeChecks:0,transportInterruptions:0};
const renderedLocales=new Set();
const interrupted=e=>/net::ERR_NETWORK_CHANGED|interrupted by another navigation to "chrome-error:\/\/chromewebdata\/"/.test(String(e?.message));
let stage='setup';

(async()=>{let browser;
 try{
  browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
  const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce',serviceWorkers:'block',acceptDownloads:false});
  try{
   await ctx.route('**/*',r=>{
    const q=r.request(),u=new URL(q.url()),m=q.method();
    if(u.origin!==origin||/\/(?:download|export)(?:\/|$)/.test(u.pathname)||/^\/(?:player|playermv|savegames|mv-runtime)\//.test(u.pathname))return r.abort();
    return m==='GET'||m==='HEAD'||(role==='owner'&&m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(15000);
   const failures=[],jsErrors=[],responses=new Map();
   const critical=q=>new URL(q.url()).origin===origin&&['document','script','stylesheet'].includes(q.resourceType());
   page.on('requestfailed',q=>{if(critical(q))failures.push(new URL(q.url()).pathname);});
   page.on('response',r=>{if(critical(r.request()))responses.set(new URL(r.url()).pathname,r.status());});
   page.on('pageerror',e=>jsErrors.push(e.name));
   async function go(url){
    stage=role+' '+locale+' '+url;
    let r;
    for(let attempt=0;attempt<3;attempt++){
     failures.length=0;jsErrors.length=0;responses.clear();
     try{r=await page.goto(origin+url,{waitUntil:'domcontentloaded'});break;}
     catch(e){if(!interrupted(e)||attempt===2)throw e;stats.transportInterruptions++;console.log('Explicit transient GET navigation interruption: '+stage);}
    }
    assert.equal(r.status(),200);
    assert.equal(new URL(page.url()).pathname,url);
    await page.locator('main').waitFor();
    await page.locator('#rm-theme-footer').waitFor({state:'visible'});
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    stats.pages++;
   }
   function verifyTransport(){
    assert.deepEqual(failures,[],'Critical asset transport');
    assert.deepEqual(jsErrors,[],'Uncaught JavaScript error');
    for(const [url,status] of responses)assert.ok(status>=200&&status<400,'Critical response '+url);
   }
   async function layouts(){
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     const state=await page.evaluate(()=>({theme:document.documentElement.dataset.rmTheme,lang:document.documentElement.lang,overflow:document.documentElement.scrollWidth-innerWidth,background:getComputedStyle(document.documentElement).getPropertyValue('--rm-bg').trim()}));
     assert.equal(state.theme,theme);
     assert.equal(state.background,theme==='classic'?'#00001a':'#0c1525');
     assert.ok(state.overflow<=1,'Horizontal overflow');
     if(role==='guest')assert.equal(state.lang,locales[locale]);
     assert.ok(['de','en','es'].includes(state.lang));
     renderedLocales.add(state.lang);
     stats.layouts++;
    }
    verifyTransport();
   }
   if(role==='guest'){
    for(const url of ['/news','/board','/games']){await go(url);await layouts();}
   }else{
    await go('/login');
    const c=JSON.parse(fs.readFileSync(process.argv[5],'utf8'));
    // Use the ordinary login form and CSRF token in the shared browser cookie
    // context, without following a potentially interrupted Chromium redirect.
    // Exactly one login POST, never retry. Protected UI verifies account identity.
    const token=await page.locator('.rm-auth-form input[name="_token"]').inputValue();
    const receipt=await ctx.request.post(origin+'/login',{form:{_token:token,email:c.email??c.username??c.login,password:c.password},headers:{referer:origin+'/login',origin},maxRedirects:0,timeout:15000});
    assert.equal(receipt.status(),302);
    for(const url of ['/news/create','/games/create','/events/create','/faq/create']){
     await go(url);
     assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
     await page.locator('textarea[data-rmarchiv-editor][data-editor-initialized="ready"]').first().waitFor({state:'attached'});
     await page.locator('.ck-editor__editable').first().waitFor({state:'visible'});
     // Verify editor data roundtrip in the browser only; never submit.
     const value=await page.evaluate(()=>{
      const e=Object.values(window.rmarchivEditors)[0],previous=e.getData();
      e.setData('RMArchiv QA local-only editor probe');
      const result=e.getData();
      e.setData(previous);
      return result;
     });
     assert.match(value,/RMArchiv QA local-only editor probe/);
     stats.editorChecks++;
     await layouts();
    }
   }
   if(role==='guest'&&locale==='de-DE'){
    const entries=new Map(fs.readFileSync(path.join(__dirname,'legacy-editor-assets.git-blobs'),'utf8').trimEnd().split('\n').map(l=>[l.slice(42),l.slice(0,40)]));
    for(const file of [
     'public/vendor/adminlte/LICENSE','public/vendor/adminlte/dist/css/AdminLTE.min.css',
     'public/vendor/adminlte/dist/js/app.min.js','public/vendor/adminlte/plugins/ckeditor/LICENSE.md',
     'public/vendor/adminlte/plugins/datatables/extensions/Responsive/License.txt',
     'public/lib/codemirror/LICENSE','public/lib/codemirror/AUTHORS',
     'public/lib/codemirror/codemirror.min.js','public/lib/codemirror/codemirror.min.css',
     'public/lib/codemirror/modes.min.js','public/lib/codemirror/addons.min.js',
     'public/lib/codemirror/theme/monokai.css','public/lib/codemirror/mode/markdown/markdown.js',
     'public/lib/codemirror/addon/search/searchcursor.js'
    ]){
     stage='live byte verification '+file;
     const r=await ctx.request.get(origin+file.slice(6),{maxRedirects:0,timeout:15000});
     assert.equal(r.status(),200);
     assert.equal(gitBlob(await r.body()),entries.get(file));
     stats.assetChecks++;
    }
    for(const url of ['/vendor/adminlte/package.json','/vendor/adminlte/yarn.lock','/vendor/adminlte/Gruntfile.js','/lib/codemirror/package.json','/lib/codemirror/bower.json']){
     stage='absent tooling '+url;
     const r=await ctx.request.get(origin+url,{maxRedirects:0,timeout:15000});
     assert.equal(r.status(),404);
     stats.negativeChecks++;
    }
    // Local browser document, actual live DEV static assets; no server fixture.
    stage='legacy CodeMirror runtime';
    const synthetic=origin+'/__qa_610_local_only';
    await ctx.route(synthetic,r=>r.fulfill({contentType:'text/html; charset=utf-8',body:'<!doctype html><html><head><meta charset="utf-8"></head><body><textarea id="editor"># RMArchiv</textarea></body></html>'}));
    const legacy=await ctx.newPage();
    const legacyErrors=[];
    legacy.on('pageerror',e=>legacyErrors.push(String(e.message).split('\n')[0]));
    await legacy.goto(synthetic);
    for(const f of ['codemirror.min.css','theme/monokai.css'])await legacy.addStyleTag({url:origin+'/lib/codemirror/'+f});
    for(const f of ['codemirror.min.js','modes.min.js','addons.min.js'])await legacy.addScriptTag({url:origin+'/lib/codemirror/'+f});
    const result=await legacy.evaluate(()=>{
     const editor=window.CodeMirror.fromTextArea(document.getElementById('editor'),{mode:'markdown',theme:'monokai',lineNumbers:true});
     editor.setValue('# RMArchiv QA');
     return {value:editor.getValue(),mode:editor.getMode().name,registered:Object.keys(window.CodeMirror.modes),version:window.CodeMirror.version,theme:editor.getOption('theme'),lineNumbers:editor.getOption('lineNumbers'),found:editor.getSearchCursor('RMArchiv').findNext(),visible:editor.getWrapperElement().getBoundingClientRect().width>0};
    });
    assert.equal(result.value,'# RMArchiv QA','Local CodeMirror text roundtrip');
    assert.deepEqual(legacyErrors,[],'Legacy browser errors: '+legacyErrors.join(' / '));
    assert.equal(result.mode,'markdown','CodeMirror Markdown mode: '+result.mode+' registered: '+result.registered.join(',')+' version: '+result.version);
    assert.equal(result.theme,'monokai','CodeMirror theme');
    assert.equal(result.lineNumbers,true,'CodeMirror line numbers');
    assert.ok(result.found,'CodeMirror search addon found text');
    assert.equal(result.visible,true,'CodeMirror editor visible');
    stats.editorChecks++;
   }
   console.log(JSON.stringify({result:'PASS',role,locale,renderedLocales:[...renderedLocales],...stats,readOnly:true}));
  }finally{await ctx.close();}
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].replace(/https?:\/\/[^ ]+/g,'[url]'));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
