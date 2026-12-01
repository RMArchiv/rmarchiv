const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');

const target = process.argv[2];
if (target !== 'http://rmarchiv-test-web:8000') throw new Error('Isolated test server required.');
const fixture = JSON.parse(process.argv[3]);

(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    try {
        const ctx = await browser.newContext({ acceptDownloads: true });
        await ctx.route('**/*', route => new URL(route.request().url()).origin === target ? route.continue() : route.abort());
        const page = await ctx.newPage();
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            assert.equal((await page.goto(target + '/resources/gfx/charset/' + fixture.resources.image)).status(), 200);
            const image = page.locator('img[src$="/storage/resources/browser-fixture.png"]');
            await image.waitFor({state: 'visible'});
            await page.waitForFunction(() => document.querySelector('img[src$="/storage/resources/browser-fixture.png"]').naturalWidth === 16);
            const bounds = await image.boundingBox();
            assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width + 1);
            console.log('resource image viewport', width);
        }
        assert.equal((await page.goto(target + '/resources/gfx/charset/' + fixture.resources.archive)).status(), 200);
        assert.equal(await page.locator('img[src$="/storage/resources/browser-fixture.zip"]').count(), 0);
        const [download] = await Promise.all([
            page.waitForEvent('download'),
            page.locator('a[download][href$="/storage/resources/browser-fixture.zip"]').click(),
        ]);
        assert.equal(download.suggestedFilename(), 'browser-fixture.zip');
        assert.equal(await fs.readFile(await download.path(), 'utf8'), 'synthetic resource archive\n');
        assert.equal((await ctx.request.get(target + '/storage/games/browser-fixture.zip')).status(), 404);
        await page.goto(target + '/login');
        await page.locator('#email').fill('browser-user@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([page.waitForNavigation(), page.locator('form[action$="/login"] button[type=submit]').click()]);
        const token = await page.locator('input[name="_token"]').first().inputValue();
        const png = await (await ctx.request.get(target + '/storage/resources/browser-fixture.png')).body();
        const uploaded = await ctx.request.post(target + '/attachment/upload', {
            headers: {Accept:'application/json', 'X-CSRF-TOKEN':token},
            multipart: {upload:{name:'browser-attachment.png', mimeType:'image/png', buffer:png}},
        });
        assert.equal(uploaded.status(), 200);
        const {url, success} = await uploaded.json();
        assert.equal(success, 1);
        assert.equal(new URL(url).origin, target);
        const guest = await browser.newContext();
        const attachment = await guest.request.get(url);
        assert.equal(attachment.status(), 200);
        assert.equal(attachment.headers()['content-type'], 'image/png');
        assert.equal(attachment.headers()['cache-control'], 'no-store, private');
        assert.deepEqual(await attachment.body(), png);
        await guest.close();
        await ctx.close();
        console.log('resource preview, actual browser download and attachment HTTP upload/read passed');
    } finally { await browser.close(); }
})().catch(err => { console.error(err); process.exitCode = 1; });
