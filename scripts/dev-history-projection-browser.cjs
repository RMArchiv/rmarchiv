// Public DEV history projection parity, read-only and no login.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={
 de:['Erstellt','Geändert','Gelöscht','Wiederhergestellt','Weitere protokollierte Änderung'],
 en:['Created','Updated','Deleted','Restored','Other recorded change'],
 es:['Creado','Modificado','Eliminado','Restaurado','Otro cambio registrado']
};
const fields={
 de:['Titel','Untertitel','Beschreibung','Website','Maker','Sprache','Lizenz','Veröffentlichungsdatum'],
 en:['Title','Subtitle','Description','Website','Maker','Language','License','Release date'],
 es:['Título','Subtítulo','Descripción','Sitio web','Motor','Idioma','Licencia','Fecha de lanzamiento']
};
let stage='setup';
(async()=>{let browser;
 try{
  browser=await chromium.launch();
  let selected,layouts=0,parity=0,journeys=0;
  for(const locale of ['de','en','es']){
   const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
   try{
    await ctx.route('**/*',r=>{
     const u=new URL(r.request().url()),m=r.request().method();
     return u.origin===origin&&['GET','HEAD'].includes(m)&&!u.pathname.startsWith('/games/download/')&&!u.pathname.includes('/export')&&!u.pathname.startsWith('/player')?r.continue():r.abort();
    });
    if(!selected){
     stage='discover public populated history';
     const r=await ctx.request.get(origin+'/games',{maxRedirects:0});
     assert.equal(r.status(),200);
     const ids=[...new Set(Array.from((await r.text()).matchAll(/data-catalog-game="(\d+)"/g),m=>m[1]))].slice(0,12);
     for(const id of ids){
      const response=await ctx.request.get(origin+'/history/game/'+id,{maxRedirects:0});
      assert.equal(response.status(),200);
      if(/data-history-entry="\d+"/.test(await response.text())){selected=id;break;}
     }
     assert.ok(selected,'No bounded public history fixture');
    }
    const page=await ctx.newPage();page.setDefaultTimeout(15000);
    stage=locale+' detail';
    assert.equal((await page.goto(origin+'/games/'+selected,{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('html').getAttribute('lang'),locale);
    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
    const preview=await page.locator('[data-history-preview]').evaluateAll(es=>es.map(e=>({id:e.dataset.historyPreview,event:e.querySelector('strong').textContent.trim()})));
    assert.ok(preview.length>0&&preview.length<=3);
    const link=page.locator('[data-full-history]');
    await link.focus();
    await Promise.all([page.waitForURL(origin+'/history/game/'+selected),link.press('Enter')]);
    stage=locale+' parity';
    const entries=page.locator('[data-history-entry]');
    const full=await entries.evaluateAll(es=>es.map(e=>({id:e.dataset.historyEntry,event:e.querySelector('h2').textContent.trim()})));
    assert.deepEqual(full.slice(0,preview.length),preview);
    assert.ok(full.length<=25&&full.every(e=>labels[locale].includes(e.event)));
    const allFields=await entries.locator('[data-history-fields] li').allTextContents();
    assert.ok(allFields.every(f=>fields[locale].includes(f.trim())));
    parity++;
    for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
     stage=[locale,width,theme].join(' ');
     await page.setViewportSize({width,height:900});
     await page.locator('#rm-theme-footer').selectOption(theme);
     await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
     assert.ok(await entries.first().isVisible());
     assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
     layouts++;
    }
    stage=locale+' back';
    const back=page.locator('main .rm-page-actions a');
    await back.focus();
    await Promise.all([page.waitForURL(origin+'/games/'+selected),back.press('Enter')]);
    journeys++;
   }finally{await ctx.close();}
  }
  console.log(JSON.stringify({layouts,parity,journeys,contentWrites:0}));
 }catch(e){console.error('FAIL '+stage+' '+e.name+' '+(String(e.message).match(/net::ERR_[A-Z_]+/)?.[0]??''));process.exitCode=1;}
 finally{if(browser)await browser.close();}
})();
