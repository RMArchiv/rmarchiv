// Exactly one real review POST, only in the disposable loopback CI environment.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1')throw new Error('Disposable CI only');
const origin='https://dev.rmarchiv.de:8443';
(async()=>{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 const cleaned=process.argv[3]==='--cleaned';
 assert.match(credentials.pair,/^[1-9]\d*-[1-9]\d*$/);
 const [left,right]=credentials.pair.split('-');
 const path='/preservation/duplicates';
 const reviewPath=path+'/'+left+'/'+right+'/review';
 const reason='RMArchiv-QA-TEST browser acceptance #612';
 const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server']});
 let stage='login';
 try{
  const ctx=await browser.newContext({locale:'en-US',ignoreHTTPSErrors:true,acceptDownloads:false,serviceWorkers:'block'});
  let armed=false,posts=0;
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),method=r.request().method();
   if(u.origin!==origin)return r.abort();
   if(method==='GET'||method==='HEAD'||(method==='POST'&&u.pathname==='/login'))return r.continue();
   if(!cleaned&&armed&&method==='POST'&&u.pathname===reviewPath&&posts===0){
    const data=new URLSearchParams(r.request().postData()??'');
    if(data.get('revision')!=='0'||data.get('decision')!=='needs_investigation'||data.get('reason')!==reason||data.get('confirm')!=='1')return r.abort();
    posts++;
    return r.continue();
   }
   return r.abort();
  });
  const page=await ctx.newPage();
  const login=await page.goto(origin+'/login');
  assert.equal(login.headers()['x-rmarchiv-test-proxy'],'loopback-only');
  await page.locator('#email').fill(credentials.email);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='pair';
  const response=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
  assert.equal(response.status(),200);
  assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
  const pair=page.locator('[data-duplicate-pair="'+credentials.pair+'"]');
  if(cleaned){
   assert.equal(await pair.count(),0);
   assert.equal(await page.locator('form[action$="'+reviewPath+'"]').count(),0);
   assert.equal(posts,0);
   fs.unlinkSync(process.argv[2]);
   console.log('Isolated UI after cleanup: exact synthetic pair and review action absent; no review POST.');
   return;
  }
  assert.equal(await pair.count(),1);
  const title=await pair.locator('h3').innerText();
  assert.ok(title.includes('RMArchiv-QA-TEST-570 GAME')&&title.includes('RMArchiv-QA-TEST-581 VOTE ONLY'));
  assert.equal(await pair.locator('[data-review-history]').count(),0);
  await pair.locator('details:has(> form) > summary').click();
  const form=pair.locator('form');
  assert.equal(new URL(await form.getAttribute('action'),origin).pathname,reviewPath);
  assert.equal(await form.locator('[name=revision]').inputValue(),'0');
  await form.locator('[name=decision]').selectOption('needs_investigation');
  await form.locator('[name=reason]').fill(reason);
  await form.locator('[name=confirm]').check();
  stage='review';
  armed=true;
  const [submitted]=await Promise.all([
   page.waitForResponse(r=>new URL(r.url()).pathname===reviewPath&&r.request().method()==='POST'),
   page.waitForNavigation({waitUntil:'domcontentloaded'}),
   form.locator('button[type=submit]').click()
  ]);
  armed=false;
  assert.equal(submitted.status(),302);
  await page.waitForURL(origin+path);
  assert.equal(posts,1);
  assert.equal(await pair.locator('[data-review-current=yes]').count(),1);
  const history=pair.locator('[data-review-history]');
  await history.locator('summary').click();
  assert.equal(await history.locator('[data-review-revision="1"]').count(),1);
  assert.ok((await history.locator('[data-review-revision="1"]').innerText()).includes(reason));
  console.log('Isolated UI: exactly one synthetic review POST, current revision 1 and history verified.');
 }catch(e){console.error('Isolated duplicate UI failed at '+stage+': '+e.name);process.exitCode=1;}
 finally{await browser.close();}
})();
