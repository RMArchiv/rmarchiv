const { chromium } = require('playwright');
const assert = require('node:assert/strict');

const target = process.argv[2];
if (target !== 'http://rmarchiv-test-web:8000') throw new Error('Isolated test server required.');
const fixture = JSON.parse(process.argv[3]);

(async () => {
    const browser = await chromium.launch({headless:true,args:['--no-sandbox']});
    try {
        const ctx = await browser.newContext({viewport:{width:1024,height:900}});
        await ctx.route('**/*', route => new URL(route.request().url()).origin === target ? route.continue() : route.abort());
        const page = await ctx.newPage();
        await page.goto(target+'/login');
        await page.locator('#email').fill('browser-user@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([page.waitForNavigation(),page.locator('form[action$="/login"] button[type=submit]').click()]);
        const file = fixture.mv.file;
        const path = '/playermv/'+file+'/play';
        assert.equal((await page.goto(target+path)).status(),200);
        const frameElement = page.locator('#mv-frame');
        assert.equal(await frameElement.getAttribute('sandbox'),'allow-scripts');
        const frame = page.frameLocator('#mv-frame');
        const state = frame.locator('#fixture-state');
        await state.waitFor({state:'visible'});
        await state.filter({hasText:'synthetic'}).waitFor({timeout:15000});
        const data = JSON.parse(await state.textContent());
        assert.deepEqual(data,{checks:{parent:'blocked',cookie:'blocked',storage:'blocked',network:'blocked'},asset:{value:'synthetic'}});
        assert.equal(await page.locator('#fixture-state').count(),0);
        assert.equal(await state.evaluate(node=>getComputedStyle(node).color),'rgb(0, 100, 0)');
        assert.equal(await frame.locator('#fixture-save').textContent(),'empty');
        const [save] = await Promise.all([
            page.waitForResponse(r=>r.url()===target+'/mv-player/'+file+'/saves/2' && r.request().method()==='POST'),
            frame.locator('#fixture-save-button').click(),
        ]);
        assert.equal(save.status(),200);
        const saves = await (await ctx.request.get(target+'/savegames/'+file)).json();
        assert.equal(JSON.parse(saves[2]).save,Buffer.from('{"fixture":"new save"}').toString('base64'));
        await page.reload();
        await frame.locator('#fixture-save').filter({hasText:'new save'}).waitFor({timeout:15000});
        const runtime = await frameElement.getAttribute('src');
        assert.equal((await ctx.request.get(runtime)).status(),200);
        const logout = await page.locator('form[action$="/logout"] input[name="_token"]').first().inputValue();
        assert.equal((await ctx.request.post(target+'/logout',{form:{_token:logout},maxRedirects:0})).status(),302);
        assert.equal((await ctx.request.get(runtime)).status(),404);
        console.log('MV sandbox, scoped asset fetch, save bridge, reload persistence and logout revocation passed');
        await ctx.close();
    } finally { await browser.close(); }
})().catch(err=>{console.error(err.message); process.exitCode=1;});
