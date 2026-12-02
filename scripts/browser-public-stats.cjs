const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const origin = 'https://dev.rmarchiv.de';
    const browser = await chromium.launch({ headless: true });
    try {
        for (const width of [320, 390, 768, 1024, 1440]) {
            const context = await browser.newContext({ viewport: { width, height: 900 } });
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            const page = await context.newPage();
            assert.equal((await page.goto(origin + '/stats', { waitUntil: 'load' })).status(), 200);
            const ids = ['releasePerYear', 'releasePerYearKelven', 'releasesPerMaker', 'makerTimeline'];
            await page.waitForFunction(ids => ids.every(id => window.Chart?.getChart(id)), ids);
            for (const id of ids) {
                const bounds = await page.locator('#' + id).boundingBox();
                assert.ok(bounds && bounds.width > 0 && bounds.x >= -1 && bounds.x + bounds.width <= width + 1, id + ' overflow');
                const valid = await page.evaluate(id => {
                    const chart = window.Chart.getChart(id);
                    return chart.data.datasets.every(dataset => dataset.data.length === chart.data.labels.length);
                }, id);
                assert.ok(valid, id + ' mismatched labels and data');
            }
            console.log('Four public statistics charts rendered at ' + width + 'px');
            await context.close();
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
