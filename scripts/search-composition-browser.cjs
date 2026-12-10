// Shared browser regression. Only a deliberately delayed synthetic response is
// intercepted. The completed term still uses the real authoritative endpoint.
const assert=require('node:assert/strict');

async function checkSearchComposition(page, origin, formSelector) {
 const form=page.locator(formSelector);
 const input=form.locator('input[name=term]');
 const list=form.locator('[role=listbox]');
 const status=form.locator('[data-rm-search-status]');
 const stale='RMArchiv QA stale composition request';
 const partial='日本語途中';
 const final='RMArchiv QA no match 日本語 785';
 await input.waitFor({state:'visible'});
 await page.waitForFunction(selector=>document.querySelector(selector+' input[name=term]')?.getAttribute('role')==='combobox',formSelector);
 await page.evaluate(({stale})=>{
  const original=window.fetch;
  const historyKey='rmarchiv.search-history.v1';
  const probe={calls:[],staleSignal:null,release:null,original,historyKey,previousHistory:localStorage.getItem(historyKey)};
  localStorage.setItem(historyKey,JSON.stringify({enabled:true,items:[]}));
  window.__searchCompositionProbe=probe;
  window.fetch=function(url,options){
   const parsed=new URL(url,location.origin);
   if(parsed.pathname==='/ac_search_new'){
    const term=parsed.searchParams.get('term');
    probe.calls.push(term);
    if(term===stale){
     probe.staleSignal=options.signal;
     // Deliberately ignore abort in this test response, to verify sequence
     // invalidation independently of the transport's AbortSignal behavior.
     return new Promise(resolve=>{probe.release=()=>resolve(new Response(JSON.stringify([
      {id:1,title:'Stale synthetic suggestion 785',category:'games',url:'/games/1'}
     ]),{status:200,headers:{'Content-Type':'application/json'}}));});
    }
   }
   return original.call(window,url,options);
  };
 },{stale});
 try{
  await input.focus();
  await input.fill(stale);
  await page.waitForFunction(()=>typeof window.__searchCompositionProbe.release==='function');
  await input.evaluate((e,partial)=>{
   e.dispatchEvent(new CompositionEvent('compositionstart',{bubbles:true}));
   e.value=partial;
   e.dispatchEvent(new InputEvent('input',{bubbles:true,data:partial,isComposing:true}));
  },partial);
  assert.equal(await page.evaluate(()=>window.__searchCompositionProbe.staleSignal.aborted),true);
  assert.equal(await input.getAttribute('aria-expanded'),'false');
  assert.equal(await list.locator('[role=option]').count(),0);
  const keys=await input.evaluate(e=>['Escape','ArrowDown','Enter','k'].map(key=>{
   const event=new KeyboardEvent('keydown',{key,bubbles:true,cancelable:true,isComposing:true,ctrlKey:key==='k'});
   return e.dispatchEvent(event);
  }));
  assert.deepEqual(keys,[true,true,true,true]);
  const legacyKey=await input.evaluate(e=>e.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',keyCode:229,bubbles:true,cancelable:true})));
  assert.equal(legacyKey,true);
  // A submit event while composing must not be recorded as an intentional search.
  assert.equal(await form.evaluate(f=>f.dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))),false);
  assert.deepEqual(await page.evaluate(()=>JSON.parse(localStorage.getItem(window.__searchCompositionProbe.historyKey))),{enabled:true,items:[]});
  await page.waitForTimeout(500);
  assert.deepEqual(await page.evaluate(()=>window.__searchCompositionProbe.calls),[stale]);
  assert.equal(await input.evaluate(e=>document.activeElement===e),true);
  const [response]=await Promise.all([
   page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===final),
   input.evaluate((e,final)=>{
    e.value=final;
    e.dispatchEvent(new CompositionEvent('compositionend',{bubbles:true,data:final}));
    // Some browsers emit a final input after compositionend. Debounce once.
    e.dispatchEvent(new InputEvent('input',{bubbles:true,data:final,isComposing:false}));
   },final)
  ]);
  assert.equal(response.status(),200);
  assert.deepEqual(await response.json(),[]);
  await page.waitForFunction(selector=>{
   const f=document.querySelector(selector);
   return f.querySelector('[data-rm-search-status]').textContent===f.dataset.noResults;
  },formSelector);
  await page.evaluate(()=>window.__searchCompositionProbe.release());
  await page.waitForTimeout(100);
  assert.equal(await list.locator('[role=option]').count(),0);
  assert.equal(await input.getAttribute('aria-expanded'),'false');
  assert.equal(await status.innerText(),await form.getAttribute('data-no-results'));
  // An astral character is one codepoint, not two UTF-16 units.
  await input.fill('😀');
  await page.waitForTimeout(500);
  assert.deepEqual(await page.evaluate(()=>window.__searchCompositionProbe.calls),[stale,final]);
  // Blurring cancels a queued request before its debounce fires.
  await input.fill('RMArchiv QA cancelled on blur 785');
  await input.blur();
  await page.waitForTimeout(500);
  assert.deepEqual(await page.evaluate(()=>window.__searchCompositionProbe.calls),[stale,final]);
  assert.equal(await status.innerText(),'');
  await input.fill('');
 }finally{
  await page.evaluate(()=>{
   const probe=window.__searchCompositionProbe;
   if(probe){
    window.fetch=probe.original;
    if(probe.previousHistory===null) localStorage.removeItem(probe.historyKey);
    else localStorage.setItem(probe.historyKey,probe.previousHistory);
    delete window.__searchCompositionProbe;
   }
  });
 }
}
module.exports={checkSearchComposition};
