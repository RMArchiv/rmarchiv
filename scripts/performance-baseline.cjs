// Read-only guest benchmark. Never targets production, authenticated sessions or downloads.
const https = require('node:https');
const { performance } = require('node:perf_hooks');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
const routes = ['/', '/games', '/games?tag_q=RPG&include_subtags=1', '/games?letter=A&year_from=2000&year_to=2026&file_available=1&min_rating=0', '/search/title/asc/Mond', '/developer', '/makers', '/resources',
    '/awards', '/board', '/board/cat/1', '/stats', '/faq', '/tags', '/login', '/games/2759', '/games/999999999'];
const expected = path => path === '/games/999999999' ? 404 : 200;
const quantile = (values, q) => [...values].sort((a, b) => a - b)[Math.ceil(values.length * q) - 1];
const round = value => Math.round(value * 10) / 10;
const summary = values => ({ p50: round(quantile(values, .5)), p95: round(quantile(values, .95)) });
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
function request(path) {
    return new Promise((resolve, reject) => {
        const start = performance.now();
        const req = https.get(origin + path, { agent: false, headers: {
            'Accept-Encoding': 'identity', 'Accept-Language': 'de', 'User-Agent': 'RMArchiv DEV baseline',
        }}, res => {
            const ttfb = performance.now() - start;
            let bytes = 0;
            res.on('data', chunk => { bytes += chunk.length; });
            res.on('end', () => resolve({ status: res.statusCode, ms: performance.now() - start, ttfb, bytes }));
            res.on('error', reject);
        });
        req.setTimeout(15000, () => req.destroy(new Error('HTTP timeout')));
        req.on('error', reject);
    });
}
async function http(paths) {
    for (const path of paths) {
        const first = await request(path);
        assert.equal(first.status, expected(path), path);
        const samples = [];
        for (let i = 0; i < 10; i++) {
            await pause(125);
            const result = await request(path);
            assert.equal(result.status, expected(path), path);
            samples.push(result);
        }
        console.log(JSON.stringify({ kind: 'http', path, status: first.status, n: samples.length,
            first_ms: round(first.ms), total_ms: summary(samples.map(x => x.ms)),
            ttfb_ms: summary(samples.map(x => x.ttfb)), html_bytes: summary(samples.map(x => x.bytes)) }));
    }
}
async function browser(paths, profile) {
    const { chromium } = require('playwright');
    const mobile = profile === 'mobile';
    const instance = await chromium.launch({ headless: true });
    try {
        for (const path of paths) {
            for (let i = 0; i < 2; i++) {
                const context = await instance.newContext({ viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 },
                    isMobile: mobile, hasTouch: mobile, deviceScaleFactor: mobile ? 2 : 1, locale: 'de-DE',
                    serviceWorkers: 'block' });
                try {
                    // Routing intentionally disables the browser HTTP cache and blocks third parties.
                    await context.route('**/*', route =>
                        new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
                    const page = await context.newPage();
                    const cdp = await context.newCDPSession(page);
                    if (mobile) {
                        await cdp.send('Network.enable');
                        await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 80,
                            downloadThroughput: 10 * 1024 * 1024 / 8, uploadThroughput: 2 * 1024 * 1024 / 8 });
                        await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
                    }
                    await page.addInitScript(() => {
                        window.rmPerf = { lcp: null, cls: 0 };
                        new PerformanceObserver(list => {
                            for (const entry of list.getEntries()) window.rmPerf.lcp = entry.startTime;
                        }).observe({ type: 'largest-contentful-paint', buffered: true });
                        let last = 0, start = 0, windowScore = 0;
                        new PerformanceObserver(list => {
                            for (const entry of list.getEntries()) {
                                if (entry.hadRecentInput) continue;
                                if (entry.startTime - last > 1000 || entry.startTime - start > 5000) {
                                    start = entry.startTime; windowScore = 0;
                                }
                                last = entry.startTime; windowScore += entry.value;
                                window.rmPerf.cls = Math.max(window.rmPerf.cls, windowScore);
                            }
                        }).observe({ type: 'layout-shift', buffered: true });
                    });
                    const response = await page.goto(origin + path, { waitUntil: 'load', timeout: 30000 });
                    assert.equal(response.status(), expected(path), path);
                    await page.waitForTimeout(1000);
                    const metrics = await page.evaluate(() => {
                        const nav = performance.getEntriesByType('navigation')[0];
                        const resources = performance.getEntriesByType('resource').filter(r => new URL(r.name).origin === location.origin);
                        const images = resources.filter(r => ['img', 'image'].includes(r.initiatorType));
                        return { lcp_ms: window.rmPerf.lcp, cls: window.rmPerf.cls, load_ms: nav.loadEventEnd,
                            resource_count: resources.length, transfer_bytes: nav.transferSize + resources.reduce((s, r) => s + r.transferSize, 0),
                            image_encoded_bytes: images.reduce((s, r) => s + r.encodedBodySize, 0),
                            image_count: images.length, horizontal_overflow_px: Math.max(0, document.documentElement.scrollWidth - innerWidth) };
                    });
                    console.log(JSON.stringify({ kind: 'browser', profile, path, sample: i + 1, ...metrics }));
                } finally { await context.close(); }
            }
        }
    } finally { await instance.close(); }
}
(async () => {
    const [mode = 'http', ...args] = process.argv.slice(2);
    assert.ok(['http', 'desktop', 'mobile'].includes(mode));
    const paths = args.length ? args : routes;
    assert.ok(paths.every(path => routes.includes(path)), 'Only fixed DEV guest routes are allowed');
    if (mode === 'http') await http(paths);
    else await browser(paths, mode);
})().catch(error => { console.error(error.message); process.exitCode = 1; });
