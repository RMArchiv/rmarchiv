// The field-aware ranking journey is independent of the shared browser fixtures.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');

if (process.env.GITHUB_ACTIONS !== 'true' || process.env.RMARCHIV_TEST_ISOLATED !== '1') {
    throw new Error('Only disposable CI may run this browser fixture.');
}
const origin='https://dev.rmarchiv.de:8443';

(async()=>{
    const browser=await chromium.launch({
        headless:true,
        args:['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server'],
    });
    try {
        const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:900}});
        await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        const page=await context.newPage();
        // Keep the original ordinary-member context, on the same isolated HTTPS application.
        assert.equal((await page.goto(origin+'/user_settings')).status(),200);
        assert.equal(page.url(),origin+'/login');
        await page.locator('#email').fill('ci-browser-session@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([
            page.waitForURL(origin+'/user_settings'),
            page.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        await page.goto(origin+'/search/relevance/asc/Zentralwoklen',{waitUntil:'domcontentloaded'});
        assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
        const rankRows=page.locator('[data-catalog-game]');
        assert.equal(await rankRows.count(),2);
        assert.ok((await rankRows.nth(0).innerText()).includes('Zentralwolken'));
        assert.ok((await rankRows.nth(1).innerText()).includes('Synthetic Public Game'));
        const rankedIds=await rankRows.evaluateAll(es=>es.map(e=>Number(e.dataset.catalogGame)));
        const rankedInput=page.locator('#rm-page-term');
        await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
        await rankedInput.focus();
        await rankedInput.fill('');
        const [rankResponse]=await Promise.all([
            page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')==='Zentralwoklen'),
            rankedInput.fill('Zentralwoklen')
        ]);
        assert.equal(rankResponse.status(),200);
        assert.deepEqual((await rankResponse.json()).map(x=>Number(x.id)),rankedIds);
        await page.locator('#rm-page-results [role=option]').nth(1).waitFor();
        assert.equal(await page.locator('#rm-page-results [role=option] > span').first().innerText(),'Zentralwolken');
        await rankedInput.press('ArrowDown');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),rankedInput.press('Enter')]);
        assert.equal(new URL(page.url()).pathname,'/games/'+rankedIds[0]);
        console.log('Isolated field-aware fuzzy relevance and ordered suggestions passed.');
    } finally {await browser.close();}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
