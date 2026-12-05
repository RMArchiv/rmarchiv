'use strict';
// Browser preview of the B3 candidate. Only the disposable CI HTTPS origin.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)throw new Error('Disposable CI only.');
const fixture=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const mode=process.argv[3];
assert.ok(['off','on'].includes(mode));
for(const id of Object.values(fixture))assert.ok(Number.isSafeInteger(id)&&id>0);
const labels={de:'Ca. 30 Minuten durchschnittliche Spielzeit',en:'Approx. 30 minutes average playtime',es:'Tiempo de juego medio: aprox. 30 minutos'};
(async()=>{
    const browser=await chromium.launch({args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND','--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>']});
    let layouts=0;
    try{
        for(const locale of ['de','en','es']){
            const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,reducedMotion:'reduce'});
            try{
                await ctx.route('**/*',r=>{
                    const u=new URL(r.request().url()),m=r.request().method();
                    if(u.origin!==origin||!['GET','HEAD'].includes(m)||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/'].some(prefix=>u.pathname.startsWith(prefix))||u.pathname.includes('/export'))return r.abort();
                    return r.continue();
                });
                const page=await ctx.newPage();
                const go=async kind=>{
                    const res=await page.goto(origin+'/games/'+fixture[kind],{waitUntil:'domcontentloaded'});
                    assert.equal(res.status(),200);
                    assert.equal(res.headers()['x-rmarchiv-test-proxy'],'loopback-only');
                    assert.match(res.headers()['cache-control'],/no-store/);
                    assert.equal(await page.locator('html').getAttribute('lang'),locale);
                    if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
                };
                await go('small');
                assert.equal(await page.locator('[data-community-playtime]').count(),0);
                await go('full');
                for(const width of [320,390,768,1024,1440]){
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        const section=page.locator('[data-community-playtime]');
                        if(mode==='on'){
                            assert.equal(await section.count(),1);
                            assert.ok(await section.isVisible());
                            assert.equal((await section.locator('[data-community-average]').innerText()).trim(),labels[locale]);
                            assert.equal(await section.locator('h2').count(),1);
                            assert.ok(await section.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
                        }else assert.equal(await section.count(),0);
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        layouts++;
                    }
                }
            }finally{await ctx.close();}
        }
        assert.equal(layouts,30);
        console.log('Isolated community playtime '+mode+' PASS: '+layouts+' layouts, three locales, both themes, 19/20 sample suppression.');
    }finally{await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
