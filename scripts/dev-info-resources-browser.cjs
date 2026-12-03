// Read-only live DEV smoke; never output legal text, account details or resource content.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const newContext=async opts=>{
        const ctx=await browser.newContext(opts);
        await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        return ctx;
    };
    const ctx=await newContext(), page=await ctx.newPage();
    let layouts=0;
    async function layout(){
        for(const width of [320,390,768,1024,1440]){
            await page.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                assert.ok(await page.locator('main .rm-page-heading h1').isVisible());
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
                layouts++;
            }
        }
    }
    for(const path of ['/impressum','/datenschutz','/gratz']){
        stage=path;
        assert.equal((await page.goto(origin+path)).status(),200);
        if(path!='/gratz')assert.equal(await page.locator('[data-legal-text][lang=de]').count(),1);
        await layout();
    }
    stage='animation';
    const button=page.locator('#rm-celebration-toggle');
    assert.equal(await button.getAttribute('aria-pressed'),'false');
    await button.focus();await page.keyboard.press('Enter');
    assert.ok(await page.locator('#rm-celebration-canvas').isVisible());
    await page.keyboard.press('Enter');
    assert.ok(!(await page.locator('#rm-celebration-canvas').isVisible()));
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.locator('#rm-celebration-reduced').waitFor();
    assert.ok(!(await button.isVisible()));
    stage='resource discovery';
    let url;
    for(const path of ['/resources','/resources/gfx','/resources/sfx','/resources/scripts','/resources/tools']){
        await page.goto(origin+path,{waitUntil:'domcontentloaded'});
        url=await page.locator('main a[href]').evaluateAll(as=>as.map(a=>a.href).find(h=>/^https:\/\/dev\.rmarchiv\.de\/resources\/[^/]+\/[^/]+\/\d+$/.test(h)));
        if(url)break;
    }
    assert.ok(url);
    stage='guest resource';
    assert.equal((await page.goto(url)).status(),200);
    assert.equal(await page.locator('#resource-reply').count(),0);
    assert.equal(await page.locator('[data-resource-average]').count(),1);
    assert.equal(await page.locator('#resource-link').inputValue(),url);
    await layout();
    stage='QA login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    stage='authenticated resource';
    assert.equal((await page.goto(url)).status(),200);
    assert.equal(await page.locator('#resource-reply').count(),1);
    await page.waitForFunction(()=>document.querySelector('#msg')?.dataset.editorInitialized==='ready');
    assert.equal(await page.locator('label[for=msg]').count(),1);
    await layout();
    console.log('PASS '+layouts+' responsive layouts; legal originals, animation start/stop and reduced motion, public and authenticated resource, editor initialization. No content writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
