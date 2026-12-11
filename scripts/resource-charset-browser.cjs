'use strict';
// Offline browser acceptance: real Blade partial from the isolated fixture
// script, actual JS module and synthetic color-coded PNG. No live data.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const repo=path.resolve(__dirname,'..');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const moduleSource=fs.readFileSync(path.join(repo,'resources/assets/js/charsetPreview.js'),'utf8');
const manifest=JSON.parse(fs.readFileSync(path.join(repo,'public/build/manifest.json'),'utf8'));
const css=fs.readFileSync(path.join(repo,'public/build',manifest['resources/assets/sass/app.scss'].file),'utf8');
const origin='http://fixture.invalid';
let browser,stage='setup',requests=0,unexpected=0;
async function setup(locale,theme,motion,js=true,invalid=false){
 const ctx=await browser.newContext({viewport:{width:320,height:900},reducedMotion:motion,javaScriptEnabled:js,serviceWorkers:'block',acceptDownloads:false});
 await ctx.route('**/*',r=>{
  const q=r.request(),url=new URL(q.url());
  if(url.origin!==origin||q.method()!=='GET'){unexpected++;return r.abort();}
  if(url.pathname==='/'){
   return r.fulfill({contentType:'text/html',body:'<!doctype html><html lang="'+locale+'" data-rm-theme="'+theme+'"><head><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/fixture.css"><script type="module" src="/fixture.js"></script></head><body><main class="container rm-resource-detail"><div class="rm-resource-detail-grid mt-3"><section class="card card-body rm-resource-main"><figure class="mb-3">'+fixture.markup[locale]+'</figure></section></div></main></body></html>'});
  }
  if(url.pathname==='/fixture.css')return r.fulfill({contentType:'text/css',body:css});
  if(url.pathname==='/fixture.js')return r.fulfill({contentType:'text/javascript',body:moduleSource});
  if(url.pathname==='/storage/resource-preview/1/480'){
   requests++;
   return r.fulfill({contentType:'image/png',body:Buffer.from(invalid?fixture.invalid:fixture.png,'base64')});
  }
  unexpected++;return r.abort();
 });
 const p=await ctx.newPage();p.setDefaultTimeout(5000);
 await p.goto(origin+'/',{waitUntil:'load',timeout:8000});
 return {ctx,p};
}
const pixel=p=>p.locator('[data-charset-frame]').evaluate(c=>Array.from(c.getContext('2d').getImageData(0,0,1,1).data));
(async()=>{try{
 browser=await chromium.launch({timeout:8000});
 let layouts=0,positive=0,reduced=0,noJs=0,invalid=0;
 for(const locale of ['de','en','es'])for(const theme of ['classic','modern']){
  stage='explicit play '+locale+' '+theme;
  const {ctx,p}=await setup(locale,theme,'no-preference');
  const controls=p.locator('[data-charset-controls]'),play=p.locator('[data-charset-play]'),pause=p.locator('[data-charset-pause]'),next=p.locator('[data-charset-next]'),frame=p.locator('[data-charset-frame]');
  await controls.waitFor({state:'visible'});
  assert.equal(await frame.isVisible(),false);assert.equal(await play.isDisabled(),true);
  await p.locator('[data-charset-layout]').selectOption('sheet8');
  await p.locator('[data-charset-character]').selectOption({value:'7'});
  await p.locator('[data-charset-direction]').selectOption({value:'3'});
  assert.deepEqual(await pixel(p),[153,189,100,255]);
  await p.waitForTimeout(300);
  assert.deepEqual(await pixel(p),[153,189,100,255]);
  await next.press('Enter');
  assert.deepEqual(await pixel(p),[170,189,100,255]);
  await play.press('Enter');assert.equal(await pause.isEnabled(),true);
  await p.waitForFunction(()=>document.querySelector('[data-charset-frame]').getContext('2d').getImageData(0,0,1,1).data[0]!==170,undefined,{timeout:1500});
  await pause.click();assert.equal(await play.isEnabled(),true);
  const stopped=await pixel(p);await p.waitForTimeout(550);assert.deepEqual(await pixel(p),stopped);
  await play.click();await p.emulateMedia({reducedMotion:'reduce'});
  await p.waitForFunction(()=>document.querySelector('[data-charset-play]').disabled&&document.querySelector('[data-charset-pause]').disabled);
  const reducedFrame=await pixel(p);await p.waitForTimeout(550);assert.deepEqual(await pixel(p),reducedFrame);
  await next.click();assert.notDeepEqual(await pixel(p),reducedFrame);
  await p.emulateMedia({reducedMotion:'no-preference'});
  await p.waitForFunction(()=>!document.querySelector('[data-charset-play]').disabled);
  await p.locator('[data-charset-layout]').selectOption('single4');
  assert.equal(await p.locator('[data-charset-character]').isDisabled(),true);
  assert.deepEqual(await frame.evaluate(c=>[c.width,c.height]),[72,64]);
  for(const width of [320,390,768,1024,1440]){
   await p.setViewportSize({width,height:900});
   assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
   assert.ok(await frame.evaluate(c=>c.getBoundingClientRect().width<=innerWidth));
   layouts++;
  }
  positive++;await ctx.close();
 }
 for(const locale of ['de','en','es']){
  stage='reduced '+locale;
  const r=await setup(locale,'modern','reduce');
  await r.p.locator('[data-charset-layout]').selectOption('sheet8');
  assert.equal(await r.p.locator('[data-charset-play]').isDisabled(),true);
  assert.equal(await r.p.locator('[data-charset-next]').isEnabled(),true);
  assert.ok((await r.p.locator('[data-charset-status]').innerText()).trim().length>0);
  await r.p.locator('[data-charset-next]').click();
  assert.deepEqual(await pixel(r.p),[17,0,100,255]);
  reduced++;await r.ctx.close();
  stage='no JS '+locale;
  const n=await setup(locale,'modern','no-preference',false);
  assert.equal(await n.p.locator('[data-charset-controls]').isVisible(),false);
  assert.equal(await n.p.locator('[data-resource-preview]').isVisible(),true);
  assert.equal(await n.p.locator('noscript p').isVisible(),true);
  noJs++;await n.ctx.close();
  stage='invalid '+locale;
  const i=await setup(locale,'modern','no-preference',true,true);
  await i.p.locator('[data-charset-layout]').selectOption('sheet8');
  assert.equal(await i.p.locator('[data-charset-frame]').isVisible(),false);
  assert.equal(await i.p.locator('[data-charset-play]').isDisabled(),true);
  assert.equal(await i.p.locator('[data-charset-next]').isDisabled(),true);
  assert.ok((await i.p.locator('[data-charset-status]').innerText()).trim().length>0);
  invalid++;await i.ctx.close();
 }
 assert.equal(unexpected,0);assert.equal(requests,positive+reduced+noJs+invalid);
 console.log(JSON.stringify({layouts,positive,reduced,noJs,invalid,syntheticPreviewRequests:requests,unexpectedRequests:unexpected}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+e.message);process.exitCode=1;}finally{if(browser)await browser.close();}})();
