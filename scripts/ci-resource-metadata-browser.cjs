'use strict';
// Positive metadata-filter browser acceptance. Disposable isolated CI only.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='http://127.0.0.1:8003';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)
 throw Error('Disposable direct loopback CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const base='/resources/gfx/'+fixture.category;
const locales={'de-DE':'de','en-US':'en','es-ES':'es'};
let stage='setup',browser,layouts=0,journeys=0,noJs=0,writes=0,payloadGets=0,external=0;
(async()=>{try{
 browser=await chromium.launch({headless:true,args:['--no-proxy-server']});
 async function context(locale,js=true){
  const ctx=await browser.newContext({locale,javaScriptEnabled:js,viewport:{width:1440,height:900},
   serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
  await ctx.route('**/*',r=>{
   const q=r.request(),u=new URL(q.url());
   if(u.origin!==origin){external++;return r.abort();}
   if(!['GET','HEAD'].includes(q.method())){writes++;return r.abort();}
   if(u.pathname.startsWith('/storage/')||/\/(?:download|export)(?:\/|$)/.test(u.pathname)
    ||/^\/resources\/[^/]+\/[^/]+\/[1-9][0-9]*$/.test(u.pathname)){
    payloadGets++;return r.abort();
   }
   return r.continue();
  });
  return ctx;
 }
 const query=(params)=>new URLSearchParams({view:'list',sort:'title',direction:'asc',...params}).toString();
 const url=(params={})=>origin+base+'?'+query(params);
 async function read(page,mode,expected,total,locale,checkLayout=true){
  assert.equal(await page.locator('html').getAttribute('lang'),locales[locale]);
  assert.equal(await page.locator('[data-resource-layout]').getAttribute('data-resource-layout'),mode);
  const rows=page.locator('[data-resource-id]');
  const ids=[];
  for(let i=0;i<await rows.count();i++)ids.push(Number(await rows.nth(i).getAttribute('data-resource-id')));
  assert.deepEqual(ids,expected);
  assert.equal(Number(await page.locator('[data-resource-total]').getAttribute('data-resource-total')),total);
  assert.ok(ids.length<=25&&new Set(ids).size===ids.length);
  if(checkLayout)assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Document overflow');
  return ids;
 }
 async function submit(page,key,value){
  await Promise.all([
   page.waitForURL(u=>u.searchParams.get(key)===value),
   page.locator('form:has(#resource-sort) button[type=submit]').click(),
  ]);
  journeys++;
 }
 function expectedFor(kind){return fixture[kind];}
 for(const locale of Object.keys(locales)){
  for(const theme of ['classic','modern']){
   stage=locale+' '+theme;
   const ctx=await context(locale),page=await ctx.newPage();page.setDefaultTimeout(15000);
   try{
    assert.equal((await page.goto(url({metadata_license:'CI Browser License'}),{waitUntil:'domcontentloaded'})).status(),200);
    await page.locator('#rm-theme-footer').selectOption(theme);
    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
    assert.equal(await page.locator('html').getAttribute('lang'),locales[locale]);
    for(const [id,kind] of [['resource-metadata-maker','maker'],['resource-metadata-license','license'],
     ['resource-metadata-creator','creator'],['resource-metadata-unknown','unknown']]){
     assert.ok((await page.locator('label[for="'+id+'"]').innerText()).trim().length>0,'Missing localized label '+id);
    }
    assert.ok(await page.locator('#resource-metadata-maker option[value="'+fixture.maker+'"]').count());
    assert.equal(await page.locator('#resource-metadata-license').inputValue(),'CI Browser License');
    const list=await read(page,'list',expectedFor('license'),10,locale);
    assert.equal(await page.locator('[data-resource-license=recorded]').count(),10);
    assert.equal(await page.locator('body').innerText().then(t=>t.includes('PRIVATE_BROWSER_EVIDENCE')),false);
    await Promise.all([
     page.waitForURL(u=>u.searchParams.get('view')==='grid'),
     page.locator('[data-resource-view=grid]').click(),
    ]);
    assert.deepEqual(await read(page,'grid',expectedFor('license'),10,locale),list);
    for(const mode of ['list','grid']){
     stage='responsive '+locale+' '+theme+' '+mode;
     await page.goto(url({view:mode,metadata_license:'CI Browser License'}),{waitUntil:'domcontentloaded'});
     for(const width of [320,390,768,1024,1440]){
      await page.setViewportSize({width,height:900});
      await read(page,mode,expectedFor('license'),10,locale);layouts++;
     }
    }
    stage='creator '+locale+' '+theme;
    await page.goto(url(),{waitUntil:'domcontentloaded'});
    await page.locator('#resource-metadata-creator').fill('CI Browser Creator');
    await submit(page,'metadata_creator','CI Browser Creator');
    await read(page,'list',expectedFor('creator'),10,locale);
    stage='maker '+locale+' '+theme;
    await page.goto(url(),{waitUntil:'domcontentloaded'});
    await page.locator('#resource-metadata-maker').selectOption(String(fixture.maker));
    await submit(page,'metadata_maker',String(fixture.maker));
    await read(page,'list',expectedFor('maker_resources'),10,locale);
    stage='unknown '+locale+' '+theme;
    await page.goto(url(),{waitUntil:'domcontentloaded'});
    await page.locator('#resource-metadata-unknown').check();
    await submit(page,'metadata_unknown_license','1');
    await read(page,'list',expectedFor('unknown').slice(0,25),30,locale);
    await page.goto(url({metadata_unknown_license:'1',page:'2'}),{waitUntil:'domcontentloaded'});
    await read(page,'list',expectedFor('unknown').slice(25),30,locale);
    const reset=new URL(await page.locator('[data-resource-reset]').getAttribute('href'),origin);
    for(const key of ['metadata_maker','metadata_license','metadata_creator','metadata_unknown_license','page'])
     assert.equal(reset.searchParams.has(key),false);
    assert.equal(reset.searchParams.get('sort'),'title');
    assert.equal(reset.searchParams.get('direction'),'asc');
   }finally{await ctx.close();}
  }
  stage='native no JS '+locale;
  const ctx=await context(locale,false),page=await ctx.newPage();page.setDefaultTimeout(15000);
  try{
   assert.equal((await page.goto(url(),{waitUntil:'domcontentloaded'})).status(),200);
   await page.locator('#resource-metadata-license').fill('CI Browser License');
   await submit(page,'metadata_license','CI Browser License');
   await read(page,'list',expectedFor('license'),10,locale,false);
   noJs++;
  }finally{await ctx.close();}
 }
 assert.equal(writes,0,'Browser acceptance must not write content.');
 assert.equal(payloadGets,0,'Browser acceptance must not request resource payloads.');
 assert.equal(external,0,'Browser acceptance must remain loopback-only.');
 console.log(JSON.stringify({layouts,journeys,noJs,resourcePayloadGets:payloadGets,contentWrites:writes,externalRequests:external,
  candidates:40,acceptedClaims:30,filters:['license','creator','maker','unknown-license'],locales:3,themes:2}));
}catch(error){console.error('Resource metadata browser FAIL '+stage+': '+error.name+' '+String(error.message).slice(0,200));process.exitCode=1;}
finally{if(browser)await browser.close();}})();
