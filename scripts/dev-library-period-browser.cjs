'use strict';
// Live DEV read-only QA: no archive requests, exports, or feature activation.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:'Spielzeit nach Kalendermonat',en:'Playtime by calendar month',es:'Tiempo de juego por mes natural'};
let stage='setup',layouts=0,audits=0;
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch();
    for(const locale of ['de','en','es']){
        const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
        try{
            await ctx.route('**/*',r=>{
                const u=new URL(r.request().url()),m=r.request().method();
                if(u.origin!==origin||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/','/playtime/data/','/library/resume/'].some(p=>u.pathname.startsWith(p))||u.pathname.includes('/export'))return r.abort();
                return ['GET','HEAD'].includes(m)||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
            });
            const page=await ctx.newPage();
            stage='login '+locale;
            const login=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
            assert.equal(login.status(),200);
            await page.locator('#email').fill(c.email??c.username??c.login);
            await page.locator('#password').fill(c.password);
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
            assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
            stage='year '+locale;
            const response=await page.goto(origin+'/library/year',{waitUntil:'domcontentloaded'});
            assert.equal(response.status(),200);
            const current=Number(await page.locator('[data-library-year]').getAttribute('data-library-year'));
            assert.ok(Number.isInteger(current)&&current>=2001);
            for(const year of [current,current-1]){
                const r=await page.goto(origin+'/library/year?year='+year,{waitUntil:'domcontentloaded'});
                assert.equal(r.status(),200);
                assert.match(r.headers()['cache-control'],/no-store/);
                assert.match(r.headers()['x-robots-tag'],/noindex/);
                assert.equal(r.headers()['referrer-policy'],'no-referrer');
                assert.equal(await page.locator('html').getAttribute('lang'),locale);
                assert.equal(await page.locator('#year-months-heading').innerText(),labels[locale]);
                assert.equal(await page.locator('[data-year-month]').count(),12);
                assert.deepEqual(await page.locator('[data-year-month]').evaluateAll(es=>es.map(e=>Number(e.dataset.yearMonth))),Array.from({length:12},(_,i)=>i+1));
                if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
                await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
                for(const width of [320,390,768,1024,1440]){
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        stage=[locale,year,width,theme].join(' ');
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.ok(await page.locator('[data-year-months]').isVisible());
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        assert.ok(await page.locator('[data-year-month]').evaluateAll(es=>es.every(e=>e.scrollWidth<=e.clientWidth+1)));
                        assert.ok(await page.locator('[data-year-month]').evaluateAll(es=>es.every(e=>['partial','future','ongoing','none','recorded'].includes(e.dataset.monthStatus))));
                        if([320,1440].includes(width)){
                            const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
                            assert.deepEqual(result.violations.map(v=>v.id),[]);
                            audits++;
                        }
                        layouts++;
                    }
                }
            }
        }finally{await ctx.close();}
    }
    const guest=await browser.newContext();
    try{
        const page=await guest.newPage();
        await guest.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
        await page.goto(origin+'/library/year',{waitUntil:'domcontentloaded'});
        assert.equal(new URL(page.url()).pathname,'/login');
    }finally{await guest.close();}
    assert.equal(layouts,60);
    console.log(JSON.stringify({layouts,audits,guestDenied:true,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
