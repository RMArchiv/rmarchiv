'use strict';
// Exact historical/legacy fixtures, disposable HTTPS CI only.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)throw new Error('Disposable CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const labels={de:'Unvollständige Jahresdaten:',en:'Incomplete year data:',es:'Datos anuales incompletos:'};
(async()=>{
    const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>']});
    let layouts=0;
    try{
        for(const role of ['member','admin'])for(const locale of ['de','en','es']){
            const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
            try{
                await ctx.route('**/*',r=>{
                    const u=new URL(r.request().url()),m=r.request().method();
                    if(u.origin!==origin||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/','/library/resume/'].some(p=>u.pathname.startsWith(p))||u.pathname.includes('/export'))return r.abort();
                    return ['GET','HEAD'].includes(m)||(m==='POST'&&u.pathname==='/login')?r.continue():r.abort();
                });
                const page=await ctx.newPage();
                const login=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
                assert.equal(login.headers()['x-rmarchiv-test-proxy'],'loopback-only');
                await page.locator('#email').fill(fixture.accounts[role].email);
                await page.locator('#password').fill(fixture.password);
                await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
                assert.notEqual(new URL(page.url()).pathname,'/login');
                const go=async year=>{
                    const response=await page.goto(origin+'/library/year?year='+year,{waitUntil:'domcontentloaded'});
                    assert.equal(response.status(),200);
                    assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
                    assert.match(response.headers()['cache-control'],/no-store/);
                    assert.equal(response.headers()['referrer-policy'],'no-referrer');
                    assert.match(response.headers()['x-robots-tag'],/noindex/);
                    assert.equal(await page.locator('html').getAttribute('lang'),locale);
                    assert.equal(await page.locator('[data-year-month]').count(),12);
                    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
                };
                const month=async (n,seconds,status,missing)=>{
                    const m=page.locator('[data-year-month="'+n+'"]');
                    assert.equal(await m.getAttribute('data-month-seconds'),String(seconds));
                    assert.equal(await m.getAttribute('data-month-status'),status);
                    assert.equal(await m.getAttribute('data-month-unallocated'),String(missing));
                    assert.ok(await m.isVisible());
                };
                await go(2024);
                assert.equal(await page.locator('[data-year-seconds]').getAttribute('data-year-seconds'),role==='member'?'5':'0');
                await month(12,role==='member'?5:0,role==='member'?'partial':'none',role==='member'?1:0);
                await go(2025);
                assert.equal(await page.locator('[data-year-seconds]').getAttribute('data-year-seconds'),role==='member'?'23':'37');
                if(role==='member'){
                    await month(1,5,'partial',2);
                    await month(2,11,'partial',1);
                    assert.equal(await page.locator('[data-year-unallocated]').getAttribute('data-year-unallocated'),'1');
                    assert.ok((await page.locator('[data-year-unallocated]').innerText()).startsWith(labels[locale]));
                    const share=page.locator('[data-year-share]');
                    await share.waitFor({state:'visible'});
                    await share.locator('[data-year-share-field="time"]').check();
                    assert.ok((await share.locator('[data-year-share-preview]').inputValue()).includes(labels[locale]));
                    await share.locator('[data-year-share-field="time"]').uncheck();
                }else{
                    await month(1,37,'recorded',0);
                    await month(2,0,'none',0);
                    assert.equal(await page.locator('[data-year-unallocated]').count(),0);
                }
                for(const width of [320,390,768,1024,1440]){
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.ok(await page.locator('[data-year-months]').isVisible());
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        assert.ok(await page.locator('[data-year-month]').evaluateAll(es=>es.every(e=>e.scrollWidth<=e.clientWidth+1)));
                        layouts++;
                    }
                }
            }finally{await ctx.close();}
        }
        assert.equal(layouts,60);
        console.log('Isolated Berlin year review PASS: exact and partial data, two accounts, 60 layouts, localized share warning.');
    }finally{await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
