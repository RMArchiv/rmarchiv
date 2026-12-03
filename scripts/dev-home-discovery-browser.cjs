// Live DEV checks. No content writes unless explicitly invoked with --shout-test.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
const shoutTest=process.argv.includes('--shout-test');
let stage='setup', posted=false;
(async()=>{let browser;try{
 const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let layouts=0,audits=0,gems=0,randomTargets=0;
 const newContext=async(opts={})=>{
   const ctx=await browser.newContext(opts);
   await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()), method=r.request().method();
     return u.origin===origin && (method==='GET'||(method==='POST'&&(u.pathname==='/login'||(shoutTest&&u.pathname==='/shoutbox'&&!posted))))?r.continue():r.abort();
   });
   return ctx;
 };
 const layout=async(page,checkGems)=>{
   for(const width of [320,390,768,1024,1440]){
     await page.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
       await page.locator('#rm-theme-footer').selectOption(theme);
       await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
       assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
       assert.ok(await page.locator('[data-home-random-action]').isVisible());
       if(checkGems)assert.ok(await page.locator('[data-home-hidden-gem]').count()>0);
       assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
       layouts++;
     }
   }
 };
 for(const locale of ['de-DE','en-US','es-ES']){
   const ctx=await newContext({locale,reducedMotion:'reduce',viewport:{width:1440,height:900}});
   try{
     const page=await ctx.newPage();
     stage='guest home '+locale;
     assert.equal((await page.goto(origin+'/')).status(),200);
     assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
     const count=await page.locator('[data-home-hidden-gem]').count();
     assert.ok(count>=1&&count<=4);
     gems=count;
     assert.ok(await page.locator('#rm-home-hidden-gems').isVisible());
     await layout(page,true);
     await page.addScriptTag({path:axe});
     for(const theme of ['classic','modern']){
       await page.locator('#rm-theme-footer').selectOption(theme);
       const violations=await page.evaluate(async()=> (await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
       assert.deepEqual(violations,[]);
       audits++;
     }
     stage='random '+locale;
     await page.locator('[data-home-random-action]').focus();
     const [redirect]=await Promise.all([
       page.waitForResponse(r=>new URL(r.url()).pathname==='/discover/random'),
       page.keyboard.press('Enter'),
     ]);
     assert.equal(redirect.status(),302);
     assert.ok(redirect.headers()['cache-control'].includes('no-store'));
     await page.waitForURL(/\/games\/\d+$/);
     await page.locator('main h1').waitFor();
     randomTargets++;
   }finally{await ctx.close();}
 }
 const login=async()=>{
   const ctx=await newContext({locale:'de-DE',viewport:{width:1440,height:900}});
   const page=await ctx.newPage();
   await page.goto(origin+'/login');
   await page.locator('#email').fill(c.email??c.username??c.login);
   await page.locator('#password').fill(c.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   return {ctx,page};
 };
 stage='QA home';
 const reader=await login();
 assert.equal((await reader.page.goto(origin+'/')).status(),200);
 await layout(reader.page,false);
 if(shoutTest){
   // An explicitly marked DEV test entry is retained. No deletion, no repeated submission.
   stage='warm reader cache';
   const details=reader.page.locator('details').filter({has:reader.page.locator('.rm-shout-widget')});
   assert.equal(await details.count(),1);
   const marker='[RMArchiv-QA TEST DEV] Shoutbox-Cache-Pruefung '+new Date().toISOString()+' — bitte ignorieren.';
   assert.equal(await reader.page.locator('.rm-shout-widget').getByText(marker,{exact:true}).count(),0);
   const writer=await login();
   stage='writer form';
   await writer.page.goto(origin+'/');
   const writerDetails=writer.page.locator('details').filter({has:writer.page.locator('.rm-shout-widget')});
   await writerDetails.locator('summary').click();
   const form=writerDetails.locator('form.rm-shout-form');
   assert.equal(await form.count(),1);
   await form.locator('#onelinermsg').fill(marker);
   stage='single QA shout POST';
   const [post]=await Promise.all([writer.page.waitForResponse(r=>new URL(r.url()).pathname==='/shoutbox'&&r.request().method()==='POST'),form.locator('button[type=submit]').click()]);
   posted=true;
   assert.equal(post.status(),302);
   await writer.page.waitForURL(origin+'/');
   assert.equal(await writer.page.locator('.rm-shout-widget').getByText(marker,{exact:true}).count(),1);
   stage='immediate reader reload';
   await reader.page.reload();
   assert.equal(await reader.page.locator('.rm-shout-widget').getByText(marker,{exact:true}).count(),1);
   await reader.page.goto(origin+'/shoutbox');
   assert.equal(await reader.page.locator('.rm-shout-list').getByText(marker,{exact:true}).count(),1);
   console.log('PASS warm-cache invalidation across two QA browser sessions, one marked DEV entry retained.');
   await writer.ctx.close();
 }
 await reader.ctx.close();
 console.log(JSON.stringify({layouts,audits,gems,randomTargets,shoutTest,posted}));
}catch(e){console.error('FAIL '+stage+' '+e.name+'; post observed: '+posted);process.exitCode=1;}finally{if(browser)await browser.close();}})();
