// Guest-only read checks against DEV; no account or download mutations.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
(async () => {
    const browser = await chromium.launch();
    try {
        for (const width of [320,390,768,1024,1440]) {
            const context = await browser.newContext({viewport:{width,height:900},locale:'de-DE',serviceWorkers:'block',reducedMotion:'reduce'});
            await context.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
            try {
                const page = await context.newPage();
                await page.goto(origin+'/');
                if(await page.locator('#cookies .cookies-close').isVisible()) await page.locator('#cookies .cookies-close').click();
                for (const theme of ['modern','classic']) {
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    for (const path of ['/resources/gfx/chipset/3','/board/cat/1','/board/thread/115','/users/39','/lists/39']) {
                        assert.equal((await page.goto(origin+path)).status(),200,path);
                        const metrics = await page.evaluate(() => ({
                            overflow:document.documentElement.scrollWidth-innerWidth,
                            headings:document.querySelectorAll('main h1').length,
                            editorial:!!document.querySelector('main .rm-page-heading'),
                            offenders:[...document.querySelectorAll('main *')].filter(e=>e.getClientRects().length&&e.getBoundingClientRect().right>innerWidth+1).slice(0,5).map(e=>[e.tagName,e.className])
                        }));
                        assert.ok(metrics.overflow<=1&&metrics.headings===1&&metrics.editorial,JSON.stringify({width,theme,path,...metrics}));
                        assert.equal(await page.locator('a[href="#thread-reply"]').count(),0);
                    }
                    console.log(JSON.stringify({width,theme,pages:5,overflow:0}));
                }
            } finally { await context.close(); }
        }
    } finally { await browser.close(); }
})().catch(error=>{console.error(error.message);process.exitCode=1;});
