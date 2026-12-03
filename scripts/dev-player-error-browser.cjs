// Read-only live DEV UI smoke; deliberately do not load or execute archived games.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const ctx=await browser.newContext();
    await ctx.route('**/*',r=>{
        const u=new URL(r.request().url());
        return u.origin===origin&&!/^\/(index\.js|mv-runtime\/|mv-player\/|player\/\d+\/games\/)/.test(u.pathname)?r.continue():r.abort();
    });
    const page=await ctx.newPage();
    let layouts=0;
    async function layout(error=false){
        for(const width of [320,390,768,1024,1440]){
            await page.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                assert.ok(await page.locator(error?'main h1':'main .rm-page-heading h1').isVisible());
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
                layouts++;
            }
        }
    }
    for(const [path,status] of [['/games/2147483647',404],['/logo/admin',403],['/logout',405]]){
        stage='error '+status;
        const response=await page.goto(origin+path);
        assert.equal(response.status(),status);
        assert.equal(response.headers()['x-robots-tag'],'noindex, nofollow');
        assert.equal(await page.locator('meta[name=robots]').getAttribute('content'),'noindex, nofollow');
        assert.ok(await page.locator('main a[href]').isVisible());
        await layout(true);
    }
    stage='QA login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    stage='not implemented';
    const unavailable=await page.goto(origin+'/playtime');
    assert.equal(unavailable.status(),501);
    await layout(true);
    stage='discover existing player link';
    let gamePaths=['/games/2759','/games/3789'];
    await page.goto(origin+'/games');
    gamePaths.push(...await page.locator('main a[href]').evaluateAll(as=>[...new Set(as.map(a=>a.pathname).filter(p=>/^\/games\/\d+$/.test(p)))]).then(a=>a.slice(0,20)));
    let launch;
    for(const path of [...new Set(gamePaths)]){
        await page.goto(origin+path,{waitUntil:'domcontentloaded'});
        launch=await page.locator('main a[href]').evaluateAll(as=>as.map(a=>a.href).find(h=>/^https:\/\/dev\.rmarchiv\.de\/player\/\d+\/play$/.test(h)));
        if(launch)break;
    }
    assert.ok(launch);
    stage='EasyRPG shell only';
    assert.equal((await page.goto(launch)).status(),200);
    assert.ok(await page.locator('#controls-fullscreen').getAttribute('aria-label'));
    assert.equal(await page.locator('#canvas').getAttribute('tabindex'),'0');
    await layout();
    assert.equal(await page.evaluate(()=>getComputedStyle(document.documentElement).touchAction),'auto');
    const capture=await page.evaluate(()=>{
        const canvas=document.getElementById('canvas'), control=document.getElementById('controls-fullscreen');
        const test=el=>{el.focus();const event=new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true,cancelable:true});el.dispatchEvent(event);return event.defaultPrevented};
        return {outside:test(control),inside:test(canvas)};
    });
    assert.deepEqual(capture,{outside:false,inside:true});
    stage='MV disabled view';
    const mv=await page.goto(launch.replace('/player/','/playermv/'));
    assert.equal(mv.status(),503);
    assert.equal(await page.locator('#mv-frame').count(),0);
    assert.ok(await page.locator('main [data-state=disabled]').isVisible());
    await layout();
    console.log('PASS '+layouts+' responsive layouts; 403/404/405/501, EasyRPG shell keyboard scope and disabled MV view. Runtime deliberately not loaded. No content writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
