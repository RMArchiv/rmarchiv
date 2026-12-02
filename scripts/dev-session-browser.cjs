// Live DEV-only browser acceptance; never print credentials, cookies or page HTML.
// Run with a separate authorized QA account, never a personal or production account.
const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');

const origin = 'https://dev.rmarchiv.de';
const protectedUrl = origin + '/savegames/manager';
const sessionName = '__Host-rmarchiv-dev-session';
let stage = 'credential setup';

(async () => {
    let browser;
    try {
        const credentials = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
        const email = credentials.email ?? credentials.username ?? credentials.login;
        const password = credentials.password;
        assert.ok(typeof email === 'string' && typeof password === 'string');
        browser = await chromium.launch({ headless: true });
        const newContext = async () => {
            const context = await browser.newContext();
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            return context;
        };
        const assertCookie = cookie => assert.ok(cookie?.secure && cookie.httpOnly &&
            cookie.domain === 'dev.rmarchiv.de' && cookie.path === '/');
        const context = await newContext();
        await context.addCookies([{ name: 'rmarchiv_cookie', value: 'synthetic-legacy-invalid', url: origin, secure: true }]);
        const page = await context.newPage();

        stage = 'guest redirect and legacy cookie';
        assert.equal((await page.goto(protectedUrl, { waitUntil: 'domcontentloaded' })).status(), 200);
        assert.equal(page.url(), origin + '/login');
        const guestCookie = (await context.cookies()).find(c => c.name === sessionName);
        assertCookie(guestCookie);
        assert.ok((await context.cookies()).some(c => c.name === 'rmarchiv_cookie' && c.value === 'synthetic-legacy-invalid'));

        stage = 'real login and intended redirect';
        await page.locator('#email').fill(email);
        await page.locator('#password').fill(password);
        await page.locator('input[name="remember"]').check();
        await Promise.all([
            page.waitForURL(protectedUrl, { waitUntil: 'domcontentloaded' }),
            page.locator('.rm-auth-form button[type=submit]').click(),
        ]);
        const authenticated = await page.reload({ waitUntil: 'domcontentloaded' });
        assert.equal(authenticated.status(), 200);
        assert.equal(page.url(), protectedUrl);
        assert.ok(authenticated.headers()['x-robots-tag']?.includes('noindex'));
        assert.ok(authenticated.headers()['cache-control']?.includes('private'));
        const cookies = await context.cookies();
        assertCookie(cookies.find(c => c.name === sessionName));
        const remember = cookies.find(c => c.name.startsWith('remember_web-dev_'));
        assertCookie(remember);

        stage = 'responsive protected view';
        let layouts = 0;
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const theme of ['classic', 'modern']) {
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'), theme);
                assert.ok(await page.locator('#rm-savegame-versions').isVisible());
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
                layouts++;
            }
        }

        stage = 'guest session replay';
        const replay = await newContext();
        await replay.addCookies([guestCookie]);
        const replayPage = await replay.newPage();
        await replayPage.goto(protectedUrl, { waitUntil: 'domcontentloaded' });
        assert.equal(replayPage.url(), origin + '/login');
        await replay.close();

        stage = 'remember-me restoration';
        await context.clearCookies({ name: sessionName });
        await page.goto(protectedUrl, { waitUntil: 'domcontentloaded' });
        assert.equal(page.url(), protectedUrl);
        stage = 'CSRF-protected logout';
        assert.equal(await page.evaluate(async () => (await fetch('/logout', { method: 'POST', redirect: 'manual' })).status), 419);
        const logout = page.locator('form[action$="/logout"]');
        assert.equal(await logout.count(), 1);
        await Promise.all([
            page.waitForURL(url => url.pathname !== '/savegames/manager', { waitUntil: 'domcontentloaded' }),
            logout.evaluate(form => form.requestSubmit()),
        ]);
        await page.goto(protectedUrl, { waitUntil: 'domcontentloaded' });
        assert.equal(page.url(), origin + '/login');
        stage = 'remember-me revocation';
        const oldRemember = await newContext();
        await oldRemember.addCookies([remember]);
        const oldPage = await oldRemember.newPage();
        await oldPage.goto(protectedUrl, { waitUntil: 'domcontentloaded' });
        assert.equal(oldPage.url(), origin + '/login');
        await oldRemember.close();
        await context.close();
        console.log('PASS: real DEV HTTPS login, intended redirect, host-only session/remember cookies, legacy cookie, guest replay, CSRF, remember restoration/revocation, logout and ' + layouts + ' Classic/Modern layouts.');
    } catch (error) {
        // Playwright errors can include form input or cookies. Output only fixed stage names.
        console.error('FAIL: ' + stage);
        process.exitCode = 1;
    } finally {
        if (browser) await browser.close();
    }
})();
