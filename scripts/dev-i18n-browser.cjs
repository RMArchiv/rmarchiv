// Read-only language smoke. Account preference is never changed.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const guestPaths=['/','/games','/games/2759','/search','/resources','/board','/news','/login','/register','/stats','/tags','/faq','/users/activity','/impressum','/datenschutz','/games/2147483647'];
const ownerPaths=['/user_settings','/reported/comments','/users/perm/role','/board/create','/resources/create','/games/2759/edit','/games/2759/gamefiles','/messages','/savegames/manager'];
let stage='setup';
(async()=>{let browser;try{
 const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 let samples=0; const findings=[];
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await browser.newContext({locale,viewport:{width:1280,height:900},reducedMotion:'reduce'});
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
  const page=await ctx.newPage();
  async function audit(path,guest){
   stage=path;
   const response=await page.goto(origin+path,{waitUntil:'load'});
   assert.ok([200,404].includes(response.status()));
   const lang=await page.locator('html').getAttribute('lang');
   if(guest)assert.equal(lang,locale.slice(0,2));
   else assert.ok(['de','en','es'].includes(lang));
   const keys=await page.evaluate(()=>{
    const text=[document.body.innerText,...Array.from(document.querySelectorAll('[aria-label],[placeholder],[title],option')).map(e=>[e.getAttribute('aria-label'),e.getAttribute('placeholder'),e.getAttribute('title'),e.tagName==='OPTION'?e.textContent:''].join(' '))].join(' ');
    return [...new Set(text.match(/\b(?:app|design|navigation|error_ui|info_ui|user_pages_ui|content_media|discovery_ui|forum_admin|stats_ui|permissions_ui|community_users|game_edit_ui|history_ui|visibility)\.[a-z_][a-z0-9_.-]*\b|\bTODO: [a-z_][a-z0-9_.-]*\b/g)||[])].sort();
   });
   if(keys.length)findings.push({path,requested:locale,lang,keys});
   samples++;
  }
  for(const path of guestPaths)await audit(path,true);
  stage='login';
  await page.goto(origin+'/login');
  await page.locator('#email').fill(c.email??c.username??c.login);
  await page.locator('#password').fill(c.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  for(const path of ownerPaths)await audit(path,false);
  await ctx.close();
 }
 console.log(JSON.stringify({samples,findings}));
 if(findings.length)process.exitCode=1;
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
