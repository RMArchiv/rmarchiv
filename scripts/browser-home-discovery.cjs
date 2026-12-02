// Read-only guest verification on the DEV origin. No real accounts or external requests.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
(async () => {
    const browser = await chromium.launch({headless: true});
    try {
        for (const width of [320, 390, 768, 1024, 1440]) {
            const context = await browser.newContext({viewport:{width,height:900},locale:'de-DE',reducedMotion:'reduce',serviceWorkers:'block'});
            await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            try {
                const page = await context.newPage();
                const failed = [];
                page.on('response', r => { if (r.url().includes('/screenshot/preview/') && r.status() >= 400) failed.push(r.status()); });
                const response = await page.goto(origin+'/', {waitUntil:'load',timeout:30000});
                assert.equal(response.status(),200);
                await page.locator('.rm-nav-ready').waitFor();
                if (await page.locator('#cookies .cookies-close').isVisible()) await page.locator('#cookies .cookies-close').click();
                for (const theme of ['classic', 'modern']) {
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    await page.locator('#rm-home-title').scrollIntoViewIfNeeded();
                    const metrics = await page.evaluate(() => ({
                        overflow: document.documentElement.scrollWidth - innerWidth,
                        hero: document.querySelector('#rm-home-title').getBoundingClientRect().width,
                        cards: document.querySelectorAll('.rm-home-game-card').length,
                        news: [...document.querySelectorAll('.rm-home-news-card')].map(e=>({height:e.getBoundingClientRect().height,excerpt:e.querySelector('p')?.textContent.length||0,link:!!e.querySelector('a[href]')})),
                        pageHeight: document.documentElement.scrollHeight,
                        headerAlignment: (()=>{const nav=document.querySelector('.rm-nav-shell').getBoundingClientRect(),hero=document.querySelector('.rm-landing-hero').getBoundingClientRect();return Math.max(Math.abs(nav.left-hero.left),Math.abs(nav.right-hero.right));})(),
                        ctaColors: (()=>{const s=getComputedStyle(document.querySelector('.rm-landing-primary'));return [s.color,s.backgroundColor];})(),
                        layoutColumns: getComputedStyle(document.querySelector('.rm-landing')).gridTemplateColumns.split(' ').length,
                        order: !!(document.querySelector('.rm-home-discovery').compareDocumentPosition(document.querySelector('.rm-home-community')) & Node.DOCUMENT_POSITION_FOLLOWING),
                        ids: [...document.querySelectorAll('.rm-landing [id]')].map(e=>e.id)
                    }));
                    assert.ok(metrics.overflow <= 1, JSON.stringify({width,theme,metrics}));
                    assert.ok(metrics.hero > 0 && metrics.cards > 0 && metrics.order);
                    assert.equal(metrics.layoutColumns,1);
                    assert.ok(metrics.headerAlignment<=1,JSON.stringify(metrics));
                    assert.notEqual(metrics.ctaColors[0], metrics.ctaColors[1],JSON.stringify(metrics.ctaColors));
                    assert.ok(metrics.news.length<=3 && metrics.news.every(n=>n.excerpt<=181 && n.link),JSON.stringify(metrics.news));
                    assert.ok(metrics.cards<=5);
                    if(width===1440) assert.ok(metrics.pageHeight<3000,JSON.stringify(metrics));
                    if(width>=1024) assert.ok(metrics.news.every(n=>n.height<=330),JSON.stringify(metrics.news));
                    assert.equal(new Set(metrics.ids).size, metrics.ids.length);
                    const history = page.locator('section[aria-labelledby="rm-home-history"]');
                    if(await history.count()){
                        assert.equal(await history.locator('time[datetime]').count(),1);
                        assert.match(await history.locator('time').getAttribute('datetime'),/^\d{4}-\d{2}-\d{2}$/);
                        assert.ok(await history.locator('.rm-landing-row-link').getAttribute('href'));
                    }
                    const card = page.locator('.rm-home-game-link').first();
                    assert.ok(await card.getAttribute('href'));
                    await card.focus();
                    assert.ok(await card.evaluate(e=>document.activeElement===e));
                    await page.locator('.rm-home-actions a[href="#rm-global-term"]').click();
                    assert.ok(await page.locator('#rm-global-term').evaluate(e=>e===document.activeElement));
                    assert.equal(failed.length,0,JSON.stringify(failed));
                    console.log(JSON.stringify({width,theme,cards:metrics.cards,news:metrics.news.length,maxNewsHeight:Math.max(0,...metrics.news.map(n=>n.height)),pageHeight:metrics.pageHeight,overflow:metrics.overflow,history:await history.count(),historyHeading:await history.count()?await history.locator('h2').textContent():null}));
                }
            } finally { await context.close(); }
        }
        for(const [locale,heading] of [['de-DE','Die Welt der RPG-Maker-Spiele.'],['en-US','The world of RPG Maker games.'],['es-ES','El mundo de los juegos de RPG Maker.']]){
            const context=await browser.newContext({locale,viewport:{width:390,height:900},serviceWorkers:'block'});
            await context.route('**/*', route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
            try { const page=await context.newPage(); await page.goto(origin+'/'); assert.equal(await page.locator('#rm-home-title').textContent(),heading); console.log('locale',locale); }
            finally { await context.close(); }
        }
    } finally { await browser.close(); }
})().catch(error=>{console.error(error.message);process.exitCode=1;});
