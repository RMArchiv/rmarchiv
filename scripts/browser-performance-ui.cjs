// Guest-only DEV UI checks. No external traffic or mutations.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
const widths = [320, 390, 768, 1024, 1440];

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        for (const width of widths) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, locale: 'de-DE',
                serviceWorkers: 'block' });
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            try {
                const page = await context.newPage();
                await page.addInitScript(() => {
                    window.rmInteractions = [];
                    if (PerformanceObserver.supportedEntryTypes.includes('event')) {
                        new PerformanceObserver(list => {
                            for (const event of list.getEntries()) if (event.interactionId) {
                                window.rmInteractions.push({ id: event.interactionId, duration: event.duration });
                            }
                        }).observe({ type: 'event', buffered: true, durationThreshold: 16 });
                    }
                });
                async function visit(path) {
                    const response = await page.goto(origin + path, { waitUntil: 'load', timeout: 30000 });
                    assert.equal(response.status(), 200, path);
                    await page.waitForTimeout(250);
                    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
                    if (overflow > 1) {
                        const offenders = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el => el.getBoundingClientRect().right > innerWidth + 1).slice(0, 20).map(el => ({ tag: el.tagName, id: el.id, class: typeof el.className === 'string' ? el.className : '', width: Math.round(el.getBoundingClientRect().width) })));
                        console.error(JSON.stringify({path, width, overflow, offenders}));
                    }
                    assert.ok(overflow <= 1, path + ' overflow ' + overflow);
                    const logo = await page.locator('.rm-header-logo').count();
                    if (logo) assert.equal(Math.round((await page.locator('.rm-header-logo').boundingBox()).height), width<576?48:56);
                }
                async function interaction(name) {
                    await page.waitForTimeout(150);
                    const entries = await page.evaluate(() => window.rmInteractions);
                    return { name, observed_ms: entries.length ? Math.max(...entries.map(e => e.duration)) : null };
                }
                await visit('/games');
                const options = await page.locator('#maker-select option').evaluateAll(nodes =>
                    nodes.map(node => node.value).filter(Boolean));
                assert.ok(options.length);
                assert.ok(await page.locator('#tag-select option').count() > 1);
                const thumb = page.locator('.rm-list-preview').first();
                await thumb.scrollIntoViewIfNeeded();
                await thumb.evaluate(img => img.decode());
                const image = await thumb.evaluate(img => ({ width: img.naturalWidth, height: img.naturalHeight,
                    boxWidth: img.getBoundingClientRect().width, boxHeight: img.getBoundingClientRect().height }));
                assert.ok(image.width <= 240 && image.height <= 240 && image.width > 0);
                assert.equal(Math.round(image.boxWidth), width<576?76:100);
                assert.equal(Math.round(image.boxHeight), width<576?57:75);
                // Open native dropdown and select a valid maker via keyboard; no form mutation.
                const drawer = page.locator('[data-catalog-filter-drawer]');
                if (await drawer.getAttribute('open') === null) await drawer.locator(':scope > summary').click();
                await page.locator('#maker-select').focus();
                await page.keyboard.press('ArrowDown');
                await page.keyboard.press('Enter');
                await page.locator('#maker-select').selectOption(options[0]);
                const filterTiming = await interaction('maker-select');
                assert.equal(await page.locator('#maker-select').inputValue(), options[0]);
                await Promise.all([
                    page.waitForURL(url => url.searchParams.get('maker') === options[0]),
                    drawer.locator('[data-catalog-apply]').click(),
                ]);
                assert.equal(await page.locator('#maker-select').inputValue(), options[0]);
                await visit('/tags');
                const tags = await page.locator('.list-group-item a[href*="/tags/game/"]').count();
                assert.ok(tags > 0);
                await visit('/stats');
                await page.waitForFunction(() => ['releasePerYear','releasePerYearKelven','releasesPerMaker','makerTimeline']
                    .every(id => window.Chart?.getChart?.(id)));
                const charts = await page.locator('.rm-chart-frame canvas').evaluateAll(nodes =>
                    nodes.map(canvas => ({ width: canvas.clientWidth, height: canvas.clientHeight })));
                assert.equal(charts.length, 4);
                assert.ok(charts.every(chart => chart.width > 0 && chart.height >= 200));
                await visit('/games/2759');
                const active = page.locator('#screenshot-carousel-fade .carousel-item.active img.rm-feature-preview').first();
                assert.ok(await active.count());
                await active.scrollIntoViewIfNeeded();
                await active.evaluate(img => img.decode());
                const main = await active.evaluate(img => ({ width: img.naturalWidth, height: img.naturalHeight }));
                assert.ok(main.width <= 960 && main.height <= 960 && main.width > 0);
                const second = page.locator('#screenshot-carousel-fade button[data-bs-slide-to="1"]');
                let galleryTiming = null;
                if (await second.count()) {
                    await second.click();
                    await page.waitForFunction(() => document.querySelectorAll('#screenshot-carousel-fade .carousel-item')[1]?.classList.contains('active'));
                    galleryTiming = await interaction('gallery-thumbnail');
                }
                assert.ok(await page.locator('a[href*="/screenshot/show/1/1"]').count());
                console.log(JSON.stringify({ width, tags, charts: charts.length, listPreview: image,
                    mainPreview: main, interactionSamples: [filterTiming, galleryTiming].filter(Boolean) }));
            } finally { await context.close(); }
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
