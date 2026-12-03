// Live DEV navigation smoke; authenticated read-only QA, no account or content mutations.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
const credentials=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
let stage='setup';
(async()=>{let browser;try{
  browser=await chromium.launch();
  let layouts=0,shortcuts=0,openAudits=0;
  for(const owner of [false,true]){
    const context=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},reducedMotion:'reduce'});
    await context.route('**/*',r=>{
      const u=new URL(r.request().url());
      return u.origin===origin && (r.request().method()==='GET'||(owner&&u.pathname==='/login'&&r.request().method()==='POST'))?r.continue():r.abort();
    });
    try {
      const page=await context.newPage();
      if(owner){
        stage='login';
        await page.goto(origin+'/login');
        await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
        await page.locator('#password').fill(credentials.password);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
        assert.notEqual(new URL(page.url()).pathname,'/login');
      }
      for(const width of [320,390,768,1024,1440]){
        await page.setViewportSize({width,height:900});
        for(const theme of ['classic','modern']){
          stage=(owner?'owner':'guest')+' '+width+' '+theme;
          assert.equal((await page.goto(origin+'/games')).status(),200);
          await page.locator('.rm-nav-ready').waitFor();
          await page.locator('#rm-theme-footer').selectOption(theme);
          if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
          const nav=page.locator('#rm-navigation'),toggle=page.locator('.rm-nav-toggle'),input=page.locator('#rm-global-term');
          const mobile=width<992;
          const open=async()=>{if(mobile){await toggle.focus();await page.keyboard.press('Enter');await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='true');}};
          const noOverflow=async()=>assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
          const focus=async locator=>assert.ok(await locator.evaluate(e=>document.activeElement===e),'focus');
          assert.equal(await page.locator('header #rm-global-term').count(),1);
          assert.equal(await page.locator('header [id]').evaluateAll(es=>es.length===new Set(es.map(e=>e.id)).size),true);
          assert.equal(await nav.locator('a[href$="/games"][aria-current="page"]').count(),1);
          assert.equal(await page.locator('#rm-admin-menu').count(),owner?1:0);
          assert.equal(await page.locator('header form[action$="/logout"]').count(),owner?1:0);
          assert.equal(await page.locator('header .rm-message-shortcut').count(),owner?1:0);
          await noOverflow();
          await open();
          const group=owner?nav.locator('#rm-account-menu'):nav.locator('.rm-nav-group').first();
          const summary=group.locator('summary');
          await summary.focus();await page.keyboard.press('Enter');
          assert.ok(await group.locator('a').first().isVisible());
          await page.keyboard.press('Tab');
          assert.ok(await group.locator('a').first().evaluate(e=>e===document.activeElement));
          await noOverflow();
          if(width===390||width===1440){
            await page.addScriptTag({path:axe});
            const ids=await page.evaluate(async()=> (await axe.run(document.querySelector('header.rm-site-header'),{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
            assert.deepEqual(ids,[]);openAudits++;
          }
          await page.keyboard.press('Escape');
          assert.equal(await group.getAttribute('open'),null);
          await focus(summary);
          if(mobile){
            await page.keyboard.press('Escape');
            await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='false');
            await focus(toggle);
            await open();
            await summary.focus();await page.keyboard.press('Enter');
            stage+=' shortcut';
            await page.keyboard.press('Control+k');
            await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='false');
            await page.waitForFunction(()=>document.activeElement===document.querySelector('#rm-global-term'));
            assert.equal(await group.getAttribute('open'),null,'drawer closes its group');
            shortcuts++;
          }else{
            await summary.focus();await page.keyboard.press('Enter');
            await page.keyboard.press('Control+k');
            await focus(input);
            assert.equal(await group.getAttribute('open'),null,'shortcut closes desktop group');
            shortcuts++;
          }
          await noOverflow();
          layouts++;
        }
      }
    }finally{await context.close();}
  }
  console.log(JSON.stringify({layouts,shortcuts,openAudits}));
}catch(e){console.error('FAIL '+stage+' '+e.name+' '+(e.message.includes('drawer closes')?'drawer group':e.message.includes('shortcut closes')?'desktop group':''));process.exitCode=1;}finally{if(browser)await browser.close();}})();
