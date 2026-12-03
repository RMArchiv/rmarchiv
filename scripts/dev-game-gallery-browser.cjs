// DEV, only marked QA game slots 1/16 are writable; no external embeds are fetched.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de',game=3794,video=2768;
const reuse=process.argv.includes('--reuse');
const detail=origin+'/games/'+game;
let stage='setup';
(async()=>{let browser;try{
 const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
 browser=await chromium.launch();
 const ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
 try {
  await ctx.route('**/*',r=>{
   const u=new URL(r.request().url()),m=r.request().method();
   return u.origin===origin&&(m==='GET'||(m==='POST'&&['/login','/games/'+game+'/screenshot/upload/1','/games/'+game+'/screenshot/upload/16'].includes(u.pathname)))?r.continue():r.abort();
  });
  const page=await ctx.newPage();
  stage='login';
  await page.goto(origin+'/login');
  await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
  await page.locator('#password').fill(credentials.password);
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
  assert.notEqual(new URL(page.url()).pathname,'/login');
  stage='empty marked fixture';
  await page.goto(detail);
  assert.ok((await page.locator('main h1').textContent()).includes('RMArchiv-QA-TEST-570 GAME'));
  if(!reuse){
   assert.ok(await page.locator('[data-gallery-empty]').isVisible());
   assert.equal(await page.locator('[data-gallery-dialog]').count(),0);
  }else assert.equal(await page.locator('[data-gallery-open]').count(),2);
  if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
  if(!reuse)for(const [slot,w,h] of [[1,320,240],[16,1280,720]]){
   stage='upload slot '+slot;
   await page.goto(detail+'/screenshot/create/'+slot);
   assert.equal(await page.locator('.rm-screenshot-slot[aria-current=page] img').count(),0);
   const form=page.locator('form[action$="/screenshot/upload/'+slot+'"]');
   const buffer=Buffer.from(await page.evaluate(({slot,w,h})=>{
    const c=document.createElement('canvas');c.width=w;c.height=h;
    const g=c.getContext('2d');g.fillStyle='#15365b';g.fillRect(0,0,w,h);
    g.fillStyle='#ffbf00';g.font='16px sans-serif';g.fillText('RMArchiv QA TEST 574 / '+slot,10,30);
    return c.toDataURL('image/png').split(',')[1];
   },{slot,w,h}),'base64');
   await form.locator('#file').setInputFiles({name:'RMArchiv-QA-TEST-574-slot-'+slot+'.png',mimeType:'image/png',buffer});
   await Promise.all([page.waitForURL(origin+'/screenshot/upload/success/'+game),form.locator('button[type=submit]').click()]);
  }
  let layouts=0, journeys=0, audits=0;
  for(const role of ['owner','guest']){
   const c=role==='owner'?ctx:await browser.newContext({locale:'de-DE',reducedMotion:'reduce'});
   if(role==='guest')await c.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
   const pg=role==='owner'?page:await c.newPage();
   try{
    await pg.goto(detail);
    if(await pg.locator('#cookies .cookies-close').isVisible())await pg.locator('#cookies .cookies-close').click();
    for(const width of [320,390,768,1024,1440]){
     await pg.setViewportSize({width,height:900});
     for(const theme of ['classic','modern']){
      stage=role+' '+width+' '+theme;
      await pg.locator('#rm-theme-footer').selectOption(theme);
      await pg.locator('.rm-game-thumbnails [data-bs-slide-to="0"]').click();
      await pg.waitForFunction(()=>document.querySelector('.carousel-item.active [data-gallery-open]')?.dataset.gallerySlot==='1');
      const trigger=pg.locator('.carousel-item.active [data-gallery-trigger]');
      await trigger.focus();await pg.keyboard.press('Enter');
      const dlg=pg.locator('[data-gallery-dialog]');
      await dlg.waitFor({state:'visible'});
      const image=dlg.locator('[data-gallery-original]');
      await image.waitFor({state:'visible'});
      assert.equal(await image.evaluate(i=>i.naturalWidth),320);
      assert.ok(await image.evaluate(i=>i.clientWidth<=i.naturalWidth));
      assert.ok(await dlg.locator('[data-gallery-close]').evaluate(e=>e===document.activeElement));
      if([320,1440].includes(width)){
       await pg.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
       const axe=await pg.evaluate(async()=>window.axe.run('[data-gallery-dialog]',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
       assert.deepEqual(axe.violations.map(v=>v.id),[]);audits++;
      }
      await pg.keyboard.press('ArrowRight');
      await pg.waitForFunction(()=>document.querySelector('[data-gallery-original]')?.naturalWidth===1280 && !document.querySelector('[data-gallery-original]').hidden);
      await dlg.locator('[data-gallery-zoom]').click();
      assert.equal(await dlg.locator('[data-gallery-zoom]').getAttribute('aria-pressed'),'true');
      assert.equal(await image.evaluate(i=>i.clientWidth),1280);
      assert.ok(await dlg.evaluate(e=>e.getBoundingClientRect().width<=innerWidth));
      assert.ok(await pg.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      await pg.keyboard.press('Escape');
      await dlg.waitFor({state:'hidden'});
      assert.ok(await trigger.evaluate(e=>e===document.activeElement));
      await pg.locator('.rm-game-thumbnails [data-bs-slide-to="1"]').click();
      await pg.waitForFunction(()=>document.querySelector('.carousel-item.active [data-gallery-open]')?.dataset.gallerySlot==='16');
      assert.equal(await pg.locator('.rm-game-thumbnails [data-bs-slide-to="1"]').getAttribute('aria-current'),'true');
      layouts++;journeys++;
     }
    }
   }finally{if(role==='guest')await c.close();}
  }
  stage='video only';
  await page.goto(origin+'/games/'+video);
  assert.ok(await page.locator('[data-gallery-empty]').isVisible());
  assert.ok(await page.locator('[data-provider=YouTube] [data-embed-load]').isVisible());
  assert.equal(await page.locator('[data-provider=YouTube] iframe').count(),0);
  stage='no javascript';
  const nojs=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:900}});
  await nojs.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
  const np=await nojs.newPage();await np.goto(detail);
  const links=np.locator('[data-game-gallery] noscript a');
  assert.equal(await links.count(),2);
  assert.ok(await links.last().isVisible());
  const original=await nojs.request.get(await links.last().getAttribute('href'));
  assert.equal(original.status(),200);
  assert.match(original.headers()['content-type'],/^image\/png/);
  await nojs.close();
  console.log(JSON.stringify({layouts,journeys,audits,game,slots:[1,16],videoOnly:true,noJs:true}));
 }finally{await ctx.close();}
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+String(e.message).split('\n')[0].slice(0,150));process.exitCode=1;}finally{if(browser)await browser.close();}})();
