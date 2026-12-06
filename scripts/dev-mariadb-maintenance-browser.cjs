// DEV-only read-only health probe after #615 MariaDB maintenance.
// Run with Playwright 1.56.1; pass private credential file, optional verified IPv4.
const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
const ip = process.argv[3];
if (ip && !/^\d{1,3}(\.\d{1,3}){3}$/.test(ip)) throw Error('Invalid resolver address');
let stage = 'setup';
(async () => {
    let browser;
    try {
        const credentials = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
        const options = ip ? {args: ['--host-resolver-rules=MAP dev.rmarchiv.de ' + ip + ', EXCLUDE localhost', '--no-proxy-server']} : {};
        browser = await chromium.launch(options);
        let layouts = 0, pages = 0;
        const languages = new Set();
        for (const [role, locale] of [['guest','de-DE'],['guest','en-US'],['guest','es-ES'],['qa','de-DE']]) {
            const ctx = await browser.newContext({locale, viewport:{width:1440,height:900}, reducedMotion:'reduce', serviceWorkers:'block', acceptDownloads:false});
            try {
                await ctx.route('**/*', route => {
                    const req = route.request(), u = new URL(req.url()), method = req.method();
                    if (u.origin !== origin || /^\/(?:games\/download|player|playermv|savegames|mv-runtime)\//.test(u.pathname) || u.pathname.includes('/export')) return route.abort();
                    if (method === 'GET' || method === 'HEAD' || (role === 'qa' && method === 'POST' && u.pathname === '/login')) return route.continue();
                    return route.abort();
                });
                const page = await ctx.newPage();
                const go = async (path, status=200) => {
                    stage = role + ' ' + locale + ' ' + path;
                    const r = await page.goto(origin+path, {waitUntil:'domcontentloaded'});
                    assert.equal(r.status(),status);
                    assert.equal(new URL(page.url()).origin,origin);
                    if (status===200) { await page.locator('main').waitFor(); pages++; }
                };
                if (role === 'qa') {
                    await go('/login');
                    await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
                    await page.locator('#password').fill(credentials.password);
                    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
                    assert.notEqual(new URL(page.url()).pathname,'/login');
                }
                const paths = ['/', '/games', '/games/302', '/stats', '/shoutbox'];
                if (role === 'qa') paths.push('/lists/282/show/15');
                for (const path of paths) {
                    await go(path);
                    if (await page.locator('#cookies .cookies-close').isVisible()) await page.locator('#cookies .cookies-close').click();
                    const lang = await page.locator('html').getAttribute('lang');
                    if (role === 'guest') assert.equal(lang,locale.slice(0,2));
                    languages.add(role+':'+lang);
                    if (path === '/lists/282/show/15') {
                        assert.equal(await page.locator('[data-list-visibility]').getAttribute('data-list-visibility'),'private');
                        assert.ok((await page.locator('main h1').innerText()).includes('RMArchiv-QA-TEST-589 COLLECTION'));
                        assert.equal(await page.locator('[data-list-visibility-form],[data-collection-share]').count(),0);
                    }
                    if (path === '/games/302') assert.ok((await page.locator('main h1').innerText()).includes('Frow'));
                    for (const width of [320,390,768,1024,1440]) for (const theme of ['classic','modern']) {
                        stage = role+' '+locale+' '+path+' '+width+' '+theme;
                        await page.setViewportSize({width,height:900});
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                        assert.ok(!(await page.locator('main').innerText()).includes('@props('));
                        layouts++;
                    }
                }
                if (role === 'guest') await go('/lists/282/show/15',404);
            } finally { await ctx.close(); }
        }
        assert.equal(layouts,210);
        console.log(JSON.stringify({layouts,pages,languages:[...languages].sort(),privateGuest404:3,readOnly:true}));
    } catch (e) {
        console.error('FAIL '+stage+' '+e.name);
        process.exitCode = 1;
    } finally { if(browser) await browser.close(); }
})();
