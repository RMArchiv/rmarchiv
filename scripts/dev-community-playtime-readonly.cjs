'use strict';
// Live DEV read-only smoke. Do not enable flags or execute archived games.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:'Automatische Spielsessions bleiben gespeichert',en:'Automatic play sessions are retained',es:'Las sesiones automáticas se conservan'};
let stage='setup',layouts=0;
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch();
    for(const locale of ['de','en','es']){
        const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
        try{
            await ctx.route('**/*',r=>{
                const u=new URL(r.request().url()),m=r.request().method();
                if(u.origin!==origin||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/','/playtime/data/'].some(p=>u.pathname.startsWith(p))||u.pathname.includes('/export'))return r.abort();
                return m==='GET'||m==='HEAD'||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
            });
            const page=await ctx.newPage();
            async function layout(surface){
                for(const width of [320,390,768,1024,1440]){
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        stage=[locale,surface,width,theme].join(' ');
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.equal(await page.locator('[data-community-playtime]').count(),0);
                        if(surface==='privacy'){
                            assert.ok(await page.locator('[data-playtime-retention]').isVisible());
                            assert.ok((await page.locator('[data-playtime-retention]').innerText()).startsWith(labels[locale]));
                            assert.equal(await page.locator('[data-community-status]').getAttribute('data-community-status'),'disabled');
                            assert.equal(await page.locator('[data-community-form]').count(),0);
                        }
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        layouts++;
                    }
                }
            }
            stage='guest '+locale;
            const publicPage=await page.goto(origin+'/games/2759',{waitUntil:'domcontentloaded'});
            assert.equal(publicPage.status(),200);
            assert.equal(await page.locator('html').getAttribute('lang'),locale);
            if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
            await layout('public');
            stage='QA login '+locale;
            const login=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
            assert.equal(login.status(),200);
            stage='QA login fields '+locale;
            await page.locator('#email').fill(c.email??c.username??c.login);
            await page.locator('#password').fill(c.password);
            stage='QA login submit '+locale;
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
            stage='QA login identity '+locale;
            assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
            stage='privacy '+locale;
            const privacy=await page.goto(origin+'/playtime/privacy',{waitUntil:'domcontentloaded'});
            assert.equal(privacy.status(),200);
            assert.match(privacy.headers()['cache-control'],/no-store/);
            assert.equal(privacy.headers()['referrer-policy'],'no-referrer');
            assert.equal(await page.locator('html').getAttribute('lang'),locale);
            await layout('privacy');
        }finally{await ctx.close();}
    }
    assert.equal(layouts,60);
    console.log(JSON.stringify({layouts,flagsOff:true,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
