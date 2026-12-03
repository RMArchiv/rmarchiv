// Read-only rendering checks for existing confirmation routes; no mutation or claim of submission.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const routes=[
    ['/submit/logo/success','/logo/vote'],
    ['/comment/success/game/2759','/games/2759'],
    ['/games/success/2759','/games/2759'],
    ['/screenshot/upload/success/2759','/games/2759'],
    ['/cdc/success/2759','/']
];
(async()=>{let browser;try{
    browser=await chromium.launch();
    let layouts=0;
    for(const locale of ['de-DE','en-US','es-ES']){
        const context=await browser.newContext({locale,viewport:{width:1440,height:900},reducedMotion:'reduce'});
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        try{
            const page=await context.newPage();
            for(const [path,destination] of routes){
                assert.equal((await page.goto(origin+path)).status(),200,path);
                assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
                assert.equal(await page.locator('main h1').count(),1);
                const state=page.locator('main [data-state=success]');
                assert.equal(await state.getAttribute('role'),'status');
                const link=state.locator('a');
                assert.equal(new URL(await link.getAttribute('href'),origin).pathname,destination);
                assert.ok(!(await state.innerText()).includes('app.msgbox.'));
                for(const width of locale==='de-DE'?[320,390,768,1024,1440]:[1440]){
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                        assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),path+' '+width+' '+theme);
                        await link.focus();
                        assert.ok(await link.evaluate(el=>el===document.activeElement));
                        layouts++;
                    }
                }
            }
        }finally{await context.close();}
    }
    console.log('PASS '+layouts+' confirmation page layouts, 5 routes, 3 locales, 2 themes; read-only.');
}catch(e){console.error(e.message);process.exitCode=1;}finally{if(browser)await browser.close();}})();
