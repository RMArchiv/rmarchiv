// DEV-only curation test. Only the two explicitly marked synthetic parent IDs may be mutated.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
const fixture={game:Number(process.argv[3]),developer:Number(process.argv[4])};
const paths=Object.entries(fixture).map(([kind,id])=>'/archive-aliases/'+kind+'/'+id);
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 assert.ok(Object.values(fixture).every(Number.isSafeInteger));
 browser=await chromium.launch();
 const guest=await browser.newContext();
 for(const path of paths){
  const res=await guest.request.get(origin+path,{maxRedirects:0});
  assert.equal(res.status(),302);
  const post=await guest.request.post(origin+path,{form:{action:'create',name:'RMArchiv-QA-TEST-570 denied',source_note:'Synthetic'},maxRedirects:0});
  assert.ok([302,401,419].includes(post.status()));
 }
 let layouts=0,audits=0,journeys=0;
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),method=r.request().method();
   return u.origin===origin&&(method==='GET'||(method==='POST'&&['/login',...paths].includes(u.pathname)))?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='QA login';
  await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  for(const kind of ['game','developer']){
   stage=kind+' setup';
   const path='/archive-aliases/'+kind+'/'+fixture[kind];
   const category=kind==='game'?'games':'developers';
   const term='RMArchiv-QA-TEST-570 '+kind+' alias';
   const renamed=term+' edited';
   const source='RMArchiv-QA-TEST-570 synthetic evidence only <b>literal</b>';
   const api=async(term,category)=>{const res=await guest.request.get(origin+'/ac_search_new/'+encodeURIComponent(term)+'?category='+category);assert.equal(res.status(),200);const json=await res.json();assert.ok(!JSON.stringify(json).includes('synthetic evidence only'));return json;};
   const click=async locator=>Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),locator.click()]);
   const detail=kind==='game'?'/games/'+fixture[kind]:'/developer/'+fixture[kind];
   await page.goto(origin+detail);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   await page.locator('a[href="'+origin+path+'"]').first().click();
   const panel=page.locator('[data-alias-management]');
   await panel.waitFor();
   assert.ok((await panel.locator('header').textContent()).includes('RMArchiv-QA-TEST-570'));
   assert.equal(await panel.locator('[data-alias-row]').count(),0);
   await page.locator('#alias-new-name').fill(term);
   await page.locator('#alias-new-source').fill(source);
   await click(panel.locator('[data-alias-create] button[type=submit]'));
   const row=panel.locator('[data-alias-row]').first();
   await row.waitFor();
   assert.equal(await row.locator('[data-alias-edit] [name=source_note]').inputValue(),source);
   assert.deepEqual(await api(term,category),[]);
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage=kind+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await row.locator('[data-alias-publish] button').isVisible());layouts++;
     if(width===320||width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('[data-alias-management]'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage=kind+' publish';
   await click(row.locator('[data-alias-publish] button'));
   assert.ok((await api(term,category)).some(x=>Number(x.id)===fixture[kind]));
   if(kind==='developer')assert.ok((await api(term,'games')).some(x=>Number(x.id)===fixture.game));
   const publicResult=await guest.request.get(origin+'/search/relevance/asc/'+encodeURIComponent(term)+'?category='+category);
   assert.equal(publicResult.status(),200);
   assert.ok((await publicResult.text()).includes('RMArchiv-QA-TEST-570'));
   assert.ok(!(await publicResult.text()).includes('synthetic evidence only'));
   stage=kind+' edit';
   await row.locator('[data-alias-edit] [name=name]').fill(renamed);
   await click(row.locator('[data-alias-edit] button'));
   assert.deepEqual(await api(renamed,category),[]);
   assert.deepEqual(await api(term,category),[]);
   await click(row.locator('[data-alias-publish] button'));
   assert.ok((await api(renamed,category)).some(x=>Number(x.id)===fixture[kind]));
   stage=kind+' revoke';
   await click(row.locator('[data-alias-revoke] button'));
   assert.deepEqual(await api(renamed,category),[]);
   assert.equal(await panel.locator('[data-alias-audit]').count(),5);
   journeys++;
  }
 }finally{await ctx.close();await guest.close();}
 console.log(JSON.stringify({layouts,audits,journeys,guestDenied:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,160));process.exitCode=1;}finally{if(browser)await browser.close();}})();
