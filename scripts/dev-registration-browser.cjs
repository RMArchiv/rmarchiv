// Read-only live DEV rendering checks. All POSTs and external requests blocked.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const axe=require.resolve('axe-core/axe.min.js');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    browser=await chromium.launch();
    let layouts=0, audits=0;
    for(const locale of ['de-DE','en-US','es-ES']){
        const context=await browser.newContext({locale,reducedMotion:'reduce',viewport:{width:1440,height:900}});
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
        try {
            const page=await context.newPage();
            stage='image form '+locale;
            assert.equal((await page.goto(origin+'/register')).status(),200);
            assert.equal(await page.locator('html').getAttribute('lang'),locale.slice(0,2));
            assert.equal(await page.locator('#captcha').count(),1);
            assert.equal(await page.locator('#registration_code').count(),0);
            const alternative=page.locator('a[href$="method=assisted"]');
            await alternative.focus();await page.keyboard.press('Enter');
            await page.waitForURL(/\/register\?method=assisted$/);
            stage='assisted form '+locale;
            const form=page.locator('.rm-auth-form');
            assert.equal(await form.locator('input[name=registration_method]').inputValue(),'assisted');
            assert.equal(await form.locator('#captcha').count(),0);
            assert.equal(await form.locator('.rm-captcha').count(),0);
            for(const name of ['_token','my_name','my_time','name','email','password','password_confirmation','registration_code']){
                assert.equal(await form.locator('input[name="'+name+'"]').count(),1);
            }
            assert.equal(await form.locator('label[for=registration_code]').count(),1);
            assert.ok(await form.locator('a[href^="mailto:"]').isVisible());
            assert.equal(await form.locator('#registration_code').inputValue(),'');
            await page.addScriptTag({path:axe});
            for(const theme of ['classic','modern']){
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                const violations=await page.evaluate(async()=> (await axe.run(document,{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}})).violations.map(v=>v.id));
                assert.deepEqual(violations,[]);
                audits++;
                for(const width of [320,390,768,1024,1440]){
                    await page.setViewportSize({width,height:900});
                    await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    assert.ok(await form.locator('#registration_code').isVisible());
                    layouts++;
                }
            }
            await page.locator('a[href$="method=captcha"]').click();
            await page.waitForURL(/\/register\?method=captcha$/);
            assert.equal(await page.locator('#captcha').count(),1);
        } finally {await context.close();}
        const native=await browser.newContext({locale,javaScriptEnabled:false,viewport:{width:320,height:900}});
        await native.route('**/*',r=>new URL(r.request().url()).origin===origin&&r.request().method()==='GET'?r.continue():r.abort());
        try{
            const page=await native.newPage();
            await page.goto(origin+'/register');
            await page.locator('a[href$="method=assisted"]').click();
            await page.waitForURL(/\/register\?method=assisted$/);
            assert.ok(await page.locator('label[for=registration_code]').isVisible());
            assert.equal(await page.locator('input[name=captcha]').count(),0);
        }finally{await native.close();}
    }
    console.log(JSON.stringify({layouts,audits,noJsLocales:3,postRequests:0}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
