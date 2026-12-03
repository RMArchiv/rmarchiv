// Read-only live check. The current DEV taxonomy is empty; positive branches are tested in CI.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0;
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  try{
   const page=await ctx.newPage();
   stage='initial '+locale;
   assert.equal((await page.goto(origin+'/games')).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const form=page.locator('.rm-catalog-filter form'), tags=form.locator('[data-catalog-tags]'), advanced=form.locator('[data-catalog-advanced]');
   const total=async()=>Number(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'));
   const tagId=await form.locator('#tag-select option').nth(1).getAttribute('value');
   assert.ok(tagId);
   await form.locator('#tag-select').selectOption(tagId);
   const submit=()=>Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[data-catalog-apply]').click()]);
   await submit();const direct=await total();assert.ok(direct>0);
   stage='descendants '+locale;
   await tags.locator('summary').focus();await page.keyboard.press('Enter');
   await tags.locator('[name=include_subtags]').check();
   await submit();assert.equal(await total(),direct); // Current DEV has no child links.
   assert.ok(await tags.locator('[name=include_subtags]').isChecked());
   await advanced.locator('summary').click();
   assert.ok(await advanced.locator('#catalog-genre').isDisabled());
   assert.ok(await advanced.locator('#catalog-genre-help').isVisible());
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await tags.locator('[name=include_subtags]').isVisible());
     assert.ok(await advanced.locator('#catalog-genre').isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='unavailable genre '+locale;
   assert.equal((await page.goto(origin+'/games?genre=4294967295')).status(),200);
   assert.equal(await total(),0);
   assert.equal(await advanced.locator('#catalog-genre').inputValue(),'4294967295');
   assert.ok(await page.locator('main [data-state=empty]').isVisible());
   assert.equal((await page.goto(origin+'/games?include_subtags=2')).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const ctx=await browser.newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
 try{
  const page=await ctx.newPage();await page.goto(origin+'/games');
  await page.locator('[data-catalog-tags] summary').click();
  await page.locator('[name=include_subtags]').check();
  await Promise.all([page.waitForNavigation(),page.locator('[data-catalog-apply]').click()]);
  assert.equal(new URL(page.url()).searchParams.get('include_subtags'),'1');
 }finally{await ctx.close();}
 console.log(JSON.stringify({layouts,audits,journeys,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
