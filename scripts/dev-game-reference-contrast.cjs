// Targeted guest-only DEV contrast regression. No account or content writes.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch({headless:true});
 const ctx=await browser.newContext({locale:'de-DE',serviceWorkers:'block',reducedMotion:'reduce'});
 await ctx.route('**/*',r=>{
  const u=new URL(r.request().url()),m=r.request().method();
  return u.origin===origin&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&(m==='GET'||m==='HEAD')?r.continue():r.abort();
 });
 const page=await ctx.newPage();
 page.setDefaultTimeout(10000);
 stage='public game';
 assert.equal((await page.goto(origin+'/games/2759',{waitUntil:'domcontentloaded',timeout:20000})).status(),200);
 const link=page.locator('[data-game-forum-references]');
 await link.waitFor({state:'visible'});
 await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
 let audits=0;
 for(const width of [320,1440])for(const theme of ['classic','modern']){
  stage=width+' '+theme;
  await page.setViewportSize({width,height:900});
  await page.locator('#rm-theme-footer').selectOption(theme);
  await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
  await link.scrollIntoViewIfNeeded();
  const audit=await page.evaluate(async()=>{
   const r=await axe.run('[data-game-forum-references]',{runOnly:{type:'rule',values:['color-contrast']}});
   return {violations:r.violations.length,passes:r.passes.length,incomplete:r.incomplete.length};
  });
  assert.equal(audit.violations,0);
  assert.equal(audit.passes,1);
  assert.equal(audit.incomplete,0);
  audits++;
 }
 console.log(JSON.stringify({audits,violations:0,forumWrites:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
