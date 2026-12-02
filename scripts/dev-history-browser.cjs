// Read-only live DEV QA check. Credentials are supplied as a local file, never logged.
const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
let stage = 'setup';
(async () => {
    let browser;
    try {
        const credentials = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
        const ids = (process.argv.slice(3).length ? process.argv.slice(3) : ['2759', '3789']).map(Number);
        assert.ok(ids.every(id => Number.isSafeInteger(id) && id > 0));
        browser = await chromium.launch({headless:true});
        const context = await browser.newContext();
        await context.route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const page = await context.newPage();
        stage = 'guest history';
        assert.equal((await page.goto(origin+'/history/game/'+ids[0],{waitUntil:'domcontentloaded'})).status(),200);
        stage = 'QA login';
        await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
        await page.locator('#email').fill(credentials.email ?? credentials.username ?? credentials.login);
        await page.locator('#password').fill(credentials.password);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
        assert.notEqual(new URL(page.url()).pathname,'/login');
        let layouts=0, populated=0, empty=0;
        for (const id of ids) {
            stage = 'history view '+id;
            assert.equal((await page.goto(origin+'/history/game/'+id,{waitUntil:'domcontentloaded'})).status(),200);
            const entries = page.locator('[data-history-entry]');
            const count = await entries.count();
            assert.ok(count <= 25);
            if(count){populated++; assert.equal(await entries.locator('h2').count(),count);}
            else {empty++; assert.ok(await page.locator('main [data-state="empty"]').isVisible());}
            for (const width of [320,390,768,1024,1440]) {
                await page.setViewportSize({width,height:900});
                for (const theme of ['classic','modern']) {
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                    assert.ok(await page.locator('main .rm-page-heading h1').isVisible());
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth+1),'layout overflow');
                    layouts++;
                }
            }
            stage = 'history back link';
            const back=page.locator('main .rm-page-actions a');
            await back.focus();
            await Promise.all([page.waitForURL(origin+'/games/'+id),page.keyboard.press('Enter')]);
        }
        stage = 'missing game';
        assert.equal((await page.goto(origin+'/history/game/2147483647',{waitUntil:'domcontentloaded'})).status(),404);
        console.log('PASS '+layouts+' Classic/Modern layouts; populated views '+populated+', empty views '+empty+', keyboard back links and missing game 404.');
    } catch (error) {
        console.error('FAIL '+stage+' ('+error.name+')');
        process.exitCode=1;
    } finally { if(browser) await browser.close(); }
})();
