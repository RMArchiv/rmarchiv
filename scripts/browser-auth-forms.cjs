// DEV-only guest UI verification: never submits registration, login or reset requests.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
const widths = process.argv.slice(2).map(Number);
const sizes = widths.length ? widths : [320, 390, 768, 1024, 1440];
const paths = ['/login','/register','/password/reset','/password/reset/synthetic-test-token?email=fixture%40example.invalid'];
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        for (const width of sizes) {
            const context=await browser.newContext({viewport:{width,height:900},locale:'de-DE',reducedMotion:'reduce',serviceWorkers:'block'});
            await context.route('**/*',route=>new URL(route.request().url()).origin===origin && route.request().method()==='GET' ? route.continue():route.abort());
            try {
                const page=await context.newPage();
                await page.goto(origin+'/design-system');
                await page.locator('#rm-theme-preview').waitFor();
                for (const theme of ['classic','modern']) {
                    await page.locator('#rm-theme-preview').selectOption(theme);
                    assert.equal(await page.locator('#design-invalid').getAttribute('aria-describedby'),'design-invalid-error');
                    assert.equal(await page.locator('#design-invalid').getAttribute('aria-invalid'),'true');
                    assert.equal(await page.locator('.rm-status-badge').count(),6);
                    for (const path of paths) {
                        const res=await page.goto(origin+path,{waitUntil:'load',timeout:30000});
                        assert.equal(res.status(),200,path);
                        await page.locator('#rm-theme-footer').waitFor();
                        assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                        const form=page.locator('form').filter({has:page.locator('input#email')});
                        assert.equal(await form.count(),1,path);
                        assert.equal(await form.getAttribute('method'),'POST');
                        assert.ok(await form.locator('input[name="_token"]').count());
                        const metrics=await form.evaluate(el=>{
                            const controls=[...el.querySelectorAll('input:not([type=hidden]):not([name=my_name])')];
                            const ids=[...el.querySelectorAll('[id]')].map(e=>e.id);
                            return {duplicate:ids.length!==new Set(ids).size, unlabeled:controls.filter(e=>e.getClientRects().length && !e.labels?.length).map(e=>e.id),overflow:document.documentElement.scrollWidth-innerWidth, minHeight:Math.min(...controls.filter(e=>e.classList.contains('form-control')).map(e=>e.getBoundingClientRect().height))};
                        });
                        assert.ok(!metrics.duplicate && !metrics.unlabeled.length && metrics.overflow<=1 && metrics.minHeight>=44,JSON.stringify({width,theme,path,metrics}));
                        if(path.startsWith('/password/reset/synthetic')) {
                            assert.equal(await form.locator('#email').inputValue(),'fixture@example.invalid');
                            assert.equal(await form.locator('input[name=token]').inputValue(),'synthetic-test-token');
                        }
                        if(path==='/register') {
                            assert.equal(await form.locator('input[name=my_name]').count(),1);
                            assert.equal(await form.locator('input[name=my_time]').count(),1);
                            assert.ok(await form.locator('.rm-captcha img').count());
                            assert.equal(await form.locator('#captcha').inputValue(),'');
                        }
                        await form.locator('#email').fill('fixture@example.invalid');
                        const password=form.locator('#password');
                        if(await password.count()) {assert.equal(await password.inputValue(),''); await password.fill('never-submitted');}
                        await form.locator('#email').focus();
                        await page.keyboard.press('Tab');
                        const focus=await page.evaluate(()=>getComputedStyle(document.activeElement).outlineWidth);
                        assert.ok(parseFloat(focus)>=2);
                        // CSS zoom exercises equivalent half-width reflow; not native browser zoom.
                        if(width===1440) {
                            await page.evaluate(()=>{document.documentElement.style.zoom='2';});
                            await page.waitForTimeout(100);
                            const zoom=await page.evaluate(()=>({inner:innerWidth,client:document.documentElement.clientWidth,scroll:document.documentElement.scrollWidth,bodyRight:document.body.getBoundingClientRect().right,formRight:document.querySelector('.rm-auth-form').getBoundingClientRect().right,offenders:[...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(el=>[el.tagName,el.id,typeof el.className==='string'?el.className:''])}));
                            assert.ok(zoom.bodyRight<=zoom.inner+1 && zoom.formRight<=zoom.inner+1,JSON.stringify({path,theme,zoom}));
                            if(zoom.scroll>zoom.client+1) console.log(JSON.stringify({zoomLimitation:'legacy navigation, P02-02',path,theme,scroll:zoom.scroll,client:zoom.client}));
                            await page.evaluate(()=>{document.documentElement.style.zoom='';});
                        }
                    }
                    await page.goto(origin+'/design-system');
                    await page.locator('#rm-theme-preview').waitFor();
                    console.log(JSON.stringify({width,theme,forms:4,cssZoom:width===1440}));
                }
            } finally {await context.close();}
        }
        for(const [locale,heading] of [['de-DE','Passwort zurücksetzen'],['en-US','Reset password'],['es-ES','Restablecer contraseña']]){
            const context=await browser.newContext({locale,viewport:{width:390,height:844},serviceWorkers:'block'});
            await context.route('**/*',route=>new URL(route.request().url()).origin===origin && route.request().method()==='GET'?route.continue():route.abort());
            try { const page=await context.newPage();await page.goto(origin+paths[3]); assert.equal(await page.locator('h1').textContent(),heading); console.log('locale',locale); } finally {await context.close();}
        }
    }finally{await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
