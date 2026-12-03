// Live read-only filter journey; never download or change archive files.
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
   stage='filter form '+locale;
   assert.equal((await page.goto(origin+'/games')).status(),200);
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const form=page.locator('.rm-catalog-filter form');
   assert.equal(await form.getAttribute('method'),'GET');
   const total=async()=>Number(await page.locator('[data-catalog-total]').getAttribute('data-catalog-total'));
   const before=await total();
   assert.ok(before>0);
   await form.locator('[data-catalog-advanced] summary').focus();await page.keyboard.press('Enter');
   await form.locator('[name=year_from]').fill('1900');
   await form.locator('[name=year_to]').fill('2026');
   await form.locator('[name=file_available]').selectOption('1');
   await form.locator('[name=min_rating]').fill('0');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('[data-catalog-apply]').click()]);
   const filtered=await total();
   assert.ok(filtered>0&&filtered<=before);
   assert.equal(await form.locator('[name=file_available]').inputValue(),'1');
   assert.equal(await form.locator('[name=min_rating]').inputValue(),'0');
   const url=new URL(page.url());assert.equal(url.searchParams.get('year_from'),'1900');
   const sort=page.locator('.rm-catalog-sorting a[href*="/voteup/"]').first();
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),sort.click()]);
   assert.equal(await total(),filtered);
   assert.equal(new URL(page.url()).searchParams.get('min_rating'),'0');
   assert.equal(await form.locator('[name=year_to]').inputValue(),'2026');
   for(const width of [320,390,768,1024,1440]){
    await page.setViewportSize({width,height:900});
    for(const theme of ['classic','modern']){
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
     assert.ok(await form.locator('[name=year_from]').isVisible());
     layouts++;
     if(width===1440){
      await page.addScriptTag({path:axe});
      const violations=await page.evaluate(async()=> (await axe.run(document.querySelector('.rm-catalog-filter'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
      assert.deepEqual(violations,[]);audits++;
     }
    }
   }
   stage='empty and reset '+locale;
   await page.goto(origin+'/games?maker=4294967295&year_from=2000&year_to=2000');
   assert.equal(await total(),0);
   assert.ok(await page.locator('main [data-state=empty]').isVisible());
   assert.equal(await form.locator('[name=maker]').inputValue(),'4294967295');
   await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),form.locator('a[href$="/games"]').click()]);
   assert.equal(await total(),before);
   assert.equal((await page.goto(origin+'/games?min_rating=101')).status(),422);
   journeys++;
  }finally{await ctx.close();}
 }
 const ctx=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
 try{
  const page=await ctx.newPage();await page.goto(origin+'/games');
  await page.locator('.rm-catalog-filter [data-catalog-advanced] summary').click();
  await page.locator('[name=year_from]').fill('2000');
  await Promise.all([page.waitForNavigation(),page.locator('.rm-catalog-filter [data-catalog-apply]').click()]);
  assert.equal(new URL(page.url()).searchParams.get('year_from'),'2000');
 }finally{await ctx.close();}
 console.log(JSON.stringify({layouts,audits,journeys,noJs:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message.slice(0,250));process.exitCode=1;}finally{if(browser)await browser.close();}})();
