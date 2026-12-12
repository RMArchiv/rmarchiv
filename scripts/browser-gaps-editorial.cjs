'use strict';
// Public read-only DEV browser acceptance, no original downloads or writes.
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const ip=process.argv[2], locale=process.argv[3];
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
const labels={'de-DE':'Alle Archivlücken','en-US':'All archive gaps','es-ES':'Todos los huecos del archivo'};
assert.ok(Object.hasOwn(labels,locale));
const gapLabels={
 'de-DE':{gamescreens:'Screenshots fehlen',gamefiles:'Dateiversion fehlt',gamedesc:'Beschreibung fehlt',notags:'Tags fehlen'},
 'en-US':{gamescreens:'Missing screenshots',gamefiles:'Missing registered version',gamedesc:'Missing description',notags:'Missing tags'},
 'es-ES':{gamescreens:'Faltan capturas',gamefiles:'Falta una versión registrada',gamedesc:'Falta la descripción',notags:'Faltan etiquetas'}
};
const paths=['/missing','/missing/gamescreens','/missing/gamefiles','/missing/gamedesc','/missing/notags'];
let stage='setup', browser;
(async()=>{try{
 browser=await launchReadyChromium(chromium,{args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const context=async(js)=>{
  const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},javaScriptEnabled:js,serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   return u.origin===origin&&['GET','HEAD'].includes(q.method())&&!/\/(download|export)(\/|$)/.test(u.pathname)&&q.resourceType()!=='media'?r.continue():r.abort();
  });
  return ctx;
 };
 let layouts=0,journeys=0,parity=0;
 const ctx=await context(true);
 try{
  const page=await ctx.newPage();page.setDefaultTimeout(15000);
  const read=async(path)=>{
   assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
   assert.equal(await page.locator('main .rm-page-heading h1').count(),1);
   const nav=page.locator('.rm-gap-navigation');
   assert.equal(await nav.locator('a').count(),5);
   assert.equal(await nav.locator('a').first().innerText(),labels[locale]);
   assert.equal(await nav.locator('a[aria-current=page]').count(),1);
   assert.equal(new URL(await nav.locator('a[aria-current=page]').getAttribute('href')).pathname,path);
   const ids=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.dataset.catalogGame));
   assert.equal(new Set(ids).size,ids.length);
   const rowGaps=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>({
    groups:e.querySelectorAll('[data-archive-gaps]').length,
    labels:[...e.querySelectorAll('[data-archive-gap]')].map(g=>({kind:g.dataset.archiveGap,text:g.textContent.trim()}))
   })));
   const expectedKind=path===paths[0]?null:path.split('/').pop();
   for(const row of rowGaps){
    assert.equal(row.groups,1);assert.ok(row.labels.length>=1&&row.labels.length<=4);
    assert.equal(new Set(row.labels.map(g=>g.kind)).size,row.labels.length);
    for(const g of row.labels)assert.equal(g.text,gapLabels[locale][g.kind]);
    if(expectedKind)assert.ok(row.labels.some(g=>g.kind===expectedKind));
   }
   const status=await page.locator('main p[role=status]').innerText();
   return {ids,total:Number(status.match(/^\d+/)?.[0]??0)};
  };
  stage='overview';
  assert.equal((await page.goto(origin+paths[0],{waitUntil:'domcontentloaded'})).status(),200);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  const base=await read(paths[0]);assert.ok(base.total>0);
  const counts=await page.locator('.rm-gap-navigation a').evaluateAll(es=>es.slice(1).map(e=>Number(e.textContent.match(/\((\d+)\)/)?.[1])));
  assert.ok(counts.every(Number.isSafeInteger));
  assert.ok(counts.reduce((a,b)=>a+b,0)>=base.total&&Math.max(...counts)<=base.total);
  for(const [index,path] of paths.entries()){
   stage='route '+index;
   if(index){
    assert.equal((await page.goto(origin+path,{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal((await read(path)).total,counts[index-1]);parity++;
   }
   for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
    stage='layout '+index+' '+width+' '+theme;
    await page.setViewportSize({width,height:900});
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    await read(path);
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
    layouts++;
   }
  }
  stage='keyboard overview';
  await Promise.all([page.waitForURL(origin+'/missing'),page.locator('.rm-gap-navigation a').first().press('Enter')]);
  assert.deepEqual(await read(paths[0]),base);journeys++;
  stage='keyboard sort';
  await Promise.all([page.waitForURL(origin+'/missing/title/desc'),page.locator('.rm-catalog-sorting a[href$="/missing/title/desc"]').press('Enter')]);
  assert.equal((await read(paths[0])).total,base.total);
  assert.equal(await page.locator('.rm-catalog-sorting a.activated.reverse').count(),1);journeys++;
  stage='keyboard page';
  const page2=page.locator('main .pagination a[href$="page=2"]').first();
  const first=(await read(paths[0])).ids;
  await Promise.all([page.waitForURL(u=>u.searchParams.get('page')==='2'),page2.press('Enter')]);
  const second=await read(paths[0]);
  assert.equal(second.total,base.total);assert.ok(second.ids.length&&second.ids.every(id=>!first.includes(id)));journeys++;
 }finally{await ctx.close();}
 stage='native no JS';
 const plain=await context(false);
 try{
  const page=await plain.newPage();
  assert.equal((await page.goto(origin+'/missing/notags',{waitUntil:'domcontentloaded'})).status(),200);
  await Promise.all([page.waitForURL(origin+'/missing'),page.locator('.rm-gap-navigation a').first().press('Enter')]);
  assert.equal(await page.locator('.rm-gap-navigation a[aria-current=page]').innerText(),labels[locale]);journeys++;
 }finally{await plain.close();}
 console.log(JSON.stringify({locale,layouts,parity,journeys,contentWrites:0,originalDownloads:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).slice(0,180));process.exitCode=1;}finally{if(browser)await browser.close();}})();
