const { chromium } = require('playwright');
const assert = require('node:assert/strict');

if (process.env.GITHUB_ACTIONS !== 'true' || process.env.RMARCHIV_TEST_ISOLATED !== '1') {
    throw new Error('Only disposable CI may run this browser fixture.');
}
const origin = 'https://dev.rmarchiv.de:8443';
const sessionName = '__Host-rmarchiv-dev-session';

(async () => {
    const browser = await chromium.launch({
        headless: true,
        args: ['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost', '--no-proxy-server'],
    });
    try {
        const newContext = async () => {
            const context = await browser.newContext({ ignoreHTTPSErrors: true });
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            return context;
        };
        const context = await newContext();
        const page = await context.newPage();
        const response = await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        assert.equal(response.status(), 200);
        assert.equal(response.headers()['x-rmarchiv-test-proxy'], 'loopback-only');
        assert.equal(page.url(), origin + '/login');
        const guestCookie = (await context.cookies()).find(c => c.name === sessionName);
        assert.ok(guestCookie && guestCookie.secure && guestCookie.httpOnly && guestCookie.domain === 'dev.rmarchiv.de');

        // Real CSRF rejection before the legitimate form submission.
        const denied = await page.evaluate(async () => (await fetch('/login', {
            method: 'POST',
            body: new URLSearchParams({ email: 'ci-browser-session@example.invalid', password: 'fixture-password-not-for-deployment' }),
            redirect: 'manual',
        })).status);
        assert.equal(denied, 419);

        await page.locator('#email').fill('ci-browser-session@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await page.locator('input[name="remember"]').check();
        await Promise.all([
            page.waitForURL(origin + '/user_settings'),
            page.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        assert.equal((await page.reload({ waitUntil: 'domcontentloaded' })).status(), 200);
        assert.equal(page.url(), origin + '/user_settings');
        const cookies = await context.cookies();
        const remember = cookies.find(c => c.name.startsWith('remember_web-dev_'));
        assert.ok(remember && remember.secure && remember.httpOnly && remember.domain === 'dev.rmarchiv.de');
        assert.ok(cookies.some(c => c.name === sessionName));
        assert.ok(!cookies.some(c => c.name === 'rmarchiv_cookie' || c.name === 'XSRF-TOKEN'));

        // Real settings form: default off, explicit opt-in, then revoke.
        const checkbox = page.locator('#show_nsfw');
        assert.equal(await checkbox.isChecked(), false);
        await checkbox.check();
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('form[action$="/user_settings/nsfw"] button[type=submit]').click(),
        ]);
        assert.equal(await checkbox.isChecked(), true);
        await page.goto(origin + '/games', { waitUntil: 'domcontentloaded' });
        assert.ok((await page.content()).includes('Synthetic Restricted Game'));
        await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        await checkbox.uncheck();
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('form[action$="/user_settings/nsfw"] button[type=submit]').click(),
        ]);
        assert.equal(await checkbox.isChecked(), false);
        await page.goto(origin + '/games', { waitUntil: 'domcontentloaded' });
        assert.ok(!(await page.content()).includes('Synthetic Restricted Game'));

        // Replaying the pre-login guest session cannot authenticate a second browser.
        const replay = await newContext();
        await replay.addCookies([guestCookie]);
        const replayPage = await replay.newPage();
        await replayPage.goto(origin + '/user_settings');
        assert.equal(replayPage.url(), origin + '/login');
        await replay.close();

        // Dropping only the session cookie exercises the actual remember-me recaller.
        await context.clearCookies({ name: sessionName });
        await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        assert.equal(page.url(), origin + '/user_settings');
        const deniedLogout = await page.evaluate(async () => (await fetch('/logout', {
            method: 'POST', redirect: 'manual',
        })).status);
        assert.equal(deniedLogout, 419);
        // Submit the real rendered CSRF form, independent of navigation dropdown visibility.
        const logout = page.locator('form[action$="/logout"]').first();
        assert.equal(await logout.count(), 1);
        await Promise.all([
            page.waitForURL(url => url.pathname !== '/user_settings'),
            logout.evaluate(form => form.requestSubmit()),
        ]);
        await page.goto(origin + '/user_settings');
        assert.equal(page.url(), origin + '/login');
        // Logout must invalidate a previously issued remember cookie too.
        const oldRemember = await newContext();
        await oldRemember.addCookies([remember]);
        const oldPage = await oldRemember.newPage();
        await oldPage.goto(origin + '/user_settings');
        assert.equal(oldPage.url(), origin + '/login');
        await oldRemember.close();
        await context.close();
        console.log('Isolated HTTPS browser login, intended redirect, CSRF, session replay, remember-me and logout passed.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
