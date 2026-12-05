'use strict';
// Live DEV QA: read-only, no exports, no mutation or archive requests.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const labels={de:'Meine gesamten Bibliotheksdaten',en:'All my library data',es:'Todos mis datos de biblioteca'};
const hints={de:'Ältere Sicherungen',en:'Older backups',es:'copias de seguridad antiguas'};
let stage='setup',layouts=0,audits=0;
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch();
    for(const locale of ['de','en','es']){
        const ctx=await browser.newContext({locale:{de:'de-DE',en:'en-US',es:'es-ES'}[locale],viewport:{width:1440,height:900},reducedMotion:'reduce',acceptDownloads:false,serviceWorkers:'block'});
        try{
            await ctx.route('**/*',r=>{
                const u=new URL(r.request().url()),m=r.request().method();
                if(u.origin!==origin||['/player/','/playermv/','/mv-runtime/','/savegames/','/games/download/','/playtime/data/','/library/resume/'].some(p=>u.pathname.startsWith(p))||u.pathname.includes('/export')||u.pathname.includes('/erase'))return r.abort();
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
            stage='privacy '+locale;
            const legacy=await page.goto(origin+'/library/privacy',{waitUntil:'domcontentloaded'});
            assert.equal(legacy.status(),200);
            if(await page.locator('#cookies .cookies-close').isVisible())await page.locator('#cookies .cookies-close').click();
            const [r]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('a[href$="/library/privacy/all"]').click()]);
            assert.equal(r.status(),200);
            assert.match(r.headers()['cache-control'],/no-store/);
            assert.match(r.headers()['x-robots-tag'],/noindex/);
            assert.equal(r.headers()['referrer-policy'],'no-referrer');
            assert.equal(await page.locator('html').getAttribute('lang'),locale);
            assert.equal(await page.locator('main h1').innerText(),labels[locale]);
            assert.ok((await page.locator('[data-p04-backup]').innerText()).includes(hints[locale]));
            assert.ok((await page.locator('[data-p04-export]').getAttribute('href')).endsWith('/library/privacy/all/export'));
            const form=page.locator('[data-p04-erase]');
            assert.ok((await form.getAttribute('action')).endsWith('/library/privacy/all/erase'));
            assert.equal(await form.getAttribute('method'),'POST');
            assert.equal(await form.locator('input[name="_token"]').count(),1);
            assert.equal(await form.locator('input[name="generation"]').count(),1);
            assert.equal(await form.locator('input[name="confirm"]').isChecked(),false);
            assert.equal(await form.locator('input[name="confirm"]').getAttribute('required'),'');
            await page.addScriptTag({path:require.resolve('axe-core/axe.min.js')});
            for(const width of [320,390,768,1024,1440]){
                await page.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    stage=[locale,width,theme].join(' ');
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await form.isVisible());
                    assert.ok(await page.locator('[data-p04-backup]').isVisible());
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    if([320,1440].includes(width)){
                        const result=await page.evaluate(async()=>window.axe.run('main',{runOnly:{type:'tag',values:['wcag2a','wcag2aa','wcag21a','wcag21aa']}}));
                        assert.deepEqual(result.violations.map(v=>v.id),[]);
                        audits++;
                    }
                    layouts++;
                }
            }
        }finally{await ctx.close();}
    }
    const guest=await browser.newContext();
    try{
        const page=await guest.newPage();
        await guest.route('**/*',r=>new URL(r.request().url()).origin===origin&&['GET','HEAD'].includes(r.request().method())?r.continue():r.abort());
        await page.goto(origin+'/library/privacy/all',{waitUntil:'domcontentloaded'});
        assert.equal(new URL(page.url()).pathname,'/login');
    }finally{await guest.close();}
    assert.equal(layouts,30);
    console.log(JSON.stringify({layouts,audits,guestDenied:true,readOnly:true}));
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
