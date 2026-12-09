// Read-only live DEV acceptance. Only login POST is permitted.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:['Forenkategorien','Kategorie löschen'],en:['Forum categories','Delete category'],es:['Categorías del foro','Eliminar categoría']};
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch({headless:true});
 let layouts=0,expanded=0;
 for(const locale of ['de','en','es']){
  const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],acceptDownloads:false,serviceWorkers:'block',reducedMotion:'reduce'});
  try{
   await ctx.route('**/*',r=>{
    const u=new URL(r.request().url()),m=r.request().method();
    if(u.origin!==origin||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
    return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
   });
   const page=await ctx.newPage();
   stage='guest '+locale;
   const guest=await page.goto(origin+'/board/create',{waitUntil:'domcontentloaded'});
   assert.ok(guest.status()===403||new URL(page.url()).pathname==='/login');
   stage='login '+locale;
   await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
   await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
   await page.locator('#password').fill(credentials.password);
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
   assert.notEqual(new URL(page.url()).pathname,'/login');
   assert.equal((await page.goto(origin+'/board/create',{waitUntil:'domcontentloaded'})).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale);
   assert.equal(await page.locator('main h1').innerText(),labels[locale][0]);
   assert.ok(await page.locator('[data-forum-category]').count()>0);
   const forms=page.locator('[data-forum-category-delete]');
   for(const width of [320,390,768,1024,1440]){
    for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     if(await forms.count()){
      const detail=forms.first(),summary=detail.locator('summary'),form=detail.locator('form');
      assert.equal(await summary.innerText(),labels[locale][1]);
      assert.equal(await detail.getAttribute('open'),null);
      await summary.focus();await page.keyboard.press('Enter');
      assert.ok(await form.isVisible());
      assert.equal(await form.locator('[name=_method]').inputValue(),'DELETE');
      const confirmation=form.locator('input[name=confirm]');
      assert.equal(await confirmation.isChecked(),false);
      assert.equal(await confirmation.getAttribute('required'),'');
      assert.equal(await form.locator('label').getAttribute('for'),await confirmation.getAttribute('id'));
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      await summary.focus();await page.keyboard.press('Enter');
      assert.ok(!(await form.isVisible()));
      expanded++;
     }
     layouts++;
    }
   }
  }finally{await ctx.close();}
 }
 console.log('PASS '+layouts+' live read-only category layouts; '+expanded+' expanded confirmation layouts; no category writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
