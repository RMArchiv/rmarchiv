// Read-only browser acceptance against the isolated QA clone. Requires Playwright.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');

const origin = process.env.RMARCHIV_QA_ORIGIN || 'http://rmarchiv-test-app:8000';
const gameId = Number(process.env.RMARCHIV_QA_GAME_ID);
assert.ok(Number.isSafeInteger(gameId) && gameId > 0, 'Fixture game ID is required');
const marker = 'RMARCHIV QA SYNTHETIC CREDIT FALLBACK 849';
const labels = {
  de: ['Mitwirkende Person unbekannt', 'Art der Mitwirkung unbekannt'],
  en: ['Unknown contributor', 'Unknown contribution type'],
  es: ['Colaborador desconocido', 'Tipo de colaboración desconocido'],
};

(async () => {
  const browser = await chromium.launch({ headless: true });
  let layouts = 0;
  try {
    for (const locale of ['de', 'en', 'es']) {
      const context = await browser.newContext({
        locale: { de: 'de-DE', en: 'en-US', es: 'es-ES' }[locale],
        extraHTTPHeaders: { 'Accept-Language': locale },
        serviceWorkers: 'block',
        viewport: { width: 1440, height: 900 },
      });
      try {
        await context.route('**/*', route => {
          const url = new URL(route.request().url());
          if (url.origin === origin && ['GET', 'HEAD'].includes(route.request().method())) return route.continue();
          return route.abort();
        });
        const page = await context.newPage();
        page.setDefaultTimeout(15000);
        for (const theme of ['classic', 'modern']) {
          const response = await page.goto(origin + '/games/' + gameId, { waitUntil: 'domcontentloaded' });
          assert.equal(response.status(), 200);
          assert.equal(await page.locator('html').getAttribute('lang'), locale);
          assert.ok((await page.locator('body').innerText()).includes(marker));
          const credits = page.locator('[data-context-credit]');
          assert.equal(await credits.count(), 2);
          const unknownContributor = page.locator('[data-context-credit] [data-context-credit-unknown]');
          const unknownType = page.getByText(labels[locale][1], { exact: true });
          assert.equal(await unknownContributor.count(), 1);
          assert.equal(await unknownType.count(), 1);
          const orphanRow = page.locator('[data-context-credit]').filter({ has: unknownContributor });
          assert.equal(await orphanRow.locator('a,img').count(), 0);
          assert.equal(await page.locator('body').getByText('2147483000', { exact: false }).count(), 0);
          const themeSelect = page.locator('#rm-theme-footer');
          assert.equal(await themeSelect.count(), 1);
          await themeSelect.waitFor({ state: 'visible' });
          await themeSelect.selectOption(theme);
          await page.waitForFunction(value => document.documentElement.dataset.rmTheme === value, theme);
          assert.ok(await credits.first().isVisible());
          layouts++;
        }
      } finally {
        await context.close();
      }
    }
    console.log(JSON.stringify({ layouts, locales: 3, themes: 2, fixture: 'synthetic-only', contentWrites: 0, externalRequests: 0 }));
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error('QA credit fallback browser acceptance failed:', error.message);
  process.exitCode = 1;
});
