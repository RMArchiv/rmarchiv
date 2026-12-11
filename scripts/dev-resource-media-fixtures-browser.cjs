'use strict';
// Positive browser acceptance of the three exact, self-created DEV fixtures.
// No credentials, original downloads, external requests or HTTP mutations.
const assert=require('node:assert/strict');
const {chromium}=require('playwright');
const {launchReadyChromium}=require('./browser-network-ready.cjs');
const {setTimeout:delay}=require('node:timers/promises');
const origin='https://dev.rmarchiv.de',ip=process.argv[2],locale=process.argv[3];
const langs={'de-DE':'de','en-US':'en','es-ES':'es'};
assert.ok(/^\d{1,3}(\.\d{1,3}){3}$/.test(ip??'')&&ip.split('.').every(n=>Number(n)<=255));
assert.ok(Object.hasOwn(langs,locale));
const fixtures=[
 {key:'charset',scope:'/resources/gfx/charset',kind:'image',title:'Charset PNG'},
 {key:'audio',scope:'/resources/sfx/music',kind:'audio',title:'WAV Audio'},
 {key:'script',scope:'/resources/scripts/fixture',kind:'archive',title:'Inert JavaScript'}
];
const marker='RMArchiv QA SYNTHETIC ONLY ';
let browser,stage='setup',originalAttempts=0,previewRequests=0,audioRequests=0,blockedExternal=0;
const targets=new Map();
let audioAllowed=false;
async function context(js=true,motion='no-preference'){
 const ctx=await browser.newContext({locale,viewport:{width:1440,height:900},javaScriptEnabled:js,
  serviceWorkers:'block',acceptDownloads:false,reducedMotion:motion});
 await ctx.route('**/*',r=>{
  const q=r.request(),u=new URL(q.url());
  if(u.origin!==origin){blockedExternal++;return r.abort();}
  if(!['GET','HEAD'].includes(q.method())||/\/(download|export)(\/|$)/.test(u.pathname))return r.abort();
  if(u.pathname.startsWith('/storage/resources/')){originalAttempts++;return r.abort();}
  if(u.pathname.startsWith('/storage/resource-preview/')){
   if(u.pathname!=='/storage/resource-preview/'+targets.get('charset')?.id+'/480')return r.abort();
   previewRequests++;return r.continue();
  }
  if(u.pathname.startsWith('/storage/resource-audio/')){
   if(!audioAllowed||u.pathname!=='/storage/resource-audio/'+targets.get('audio')?.id)return r.abort();
   audioRequests++;return r.continue();
  }
  if(u.pathname.startsWith('/storage/')||q.resourceType()==='media')return r.abort();
  return r.continue();
 });
 return ctx;
}
async function go(p,url){
 const response=await p.goto(url,{waitUntil:'domcontentloaded'});
 assert.equal(response.status(),200);
 assert.equal(await p.locator('html').getAttribute('lang'),langs[locale]);
 return response;
}
async function imageReady(p){
 const image=p.locator('[data-resource-preview]');
 assert.equal(await image.count(),1);
 for(let i=0;i<80;i++){
  const state=await image.evaluate(e=>[e.complete,e.naturalWidth,e.naturalHeight]);
  if(state[0]){assert.deepEqual(state,[true,288,256]);return;}
  await delay(100);
 }
 throw Error('Image did not decode');
}
const pixel=p=>p.locator('[data-charset-frame]').evaluate(c=>Array.from(c.getContext('2d').getImageData(0,0,1,1).data));
async function layouts(p,theme,check){
 await p.locator('#rm-theme-footer').selectOption(theme);
 await p.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
 for(const width of [320,390,768,1024,1440]){
  await p.setViewportSize({width,height:900});
  assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  await check();
 }
}
async function activate(p,selector,param){
 const [response]=await Promise.all([p.waitForNavigation({waitUntil:'domcontentloaded'}),p.locator(selector).press('Enter')]);
 assert.equal(response.status(),200);
 assert.equal(new URL(p.url()).searchParams.get(param),'1');
 assert.match(response.headers()['cache-control']??'',/no-store/);
}
(async()=>{try{
 browser=await launchReadyChromium(chromium,{timeout:8000,args:['--host-resolver-rules=MAP dev.rmarchiv.de '+ip+', EXCLUDE localhost','--no-proxy-server']});
 const ctx=await context(),p=await ctx.newPage();p.setDefaultTimeout(10000);p.setDefaultNavigationTimeout(15000);
 let responsive=0,animation=0,playback=0,source=0,noJs=0,reduced=0;
 for(const f of fixtures){
  stage='discover '+f.key;
  await go(p,origin+f.scope+'?content_type='+f.kind+'&view=list');
  const link=p.locator('tr[data-resource-id]').getByRole('link',{name:marker+f.title,exact:true});
  assert.equal(await link.count(),1);
  const u=new URL(await link.getAttribute('href'),origin);
  assert.equal(u.origin,origin);assert.ok(u.pathname.startsWith(f.scope+'/'));
  const id=u.pathname.slice(f.scope.length+1);assert.match(id,/^[1-9][0-9]{0,9}$/);
  assert.equal(u.search,'');assert.equal(u.hash,'');
  targets.set(f.key,{url:u.href,id,title:marker+f.title});
 }
 for(const theme of ['classic','modern']){
  stage='charset '+theme;
  await go(p,targets.get('charset').url);
  assert.equal(await p.locator('h1').innerText(),targets.get('charset').title);
  await imageReady(p);
  const frame=p.locator('[data-charset-frame]'),play=p.locator('[data-charset-play]'),pause=p.locator('[data-charset-pause]');
  await p.locator('[data-charset-controls]').waitFor({state:'visible'});
  assert.equal(await play.isDisabled(),true);
  assert.equal(await frame.isVisible(),false);
  await p.locator('[data-charset-layout]').selectOption('sheet8');
  await p.locator('[data-charset-character]').selectOption('7');
  await p.locator('[data-charset-direction]').selectOption('3');
  assert.equal(await frame.isVisible(),true);
  const first=await pixel(p);
  await delay(300);assert.deepEqual(await pixel(p),first);
  await p.locator('[data-charset-next]').press('Enter');
  const stepped=await pixel(p);assert.notDeepEqual(stepped,first);
  await play.press('Enter');assert.equal(await pause.isEnabled(),true);
  await p.waitForFunction(color=>Array.from(document.querySelector('[data-charset-frame]').getContext('2d').getImageData(0,0,1,1).data).join(',')!==color,stepped.join(','),{timeout:2000});
  await pause.click();const stopped=await pixel(p);await delay(550);assert.deepEqual(await pixel(p),stopped);
  await layouts(p,theme,async()=>assert.ok(await frame.evaluate(e=>e.getBoundingClientRect().width<=innerWidth)));
  responsive+=5;animation++;

  stage='audio '+theme;audioAllowed=false;
  await go(p,targets.get('audio').url);
  assert.equal(await p.locator('h1').innerText(),targets.get('audio').title);
  assert.equal(await p.locator('[data-resource-audio]').count(),0);
  const before=audioRequests;
  await activate(p,'[data-resource-audio-enable]','audio_preview');
  const audio=p.locator('[data-resource-audio]');
  assert.equal(await audio.count(),1);assert.equal(await audio.getAttribute('preload'),'none');assert.equal(await audio.getAttribute('autoplay'),null);
  assert.ok(await audio.evaluate(a=>a.paused&&a.currentTime===0));
  assert.equal(audioRequests,before);
  audioAllowed=true;
  await audio.evaluate(a=>{a.muted=true;return a.play();});
  await p.waitForFunction(()=>{const a=document.querySelector('[data-resource-audio]');return a&&a.currentTime>0&&!a.paused;});
  assert.ok(await audio.evaluate(a=>Number.isFinite(a.duration)&&a.duration>0&&a.duration<=30));
  await audio.evaluate(a=>a.pause());assert.ok(await audio.evaluate(a=>a.paused));
  assert.ok(audioRequests>before);
  await layouts(p,theme,async()=>assert.ok(await audio.evaluate(a=>a.paused)));
  responsive+=5;playback++;audioAllowed=false;

  stage='script '+theme;
  await go(p,targets.get('script').url);
  assert.equal(await p.locator('h1').innerText(),targets.get('script').title);
  assert.equal(await p.locator('code[data-resource-source]').count(),0);
  await activate(p,'[data-resource-source-enable]','source_preview');
  const code=p.locator('code[data-resource-source]');
  assert.match(await code.innerText(),/rmarchiv-qa-fixture-execution/);
  assert.equal(await p.locator('#rmarchiv-qa-fixture-execution').count(),0);
  assert.equal(await code.locator('*:not(strong)').count(),0);
  await layouts(p,theme,async()=>assert.equal(await p.locator('#rmarchiv-qa-fixture-execution').count(),0));
  responsive+=5;source++;
 }
 await ctx.close();
 stage='reduced motion';
 const reducedCtx=await context(true,'reduce'),rp=await reducedCtx.newPage();
 await go(rp,targets.get('charset').url);await imageReady(rp);
 await rp.locator('[data-charset-layout]').selectOption('sheet8');
 assert.equal(await rp.locator('[data-charset-play]').isDisabled(),true);
 const before=await pixel(rp);await rp.locator('[data-charset-next]').click();assert.notDeepEqual(await pixel(rp),before);
 reduced++;await reducedCtx.close();
 stage='native no JS';
 const plain=await context(false),np=await plain.newPage();
 await go(np,targets.get('charset').url);await imageReady(np);
 assert.equal(await np.locator('[data-charset-controls]').isVisible(),false);
 assert.equal(await np.locator('[data-resource-preview]').isVisible(),true);
 noJs++;
 await go(np,targets.get('audio').url);assert.equal(await np.locator('[data-resource-audio]').count(),0);
 await activate(np,'[data-resource-audio-enable]','audio_preview');
 assert.equal(await np.locator('[data-resource-audio]').count(),1);
 assert.equal(await np.locator('[data-resource-audio]').getAttribute('autoplay'),null);
 noJs++;
 await go(np,targets.get('script').url);await activate(np,'[data-resource-source-enable]','source_preview');
 assert.match(await np.locator('code[data-resource-source]').innerText(),/rmarchiv-qa-fixture-execution/);
 assert.equal(await np.locator('#rmarchiv-qa-fixture-execution').count(),0);
 noJs++;await plain.close();
 assert.equal(originalAttempts,0);
 console.log(JSON.stringify({locale,result:'pass',responsive,animation,playback,source,noJs,reduced,previewRequests,audioRequests,originalAttempts,blockedExternal,contentWrites:0}));
}catch(e){const line=String(e.stack??'').match(/dev-resource-media-fixtures-browser\.cjs:(\d+):\d+/)?.[1];console.error('FAIL '+stage+' '+e.name+' line '+(line??'unknown'));process.exitCode=1;}finally{if(browser)await browser.close();}})();
