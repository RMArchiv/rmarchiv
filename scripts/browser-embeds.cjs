// Run in a disposable Playwright 1.56.1 browser container.
// All third-party network requests are intercepted, never sent to providers.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const origin = 'https://dev.rmarchiv.de';
    const browser = await chromium.launch({ headless: true });
    try {
        for (const width of [320, 390, 768, 1024, 1440]) {
            const context = await browser.newContext({ viewport: { width, height: 900 } });
            const page = await context.newPage();
            const embeds = [];
            await page.route('**/*', async route => {
                const url = new URL(route.request().url());
                if (url.origin === origin) return route.continue();
                if (url.hostname === 'discord.com' || url.hostname === 'www.youtube-nocookie.com') {
                    embeds.push(url.href);
                    return route.fulfill({ contentType: 'text/html', body: '<html><body>Intercepted test frame</body></html>' });
                }
                return route.abort();
            });
            assert.equal((await page.goto(origin, { waitUntil: 'domcontentloaded' })).status(), 200);
            const widget = page.locator('[data-external-embed][data-provider="Discord"]').first();
            await widget.waitFor({state: 'attached'});
            assert.equal(await widget.locator('iframe').count(), 0);
            assert.equal(embeds.length, 0);
            const consent = page.locator('label[for="cookies-close"]');
            assert.equal(await consent.isVisible(), true, 'missing consent prompt in fresh DEV browser');
            {
                await consent.click();
                const cookie = (await context.cookies()).find(c => c.name === '__Host-rmarchiv-dev-consent');
                assert.ok(cookie, 'missing isolated consent cookie');
                assert.equal(cookie.domain, 'dev.rmarchiv.de');
                assert.equal(cookie.path, '/');
                assert.equal(cookie.secure, true);
                assert.equal(await widget.locator('iframe').count(), 0);
                assert.equal(embeds.length, 0);
            }
            await page.locator('.rm-landing-disclosure').filter({has:widget}).locator('summary').click();
            await widget.locator('[data-embed-load]').click();
            await widget.locator('iframe').waitFor();
            await page.waitForFunction(() => document.querySelector('[data-external-embed][data-provider="Discord"] iframe')?.getAttribute('src')?.startsWith('https://discord.com/widget'));
            await widget.locator('iframe').contentFrame().locator('body').waitFor();
            assert.equal(embeds.length, 1);
            const unload = widget.locator('[data-embed-unload]');
            assert.equal(await unload.isVisible(), true);
            await unload.click();
            assert.equal(await widget.locator('iframe').count(), 0);
            assert.equal(await widget.locator('[data-embed-load]').isVisible(), true);
            assert.equal(embeds.length, 1);
            const bounds = await widget.boundingBox();
            assert.ok(bounds && bounds.x >= -1 && bounds.x + bounds.width <= width + 1, 'widget overflow at '+width);
            console.log('Discord activation, revocation and widget bounds OK at '+width+'px');
            const trailerUrl = process.argv[2];
            if (trailerUrl) {
                const trailerPage = new URL(trailerUrl);
                assert.equal(trailerPage.origin, origin);
                assert.match(trailerPage.pathname, /^\/games\/\d+$/);
                embeds.length = 0;
                assert.equal((await page.goto(trailerPage.href, { waitUntil: 'domcontentloaded' })).status(), 200);
                const video = page.locator('[data-external-embed][data-provider="YouTube"]').first();
                assert.equal(await video.locator('iframe').count(), 0);
                assert.equal(embeds.length, 0);
                if (!await video.isVisible()) {
                    await page.locator('button[data-bs-slide-to]').last().click();
                }
                await video.locator('[data-embed-load]').click();
                await video.locator('iframe').contentFrame().locator('body').waitFor();
                assert.equal(embeds.length, 1);
                assert.match(embeds[0], /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}$/);
                await video.locator('[data-embed-unload]').click();
                assert.equal(await video.locator('iframe').count(), 0);
                assert.equal(await video.locator('[data-embed-load]').isVisible(), true);
                console.log('YouTube activation and revocation OK at '+width+'px');
            }
            await context.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
