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
            assert.ok(metrics.content <= metrics.viewport, 'Login must not overflow');
            console.log('login viewport', width, JSON.stringify(metrics));
            await ctx.close();
        }
        if (live) {
            const ctx = await context();
            const page = await ctx.newPage();
            const pages = ['/', '/games', '/search', '/resources', '/developer', '/makers', '/awards', '/board', '/stats', '/tags', '/faq', '/login', '/games/2759'];
            const missing = ['/games/2147483647', '/developer/2147483647', '/maker/2147483647', '/resources/2147483647', '/news/2147483647', '/users/2147483647', '/board/thread/2147483647', '/tags/game/2147483647'];
            for (const path of [...pages, ...missing]) {
                const response = await page.goto(target + path, { waitUntil: 'domcontentloaded' });
                assert.equal(response.status(), pages.includes(path) ? 200 : 404, path);
                assert.ok(await page.locator('body').isVisible());
                assert.equal(response.headers()['x-robots-tag'], 'noindex, nofollow', path);
                assert.equal(await page.locator('head title').count(), 1, path);
                if (path === '/search') {
                    assert.equal(await page.locator('link[rel="canonical"],meta[property="og:url"]').count(), 0, path);
                    assert.equal(response.headers()['referrer-policy'], 'no-referrer', path);
                    assert.match(response.headers()['cache-control'], /no-store/, path);
                } else {
                    assert.equal(await page.locator('link[rel="canonical"]').getAttribute('href'), target + path, path);
                }
                const html = await page.content();
                assert.ok(!['stats.rmarchiv.de/', 'matomo.js', 'Stack trace', 'Whoops, looks like something went wrong'].some(value => html.includes(value)), path);
                console.log('live guest browser', path, response.status());
            }
            await ctx.close();
            for (const [locale, og] of [['de-DE', 'de_DE'], ['en-US', 'en_US'], ['es-ES', 'es_ES']]) {
                const langContext = await browser.newContext({ locale });
                await langContext.route('**/*', route => new URL(route.request().url()).origin === target ? route.continue() : route.abort());
                const langPage = await langContext.newPage();
                const response = await langPage.goto(target + '/login', { waitUntil: 'domcontentloaded' });
                assert.equal(response.status(), 200);
                assert.equal(await langPage.locator('html').getAttribute('lang'), locale.slice(0, 2));
                assert.equal(await langPage.locator('meta[property="og:locale"]').getAttribute('content'), og);
                console.log('live locale metadata', locale, og);
                await langContext.close();
            }
            return;
        }

        const f = fixture;
        const login = async (name, width = 1440) => {
            const ctx = await context(width);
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
        const go = async (account, path) => {
            const response = await account.page.goto(target + path, { waitUntil: 'domcontentloaded' });
            assert.equal(response.status(), 200, path);
        };
        const formAt = (account, path) => account.page.locator('form[action$="' + path + '"]');
        const clickForm = async (account, path, expected = 302) => {
            const form = formAt(account, path);
            assert.equal(await form.count(), 1, path);
            assert.equal(await form.getAttribute('method'), 'POST', path);
            assert.ok(await form.locator('input[name="_token"]').inputValue(), path);
            const details = form.locator('xpath=ancestor::details');
            if (await details.count()) await details.locator('summary').click();
            const [response] = await Promise.all([
                account.page.waitForResponse(r => r.url() === target + path && r.request().method() === 'POST'),
                account.page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                form.locator('button[type=submit]').click(),
            ]);
            assert.equal(response.status(), expected, path);
            console.log('browser form POST', path, expected);
        };
        const owner = await login('user');
        const ownerToken = await csrf(owner.page);
        await status(owner.ctx, paths.add, 405);
        await postAction(owner.ctx, paths.add, 419);
        await go(owner, '/games/' + f.game.game);
        await formAt(owner, paths.add).locator('xpath=ancestor::div[contains(@class,"btn-group")]').first().locator('button[data-bs-toggle="dropdown"]').click();
        await clickForm(owner, paths.add);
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
        await go(moderator, '/reports');
        await clickForm(moderator, paths.report);
        await clickForm(moderator, '/reports/open/' + f.report);
        await go(moderator, '/board/create');
        await clickForm(moderator, '/board/cat/' + f.cat + '/up');
        await clickForm(moderator, '/board/cat/' + f.cat + '/down');
        await go(moderator, '/board/thread/' + f.thread + '?page=1');
        await clickForm(moderator, '/board/thread/' + f.thread + '/switchclosestate/1');
        await clickForm(moderator, '/board/thread/' + f.thread + '/switchclosestate/0');
        await postAction(moderator.ctx, paths.file, 403, await csrf(moderator.page));
        await status(moderator.ctx, paths.admin, 403, { headers: { Accept: 'application/json' } });
        const admin = await login('admin');
        await status(admin.ctx, paths.admin, 200);
        await status(admin.ctx, paths.file, 405);
        await postAction(admin.ctx, paths.file, 419);
        await go(admin, '/games/' + f.forbidden.game + '/gamefiles');
        await clickForm(admin, paths.file);
        await go(admin, '/news/' + f.news);
        await clickForm(admin, '/news/' + f.news + '/approve/1');
        await clickForm(admin, '/news/' + f.news + '/approve/0');
        await go(admin, '/games/' + f.game.game + '/edit');
        await clickForm(admin, '/tags/delete/game/' + f.game.game + '/' + f.tag);
        assert.equal(await formAt(admin, '/tags/delete/game/' + f.game.game + '/' + f.tag).count(), 0);
        await clickForm(admin, '/games/' + f.game.game + '/credit/' + f.credit + '/delete');
        await go(admin, '/logo/admin');
        await clickForm(admin, '/logo/admin/delete/' + f.logo);
        const siteOwner = await login('owner');
        await status(siteOwner.ctx, paths.admin, 200);
        await go(siteOwner, '/users/perm/role/' + f.role);
        await clickForm(siteOwner, '/users/perm/role/' + f.role + '/remove/' + f.permission);
        const banned = await login('banned');
        await status(banned.ctx, paths.add, 405);
        await postAction(banned.ctx, paths.add, 419);
        await status(banned.ctx, paths.save + '/download', 403, { headers: { Accept: 'application/json' } });
        // Real HTTP backup service contract on synthetic file, not a live client.
        const machine=await login('backup');
        await go(machine,'/user_settings/backup');
        await Promise.all([machine.page.waitForNavigation(),machine.page.locator('[data-backup-rotate] button').click()]);
        const token=await machine.page.locator('[data-backup-token-once]').textContent();
        assert.ok(/^[a-f0-9]{64}$/.test(token));
        await machine.ctx.close();
        const backup = (headers, data, expected) => status(owner.ctx, '/tako/downlbla', expected, { method: 'POST', headers: { Accept: 'application/json', ...headers }, data });
        await backup({}, { id: f.game.file }, 403);
        await backup({ Authorization: 'Bearer wrong' }, { id: f.game.file }, 403);
        await backup({ Authorization: 'Bearer ' + token }, { id: f.game.file, filename: '../fixture' }, 422);
        const response = await backup({ Authorization: 'Bearer ' + token }, { id: f.game.file }, 200);
        assert.equal(await response.text(), 'browser-test-archive\n');
        await clickForm(owner, paths.remove);
        assert.equal((await owner.page.goto(target + paths.show)).status(), 200);
        assert.equal(await owner.page.locator('form[action$="' + paths.remove + '"]').count(), 0);
        await go(owner, '/lists/' + f.users.user);
        const modal = owner.page.locator('#modal-' + f.list);
        const trigger = owner.page.locator('button[data-bs-target="#modal-' + f.list + '"]');
        for (const width of sizes) {
            await owner.page.setViewportSize({width, height: 900});
            await trigger.click();
            const confirm = modal.locator('button[type=submit]');
            await confirm.waitFor({state:'visible'});
            const rect = await confirm.boundingBox();
            assert.ok(rect && rect.x >= 0 && rect.x + rect.width <= width + 1, 'List confirmation at '+width);
            await modal.locator('.modal-footer button[data-bs-dismiss="modal"]').click();
            await modal.waitFor({state:'hidden'});
            assert.equal(await trigger.count(), 1);
            console.log('list delete confirmation viewport', width);
        }
        await owner.page.setViewportSize({width:390, height:900});
        await trigger.click();
        await clickForm(owner, '/lists/delete/' + f.list);
        await owner.page.setViewportSize({width:1440, height:900});
        await go(owner, '/savegames/manager/game/' + f.game.file);
        await owner.page.locator('button[data-bs-target=".savegame-delete-' + f.save + '"]').click();
        await clickForm(owner, paths.save + '/delete');
        await status(owner.ctx, paths.save + '/download', 404, { headers: { Accept: 'application/json' } });
        await go(owner, '/user_settings');
        await clickForm(owner, '/user_settings/change/disable_widget_news/1');
        await clickForm(owner, '/user_settings/change/disable_widget_news/0');
        const logout = owner.page.locator('form[action$="/logout"]').first();
        await owner.page.locator('#rm-account-menu > summary').click();
        const [logoutResponse] = await Promise.all([
            owner.page.waitForResponse(r => r.url() === target + '/logout' && r.request().method() === 'POST'),
            owner.page.waitForNavigation({waitUntil:'domcontentloaded'}),
            logout.locator('button[type=submit]').click(),
        ]);
        assert.equal(logoutResponse.status(), 302);
        console.log('browser form POST /logout 302');
        await status(owner.ctx, '/user_settings', 302);
        console.log('isolated role/browser and backup HTTP contract passed');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });

async function ctxClose(ctx) { await ctx.close(); }
