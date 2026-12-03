// Read-only live catalog multi-tag and alphabet checks. No external requests.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
 browser=await chromium.launch();
 let layouts=0,audits=0,journeys=0;
 const newContext=async opts=>{
  const ctx=await browser.newContext(opts);
  await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  return ctx;
 };
 for(const locale of ['de-DE','en-US','es-ES']){
  const ctx=await newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
  try{
   const page=await ctx.newPage();
   stage='initial '+locale;
   assert.equal((await page.goto(origin+'/games')).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const form=page.locator('.rm-catalog-filter form'), tags=form.locator('[data-catalog-tags]');
   const total=async()=>Number(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'));
   const before=await total();
   const options=await form.locator('#tag-select option').evaluateAll(es=>es.filter(e=>e.value).map(e=>({id:e.value,title:e.textContent.trim()})));
   assert.ok(options.length>=2&&options.length<=60);
   assert.equal(await page.locator('[data-catalog-letter]').count(),28);
   await tags.locator('summary').focus();await page.keyboard.press('Enter');
   await form.locator('#tag-select').selectOption(options[0].id);
   await tags.locator('input[value="'+options[1].id+'"]').check();
   const submit=()=>Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[data-catalog-apply]').click()]);
   await submit();const intersection=await total();
   stage='OR '+locale;
   assert.equal(await tags.locator('input[value="'+options[1].id+'"]').isChecked(),true);
   await tags.locator('[name=tag_mode]').selectOption('any');await submit();
   const union=await total();assert.ok(union>=intersection&&union>0&&union<=before);
   assert.equal(new URL(page.url()).searchParams.get('tag_mode'),'any');
   stage='bounded tag search '+locale;
   await tags.locator('[name=tag_q]').fill(options[1].title.slice(0,80));
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),tags.locator('[data-catalog-find-tags]').click()]);
   assert.equal(await total(),union);
   assert.equal(await form.locator('#tag-select').inputValue(),options[0].id);
   assert.equal(await tags.locator('input[value="'+options[1].id+'"]').isChecked(),true);
   assert.ok(await tags.locator('input[name="tags[]"]').count()<=70);
   stage='alphabet '+locale;
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-catalog-letter="A"]').click()]);
   assert.ok(await total()<=union);
   assert.equal(new URL(page.url()).searchParams.get('letter'),'A');
   assert.equal(await page.locator('[data-catalog-letter="A"]').getAttribute('aria-current'),'true');
   assert.equal(await tags.locator('[name=tag_mode]').inputValue(),'any');
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     stage='layout '+locale+' '+width+' '+theme;
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await tags.locator('[name=tag_q]').isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('main'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   await form.locator('a[href$="/games"]').click();
   await page.waitForURL(origin+'/games');assert.equal(await total(),before);
   assert.equal((await page.goto(origin+'/games?tags%5B%5D=0')).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const ctx=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await ctx.newPage();await page.goto(origin+'/games');
  await page.locator('[data-catalog-tags] summary').click();
  await page.locator('#catalog-tag-query').fill('RPG');
  await Promise.all([page.waitForNavigation(),page.locator('[data-catalog-find-tags]').click()]);
  assert.equal(new URL(page.url()).searchParams.get('tag_q'),'RPG');
  await page.locator('[data-catalog-letter="B"]').click();
  await page.waitForURL(u=>u.searchParams.get('letter')==='B');
 }finally{await ctx.close();}
 console.log(JSON.stringify({layouts,audits,journeys,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
