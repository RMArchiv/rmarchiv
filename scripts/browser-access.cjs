const { chromium } = require('playwright');
const assert = require('node:assert/strict');

const target = process.argv[2];
const live = target === 'https://dev.rmarchiv.de';
const isolated = target === 'http://rmarchiv-test-web:8000';
if (!live && !isolated) throw new Error('Only Dev or the isolated test server is permitted.');
const fixture = isolated ? JSON.parse(process.argv[3]) : null;
const sizes = [320, 390, 768, 1024, 1440];

(async () => {
    const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
    try {
        const context = async (width = 1440) => {
            const ctx = await browser.newContext({ viewport: { width, height: 900 }, acceptDownloads: true });
            await ctx.route('**/*', route => {
                const url = new URL(route.request().url());
                return url.origin === target ? route.continue() : route.abort();
            });
            return ctx;
        };
        const status = async (ctx, path, expected, options = {}) => {
            const response = await ctx.request.fetch(target + path, { maxRedirects: 0, ...options });
            assert.equal(response.status(), expected, path);
            return response;
        };
        for (const width of sizes) {
            const ctx = await context(width);
            const page = await ctx.newPage();
            const res = await page.goto(target + '/login', { waitUntil: 'domcontentloaded' });
            assert.equal(res.status(), 200);
            await page.locator('#email').waitFor({ state: 'visible' });
            await page.locator('#password').waitFor({ state: 'visible' });
            const metrics = await page.evaluate(() => ({
                viewport: innerWidth, content: document.documentElement.scrollWidth,
                formVisible: document.querySelector('#email').getBoundingClientRect().width > 0
            }));
            assert.ok(metrics.formVisible);
            console.log('login viewport', width, JSON.stringify(metrics));
            await ctx.close();
        }
        if (live) {
            const ctx = await context();
            const page = await ctx.newPage();
            for (const path of ['/', '/games/2759', '/resources', '/board', '/faq']) {
                const response = await page.goto(target + path, { waitUntil: 'domcontentloaded' });
                assert.equal(response.status(), 200, path);
                assert.ok(await page.locator('body').isVisible());
                console.log('live guest browser', path, response.status());
            }
            await ctx.close();
            return;
        }

        const f = fixture;
        const login = async (name) => {
            const ctx = await context();
            const page = await ctx.newPage();
            await page.goto(target + '/login', { waitUntil: 'domcontentloaded' });
            await page.locator('#email').fill('browser-' + name + '@example.invalid');
            await page.locator('#password').fill('fixture-password-not-for-deployment');
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                page.locator('form[action$="/login"] button[type=submit]').click()
            ]);
            assert.equal(new URL(page.url()).pathname, '/', 'login ' + name);
            console.log('real browser login', name);
            return { ctx, page };
        };
        const paths = {
            add: '/lists/' + f.list + '/add_game/' + f.game.game,
            show: '/lists/' + f.users.user + '/show/' + f.list,
            remove: '/lists/' + f.list + '/delete/game/' + f.game.game,
            report: '/reports/close/' + f.report,
            save: '/savegames/manager/save/' + f.save,
            file: '/games/restoregamefile/' + f.forbidden.file,
            admin: '/users/perm/user'
        };
        const postAction = async (ctx, path, expected, csrf) => status(ctx, path, expected, {
            method: 'POST', headers: { Accept: 'application/json', ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}) },
        });
        const csrf = async page => page.locator('input[name="_token"]').first().inputValue();
        const guest = await context();
        await status(guest, paths.add, 405);
        await postAction(guest, paths.add, 419);
        await status(guest, paths.save + '/download', 401, { headers: { Accept: 'application/json' } });
        await status(guest, paths.admin, 403, { headers: { Accept: 'application/json' } });
        await ctxClose(guest);
        const owner = await login('user');
        const ownerToken = await csrf(owner.page);
        await status(owner.ctx, paths.add, 405);
        await postAction(owner.ctx, paths.add, 419);
        await postAction(owner.ctx, paths.add, 302, ownerToken);
        const ownerPage = await owner.page.goto(target + paths.show, { waitUntil: 'domcontentloaded' });
        assert.equal(ownerPage.status(), 200);
        assert.equal(await owner.page.locator('form[action$="' + paths.remove + '"]').count(), 1);
        await status(owner.ctx, paths.save + '/download', 200).then(async response => {
            assert.equal(await response.text(), 'synthetic-save-data');
        });
        await postAction(owner.ctx, paths.report, 403, ownerToken);
        await postAction(owner.ctx, paths.file, 403, ownerToken);
        await status(owner.ctx, paths.admin, 403, { headers: { Accept: 'application/json' } });
        const other = await login('other');
        const otherToken = await csrf(other.page);
        await postAction(other.ctx, paths.add, 403, otherToken);
        await postAction(other.ctx, paths.remove, 403, otherToken);
        await status(other.ctx, paths.save + '/download', 404, { headers: { Accept: 'application/json' } });
        await status(other.ctx, paths.save + '/delete', 405);
        await postAction(other.ctx, paths.save + '/delete', 419);
        await postAction(other.ctx, paths.save + '/delete', 404, otherToken);
        await postAction(other.ctx, paths.report, 403, otherToken);
        assert.equal((await other.page.goto(target + paths.show)).status(), 200);
        assert.equal(await other.page.locator('form[action$="' + paths.remove + '"]').count(), 0);
        await status(other.ctx, '/lists/' + f.users.other + '/show/' + f.list, 404, { headers: { Accept: 'application/json' } });
        const moderator = await login('moderator');
        await status(moderator.ctx, paths.report, 405);
        await postAction(moderator.ctx, paths.report, 419);
        await postAction(moderator.ctx, paths.report, 302, await csrf(moderator.page));
        await postAction(moderator.ctx, paths.file, 403, await csrf(moderator.page));
        await status(moderator.ctx, paths.admin, 403, { headers: { Accept: 'application/json' } });
        const admin = await login('admin');
        await status(admin.ctx, paths.admin, 200);
        await status(admin.ctx, paths.file, 405);
        await postAction(admin.ctx, paths.file, 419);
        await postAction(admin.ctx, paths.file, 302, await csrf(admin.page));
        const siteOwner = await login('owner');
        await status(siteOwner.ctx, paths.admin, 200);
        const banned = await login('banned');
        await status(banned.ctx, paths.add, 405);
        await postAction(banned.ctx, paths.add, 419);
        await status(banned.ctx, paths.save + '/download', 403, { headers: { Accept: 'application/json' } });
        // Real HTTP backup service contract on synthetic file, not a live client.
        const token = 'isolated-browser-backup-fixture-token-not-for-deployment';
        const backup = (headers, data, expected) => status(owner.ctx, '/tako/downlbla', expected, { method: 'POST', headers: { Accept: 'application/json', ...headers }, data });
        await backup({}, { id: f.game.file }, 403);
        await backup({ Authorization: 'Bearer wrong' }, { id: f.game.file }, 403);
        await backup({ Authorization: 'Bearer ' + token }, { id: f.game.file, filename: '../fixture' }, 422);
        const response = await backup({ Authorization: 'Bearer ' + token }, { id: f.game.file }, 200);
        assert.equal(await response.text(), 'browser-test-archive\n');
        const removeForm = owner.page.locator('form[action$="' + paths.remove + '"]');
        await Promise.all([owner.page.waitForNavigation({ waitUntil: 'domcontentloaded' }), removeForm.locator('button[type=submit]').click()]);
        assert.equal((await owner.page.goto(target + paths.show)).status(), 200);
        assert.equal(await owner.page.locator('form[action$="' + paths.remove + '"]').count(), 0);
        console.log('isolated role/browser and backup HTTP contract passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });

async function ctxClose(ctx) { await ctx.close(); }
