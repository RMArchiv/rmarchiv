// Read-only live DEV QA smoke. Run only with an authorized separate QA account.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let b;try{
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
b=await chromium.launch({headless:true});
const context=await b.newContext();
await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
const page=await context.newPage();
stage='guest permissions';
await page.goto(origin+'/logo/vote',{waitUntil:'domcontentloaded'});
assert.equal(new URL(page.url()).pathname,'/login');
stage='login';
await page.locator('#email').fill(c.email??c.username??c.login);
await page.locator('#password').fill(c.password);
await Promise.all([page.waitForURL(origin+'/logo/vote'),page.locator('.rm-auth-form button[type=submit]').click()]);
let n=0;
for(const path of ['/logo/vote','/logo/admin']){
stage=path;
assert.equal((await page.goto(origin+path,{waitUntil:'domcontentloaded'})).status(),200);
assert.ok(await page.locator('main .rm-page-heading h1').isVisible());
if(path.endsWith('/vote')){
assert.equal(await page.locator('[data-logo-vote], [data-logo-empty]').count(),1);
if(await page.locator('[data-logo-vote]').count()){
assert.equal(await page.locator('[data-logo-vote] button[type=submit]').count(),2);
assert.ok(await page.locator('[data-logo-vote] img').evaluate(async img=>{try{await img.decode();return true;}catch{return false;}}));
}}
else{
const cards=page.locator('[data-logo-card]');
const count=await cards.count();
assert.ok(count<=24);
assert.equal(await page.locator('[data-logo-up]').count(),count);
assert.equal(await page.locator('[data-logo-down]').count(),count);
assert.equal(await page.locator('[data-logo-card] details summary').count(),count);
if(count){await cards.first().locator('summary').focus(); await page.keyboard.press('Enter');assert.ok(await cards.first().locator('button[type=submit]').isVisible());await page.keyboard.press('Shift+Tab'); await cards.first().locator('summary').click();}
console.log('Admin cards: '+count);
}
for(const width of [320,390,768,1024,1440]){
await page.setViewportSize({width,height:900});
for(const theme of ['classic','modern']){
await page.locator('#rm-theme-footer').selectOption(theme);
await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
const dimensions=await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,offenders:[...document.querySelectorAll('main *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(el=>({tag:el.tagName,className:typeof el.className==='string'?el.className:'',right:Math.round(el.getBoundingClientRect().right)}))}));
if(dimensions.scroll>dimensions.width+1) console.error('Overflow '+width+' '+theme+' '+JSON.stringify(dimensions));
assert.ok(dimensions.scroll<=dimensions.width+1);
n++;
}}
}
console.log('PASS '+n+' responsive authenticated combinations, vote preview, counts and confirmation controls. No data mutations.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(b)await b.close();}})();