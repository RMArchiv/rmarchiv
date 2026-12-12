'use strict';
// Public metadata checklist acceptance. GET retains existing view accounting.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const ip=process.argv[2],locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const labels={
 'de-DE':['Archiv-Checkliste','Erfasst','Fehlt','Alle Archivlücken'],
 'en-US':['Archive checklist','Recorded','Missing','All archive gaps'],
 'es-ES':['Lista de comprobación del archivo','Registrado','Falta','Todos los huecos del archivo']
};
assert.ok(Object.hasOwn(labels,locale));
const kinds=['gamescreens','gamefiles','gamedesc','notags'];
let stage='setup',browser;
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
 try{
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   return u.origin===origin&&['GET','HEAD'].includes(q.method())&&!/\/(download|export)(\/|$)/.test(u.pathname)&&q.resourceType()!=='media'?r.continue():r.abort();
  });
  const page=await ctx.newPage();page.setDefaultTimeout(15000);
  stage='overview';
  assert.equal((await page.goto(origin+'/missing',{waitUntil:'domcontentloaded'})).status(),200);
  const candidates=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>({
   id:e.dataset.catalogGame,gaps:[...e.querySelectorAll('[data-archive-gap]')].map(g=>g.dataset.archiveGap)
  })));
  assert.ok(candidates.length);
  const chosen=[candidates[0],candidates.find(e=>e.gaps.join(',')!==candidates[0].gaps.join(','))].filter(Boolean);
  assert.equal(chosen.length,2,'Need distinct gap patterns');
  let layouts=0,parity=0,keyboard=0,audits=0;
  for(const item of chosen){
   stage='detail';
   // Ordinary public navigation retains existing game-view accounting.
   assert.equal((await page.goto(origin+'/games/'+item.id,{waitUntil:'domcontentloaded'})).status(),200);
   if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
   const section=page.locator('#game-archive-checklist');
   const anchor=page.locator('.rm-game-section-nav a[href="#game-archive-checklist"]');
   assert.equal(await section.locator('h2').innerText(),labels[locale][0]);
   assert.equal(await anchor.innerText(),labels[locale][0]);
   const rows=await section.locator('[data-checklist-kind]').evaluateAll(es=>es.map(e=>({kind:e.dataset.checklistKind,state:e.dataset.checklistState,text:e.textContent.trim()})));
   assert.deepEqual(rows.map(r=>r.kind),kinds);
   for(const row of rows){
    const missing=item.gaps.includes(row.kind);
    assert.equal(row.state,missing?'missing':'recorded');
    assert.ok(row.text.endsWith(labels[locale][missing?2:1]));
   }
   parity++;
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage='layout '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    await anchor.press('Enter');
    await page.waitForFunction(()=>document.activeElement?.id==='game-archive-checklist');
    assert.ok(await section.isVisible());
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
    assert.ok(await section.evaluate(e=>e.scrollWidth<=e.clientWidth+1),'Checklist overflow');
    keyboard++;layouts++;
    if(width===320||width===1440){
     await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
     const violations=await page.evaluate(async()=> (await axe.run('#game-archive-checklist',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
     assert.deepEqual(violations,[]);audits++;
    }
   }
   stage='return';
   await Promise.all([page.waitForURL(origin+'/missing'),section.getByRole('link',{name:labels[locale][3],exact:true}).press('Enter')]);keyboard++;
  }
  console.log(JSON.stringify({locale,layouts,parity,keyboard,audits,originalDownloads:0,domainContentWrites:0,existingViewAccounting:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,180));process.exitCode=1;}finally{if(browser)await browser.close();}})();
