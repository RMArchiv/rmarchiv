// Read-only DEV accessibility sample. Emit rule names, selector shapes and counts, never page text or credentials.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
const guestPaths=['/','/games','/games/2759','/search','/resources','/board','/news','/login','/register','/stats','/tags','/faq','/games/2147483647'];
const ownerPaths=['/games/2759/edit','/games/2759/gamefiles','/users/perm/role','/board/create','/resources/create','/messages','/savegames/manager'];
// Never include attribute values from live user content in output.
const safeSelector=s=>s.replace(/\[([^=\]\s]+)[^\]]*\]/g,'[$1]').replace(/#[\w-]+/g,'#id');
let stage='setup';
(async()=>{let browser;try{
 const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1280,height:900},reducedMotion:'reduce'});
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
 const page=await ctx.newPage();
 let samples=0,reflowChecks=0; const totals={},manualReview={};const failures=[];
 async function audit(path){
  stage=path;
  const response=await page.goto(origin+path,{waitUntil:'load'});
  if(![200,404].includes(response.status())||new URL(page.url()).pathname==='/login'&&path!='/login'){console.log(JSON.stringify({path,status:response.status(),skipped:true}));return;}
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  await page.addScriptTag({path:axe});
  for(const theme of ['modern','classic']){
   await page.locator('#rm-theme-footer').selectOption(theme);
   await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
   const result=await page.evaluate(async()=> {
    const results=await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}});
    const ids=[...document.querySelectorAll('[id]')].map(e=>e.id);
    return {violations:results.violations.map(v=>({id:v.id,impact:v.impact,count:v.nodes.length,targets:v.nodes.slice(0,3).map(n=>n.target.map(String).join(' '))})),incomplete:results.incomplete.map(v=>v.id),duplicateIds:ids.length-new Set(ids).size};
   });
   const reflow=await page.evaluate(()=>{document.documentElement.style.zoom='2';return {overflow:Math.max(0,document.documentElement.scrollWidth-innerWidth)};});
   await page.evaluate(()=>document.documentElement.style.zoom='');
   for(const width of [640,320]){
    await page.setViewportSize({width,height:900});
    await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
    const overflow=await page.evaluate(()=>Math.max(0,document.documentElement.scrollWidth-innerWidth));
    reflow['width'+width]=overflow;
    reflowChecks++;
   }
   await page.setViewportSize({width:1280,height:900});
   // CSS zoom is a reflow proxy, not native browser zoom or a screen reader.
   const violations=result.violations.map(v=>({...v,targets:v.targets.map(safeSelector)}));
   for(const v of violations)totals[v.id]=(totals[v.id]||0)+v.count;
   for(const id of result.incomplete)manualReview[id]=(manualReview[id]||0)+1;
   if(violations.length||result.duplicateIds||Object.values(reflow).some(v=>v>1))failures.push({path,theme,violations,duplicateIds:result.duplicateIds,reflow,incomplete:result.incomplete});
   samples++;
  }
 }
 for(const path of guestPaths)await audit(path);
 stage='login';
 await page.goto(origin+'/login');
 await page.locator('#email').fill(c.email??c.username??c.login);
 await page.locator('#password').fill(c.password);
 await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
 assert.notEqual(new URL(page.url()).pathname,'/login');
 for(const path of ownerPaths)await audit(path);
 console.log(JSON.stringify({samples,reflowChecks,totals,manualReview,failures}));
 if(failures.length)process.exitCode=1;
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
