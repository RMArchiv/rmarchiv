const { chromium } = require('playwright');
const assert = require('node:assert/strict');

if (process.env.GITHUB_ACTIONS !== 'true' || process.env.RMARCHIV_TEST_ISOLATED !== '1') {
    throw new Error('Only disposable CI may run this browser fixture.');
}
const origin = 'https://dev.rmarchiv.de:8443';
const sessionName = '__Host-rmarchiv-dev-session';

(async () => {
    const browser = await chromium.launch({
        headless: true,
        args: ['--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost', '--no-proxy-server'],
    });
    try {
        const newContext = async () => {
            const context = await browser.newContext({ ignoreHTTPSErrors: true });
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            return context;
        };
        const context = await newContext();
        const page = await context.newPage();
        const response = await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        assert.equal(response.status(), 200);
        assert.equal(response.headers()['x-rmarchiv-test-proxy'], 'loopback-only');
        assert.equal(page.url(), origin + '/login');
        const guestCookie = (await context.cookies()).find(c => c.name === sessionName);
        assert.ok(guestCookie && guestCookie.secure && guestCookie.httpOnly && guestCookie.domain === 'dev.rmarchiv.de');

        // The theme is a browser-local visual choice, independent of login and consent.
        const themeSelect = page.locator('#rm-theme-footer');
        await themeSelect.waitFor();
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'), 'modern');
        await themeSelect.selectOption('modern');
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'), 'modern');
        assert.equal((await page.reload({ waitUntil: 'domcontentloaded' })).status(), 200);
        await themeSelect.waitFor();
        assert.equal(await themeSelect.inputValue(), 'modern');
        await themeSelect.selectOption('classic');
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'), 'classic');
        await page.reload({waitUntil:'domcontentloaded'});
        await themeSelect.waitFor();
        assert.equal(await themeSelect.inputValue(), 'classic');
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'), 'classic');
        await page.evaluate(()=>localStorage.removeItem('rmarchiv.theme.v1'));
        await page.reload({waitUntil:'domcontentloaded'});
        await themeSelect.waitFor();
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'), 'modern');
        console.log('Isolated browser default, explicit Classic persistence and reset passed.');

        // Separate guest context: random discovery must land on the only public fixture.
        const discoveryContext=await newContext();
        try {
            const discovery=await discoveryContext.newPage();
            assert.equal((await discovery.goto(origin+'/')).status(),200);
            const randomLink=discovery.locator('[data-home-random-action]');
            assert.ok(await randomLink.isVisible());
            await randomLink.focus();
            const [randomResponse]=await Promise.all([
                discovery.waitForResponse(r=>new URL(r.url()).pathname==='/discover/random'),
                discovery.keyboard.press('Enter'),
            ]);
            assert.equal(randomResponse.status(),302);
            assert.ok(randomResponse.headers()['cache-control'].includes('no-store'));
            await discovery.waitForURL(/\/games\/\d+$/);
            assert.ok((await discovery.locator('main h1').innerText()).includes('Synthetic Public Game'));
            assert.ok(await discovery.locator('#game-related [data-related-empty]').isVisible());
            assert.equal(await discovery.locator('#game-related [data-related-id]').count(),0);
            await discovery.goto(origin+'/games');
            const filters=discovery.locator('.rm-catalog-filter form');
            await filters.locator('[data-catalog-advanced] summary').click();
            await filters.locator('[name=year_from]').fill('2000');
            await filters.locator('[name=year_to]').fill('2000');
            await filters.locator('[name=file_available]').selectOption('1');
            await filters.locator('[name=file_type]').selectOption('1');
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filters.locator('[data-catalog-apply]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            assert.ok(await discovery.locator('.rm-catalog-row').filter({hasText:'Synthetic Public Game'}).isVisible());
            assert.equal(await discovery.locator('.rm-catalog-row').filter({hasText:'Synthetic Restricted Game'}).count(),0);
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),discovery.locator('.rm-catalog-sorting a[href*="/voteup/"]').first().click()]);
            assert.equal(new URL(discovery.url()).searchParams.get('year_from'),'2000');
            assert.equal(await filters.locator('[name=file_type]').inputValue(),'1');
            await discovery.goto(origin+'/games?year_from=9999');
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'0');
            assert.ok(await discovery.locator('main [data-state=empty]').isVisible());
            await filters.locator('a[href$="/games"]').click();
            await discovery.waitForURL(origin+'/games');
            await filters.locator('[data-catalog-tags] summary').click();
            const publicTagId=await filters.locator('#tag-select option').filter({hasText:'CI discovery tag'}).getAttribute('value');
            assert.ok(publicTagId);
            await filters.locator('[data-catalog-tags] input[value="'+publicTagId+'"]').check();
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filters.locator('[data-catalog-apply]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            await filters.locator('#catalog-tag-query').fill('nonexistent fixture tag');
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filters.locator('[data-catalog-find-tags]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            assert.ok(await filters.locator('[data-catalog-tags] input[value="'+publicTagId+'"]').isChecked());
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),discovery.locator('[data-catalog-letter="S"]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            assert.equal(await discovery.locator('[data-catalog-letter="S"]').getAttribute('aria-current'),'true');
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),discovery.locator('[data-catalog-letter="A"]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'0');
            await discovery.goto(origin+'/games');
            await filters.locator('[data-catalog-advanced] summary').click();
            const genreId=await filters.locator('#catalog-genre option').filter({hasText:'CI genre fixture'}).getAttribute('value');
            assert.ok(genreId);
            await filters.locator('#catalog-genre').selectOption(genreId);
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filters.locator('[data-catalog-apply]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            await discovery.goto(origin+'/games?include_subtags=1&tag_q=CI%20genre%20fixture');
            assert.ok(await filters.locator('#tag-select option').filter({hasText:'CI genre fixture'}).count());
            await filters.locator('#tag-select').selectOption(genreId);
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filters.locator('[data-catalog-apply]').click()]);
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'1');
            await discovery.goto(origin+'/games?year_from=2000&year_to=2000');
            const catalogIds=()=>discovery.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game')));
            const listIds=await catalogIds();
            assert.equal(listIds.length,1);
            await discovery.locator('[data-catalog-view=grid]').click();
            await discovery.waitForURL(u=>u.searchParams.get('view')==='grid');
            assert.equal(await discovery.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
            assert.deepEqual(await catalogIds(),listIds);
            assert.equal(await discovery.locator('[data-catalog-file-state]').getAttribute('data-catalog-file-state'),'recorded');
            assert.ok(await discovery.locator('.rm-catalog-tile a[href$="#game-downloads"]').isVisible());
            await discovery.goto(origin+'/games?year_from=2000&year_to=2000');
            assert.equal(await discovery.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
            assert.deepEqual(await catalogIds(),listIds);
            await discovery.locator('[data-catalog-view=list]').click();
            await discovery.waitForURL(u=>u.searchParams.get('view')==='list');
            assert.equal(await discovery.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'list');
            const catalogRandom=discovery.locator('[data-catalog-random]');
            assert.ok(await catalogRandom.isVisible());
            await catalogRandom.focus();
            const [filteredRedirect]=await Promise.all([
                discovery.waitForResponse(r=>new URL(r.url()).pathname.startsWith('/games/random/')),
                discovery.keyboard.press('Enter'),
            ]);
            assert.equal(filteredRedirect.status(),302);
            assert.ok(filteredRedirect.headers()['cache-control'].includes('no-store'));
            await discovery.waitForURL(origin+'/games/'+listIds[0]);
            await discovery.goto(origin+'/games/random/title/desc?maker=4294967295&view=grid');
            await discovery.waitForURL(u=>u.pathname==='/games/index/title/desc');
            assert.equal(await discovery.locator('[data-catalog-total]').getAttribute('data-catalog-total'),'0');
            assert.equal(await discovery.locator('[data-catalog-random]').count(),0);
            await discovery.goto(origin+'/games/index/title/desc?year_from=2000&year_to=2000&view=grid&tag_q=fixture');
            const presets=discovery.locator('[data-catalog-presets]');
            await presets.locator(':scope > summary').click();
            await presets.locator('#catalog-preset-name').fill('CI <fixture> saved filter');
            await presets.locator('form button[type=submit]').click();
            const presetLink=presets.locator('[data-preset-link]');
            assert.equal(await presetLink.innerText(),'CI <fixture> saved filter');
            await discovery.goto(origin+'/games?view=list');
            await presets.locator(':scope > summary').click();
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),presetLink.click()]);
            assert.equal(new URL(discovery.url()).pathname,'/games/index/title/desc');
            assert.equal(new URL(discovery.url()).searchParams.get('tag_q'),null);
            assert.equal(await discovery.locator('[data-catalog-layout]').getAttribute('data-catalog-layout'),'grid');
            assert.deepEqual(await catalogIds(),listIds);
            await presets.locator(':scope > summary').click();
            await presets.locator('[data-preset-list] summary').click();
            assert.equal(await presetLink.count(),1);
            await presets.locator('[data-preset-delete]').click();
            assert.equal(await presetLink.count(),0);
            await discovery.reload();
            await presets.locator(':scope > summary').click();
            assert.equal(await presetLink.count(),0);
            await discovery.setViewportSize({width:390,height:900});
            await discovery.goto(origin+'/games?year_from=2000&year_to=2000&view=grid');
            const drawer=discovery.locator('[data-catalog-filter-drawer]');
            const filterForm=drawer.locator('form');
            const filterSummary=drawer.locator(':scope > summary');
            await discovery.waitForFunction(()=>!document.querySelector('[data-catalog-filter-drawer]').open);
            assert.ok(await filterForm.isHidden());
            assert.equal(await drawer.locator('[data-catalog-active-count]').getAttribute('data-catalog-active-count'),'2');
            await filterSummary.focus();
            await discovery.keyboard.press('Enter');
            assert.ok(await filterForm.isVisible());
            await filterForm.locator('[data-catalog-tags] summary').click();
            await filterForm.locator('#catalog-tag-query').fill('CI discovery');
            await Promise.all([discovery.waitForNavigation({waitUntil:'domcontentloaded'}),filterForm.locator('[data-catalog-find-tags]').click()]);
            assert.ok(await filterForm.locator('#catalog-tag-query').isVisible());
            assert.equal(await drawer.locator('[data-catalog-active-count]').getAttribute('data-catalog-active-count'),'2');
            await discovery.locator('[data-catalog-mobile-reset]').click();
            await discovery.waitForURL(u=>u.pathname==='/games'&&u.searchParams.get('view')==='grid');
            await discovery.waitForFunction(()=>!document.querySelector('[data-catalog-filter-drawer]').open);
            assert.equal(await drawer.locator('[data-catalog-active-count]').getAttribute('data-catalog-active-count'),'0');
        } finally {await discoveryContext.close();}
        console.log('Isolated guest random discovery, catalog view parity and visibility passed.');

        // Real CSRF rejection before the legitimate form submission.
        const denied = await page.evaluate(async () => (await fetch('/login', {
            method: 'POST',
            body: new URLSearchParams({ email: 'ci-browser-session@example.invalid', password: 'fixture-password-not-for-deployment' }),
            redirect: 'manual',
        })).status);
        assert.equal(denied, 419);

        // The rejected login must retain the email, not the password, and expose its error.
        await themeSelect.selectOption('modern');
        await page.locator('#email').fill('ci-browser-session@example.invalid');
        await page.locator('#password').fill('fixture-wrong-password');
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        assert.equal(await page.locator('#email').inputValue(), 'ci-browser-session@example.invalid');
        assert.equal(await page.locator('#password').inputValue(), '');
        assert.equal(await page.locator('#email').getAttribute('aria-invalid'), 'true');
        assert.ok((await page.locator('#email').getAttribute('aria-describedby')).includes('email-error'));
        assert.ok(await page.locator('#email-error').isVisible());
        await themeSelect.waitFor();
        await themeSelect.selectOption('classic');
        await page.locator('#email').fill('ci-browser-session@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await page.locator('input[name="remember"]').check();
        await Promise.all([
            page.waitForURL(origin + '/user_settings'),
            page.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        assert.equal((await page.reload({ waitUntil: 'domcontentloaded' })).status(), 200);
        assert.equal(page.url(), origin + '/user_settings');
        const cookies = await context.cookies();
        const remember = cookies.find(c => c.name.startsWith('remember_web-dev_'));
        assert.ok(remember && remember.secure && remember.httpOnly && remember.domain === 'dev.rmarchiv.de');
        assert.ok(cookies.some(c => c.name === sessionName));
        assert.ok(!cookies.some(c => c.name === 'rmarchiv_cookie' || c.name === 'XSRF-TOKEN'));

        // One authenticated menu at every breakpoint; no duplicate logout form.
        await page.setViewportSize({width:390,height:844});
        await page.locator('.rm-nav-ready').waitFor();
        const mobileNav = page.locator('#rm-navigation');
        await page.locator('.rm-nav-toggle').focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='true');
        await mobileNav.locator('#rm-account-menu > summary').focus();
        await page.keyboard.press('Enter');
        assert.ok(await mobileNav.locator('a[href$="/user_settings"]').isVisible());
        assert.ok(await mobileNav.locator('a[href$="/messages"]').isVisible());
        assert.equal(await mobileNav.locator('#rm-admin-menu').count(),0);
        assert.equal(await page.locator('form[action$="/logout"]').count(),1);
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='false');
        await page.locator('.rm-nav-toggle').focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='true');
        await mobileNav.locator('#rm-account-menu > summary').focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('Control+k');
        await page.waitForFunction(()=>document.querySelector('.rm-nav-toggle').getAttribute('aria-expanded')==='false'
            && document.activeElement===document.querySelector('#rm-global-term'));
        assert.equal(await mobileNav.locator('#rm-account-menu').getAttribute('open'),null);
        await page.setViewportSize({width:1440,height:900});
        await mobileNav.locator('#rm-account-menu > summary').focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('Control+k');
        assert.equal(await mobileNav.locator('#rm-account-menu').getAttribute('open'),null);
        assert.ok(await page.locator('#rm-global-term').evaluate(e=>e===document.activeElement));
        console.log('Isolated member mobile navigation, role menu and search focus passed.');

        // Real settings form: default off, explicit opt-in, then revoke.
        const checkbox = page.locator('#show_nsfw');
        assert.equal(await checkbox.isChecked(), false);
        await checkbox.check();
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('form[action$="/user_settings/nsfw"] button[type=submit]').click(),
        ]);
        assert.equal(await checkbox.isChecked(), true);
        await page.goto(origin + '/games', { waitUntil: 'domcontentloaded' });
        assert.ok((await page.content()).includes('Synthetic Restricted Game'));
        await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        await checkbox.uncheck();
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
            page.locator('form[action$="/user_settings/nsfw"] button[type=submit]').click(),
        ]);
        assert.equal(await checkbox.isChecked(), false);
        await page.goto(origin + '/games', { waitUntil: 'domcontentloaded' });
        assert.ok(!(await page.content()).includes('Synthetic Restricted Game'));

        // Check the settings layout without submitting any extra changes.
        await page.goto(origin + '/user_settings', {waitUntil:'domcontentloaded'});
        for (const width of [320,390,768,1024,1440]) {
            await page.setViewportSize({width,height:900});
            for (const theme of ['classic','modern']) {
                await page.locator('#rm-theme-footer').selectOption(theme);
                assert.equal(await page.locator('.rm-settings-panel').count(),8);
                assert.equal(await page.locator('#settings-password #passwordold').count(),1);
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'settings overflow '+width+' '+theme);
            }
        }
        await page.setViewportSize({width:1440,height:900});

        // Contribution hub and logo submission use the member's existing permissions.
        assert.equal((await page.goto(origin+'/submit')).status(),200);
        assert.equal(await page.locator('main a[href$="/games/create"]').count(),0);
        assert.equal(await page.locator('main a[href$="/submit/logo"]').count(),1);
        assert.equal(await page.locator('main a[href*="/missing/"]').count(),4);
        const contributeLayout=async label=>{
            for(const width of [320,390,768,1024,1440]){
                await page.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Contribution '+label+' overflow '+width+' '+theme);
                }
            }
        };
        await contributeLayout('hub');
        await page.locator('main a[href$="/submit/logo"]').click();
        await contributeLayout('logo form');
        const logoForm=page.locator('.rm-logo-submit');
        await logoForm.locator('#logoname').fill('CI logo fixture');
        await logoForm.locator('#file').evaluate(el=>el.removeAttribute('required'));
        await Promise.all([
            page.waitForNavigation({waitUntil:'domcontentloaded'}),
            logoForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(await logoForm.locator('#logoname').inputValue(),'CI logo fixture');
        assert.equal(await logoForm.locator('#file').getAttribute('aria-invalid'),'true');
        assert.equal(await logoForm.locator('#file').inputValue(),'');
        const logoPng=Buffer.from(await page.evaluate(()=>{
            const canvas=document.createElement('canvas');
            canvas.width=canvas.height=32;
            canvas.getContext('2d').fillRect(0,0,32,32);
            return canvas.toDataURL('image/png').split(',')[1];
        }),'base64');
        await logoForm.locator('#file').setInputFiles({name:'ci-logo.png',mimeType:'image/png',buffer:logoPng});
        await Promise.all([
            page.waitForURL(origin+'/submit/logo/success'),
            logoForm.locator('button[type=submit]').click(),
        ]);
        await page.setViewportSize({width:1440,height:900});
        console.log('Isolated contribution hub, logo validation and upload passed.');
        // The freshly submitted synthetic logo is the only vote candidate.
        assert.equal((await page.goto(origin+'/logo/vote',{waitUntil:'domcontentloaded'})).status(),200);
        const voteCard=page.locator('[data-logo-vote]');
        assert.equal(await voteCard.locator('h2').textContent(),'CI logo fixture');
        await voteCard.locator('img').evaluate(img=>img.decode());
        await contributeLayout('logo vote');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),voteCard.locator('button[value="1"]').click()]);
        assert.ok(await page.locator('[data-logo-empty]').isVisible());
        await contributeLayout('logo vote empty');
        assert.equal((await page.goto(origin+'/logo/admin',{waitUntil:'domcontentloaded'})).status(),403);
        const logoAdminContext=await newContext();
        const logoAdmin=await logoAdminContext.newPage();
        const logoLoginResponse=await logoAdmin.goto(origin+'/login',{waitUntil:'domcontentloaded'});
        assert.equal(logoLoginResponse.status(),200,'Fresh guest login must render with a warm logo cache');
        assert.equal(logoAdmin.url(),origin+'/login');
        assert.equal(await logoAdmin.locator('.rm-header-logo').getAttribute('alt'),'CI logo fixture');
        assert.equal(await logoAdmin.locator('.rm-header-logo').count(),1);
        await logoAdmin.locator('#email').fill('ci-logo-admin@example.invalid');
        await logoAdmin.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([logoAdmin.waitForNavigation({waitUntil:'domcontentloaded'}),logoAdmin.locator('form[action$="/login"] button[type=submit]').click()]);
        assert.equal((await logoAdmin.goto(origin+'/logo/admin',{waitUntil:'domcontentloaded'})).status(),200);
        const adminLogo=logoAdmin.locator('[data-logo-card]').filter({hasText:'CI logo fixture'});
        assert.equal(await adminLogo.locator('[data-logo-up]').textContent(),'1 positive votes');
        assert.equal(await adminLogo.locator('[data-logo-down]').textContent(),'0 negative votes');
        for(const width of [320,390,768,1024,1440]){
            await logoAdmin.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await logoAdmin.locator('#rm-theme-footer').selectOption(theme);
                await logoAdmin.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await logoAdmin.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Logo admin overflow '+width+' '+theme);
            }
        }
        await adminLogo.locator('summary').click();
        await Promise.all([logoAdmin.waitForNavigation({waitUntil:'domcontentloaded'}),adminLogo.locator('button[type=submit]').click()]);
        assert.equal(await adminLogo.count(),0);
        // Reuse the isolated catalog moderator: no create-games grant is required.
        const aliasFixture=await logoAdmin.evaluate(async()=> (await fetch('/ac_search_new/CI%20historical%20alternate%20title?category=games')).json());
        assert.equal(aliasFixture.length,1);
        const aliasManageUrl=origin+'/archive-aliases/game/'+aliasFixture[0].id;
        assert.equal((await page.goto(aliasManageUrl,{waitUntil:'domcontentloaded'})).status(),403);
        assert.equal((await logoAdmin.goto(aliasManageUrl,{waitUntil:'domcontentloaded'})).status(),200);
        const aliasTerm='CI curated alternate title';
        await logoAdmin.locator('#alias-new-name').fill(aliasTerm);
        await logoAdmin.locator('#alias-new-source').fill('CI private synthetic source note');
        const aliasSubmit=locator=>Promise.all([logoAdmin.waitForNavigation({waitUntil:'domcontentloaded'}),locator.click()]);
        await aliasSubmit(logoAdmin.locator('[data-alias-create] button'));
        const curatedAlias=logoAdmin.locator('[data-alias-row]').filter({hasText:aliasTerm});
        await curatedAlias.waitFor();
        const aliasSearch=()=>logoAdmin.evaluate(async term=> (await fetch('/ac_search_new/'+encodeURIComponent(term)+'?category=games')).json(),aliasTerm);
        assert.deepEqual(await aliasSearch(),[]);
        for(const width of [320,390,768,1024,1440]){
            await logoAdmin.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await logoAdmin.locator('#rm-theme-footer').selectOption(theme);
                await logoAdmin.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await logoAdmin.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Alias management overflow '+width+' '+theme);
            }
        }
        await aliasSubmit(curatedAlias.locator('[data-alias-publish] button'));
        const publishedAlias=await aliasSearch();
        assert.equal(publishedAlias[0].id,aliasFixture[0].id);
        assert.ok(!JSON.stringify(publishedAlias).includes('CI private synthetic source note'));
        await aliasSubmit(curatedAlias.locator('[data-alias-revoke] button'));
        assert.deepEqual(await aliasSearch(),[]);
        assert.equal(await logoAdmin.locator('[data-alias-audit]').count(),3);
        console.log('Isolated authorized alias curation and public search publication boundary passed.');
        // The existing game-moderation permission is sufficient to manage
        // internal notes, but the original reporter must not see the note.
        assert.equal((await logoAdmin.goto(origin+'/reports',{waitUntil:'domcontentloaded'})).status(),200);
        const gameNoteCard=logoAdmin.locator('.rm-report-card').filter({hasText:'CI game moderation note fixture'});
        assert.equal(await gameNoteCard.count(),1);
        const gameNoteForm=gameNoteCard.locator('form[action*="/reports/remark/"]');
        const gameNote=gameNoteForm.locator('textarea[name=closed_remarks]');
        for(const width of [320,390,768,1024,1440]){
            await logoAdmin.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await logoAdmin.locator('#rm-theme-footer').selectOption(theme);
                await logoAdmin.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await gameNote.isVisible());
                assert.ok(await logoAdmin.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Game report note overflow '+width+' '+theme);
            }
        }
        assert.equal(await gameNoteCard.locator('.rm-report-status').getAttribute('data-status'),'open');
        await gameNote.fill('CI private game moderation note');
        await Promise.all([
            logoAdmin.waitForNavigation({waitUntil:'domcontentloaded'}),
            gameNoteForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(await gameNote.inputValue(),'CI private game moderation note');
        assert.equal(await gameNoteCard.locator('.rm-report-status').getAttribute('data-status'),'open');
        const reporterResponse=await page.goto(origin+'/reports',{waitUntil:'domcontentloaded'});
        assert.equal(reporterResponse.status(),200);
        assert.ok(reporterResponse.headers()['cache-control'].includes('no-store'));
        const ownGameReport=page.locator('.rm-report-card').filter({hasText:'CI game moderation note fixture'});
        assert.equal(await ownGameReport.count(),1);
        assert.equal(await ownGameReport.locator('textarea[name=closed_remarks]').count(),0);
        assert.ok(!(await page.content()).includes('CI private game moderation note'));
        await gameNote.fill('');
        await Promise.all([
            logoAdmin.waitForNavigation({waitUntil:'domcontentloaded'}),
            gameNoteForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(await gameNote.inputValue(),'');
        assert.equal(await gameNoteCard.locator('.rm-report-status').getAttribute('data-status'),'open');
        console.log('Isolated game moderation note save, reporter privacy, clear and responsive views passed.');
        await logoAdminContext.close();
        await page.setViewportSize({width:1440,height:900});
        console.log('Isolated logo vote, counts, role boundary and confirmed removal passed.');
        // Own saves: actual export, slot validation, upload and confirmed deletion.
        assert.equal((await page.goto(origin+'/savegames/manager')).status(),200);
        assert.equal(await page.locator('.rm-savegame-version').count(),1);
        await contributeLayout('savegame overview');
        const saveVersionUrl=await page.locator('.rm-savegame-version .card-footer a').getAttribute('href');
        assert.equal((await page.goto(saveVersionUrl)).status(),200);
        await contributeLayout('savegame details');
        const saveCard=page.locator('.rm-savegame-slot');
        assert.equal(await saveCard.count(),1);
        const exportUrl=await saveCard.locator('a[href$="/download"]').getAttribute('href');
        // Fetch through Chromium: APIRequestContext does not inherit Chromium's loopback DNS mapping.
        const readExport = path => page.evaluate(async url => {
            if (new URL(url, location.origin).origin !== location.origin) throw new Error('Unexpected export origin');
            const response = await fetch(url, {redirect:'error'});
            return {status:response.status, bytes:Array.from(new Uint8Array(await response.arrayBuffer()))};
        }, path);
        const exported=await readExport(exportUrl);
        assert.equal(exported.status,200);
        assert.equal(Buffer.from(exported.bytes).toString(),'synthetic-save-data');
        const saveForm=page.locator('#savegame-upload form');
        await saveForm.locator('#slot').selectOption('2');
        await saveForm.locator('#file').evaluate(el=>el.removeAttribute('required'));
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),saveForm.locator('button[type=submit]').click()]);
        assert.equal(await saveForm.locator('#file').getAttribute('aria-invalid'),'true');
        assert.equal(await saveForm.locator('#slot').inputValue(),'2');
        // Minimal synthetic LSD header exercises the existing upload contract.
        await saveForm.locator('#file').setInputFiles({name:'fixture.lsd',mimeType:'application/octet-stream',buffer:Buffer.concat([Buffer.from([11]),Buffer.from('LcfSaveData')])});
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),saveForm.locator('button[type=submit]').click()]);
        assert.equal(await saveCard.count(),2);
        const uploaded=saveCard.filter({has:page.locator('h3', {hasText:/2$/})});
        const uploadedExport=await readExport(await uploaded.locator('a[href$="/download"]').getAttribute('href'));
        assert.equal(uploadedExport.status,200);
        assert.equal(Buffer.compare(Buffer.from(uploadedExport.bytes),Buffer.concat([Buffer.from([11]),Buffer.from('LcfSaveData')])),0);
        await uploaded.locator('summary').click();
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),uploaded.locator('button[type=submit]').click()]);
        assert.equal(await saveCard.count(),1);
        await page.setViewportSize({width:1440,height:900});
        console.log('Isolated savegame overview, export, validation, upload and deletion passed.');
        const historyCatalog=await page.evaluate(async () => (await fetch('/api/v3/games')).json());
        const historyGame=historyCatalog.data.find(game=>game.title==='Synthetic Public Game');
        assert.ok(historyGame);
        assert.equal((await page.goto(origin+'/history/game/'+historyGame.id,{waitUntil:'domcontentloaded'})).status(),200);
        const historyEntry=page.locator('[data-history-entry]');
        assert.equal(await historyEntry.count(),1);
        assert.equal(await historyEntry.locator('[data-history-fields]').innerText(),'Title');
        assert.ok(!(await page.locator('main').innerText()).includes('CI history old private value'));
        assert.ok(!(await page.locator('main').innerText()).includes('CI history new private value'));
        const historyEntryId=await historyEntry.getAttribute('data-history-entry');
        await contributeLayout('game history');
        await page.locator('main .rm-page-actions a').click();
        await page.waitForURL(origin+'/games/'+historyGame.id);
        const historyAnchor=page.locator('.rm-game-section-nav a[href="#game-history"]');
        await historyAnchor.focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(url=>url.hash==='#game-history');
        await page.waitForFunction(()=>document.activeElement===document.querySelector('#game-history'));
        assert.equal(await page.locator('[data-history-preview]').first().getAttribute('data-history-preview'),historyEntryId);
        assert.equal(await page.locator('[data-compatibility-status="unknown"]').count(),3);
        const canonicalShare=await page.locator('link[rel="canonical"]').getAttribute('href');
        assert.equal(new URL(canonicalShare).pathname,'/games/'+historyGame.id);
        assert.equal(new URL(canonicalShare).search,'');
        assert.equal(await page.locator('meta[property="og:url"]').getAttribute('content'),canonicalShare);
        assert.equal(await page.locator('[data-share-url]').inputValue(),canonicalShare);
        assert.equal(await page.locator('meta[property="og:image"]').count(),1);
        assert.ok(!(await page.locator('#game-history').innerText()).includes('CI history old private value'));
        assert.ok(!(await page.locator('#game-history').innerText()).includes('CI history new private value'));
        await page.locator('[data-full-history]').click();
        await page.waitForURL(origin+'/history/game/'+historyGame.id);
        assert.equal(await historyEntry.first().getAttribute('data-history-entry'),historyEntryId);
        console.log('Isolated game history fields, detail preview, compatibility fallback, keyboard navigation and responsive layout passed.');
        for(const [path,marker] of [['users','data-community-member'],['users/online','data-community-online'],['users/activity','data-community-activity']]){
            assert.equal((await page.goto(origin+'/'+path,{waitUntil:'domcontentloaded'})).status(),200);
            assert.equal(await page.locator('main nav a[aria-current="page"]').count(),1);
            assert.ok(await page.locator('main ['+marker+'], main [data-state="empty"]').count()>0);
            await contributeLayout(path);
            if(path==='users'){
                const member=page.locator('[data-community-member]').filter({hasText:'ci-browser-recipient'});
                assert.equal(await member.count(),1);
                const details=member.locator('summary');
                await details.focus();
                await page.keyboard.press('Enter');
                assert.ok(await member.locator('[data-community-post-count]').isVisible());
                assert.equal(await member.locator('a[href*="/messages/create"]').count(),1);
                await page.keyboard.press('Enter');
                assert.ok(!(await member.locator('[data-community-post-count]').isVisible()));
            }
        }
        await page.setViewportSize({width:1440,height:900});
        console.log('Isolated community directory, activity, online and keyboard disclosure passed.');
        const permissionContext = await newContext();
        const permissionPage = await permissionContext.newPage();
        await permissionPage.goto(origin+'/login',{waitUntil:'domcontentloaded'});
        await permissionPage.locator('#email').fill('ci-permissions-owner@example.invalid');
        await permissionPage.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),permissionPage.locator('form[action$="/login"] button[type=submit]').click()]);
        const permissionLayout=async()=>{
            for(const width of [320,390,768,1024,1440]){
                await permissionPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await permissionPage.locator('#rm-theme-footer').selectOption(theme);
                    await permissionPage.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                    assert.ok(await permissionPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'permissions layout overflow');
                }
            }
        };
        assert.equal((await permissionPage.goto(origin+'/users/perm/role')).status(),200);
        await permissionLayout();
        const roleForm=permissionPage.locator('main form[action$="/users/perm/role"]');
        await roleForm.locator('#name').fill('ci-new-role');
        await roleForm.locator('#dname').fill('CI new role');
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),roleForm.locator('button[type=submit]').click()]);
        const roleLink=permissionPage.locator('[data-permission-item] a').filter({hasText:'CI new role'});
        const roleUrl=await roleLink.getAttribute('href');
        assert.equal((await permissionPage.goto(origin+'/users/perm/permissions')).status(),200);
        await permissionLayout();
        const permForm=permissionPage.locator('main form[action$="/users/perm/permission"]');
        await permForm.locator('#name').fill('ci-new-permission');
        await permForm.locator('#dname').fill('CI new permission');
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),permForm.locator('button[type=submit]').click()]);
        await permissionPage.goto(roleUrl,{waitUntil:'domcontentloaded'});
        await permissionLayout();
        const permSelect=permissionPage.locator('#perm');
        const permValue=await permSelect.locator('option').filter({hasText:'ci-new-permission'}).getAttribute('value');
        await permSelect.selectOption(permValue);
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),permissionPage.locator('main form button[type=submit]').click()]);
        const assigned=permissionPage.locator('[data-assigned-permission]').filter({hasText:'ci-new-permission'});
        assert.equal(await assigned.count(),1);
        await assigned.locator('summary').click();
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),assigned.locator('button[type=submit]').click()]);
        assert.equal(await assigned.count(),0);
        await permissionPage.goto(origin+'/users/perm/user?q=ci-browser-recipient',{waitUntil:'domcontentloaded'});
        await permissionLayout();
        const assignmentLink=permissionPage.locator('[data-assignment-user] a');
        assert.equal(await assignmentLink.count(),1);
        await assignmentLink.click();
        await permissionPage.waitForURL(/\/users\/perm\/user\/\d+$/);
        await permissionLayout();
        await permissionPage.locator('#permissions_'+permValue).check();
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),permissionPage.locator('main form button[type=submit]').click()]);
        assert.ok(await permissionPage.locator('#permissions_'+permValue).isChecked());
        const targetId = new URL(permissionPage.url()).pathname.split('/').pop();
        assert.equal((await permissionPage.goto(origin+'/banuser/'+targetId,{waitUntil:'domcontentloaded'})).status(),200);
        const banForm=permissionPage.locator('[data-ban-form]');
        await permissionLayout();
        await banForm.locator('#banreason').fill('CI synthetic moderation');
        await banForm.locator('#duration').selectOption('aday');
        await banForm.locator('summary').click();
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),banForm.locator('button[type=submit]').click()]);
        const banStatus=permissionPage.locator('[data-ban-status]');
        assert.ok(await banStatus.isVisible());
        assert.ok((await banStatus.innerText()).includes('CI synthetic moderation'));
        await permissionLayout();
        await banStatus.locator('summary').click();
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),banStatus.locator('button[type=submit]').click()]);
        assert.ok(await banForm.isVisible());
        assert.equal((await permissionPage.goto(origin+'/board/create',{waitUntil:'domcontentloaded'})).status(),200);
        await permissionLayout();
        const categoryForm=permissionPage.locator('[data-forum-category-form]');
        await categoryForm.locator('#name').fill('CI created category');
        await categoryForm.locator('#desc').fill('Synthetic category creation');
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),categoryForm.locator('button[type=submit]').click()]);
        const createdCategory=permissionPage.locator('[data-forum-category]').filter({hasText:'CI created category'});
        assert.equal(await createdCategory.count(),1);
        // Public overview must include newly created categories outside historical IDs 1–8.
        const newCategoryUrl=await createdCategory.locator('h3 a').getAttribute('href');
        const newCategoryId=Number(new URL(newCategoryUrl,origin).pathname.split('/').pop());
        assert.ok(newCategoryId>90);
        const overviewGuest=await newContext();
        try {
            const overviewPage=await overviewGuest.newPage();
            assert.equal((await overviewPage.goto(origin+'/board',{waitUntil:'domcontentloaded'})).status(),200);
            const newRow=overviewPage.locator('[data-forum-overview-category="'+newCategoryId+'"]');
            assert.equal(await newRow.count(),1);
            assert.ok(await newRow.locator('h3 a').isVisible());
            assert.equal(await newRow.locator('[data-forum-post-count]').getAttribute('data-forum-post-count'),'0');
            assert.equal(await overviewPage.locator('[data-forum-overview-category="90"]').count(),1);
            assert.equal(await overviewPage.locator('main a[href$="/board/cat/0"]').count(),0);
            for(const width of [320,390,768,1024,1440]){
                await overviewPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await overviewPage.locator('#rm-theme-footer').selectOption(theme);
                    await overviewPage.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await newRow.isVisible());
                    assert.ok(await overviewPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                }
            }
            await newRow.locator('h3 a').focus();
            await Promise.all([overviewPage.waitForURL(u=>u.pathname==='/board/cat/'+newCategoryId),overviewPage.keyboard.press('Enter')]);
            assert.ok((await overviewPage.locator('main h1').innerText()).includes('CI created category'));
        } finally { await overviewGuest.close(); }
        const initialOrder=Number(await createdCategory.locator('[data-category-order]').innerText());
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),createdCategory.locator('form[action$="/up"] button').click()]);
        assert.equal(Number(await createdCategory.locator('[data-category-order]').innerText()),initialOrder+1);
        const categoryDelete=createdCategory.locator('[data-forum-category-delete]');
        assert.equal(await categoryDelete.count(),1);
        await categoryDelete.locator('summary').click();
        await permissionLayout();
        const categoryConfirmation=categoryDelete.locator('input[name=confirm]');
        assert.equal(await categoryConfirmation.isChecked(),false);
        assert.equal(await categoryConfirmation.getAttribute('required'),'');
        const occupiedCategory=permissionPage.locator('[data-forum-category]').filter({hasText:'CI poll category'});
        assert.equal(await occupiedCategory.locator('[data-forum-category-delete]').count(),0);
        await categoryConfirmation.check();
        await Promise.all([permissionPage.waitForNavigation({waitUntil:'domcontentloaded'}),categoryDelete.locator('button[type=submit]').click()]);
        assert.equal(await createdCategory.count(),0);
        assert.equal(await occupiedCategory.count(),1);
        const deletedOverview=await newContext();
        try {
            const overviewPage=await deletedOverview.newPage();
            assert.equal((await overviewPage.goto(origin+'/board',{waitUntil:'domcontentloaded'})).status(),200);
            assert.equal(await overviewPage.locator('[data-forum-overview-category="'+newCategoryId+'"]').count(),0);
            assert.equal(await overviewPage.locator('[data-forum-overview-category="90"]').count(),1);
            assert.equal(await overviewPage.locator('main a[href$="/board/cat/0"]').count(),0);
            assert.equal((await overviewPage.goto(newCategoryUrl,{waitUntil:'domcontentloaded'})).status(),404);
        } finally { await deletedOverview.close(); }
        console.log('Isolated public forum overview displays new categories, removes deleted categories and preserves occupied categories across responsive layouts.');
        const pollCategory=permissionPage.locator('[data-forum-category] h3 a').filter({hasText:'CI poll category'});
        await pollCategory.click();
        await permissionPage.waitForURL(/\/board\/cat\/\d+/);
        // Create-topic drafts remain distinct from replies and are never submitted.
        const topicDraft=permissionPage.locator('[data-forum-draft^="topic:"]');
        await topicDraft.waitFor({state:'visible'});
        await permissionPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        await permissionPage.locator('[name=topic]').fill('CI unsent local topic');
        await permissionPage.evaluate(()=>window.rmarchivEditors.msg.setData('**CI local topic body**'));
        await topicDraft.locator('[data-draft-save]').click();
        await permissionPage.reload({waitUntil:'domcontentloaded'});
        await permissionPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        assert.equal(await permissionPage.locator('[name=topic]').inputValue(),'');
        await topicDraft.locator('[data-draft-restore]').click();
        assert.equal(await permissionPage.locator('[name=topic]').inputValue(),'CI unsent local topic');
        assert.ok((await permissionPage.evaluate(()=>window.rmarchivEditors.msg.getData())).includes('**CI local topic body**'));
        await topicDraft.locator('[data-draft-delete]').click();
        assert.equal(await permissionPage.locator('[name=topic]').inputValue(),'CI unsent local topic');
        assert.ok(await topicDraft.locator('[data-draft-restore]').isDisabled());
        const pollTopic=permissionPage.locator('main a[href*="/board/thread/"]').filter({hasText:'CI poll topic'}).first();
        const threadId=new URL(await pollTopic.getAttribute('href'),origin).pathname.match(/\/board\/thread\/(\d+)/)[1];
        assert.equal((await permissionPage.goto(origin+'/board/thread/'+threadId+'/vote/create',{waitUntil:'domcontentloaded'})).status(),200);
        await permissionLayout();
        const pollForm=permissionPage.locator('[data-forum-poll-form]');
        assert.equal(await pollForm.locator('input[required]').count(),3);
        await pollForm.locator('#question').fill('CI synthetic poll');
        await pollForm.locator('#answer0').fill('First');
        await pollForm.locator('#answer1').fill('Second');
        await Promise.all([permissionPage.waitForURL(/\/board\/thread\/\d+\?page=/),pollForm.locator('button[type=submit]').click()]);
        assert.ok((await permissionPage.locator('main').innerText()).includes('CI synthetic poll'));
        const quoteButton=permissionPage.locator('button.quote-post-button').first();
        const replyTextarea=permissionPage.locator('#thread-reply textarea');
        const quoteStatus=permissionPage.locator('[data-forum-quote-status]');
        const editorAsset=/\/build\/assets\/ckeditorSetup-[^/]+\.js$/;
        // Real native fallback without CKEditor, but with shared JS enabled.
        await permissionContext.route(editorAsset,r=>r.abort());
        await permissionPage.reload({waitUntil:'domcontentloaded'});
        await replyTextarea.fill('CI native unsent draft');
        await quoteButton.focus();
        await permissionPage.keyboard.press('Enter');
        assert.ok((await replyTextarea.inputValue()).startsWith('CI native unsent draft\n\n> **'));
        assert.ok((await replyTextarea.inputValue()).includes('> Synthetic poll topic'));
        assert.ok(await replyTextarea.evaluate(e=>document.activeElement===e&&e.selectionStart===e.value.length));
        assert.equal(await quoteStatus.innerText(),await quoteStatus.getAttribute('data-quote-success'));
        const replyDraft=permissionPage.locator('[data-forum-draft^="reply:"]');
        const nativeSaved=await replyTextarea.inputValue();
        await replyDraft.locator('[data-draft-save]').click();
        await permissionPage.reload({waitUntil:'domcontentloaded'});
        await replyTextarea.waitFor({state:'visible'});
        assert.equal(await replyTextarea.inputValue(),'');
        await replyDraft.locator('[data-draft-restore]').click();
        assert.equal(await replyTextarea.inputValue(),nativeSaved);
        await replyDraft.locator('[data-draft-delete]').click();
        assert.equal(await replyTextarea.inputValue(),nativeSaved);
        assert.ok(await replyDraft.locator('[data-draft-restore]').isDisabled());
        await permissionContext.unroute(editorAsset);
        await permissionPage.reload({waitUntil:'domcontentloaded'});
        await permissionPage.waitForFunction(()=>document.querySelector('#thread-reply textarea')?.dataset.editorInitialized==='ready');
        await permissionPage.evaluate(()=>window.rmarchivEditors.msg.setData('**CI preserved draft**'));
        await quoteButton.focus();
        await permissionPage.keyboard.press('Enter');
        await permissionPage.locator('#thread-reply .ck-content blockquote').waitFor();
        assert.ok((await permissionPage.locator('#thread-reply .ck-content blockquote').innerText()).includes('Synthetic poll topic'));
        assert.equal(await permissionPage.locator('#thread-reply .ck-content > p strong').first().innerText(),'CI preserved draft');
        assert.ok(await permissionPage.evaluate(()=>document.activeElement?.classList.contains('ck-content')));
        assert.equal(await quoteStatus.innerText(),await quoteStatus.getAttribute('data-quote-success'));
        assert.ok((await replyTextarea.inputValue()).includes('> Synthetic poll topic'));
        const editorSaved=await permissionPage.evaluate(()=>window.rmarchivEditors.msg.getData());
        await replyDraft.locator('[data-draft-save]').click();
        await permissionPage.reload({waitUntil:'domcontentloaded'});
        await permissionPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        assert.equal(await permissionPage.evaluate(()=>window.rmarchivEditors.msg.getData()),'');
        await permissionPage.evaluate(()=>window.rmarchivEditors.msg.setData('CI do not overwrite'));
        await replyDraft.locator('[data-draft-restore]').click();
        assert.equal(await replyDraft.locator('[data-draft-status]').innerText(),await replyDraft.getAttribute('data-draft-not-empty'));
        assert.equal(await permissionPage.evaluate(()=>window.rmarchivEditors.msg.getData()),'CI do not overwrite');
        await permissionPage.evaluate(()=>window.rmarchivEditors.msg.setData(''));
        await replyDraft.locator('[data-draft-restore]').focus();
        await permissionPage.keyboard.press('Enter');
        assert.equal(await permissionPage.evaluate(()=>window.rmarchivEditors.msg.getData()),editorSaved);
        await permissionLayout();
        const [quoteResponse]=await Promise.all([
            permissionPage.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname==='/board/thread/'+threadId),
            permissionPage.locator('#thread-reply button#submit').click(),
        ]);
        assert.equal(quoteResponse.status(),302);
        const savedQuote=permissionPage.locator('.board-post-content blockquote').filter({hasText:'Synthetic poll topic'});
        await savedQuote.waitFor();
        assert.ok(await permissionPage.locator('.board-post-content strong').filter({hasText:'CI preserved draft'}).count());
        assert.ok((await permissionPage.locator('main').innerText()).includes('CI synthetic poll'));
        const postedId=await savedQuote.locator('xpath=ancestor::li[@id]').getAttribute('id');
        await permissionPage.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#'+postedId);
        assert.equal(new URL(quoteResponse.headers().location,origin).searchParams.get('post'),postedId.slice(1));
        console.log('Isolated Markdown quote insertion, native fallback, focus, responsive layout and submitted reply passed.');
        // Explicit saved copy remains until deletion even after a successful post.
        await permissionPage.waitForFunction(()=>{
            const button=document.querySelector('[data-forum-draft^="reply:"] [data-draft-restore]');
            return button&&!button.disabled&&!button.closest('[data-forum-draft]').hidden;
        });
        const carriedDraft=await permissionPage.evaluate(()=>sessionStorage.getItem('rmarchiv.forum-drafts.v1'));
        assert.ok(carriedDraft);
        await permissionPage.goto(origin+'/board',{waitUntil:'domcontentloaded'});
        const clearAll=permissionPage.locator('[data-draft-clear-all]');
        await clearAll.waitFor({state:'visible'});
        permissionPage.once('dialog',dialog=>dialog.accept());
        await clearAll.click();
        await permissionPage.waitForFunction(()=>sessionStorage.getItem('rmarchiv.forum-drafts.v1')===null);
        const foreignDraftContext=await newContext();
        try {
            const foreignDraftPage=await foreignDraftContext.newPage();
            await foreignDraftPage.goto(origin+'/login',{waitUntil:'domcontentloaded'});
            await foreignDraftPage.locator('#email').fill('ci-browser-recipient@example.invalid');
            await foreignDraftPage.locator('#password').fill('fixture-password-not-for-deployment');
            await Promise.all([foreignDraftPage.waitForNavigation({waitUntil:'domcontentloaded'}),foreignDraftPage.locator('.rm-auth-form button[type=submit]').click()]);
            assert.notEqual(new URL(foreignDraftPage.url()).pathname,'/login');
            await foreignDraftPage.evaluate(raw=>sessionStorage.setItem('rmarchiv.forum-drafts.v1',raw),carriedDraft);
            await foreignDraftPage.goto(origin+'/board',{waitUntil:'domcontentloaded'});
            await foreignDraftPage.waitForFunction(()=>sessionStorage.getItem('rmarchiv.forum-drafts.v1')===null);
        } finally {await foreignDraftContext.close();}
        const guestDraftContext=await newContext();
        try {
            const guestDraftPage=await guestDraftContext.newPage();
            await guestDraftPage.goto(origin+'/board',{waitUntil:'domcontentloaded'});
            await guestDraftPage.evaluate(raw=>sessionStorage.setItem('rmarchiv.forum-drafts.v1',raw),carriedDraft);
            await guestDraftPage.reload({waitUntil:'domcontentloaded'});
            await guestDraftPage.waitForFunction(()=>sessionStorage.getItem('rmarchiv.forum-drafts.v1')===null);
            assert.equal(await guestDraftPage.locator('[data-forum-draft-manager]').count(),0);
        } finally {await guestDraftContext.close();}
        console.log('Isolated opt-in tab-local topic and reply drafts, native fallback, no overwrite, deletion and account isolation passed.');
        await permissionContext.close();

        const permalinkContext=await newContext();
        try {
            const forumPage=await permalinkContext.newPage();
            assert.equal((await forumPage.goto(origin+'/board/cat/90',{waitUntil:'domcontentloaded'})).status(),200);
            const topic=forumPage.locator('.rm-forum-topic a').filter({hasText:'CI permalink fixture'});
            await topic.click();
            await forumPage.waitForURL(u=>u.searchParams.get('page')==='2');
            const threadUrl=new URL(forumPage.url()).pathname;
            const lastLink=forumPage.locator('[data-forum-post-permalink]');
            assert.equal(await lastLink.count(),1);
            const lastId=await lastLink.getAttribute('data-forum-post-permalink');
            const lastUrl=await lastLink.getAttribute('href');
            await lastLink.focus();
            await Promise.all([forumPage.waitForURL(u=>u.hash==='#c'+lastId&&u.searchParams.get('page')==='2'),forumPage.keyboard.press('Enter')]);
            assert.ok(await forumPage.locator('#c'+lastId).isVisible());
            await forumPage.goto(origin+threadUrl+'?page=1',{waitUntil:'domcontentloaded'});
            const firstLink=forumPage.locator('[data-forum-post-permalink]').first();
            const firstId=await firstLink.getAttribute('data-forum-post-permalink');
            const firstUrl=await firstLink.getAttribute('href');
            assert.ok(firstId!==lastId);
            const gameCard=forumPage.locator('.board-post-content [data-inline-game]');
            assert.equal(await gameCard.count(),1);
            assert.ok((await gameCard.innerText()).includes('Synthetic Public Game'));
            assert.equal(await gameCard.locator('a a').count(),0);
            assert.equal(await gameCard.locator('xpath=ancestor::p').count(),1);
            assert.ok((await gameCard.locator('xpath=ancestor::p').innerText()).includes('after.'));
            const gameLink=gameCard.locator('.rm-inline-game-main');
            const previewUrl=await gameLink.getAttribute('href');
            for(const width of [320,390,768,1024,1440]){
                await forumPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await forumPage.locator('#rm-theme-footer').selectOption(theme);
                    await forumPage.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await gameCard.isVisible());
                    assert.ok(await forumPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    assert.ok(await gameCard.evaluate(e=>e.scrollWidth<=e.clientWidth+1));
                }
            }
            await gameLink.focus();
            await Promise.all([forumPage.waitForURL(previewUrl),forumPage.keyboard.press('Enter')]);
            assert.ok((await forumPage.locator('main h1').innerText()).includes('Synthetic Public Game'));
            console.log('Isolated historical inline game card visibility, responsive layout and keyboard navigation passed.');
            const referenceLink=forumPage.locator('[data-game-forum-references]');
            const referenceUrl=await referenceLink.getAttribute('href');
            await referenceLink.focus();
            await Promise.all([forumPage.waitForURL(referenceUrl),forumPage.keyboard.press('Enter')]);
            await forumPage.locator('[data-forum-game-reference]').waitFor({state:'visible'});
            const referenceHit=forumPage.locator('[data-forum-search-hit]');
            assert.equal(await referenceHit.count(),1);
            assert.equal(new URL(await referenceHit.getAttribute('href'),origin).searchParams.get('post'),firstId);
            for(const width of [320,390,768,1024,1440]){
                await forumPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await forumPage.locator('#rm-theme-footer').selectOption(theme);
                    await forumPage.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await referenceHit.isVisible());
                    assert.ok(await forumPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                }
            }
            await referenceHit.focus();
            await Promise.all([forumPage.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#c'+firstId),forumPage.keyboard.press('Enter')]);
            await forumPage.locator('#c'+firstId).waitFor({state:'visible'});
            console.log('Isolated reciprocal game forum reference navigation passed.');
            await forumPage.goto(origin+'/board/cat/90',{waitUntil:'domcontentloaded'});
            const forumSearch=forumPage.locator('[data-forum-search]');
            assert.equal(await forumSearch.locator('[name=category_id]').inputValue(),'90');
            await forumSearch.locator('[name=term]').fill('CI permalink post 26');
            await Promise.all([forumPage.waitForURL(u=>u.pathname==='/board/search'&&u.searchParams.get('category_id')==='90'),forumSearch.locator('[name=term]').press('Enter')]);
            const hit=forumPage.locator('[data-forum-search-hit]');
            await hit.waitFor({state:'visible'});
            assert.equal(await hit.count(),1);
            assert.equal(new URL(await hit.getAttribute('href'),origin).searchParams.get('post'),lastId);
            assert.ok((await forumPage.locator('[data-forum-search-excerpt]').innerText()).includes('CI permalink post 26'));
            for(const width of [320,390,768,1024,1440]){
                await forumPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await forumPage.locator('#rm-theme-footer').selectOption(theme);
                    await forumPage.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await hit.isVisible());
                    assert.ok(await forumPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                }
            }
            await hit.focus();
            await Promise.all([forumPage.waitForURL(u=>u.searchParams.get('page')==='2'&&u.hash==='#c'+lastId),forumPage.keyboard.press('Enter')]);
            await forumPage.locator('#c'+lastId).waitFor({state:'visible'});
            console.log('Isolated scoped forum search and exact matching reply navigation passed.');
            await forumPage.goto(lastUrl,{waitUntil:'domcontentloaded'});
            assert.equal(new URL(forumPage.url()).hash,'#c'+lastId);
            await forumPage.goto(firstUrl,{waitUntil:'domcontentloaded'});
            assert.equal(new URL(forumPage.url()).hash,'#c'+firstId);
            assert.equal(new URL(forumPage.url()).searchParams.get('page'),'1');
            assert.ok(await forumPage.locator('#c'+firstId).isVisible());
            assert.equal(await forumPage.locator('#c'+lastId).count(),0);
            assert.equal((await forumPage.goto(origin+'/board/thread/'+threadId+'?post='+firstId,{waitUntil:'domcontentloaded'})).status(),404);
            // Old external links have only a fragment, including on the bare thread URL.
            await forumPage.goto(origin+threadUrl+'#c'+firstId,{waitUntil:'domcontentloaded'});
            await forumPage.waitForURL(u=>u.searchParams.get('page')==='1'&&u.searchParams.get('resolved_post')===firstId&&u.hash==='#c'+firstId);
            await forumPage.locator('#c'+firstId).waitFor({state:'visible'});
            assert.equal(await forumPage.locator('[data-forum-legacy-fallback]').isVisible(),false);
            // Existing anchors and ordinary fragment navigation never trigger a new lookup.
            await forumPage.goto(origin+threadUrl+'?page=1#c'+firstId,{waitUntil:'domcontentloaded'});
            assert.equal(new URL(forumPage.url()).searchParams.has('resolved_post'),false);
            await forumPage.evaluate(()=>location.hash='thread-reply');
            assert.equal(new URL(forumPage.url()).hash,'#thread-reply');
            // A stale one-hop destination must offer a native retry, never loop.
            await forumPage.goto(origin+threadUrl+'?page=2&resolved_post='+firstId+'#c'+firstId,{waitUntil:'domcontentloaded'});
            const retry=forumPage.locator('[data-forum-legacy-retry]');
            await retry.waitFor({state:'visible'});
            assert.equal(new URL(forumPage.url()).searchParams.get('page'),'2');
            await retry.focus();
            await Promise.all([forumPage.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#c'+firstId),forumPage.keyboard.press('Enter')]);
            await forumPage.locator('#c'+firstId).waitFor({state:'visible'});
            const [invalidLegacy]=await Promise.all([
                forumPage.waitForResponse(r=>new URL(r.url()).pathname==='/board/thread/'+threadId&&new URL(r.url()).searchParams.get('post')===firstId),
                forumPage.goto(origin+'/board/thread/'+threadId+'#c'+firstId,{waitUntil:'domcontentloaded'}),
            ]);
            assert.equal(invalidLegacy.status(),404);
            await forumPage.waitForURL(u=>u.searchParams.get('post')===firstId);
            assert.equal(await forumPage.locator('#c'+firstId).count(),0);
            const noJsForum=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true});
            try {
                await noJsForum.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
                const nativePage=await noJsForum.newPage();
                await nativePage.goto(origin+threadUrl+'#c'+firstId,{waitUntil:'domcontentloaded'});
                assert.equal(new URL(nativePage.url()).searchParams.get('page'),'2');
                assert.equal(await nativePage.locator('#c'+firstId).count(),0);
                await nativePage.goto(firstUrl,{waitUntil:'domcontentloaded'});
                assert.equal(new URL(nativePage.url()).searchParams.get('page'),'1');
                assert.equal(new URL(nativePage.url()).hash,'#c'+firstId);
                assert.ok(await nativePage.locator('#c'+firstId).isVisible());
            } finally {await noJsForum.close();}
            console.log('Isolated legacy forum fragment navigation and bounded retry passed.');

            // Same topic, two independent authenticated browsers. Reading the
            // last page must not advance past unseen posts on the first page.
            const readContexts=[];
            try {
                const loginReader=async email=>{
                    const ctx=await newContext();
                    readContexts.push(ctx);
                    const reader=await ctx.newPage();
                    await reader.goto(origin+'/login',{waitUntil:'domcontentloaded'});
                    await reader.locator('#email').fill(email);
                    await reader.locator('#password').fill('fixture-password-not-for-deployment');
                    await Promise.all([reader.waitForNavigation({waitUntil:'domcontentloaded'}),reader.locator('.rm-auth-form button[type=submit]').click()]);
                    assert.notEqual(new URL(reader.url()).pathname,'/login');
                    return reader;
                };
                const a=await loginReader('ci-permissions-owner@example.invalid');
                const b=await loginReader('ci-browser-recipient@example.invalid');
                await a.goto(origin+threadUrl+'?page=2',{waitUntil:'domcontentloaded'});
                const nextA=a.locator('[data-forum-first-unread]');
                await nextA.waitFor({state:'visible'});
                assert.equal(new URL(await nextA.getAttribute('href'),origin).searchParams.get('post'),firstId);
                await b.goto(origin+threadUrl+'?page=1',{waitUntil:'domcontentloaded'});
                const nextB=b.locator('[data-forum-first-unread]');
                await nextB.waitFor({state:'visible'});
                assert.equal(new URL(await nextB.getAttribute('href'),origin).searchParams.get('post'),lastId);
                for(const width of [320,390,768,1024,1440]){
                    await a.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await a.locator('#rm-theme-footer').selectOption(theme);
                        await a.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.ok(await nextA.isVisible());
                        assert.ok(await a.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    }
                }
                await nextA.focus();
                await Promise.all([a.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#c'+firstId),a.keyboard.press('Enter')]);
                await a.locator('[data-forum-all-read]').waitFor({state:'visible'});
                await b.reload({waitUntil:'domcontentloaded'});
                assert.equal(new URL(await nextB.getAttribute('href'),origin).searchParams.get('post'),lastId);
                await nextB.click();
                await b.locator('[data-forum-all-read]').waitFor({state:'visible'});
                console.log('Isolated two-account first unread navigation and exact page progress passed.');
                // Native moderation controls remain usable without any scripts.
                await a.goto(origin+'/board',{waitUntil:'domcontentloaded'});
                const modCategory=a.locator('[data-forum-overview-category] h3 a').filter({hasText:'CI moderation category'});
                await modCategory.click();
                await a.waitForURL(/\/board\/cat\/\d+$/);
                const modTopic=a.locator('.rm-forum-topic a').filter({hasText:'CI moderation topic'});
                await modTopic.click();
                await a.waitForURL(u=>u.searchParams.get('page')==='1');
                const modPath=new URL(a.url()).pathname;
                const details=a.locator('[data-forum-moderation]');
                const summary=details.locator('summary');
                await summary.focus();
                await a.keyboard.press('Enter');
                assert.ok(await details.evaluate(e=>e.open));
                const moveForm=details.locator('[data-forum-move-form]');
                assert.equal(await moveForm.locator('select').inputValue(),'');
                for(const width of [320,390,768,1024,1440]){
                    await a.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await a.locator('#rm-theme-footer').selectOption(theme);
                        await a.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                        assert.ok(await moveForm.isVisible());
                        assert.ok(await a.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                    }
                }
                await b.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                assert.equal(await b.locator('[data-forum-moderation]').count(),0);
                const nativeMod=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,storageState:await readContexts[0].storageState()});
                try {
                    await nativeMod.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
                    const modPage=await nativeMod.newPage();
                    const openControls=async()=>{
                        const control=modPage.locator('[data-forum-moderation]');
                        if(!await control.evaluate(e=>e.open)){
                            await control.locator('summary').focus();
                            await modPage.keyboard.press('Enter');
                        }
                        assert.ok(await control.evaluate(e=>e.open));
                    };
                    const submit=async selector=>{
                        const button=modPage.locator(selector);
                        await button.focus();
                        await Promise.all([modPage.waitForNavigation({waitUntil:'domcontentloaded'}),modPage.keyboard.press('Enter')]);
                        await modPage.locator('[data-forum-moderation-status]').waitFor({state:'visible'});
                    };
                    await modPage.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                    await openControls();
                    await submit('[data-forum-state-form] button');
                    assert.equal(await modPage.locator('[data-forum-thread-state]').getAttribute('data-forum-thread-state'),'closed');
                    await openControls();
                    await submit('[data-forum-state-form] button');
                    assert.equal(await modPage.locator('[data-forum-thread-state]').getAttribute('data-forum-thread-state'),'open');
                    await openControls();
                    await modPage.locator('[data-forum-move-form] select').selectOption('90');
                    await submit('[data-forum-move-form] button');
                    assert.ok(await modPage.locator('[data-forum-moderation-status]').isVisible());
                    await modPage.goto(origin+'/board/cat/90',{waitUntil:'domcontentloaded'});
                    assert.equal(await modPage.locator('.rm-forum-topic a').filter({hasText:'CI moderation topic'}).count(),1);
                } finally {await nativeMod.close();}
                console.log('Isolated native thread moderation keyboard close reopen move and role isolation passed.');
                const reactionReader=await loginReader('ci-forum-reaction-reader@example.invalid');
                await a.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                const reactionId=await a.locator('[data-forum-reaction]').first().getAttribute('data-forum-reaction');
                const reactionSelector='[data-forum-reaction="'+reactionId+'"]';
                const state=async (page,total,own)=>{
                    const row=page.locator(reactionSelector);
                    await page.waitForFunction(({selector,total,own})=>{
                        const row=document.querySelector(selector);
                        return row?.querySelector('[data-reaction-count]')?.dataset.reactionCount===String(total)
                            && (own===null ? !row.querySelector('button') : row.querySelector('button')?.getAttribute('aria-pressed')===String(own));
                    },{selector:reactionSelector,total,own});
                    return row;
                };
                const change=async (page,total,own)=>{
                    const button=page.locator(reactionSelector+' button');
                    await button.focus();
                    const [response]=await Promise.all([
                        page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===modPath+'/reaction/'+reactionId),
                        page.keyboard.press('Enter')
                    ]);
                    assert.equal(response.status(),302);
                    await page.waitForURL(u=>u.pathname===modPath&&u.hash==='#c'+reactionId);
                    await state(page,total,own);
                };
                await state(a,0,false);
                await change(a,1,true);
                await reactionReader.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                await state(reactionReader,1,false);
                await change(reactionReader,2,true);
                await a.reload({waitUntil:'domcontentloaded'});
                const ownReaction=await state(a,2,true);
                for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
                    await a.setViewportSize({width,height:900});
                    await a.locator('#rm-theme-footer').selectOption(theme);
                    await a.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await ownReaction.locator('button').isVisible());
                    assert.ok(await a.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                }
                await b.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                await state(b,2,null);
                const nativeReaction=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,storageState:await readContexts[0].storageState()});
                try{
                    await nativeReaction.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
                    const nativePage=await nativeReaction.newPage();
                    await nativePage.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                    await state(nativePage,2,true);
                    await change(nativePage,1,false);
                } finally {await nativeReaction.close();}
                await reactionReader.reload({waitUntil:'domcontentloaded'});
                await state(reactionReader,1,true);
                await change(reactionReader,0,false);
                console.log('Isolated idempotent forum reaction navigation, two-account state, public totals and native withdrawal passed.');
                // A fresh reader follows a multipage topic after seeing only page 2.
                const subscriptionList=origin+'/board/subscriptions';
                const subscribedRow=(page,id)=>page.locator('[data-subscribed-thread="'+id+'"]');
                const submitSubscription=async(page,button)=>{
                    await button.focus();
                    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.keyboard.press('Enter')]);
                    await page.waitForURL(subscriptionList);
                };
                const topicId=threadUrl.split('/').pop();
                const modId=modPath.split('/').pop();
                await reactionReader.goto(origin+threadUrl+'?page=2',{waitUntil:'domcontentloaded'});
                const follow=reactionReader.locator('[data-forum-subscription="'+topicId+'"] button');
                assert.equal(await follow.getAttribute('aria-pressed'),'false');
                await submitSubscription(reactionReader,follow);
                const ownSubscription=subscribedRow(reactionReader,topicId);
                await ownSubscription.waitFor({state:'visible'});
                assert.equal(await reactionReader.locator('[data-subscribed-thread]').count(),1);
                const unread=ownSubscription.locator('[data-subscription-unread]');
                assert.equal(new URL(await unread.getAttribute('href'),origin).searchParams.get('post'),firstId);
                await b.goto(origin+modPath+'?page=1',{waitUntil:'domcontentloaded'});
                await submitSubscription(b,b.locator('[data-forum-subscription="'+modId+'"] button'));
                assert.equal(await subscribedRow(b,modId).count(),1);
                assert.equal(await subscribedRow(b,topicId).count(),0);
                await reactionReader.reload({waitUntil:'domcontentloaded'});
                assert.equal(await subscribedRow(reactionReader,modId).count(),0);
                for(const width of [320,390,768,1024,1440])for(const theme of ['classic','modern']){
                    await reactionReader.setViewportSize({width,height:900});
                    await reactionReader.locator('#rm-theme-footer').selectOption(theme);
                    await reactionReader.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                    assert.ok(await unread.isVisible());
                    assert.ok(await reactionReader.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
                }
                await unread.focus();
                await Promise.all([reactionReader.waitForURL(u=>u.searchParams.get('page')==='1'&&u.hash==='#c'+firstId),reactionReader.keyboard.press('Enter')]);
                await reactionReader.locator('#c'+firstId).waitFor({state:'visible'});
                assert.equal(await follow.getAttribute('aria-pressed'),'true');
                await reactionReader.goto(subscriptionList,{waitUntil:'domcontentloaded'});
                assert.equal(await ownSubscription.locator('[data-subscription-unread]').count(),0);
                const nativeSub=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,storageState:await readContexts[2].storageState()});
                try{
                    await nativeSub.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
                    const nativePage=await nativeSub.newPage();
                    await nativePage.goto(subscriptionList,{waitUntil:'domcontentloaded'});
                    await submitSubscription(nativePage,subscribedRow(nativePage,topicId).locator('button'));
                    assert.equal(await nativePage.locator('[data-subscribed-thread]').count(),0);
                } finally {await nativeSub.close();}
                await b.reload({waitUntil:'domcontentloaded'});
                assert.equal(await subscribedRow(b,modId).count(),1);
                await submitSubscription(b,subscribedRow(b,modId).locator('button'));
                assert.equal(await b.locator('[data-subscribed-thread]').count(),0);
                console.log('Isolated private forum subscriptions, two-account lists, exact unread navigation and native unsubscribe passed.');
            } finally {for(const ctx of readContexts) await ctx.close();}
        } finally {await permalinkContext.close();}
        console.log('Isolated multipage forum permalinks resolve exact posts and reject cross-thread IDs.');
        console.log('Isolated forum category creation, ordering, confirmed empty-category deletion and poll creation passed.');
        console.log('Isolated role and permission creation, assignment, confirmed removal and responsive management passed.');
        console.log('Isolated user ban, unban and responsive moderation passed.');
        // Resolve the synthetic author's id using the same existing autocomplete endpoint.
        const historyAuthors=await page.evaluate(async ()=>(await fetch('/ac_user/ci-browser-session')).json());
        assert.equal(historyAuthors.length,1);
        assert.equal((await page.goto(origin+'/users/'+historyAuthors[0].id+'/comments',{waitUntil:'domcontentloaded'})).status(),200);
        assert.ok(await page.locator('[data-user-comment]').count()>0);
        await contributeLayout('user comment history');
        console.log('Isolated public user comment history and responsive layout passed.');
        assert.equal((await page.goto(origin+'/search',{waitUntil:'domcontentloaded'})).status(),200);
        await contributeLayout('search form');
        const searchField=page.locator('#rm-page-term');
        await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
        await searchField.fill('Synthetic');
        const searchOptions=page.locator('#rm-page-results [role=option]');
        await searchOptions.first().waitFor();
        assert.ok(!(await searchOptions.allTextContents()).some(label=>label.includes('Synthetic Restricted Game')));
        await searchField.press('ArrowDown');
        assert.ok(await searchField.getAttribute('aria-activedescendant'));
        await searchField.press('Escape');
        const suggestionIds=await page.evaluate(async()=>{
            const response=await fetch('/ac_search_new/Synthetic',{headers:{Accept:'application/json'},cache:'no-store'});
            if(!response.ok)throw Error('Search suggestion failed');
            return (await response.json()).map(row=>String(row.id));
        });
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        assert.equal(new URL(page.url()).pathname,'/search/relevance/asc/Synthetic');
        assert.ok(await page.locator('[data-search-count]').isVisible());
        const searchIds=await page.locator('[data-catalog-game]').evaluateAll(es=>es.map(e=>e.getAttribute('data-catalog-game')));
        assert.deepEqual(searchIds.slice(0,suggestionIds.length),suggestionIds);
        assert.ok(await page.locator('.rm-catalog-row').filter({hasText:'Synthetic Public Game'}).count()>0);
        assert.ok(!(await page.locator('main').innerText()).includes('Synthetic Restricted Game'));
        await contributeLayout('search results');
        await page.locator('[data-search-category=forum]').click();
        await page.waitForURL(u=>u.searchParams.get('category')==='forum');
        const categorySearch=page.locator('main form[role=search]');
        assert.equal(await categorySearch.locator('[name=category]').inputValue(),'forum');
        const categoryInput=categorySearch.locator('[name=term]');
        await categoryInput.fill('CI poll topic');
        await page.locator('#rm-page-results [data-suggestion-category=forum]').first().waitFor();
        assert.equal(await page.locator('#rm-page-results [data-suggestion-category]:not([data-suggestion-category=forum])').count(),0);
        await categoryInput.press('ArrowDown');
        assert.ok(await categoryInput.getAttribute('aria-activedescendant'));
        await categoryInput.press('Escape');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),categorySearch.locator('button[type=submit]').click()]);
        assert.equal(new URL(page.url()).searchParams.get('category'),'forum');
        assert.equal(await page.locator('[data-search-category][aria-current=true]').getAttribute('data-search-category'),'forum');
        const topic=page.locator('[data-category-result] h3 a').filter({hasText:'CI poll topic'});
        assert.ok(await topic.isVisible());
        await contributeLayout('forum search category');
        const globalField=page.locator('#rm-global-term');
        await globalField.fill('CI poll topic');
        await page.locator('#rm-global-results [data-suggestion-category=forum]').first().waitFor();
        assert.ok((await page.locator('#rm-global-results [role=option]').count())<=8);
        await globalField.press('Escape');
        await categoryInput.fill('');
        await categoryInput.fill('CI poll topic');
        await page.locator('#rm-page-results [data-suggestion-category=forum]').first().waitFor();
        await categoryInput.press('ArrowDown');
        await Promise.all([page.waitForURL(u=>u.pathname.startsWith('/board/thread/')),categoryInput.press('Enter')]);
        await page.goto(origin+'/search/relevance/asc/CI%20poll%20topic?category=forum',{waitUntil:'domcontentloaded'});
        await page.locator('[data-search-category=developers]').click();
        await page.waitForURL(u=>u.searchParams.get('category')==='developers');
        assert.ok(await page.locator('main [data-state="empty"]').isVisible());
        await page.goto(origin+'/search/title/asc/no-ci-match-827364',{waitUntil:'domcontentloaded'});
        assert.ok(await page.locator('main [data-state="empty"]').isVisible());
        await contributeLayout('search empty');
        // Reserved characters must survive suggestions, native form POST and category links.
        const literalTerm='CI missing / ? # %_ + %2F & Über';
        const literalInput=page.locator('#rm-page-term');
        const [literalSuggestion]=await Promise.all([
            page.waitForResponse(r=>new URL(r.url()).pathname==='/ac_search_new'&&new URL(r.url()).searchParams.get('term')===literalTerm),
            literalInput.fill(literalTerm)
        ]);
        assert.equal(literalSuggestion.status(),200);
        assert.deepEqual(await literalSuggestion.json(),[]);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        assert.equal(new URL(page.url()).searchParams.get('term'),literalTerm);
        assert.equal(await literalInput.inputValue(),literalTerm);
        await page.locator('.rm-catalog-sorting a[href*="/search/title/"]').first().click();
        await page.waitForURL(u=>u.pathname.startsWith('/search/title/')&&u.searchParams.get('term')===literalTerm);
        await page.locator('[data-search-category=forum]').click();
        await page.waitForURL(u=>u.searchParams.get('category')==='forum'&&u.searchParams.get('term')===literalTerm);
        assert.equal(await literalInput.inputValue(),literalTerm);
        console.log('Isolated literal search URL transport, suggestions, sorting and category navigation passed.');
        await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
        const {checkSearchComposition}=require('./search-composition-browser.cjs');
        await checkSearchComposition(page,origin,'[data-rm-page-search]');
        await checkSearchComposition(page,origin,'[data-rm-global-search]');
        console.log('Isolated search composition, Unicode bound, abort and stale response suppression passed.');
        const nativeSearch=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,viewport:{width:320,height:900}});
        await nativeSearch.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        try {
            const guestSearch=await nativeSearch.newPage();
            await guestSearch.goto(origin+'/search',{waitUntil:'domcontentloaded'});
            await guestSearch.locator('#rm-page-term').fill('Synthetic');
            await Promise.all([guestSearch.waitForNavigation({waitUntil:'domcontentloaded'}),guestSearch.locator('[data-rm-page-search] button[type=submit]').click()]);
            assert.ok(await guestSearch.locator('[data-search-count]').isVisible());
            assert.ok((await guestSearch.locator('main').innerText()).includes('Synthetic Public Game'));
            assert.ok(!(await guestSearch.locator('main').innerText()).includes('Synthetic Restricted Game'));
        } finally {await nativeSearch.close();}
        await page.goto(origin+'/search?category=forum',{waitUntil:'domcontentloaded'});
        const historyPanel=page.locator('[data-rm-search-history]');
        const historyToggle=page.locator('#rm-history-enable');
        const historyKey='rmarchiv.search-history.v1';
        const historyState=()=>page.evaluate(k=>JSON.parse(localStorage.getItem(k)),historyKey);
        await historyPanel.waitFor();
        assert.equal(await historyToggle.isChecked(),false);
        assert.equal(await historyState(),null);
        await historyToggle.check();
        await page.locator('#rm-page-term').fill('CI poll topic');
        assert.deepEqual((await historyState()).items,[]);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        assert.deepEqual((await historyState()).items,[{term:'CI poll topic',category:'forum'}]);
        await page.reload({waitUntil:'domcontentloaded'});
        await page.locator('[data-history-replay]').first().waitFor();
        await contributeLayout('local search history');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-history-replay]').first().click()]);
        assert.equal(new URL(page.url()).searchParams.get('category'),'forum');
        assert.equal((await historyState()).items.length,1);
        await page.locator('[data-history-remove]').first().click();
        assert.deepEqual((await historyState()).items,[]);
        await page.locator('#rm-page-term').fill('CI poll topic');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        await historyToggle.uncheck();
        assert.equal(await historyState(),null);
        assert.equal(await page.locator('[data-history-replay]').count(),0);
        console.log('Isolated opt-in search history, category replay, deletion and responsive layout passed.');
        await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
        const aliasInput=page.locator('#rm-page-term');
        await aliasInput.fill('CI historical alternate title');
        await page.locator('#rm-page-results [data-suggestion-category=games]').first().waitFor();
        assert.ok((await page.locator('#rm-page-results').textContent()).includes('Synthetic Public Game'));
        await aliasInput.press('Escape');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        assert.ok(await page.locator('[data-catalog-game]').filter({hasText:'Synthetic Public Game'}).count());
        await contributeLayout('published alias search');
        const unpublished=await page.evaluate(async()=> (await fetch('/ac_search_new/CI%20unpublished%20alternate%20title?category=all')).json());
        assert.deepEqual(unpublished,[]);
        console.log('Isolated published alias suggestions and canonical search results passed.');
        await page.goto(origin+'/search',{waitUntil:'domcontentloaded'});
        await page.locator('#rm-page-term').fill('CI historical alternate titel');
        await page.locator('#rm-page-results [data-suggestion-category=games]').first().waitFor();
        assert.ok((await page.locator('#rm-page-results').textContent()).includes('Synthetic Public Game'));
        await page.locator('#rm-page-term').press('Escape');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
        assert.ok(await page.locator('[data-search-fuzzy]').isVisible());
        assert.ok(await page.locator('[data-catalog-game]').filter({hasText:'Synthetic Public Game'}).count());
        await contributeLayout('typo fallback search');
        console.log('Isolated typo fallback in published aliases, suggestions and results passed.');
        // The competing-field ranking journey runs in its own final CI fixture phase.
        assert.equal((await page.goto(origin+'/tags',{waitUntil:'domcontentloaded'})).status(),200);
        await contributeLayout('tag index');
        await page.locator('[data-tag-card] a').filter({hasText:'CI discovery tag'}).click();
        await page.waitForURL(/\/tags\/game\/\d+$/);
        assert.ok(await page.locator('[data-tag-count]').isVisible());
        assert.ok((await page.locator('main').innerText()).includes('Synthetic Public Game'));
        await contributeLayout('tag detail');
        await page.setViewportSize({width:1440,height:900});
        console.log('Isolated native search, visibility, empty state and tag navigation passed.');
        assert.equal((await page.goto(origin+'/stats')).status(),200);
        await page.waitForFunction(()=>window.Chart?.getChart('releasePerYear'));
        await contributeLayout('statistics');
        assert.equal(await page.locator('.rm-file-stats tbody tr').count(),5);
        const statsData=page.locator('[data-stat-data]').first();
        await statsData.locator('summary').focus();
        await page.keyboard.press('Enter');
        assert.ok(await statsData.locator('table').isVisible());
        await page.keyboard.press('Enter');
        const noJsStats=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,viewport:{width:320,height:900}});
        await noJsStats.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        try {
            const guestStats=await noJsStats.newPage();
            assert.equal((await guestStats.goto(origin+'/stats')).status(),200);
            assert.ok(await guestStats.locator('[data-stat-data] table').first().isVisible());
            assert.equal(await guestStats.locator('[data-stat-chart]:not([hidden])').count(),0);
            assert.ok(await guestStats.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
        } finally {await noJsStats.close();}
        console.log('Isolated statistics charts, keyboard data and no-JS fallback passed.');
        // Real CKEditor upload in an isolated private message.
        const recipients = await page.evaluate(async () => (await fetch('/ac_user/ci-browser-recipient')).json());
        assert.equal(recipients.length, 1);
        await page.goto(origin + '/messages/create?preselect[]=' + recipients[0].id, { waitUntil: 'domcontentloaded' });
        await page.waitForFunction(() => window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized === 'ready');
        assert.equal(await page.locator('#msg').getAttribute('data-upload-url'), '/attachment/message');
        for (const width of [320,390,768,1024,1440]) {
            await page.setViewportSize({width,height:900});
            for (const theme of ['classic','modern']) {
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                const composeLayout = await page.evaluate(() => {
                    const form = document.querySelector('.rm-editorial-form');
                    const bounds = form.getBoundingClientRect();
                    const overflowing = [...form.querySelectorAll('.card-body, .ck-editor, .recipient-section, #recipient-list, .aa-Form')]
                        .filter(el => el.getBoundingClientRect().right > bounds.right + 1)
                        .map(el => el.className || el.id);
                    const outside = [...document.querySelectorAll('body *')]
                        .filter(el => el.getBoundingClientRect().right > innerWidth + 1 && el.getBoundingClientRect().width > 0)
                        .slice(0, 12).map(el => ({ tag: el.tagName, class: el.getAttribute('class'), right: Math.round(el.getBoundingClientRect().right) }));
                    return { overflow: document.documentElement.scrollWidth - innerWidth, overflowing, outside };
                });
                assert.ok(composeLayout.overflow <= 1 && composeLayout.overflowing.length === 0,
                    'message compose overflow '+width+' '+theme+' '+JSON.stringify(composeLayout));
                assert.ok(await page.locator('label[for="inputSubject"]').isVisible());
            }
        }
        await page.setViewportSize({width:1440,height:900});
        await page.locator('#inputSubject').fill('CI private image');
        const uploadFixture = (browserPage, editorName = 'msg') => browserPage.evaluate(async name => {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 16;
            canvas.getContext('2d').fillRect(0, 0, 16, 16);
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
            window.rmarchivEditors[name].execute('uploadImage', { file: [new File([blob], 'fixture.png', { type: 'image/png' })] });
        }, editorName);
        await uploadFixture(page);
        await page.waitForFunction(() => window.rmarchivEditors.msg.getData().includes('/storage/message-attachments/'));
        const body = await page.evaluate(() => window.rmarchivEditors.msg.getData());
        const privatePath = body.match(/\/storage\/message-attachments\/[a-f0-9-]+\.png/)[0];
        const fetchMedia = (browserPage, path) => browserPage.evaluate(async url => {
            const response = await fetch(url);
            return { status: response.status, cache: response.headers.get('cache-control'), type: response.headers.get('content-type') };
        }, path);
        assert.equal((await fetchMedia(page, privatePath)).status, 200);
        const recipientContext = await newContext();
        const recipientPage = await recipientContext.newPage();
        await recipientPage.goto(origin + '/login', { waitUntil: 'domcontentloaded' });
        assert.equal((await fetchMedia(recipientPage, privatePath)).status, 404);
        await Promise.all([
            page.waitForURL(origin + '/messages'),
            page.locator('form[action$="/messages"] button.btn-primary[type=submit]').click(),
        ]);
        assert.equal((await fetchMedia(recipientPage, privatePath)).status, 404);
        await recipientPage.locator('#email').fill('ci-browser-recipient@example.invalid');
        await recipientPage.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([
            recipientPage.waitForURL(url => url.pathname !== '/login'),
            recipientPage.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        const media = await fetchMedia(recipientPage, privatePath);
        assert.equal(media.status, 200);
        assert.equal(media.cache, 'no-store, private');
        assert.equal(media.type, 'image/png');
        await page.goto(origin+'/messages');
        assert.equal(await page.locator('.rm-pm-thread').count(),1);
        const conversation = await page.locator('.rm-pm-thread .media-heading a').getAttribute('href');
        assert.equal((await page.goto(conversation)).status(),200);
        assert.equal(await page.locator('.rm-pm-own').count(),1);
        assert.ok(await page.locator('#pm-reply').isVisible());
        await recipientPage.goto(origin+'/messages');
        assert.equal(await recipientPage.locator('.rm-pm-unread').count(),1);
        await recipientPage.goto(conversation);
        assert.equal(await recipientPage.locator('.rm-pm-own').count(),0);
        // Selecting a recent recipient must not submit the same ID twice.
        await page.goto(origin+'/messages/create?preselect[]='+recipients[0].id);
        const recent = page.locator('.latest-overview input[value="'+recipients[0].id+'"]');
        await recent.waitFor();
        await page.waitForFunction(()=>!document.querySelector('.latest-overview input')?.hasAttribute('name'));
        assert.equal(await recent.isChecked(),true);
        const selected = () => page.locator('form[action$="/messages"]').evaluate(form=>new FormData(form).getAll('recipients[]'));
        assert.deepEqual(await selected(),[String(recipients[0].id)]);
        await recent.uncheck();
        assert.deepEqual(await selected(),[]);
        await recent.check();
        assert.deepEqual(await selected(),[String(recipients[0].id)]);
        console.log('Isolated private message image upload, recipient access and conversation layout passed.');

        // News drafts and reports use private context-specific upload endpoints.
        for (const kind of ['news', 'report']) {
            let path = '/news/create';
            if (kind === 'report') {
                const catalog = await page.evaluate(async () => (await fetch('/api/v3/games')).json());
                const game = catalog.data.find(game => game.title === 'Synthetic Public Game');
                assert.ok(game);
                path = '/reports/add/game/' + game.id;
            }
            assert.equal((await page.goto(origin + path, { waitUntil: 'domcontentloaded' })).status(), 200);
            await page.waitForFunction(() => window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized === 'ready');
            assert.equal(await page.locator('#msg').getAttribute('data-upload-url'), '/attachment/content/' + kind);
            const reportLayout = async label => {
                for (const width of [320,390,768,1024,1440]) {
                    await page.setViewportSize({width,height:900});
                    for(const theme of ['classic','modern']){
                        await page.locator('#rm-theme-footer').selectOption(theme);
                        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Report '+label+' overflow '+width+' '+theme);
                    }
                }
            };
            if(kind==='report') await reportLayout('form');
            if (kind === 'news') {
                await page.locator('#title').fill('CI private news image');
                await page.locator('#cat').fill('General');
            }
            await uploadFixture(page);
            await page.waitForFunction(() => window.rmarchivEditors.msg.getData().includes('/storage/content-attachments/'));
            const markdown = await page.evaluate(() => window.rmarchivEditors.msg.getData());
            const mediaPath = markdown.match(/\/storage\/content-attachments\/[a-f0-9-]+\.png/)[0];
            assert.equal((await fetchMedia(page, mediaPath)).status, 200);
            assert.equal((await fetchMedia(recipientPage, mediaPath)).status, 404);
            await Promise.all([
                page.waitForURL(url => kind === 'news' ? /^\/news\/\d+$/.test(url.pathname) : url.pathname === '/reports'),
                page.locator('form:has(#msg) :is(input,button)[type=submit]').click(),
            ]);
            assert.equal((await fetchMedia(page, mediaPath)).status, 200);
            assert.equal((await fetchMedia(recipientPage, mediaPath)).status, 404);
            assert.ok((await page.content()).includes(mediaPath));
            if(kind==='report'){
                await reportLayout('overview');
                assert.ok(await page.locator('.rm-report-card').filter({hasText:mediaPath}).count());
            }
            console.log('Isolated private ' + kind + ' image upload and owner access passed.');
        }
        // Authorized game and event editors use the same context-aware uploader.
        const editorContext = await newContext();
        const editorPage = await editorContext.newPage();
        await editorPage.goto(origin + '/login', { waitUntil: 'domcontentloaded' });
        await editorPage.locator('#email').fill('ci-browser-editor@example.invalid');
        await editorPage.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([
            editorPage.waitForURL(url => url.pathname !== '/login'),
            editorPage.locator('form[action$="/login"] button[type=submit]').click(),
        ]);
        // Native game submission fields plus the optional separate developer search.
        assert.equal((await editorPage.goto(origin+'/games/create')).status(),200);
        const gameForm=editorPage.locator('.rm-game-create-form');
        const devSearch=editorPage.locator('#row_developer .aa-Input');
        await devSearch.waitFor({state:'visible'});
        await editorPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        assert.equal(await editorPage.locator('main form form').count(),0);
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                await editorPage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Game submission overflow '+width+' '+theme);
            }
        }
        await devSearch.fill('CI existing developer');
        await editorPage.locator('.aa-Item').filter({hasText:'CI existing developer'}).first().click();
        await editorPage.waitForFunction(()=>document.querySelector('#developer')?.value==='CI existing developer');
        await gameForm.locator('#maker').selectOption({index:1});
        await gameForm.locator('#language').selectOption('en');
        await gameForm.locator('#license').selectOption({index:1});
        await gameForm.locator('#subtitle').fill('CI subtitle');
        await gameForm.locator('#atelier_id').fill('0');
        await editorPage.evaluate(()=>window.rmarchivEditors.msg.setData('Synthetic game description'));
        await gameForm.locator('#title').evaluate(el=>el.removeAttribute('required'));
        await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            gameForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(await gameForm.locator('#title').getAttribute('aria-invalid'),'true');
        assert.equal(await gameForm.locator('#developer').inputValue(),'CI existing developer');
        assert.equal(await gameForm.locator('#subtitle').inputValue(),'CI subtitle');
        await gameForm.locator('#title').fill('CI submitted game');
        await Promise.all([
            editorPage.waitForURL(url=>/^\/games\/success\/\d+$/.test(url.pathname)),
            gameForm.locator('button[type=submit]').click(),
        ]);
        const createdGame= new URL(editorPage.url()).pathname.split('/').pop();
        assert.equal((await editorPage.goto(origin+'/games/'+createdGame)).status(),200);
        assert.ok(await editorPage.locator('main').textContent().then(t=>t.includes('CI submitted game') && t.includes('CI existing developer')));
        console.log('Isolated game submission, selection, validation and persistence passed.');
        const createdDetail=origin+'/games/'+createdGame;
        const reviewForm=editorPage.locator('[data-review-form]');
        assert.ok(await reviewForm.isVisible());
        assert.equal(await reviewForm.locator('textarea,input[name=msg]').count(),0);
        await Promise.all([editorPage.waitForURL(createdDetail+'#game-reviews'),reviewForm.locator('button[value=up]').click()]);
        assert.equal(await editorPage.locator('[data-review-up]').getAttribute('data-review-up'),'1');
        assert.ok(await editorPage.locator('[data-review-already]').isVisible());
        assert.equal(await editorPage.locator('#game-reviews [data-game-review]').count(),1);
        assert.ok(!(await editorPage.locator('main').innerText()).includes('@props('));
        await editorPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        await editorPage.evaluate(()=>window.rmarchivEditors.msg.setData('CI synthetic ordinary comment'));
        await Promise.all([editorPage.waitForURL(createdDetail+'#game-comments'),editorPage.locator('#rm-comment-submit').click()]);
        assert.equal(await editorPage.locator('#game-comments [data-game-comment]').count(),1);
        assert.equal(await editorPage.locator('[data-review-up]').getAttribute('data-review-up'),'1');
        assert.equal(await editorPage.locator('#game-comments [data-game-review]').count(),0);
        assert.ok(!(await editorPage.locator('#game-reviews').innerText()).includes('CI synthetic ordinary comment'));
        console.log('Isolated game review and separate discussion submission passed.');
        // Versions: upload an inert ZIP fixture through the real staging endpoint.
        const versionsUrl=origin+'/games/'+createdGame+'/gamefiles';
        assert.equal((await editorPage.goto(versionsUrl)).status(),200);
        const versionsLayout=async label=>{
            for(const width of [320,390,768,1024,1440]){
                await editorPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await editorPage.locator('#rm-theme-footer').selectOption(theme);
                    await editorPage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                    assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Gamefile '+label+' overflow '+width+' '+theme);
                }
            }
        };
        await versionsLayout('empty');
        const versionForm=editorPage.locator('form[data-gamefile-form]');
        const versionSave=versionForm.locator('[data-gamefile-save]');
        assert.ok(await versionSave.isDisabled());
        await versionForm.locator('#filetype').selectOption({index:1});
        await versionForm.locator('#version').fill('CI version 1.0');
        await versionForm.locator('#releasedate_day').selectOption('1');
        await versionForm.locator('#releasedate_month').selectOption('2');
        await versionForm.locator('#releasedate_year').selectOption('2000');
        await versionForm.locator('#language').selectOption({index:1});
        await versionForm.locator('#notes').fill('CI version notes');
        const archiveBytes=Buffer.from('UEsDBBQAAAAAAJGpgl0vd7KZEQAAABEAAAALAAAAZml4dHVyZS50eHRzeW50aGV0aWMgdmVyc2lvblBLAQIUAxQAAAAAAJGpgl0vd7KZEQAAABEAAAALAAAAAAAAAAAAAACAAQAAAABmaXh0dXJlLnR4dFBLBQYAAAAAAQABADkAAAA6AAAAAAA=','base64');
        const uploadArchive=async()=>{
            const [response]=await Promise.all([
                editorPage.waitForResponse(r=>r.url()===versionsUrl+'/upload' && r.request().method()==='POST'),
                versionForm.locator('#fine-uploader input[type=file]').setInputFiles({name:'fixture.zip',mimeType:'application/zip',buffer:archiveBytes}),
            ]);
            assert.equal(response.status(),200);
            const staged=await response.json();
            assert.equal(staged.success,true);
            await editorPage.waitForFunction(uuid=>document.querySelector('#fine-uploader input[name=uuid]')?.value===uuid,staged.uuid);
            assert.equal(await versionForm.locator('input[name=uuid]').count(),1);
            assert.ok(await versionSave.isEnabled());
        };
        await uploadArchive();
        await versionForm.locator('#gamefile-upload-reset').click();
        assert.equal(await versionForm.locator('input[name=uuid]').count(),0);
        assert.ok(await versionSave.isDisabled());
        await uploadArchive();
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),versionSave.click()]);
        assert.equal(editorPage.url(),versionsUrl);
        const versionCard=editorPage.locator('.rm-gamefile-card').filter({hasText:'CI version 1.0'});
        assert.equal(await versionCard.count(),1);
        await versionsLayout('populated');
        await versionCard.locator('a[href*="/gamefiles/edit/"]').click();
        await versionsLayout('edit');
        assert.ok(await versionSave.isEnabled());
        await versionForm.locator('#version').fill('CI version 1.1');
        await Promise.all([editorPage.waitForURL(versionsUrl),versionSave.click()]);
        const editedVersion=editorPage.locator('.rm-gamefile-card').filter({hasText:'CI version 1.1'});
        assert.equal(await editedVersion.count(),1);
        const versionEditUrl=await editedVersion.locator('a[href*="/gamefiles/edit/"]').getAttribute('href');
        await editorPage.goto(versionEditUrl);
        await uploadArchive();
        await versionForm.locator('#version').fill('CI version 1.2');
        await Promise.all([editorPage.waitForURL(versionsUrl),versionSave.click()]);
        assert.equal(await editorPage.locator('.rm-gamefile-card').filter({hasText:'CI version 1.2'}).count(),1);
        assert.equal(await editorPage.locator('.rm-gamefile-card').count(),1);
        assert.equal((await editorPage.goto(origin+'/games/'+createdGame)).status(),200);
        const publicRelease=editorPage.locator('#game-downloads [data-release-id]').filter({hasText:'CI version 1.2'});
        assert.equal(await publicRelease.count(),1);
        assert.equal(await publicRelease.getAttribute('data-release-state'),'available');
        const releaseLink=publicRelease.locator('[data-release-download]');
        assert.equal(await releaseLink.count(),1);
        // Use the browser's isolated host mapping, not Node's public DNS resolver.
        const releaseHead=await releaseLink.evaluate(async link=>{
            if(link.origin!==location.origin)throw new Error('Unexpected release origin');
            return (await fetch(link.href,{method:'HEAD',credentials:'same-origin',redirect:'error'})).status;
        });
        assert.equal(releaseHead,200);
        await versionsLayout('public release overview');
        console.log('Isolated archive version upload, reset, publish, metadata edit, replacement, public release overview and responsive views passed.');
        // Native relation fields and separate autocomplete forms on the edit page.
        const editGameUrl=origin+'/games/'+createdGame+'/edit';
        assert.equal((await editorPage.goto(editGameUrl)).status(),200);
        const relationDev=editorPage.locator('#rm-relation-developer .aa-Input');
        const relationUser=editorPage.locator('#rm-relation-user .aa-Input');
        await relationDev.waitFor({state:'visible'});
        await relationUser.waitFor({state:'visible'});
        assert.equal(await editorPage.locator('main form form').count(),0);
        const developerForm=editorPage.locator('form[action$="/developer"]');
        await developerForm.locator('#developer').fill('CI additional developer');
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),developerForm.locator('button[type=submit]').click()]);
        assert.ok(await editorPage.locator('.rm-edit-relation-list').filter({hasText:'CI additional developer'}).count());
        await relationUser.fill('ci-browser-recipient');
        await editorPage.locator('.aa-Item').filter({hasText:'ci-browser-recipient'}).first().click();
        await editorPage.waitForFunction(()=>document.querySelector('#user')?.value==='ci-browser-recipient');
        const creditForm=editorPage.locator('form[action$="/credit"]');
        await creditForm.locator('#credit').selectOption({label:'CI contributor'});
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),creditForm.locator('button[type=submit]').click()]);
        assert.ok(await editorPage.locator('.rm-edit-relation-list').filter({hasText:'CI contributor'}).count());
        const screenshotUrl=origin+'/games/'+createdGame+'/screenshot/create/1';
        const [slotResponse]=await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            editorPage.locator('main a[href$="/screenshot/create/1"]').click(),
        ]);
        assert.equal(slotResponse.status(),200);
        assert.equal(editorPage.url(),screenshotUrl);
        await editorPage.locator('.rm-screenshot-slots').waitFor({state:'visible'});
        assert.equal(await editorPage.locator('.rm-screenshot-slots a').count(),16);
        await versionsLayout('screenshot empty');
        const screenshotForm=editorPage.locator('form[action*="/screenshot/upload/"]');
        const screenshotPng=Buffer.from(await editorPage.evaluate(()=>{
            const canvas=document.createElement('canvas');
            canvas.width=canvas.height=32;
            canvas.getContext('2d').fillRect(0,0,32,32);
            return canvas.toDataURL('image/png').split(',')[1];
        }),'base64');
        await screenshotForm.locator('#file').evaluate(el=>el.removeAttribute('required'));
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),screenshotForm.locator('button[type=submit]').click()]);
        assert.equal(await screenshotForm.locator('#file').getAttribute('aria-invalid'),'true');
        await screenshotForm.locator('#file').setInputFiles({name:'ci-screen.png',mimeType:'image/png',buffer:screenshotPng});
        await Promise.all([editorPage.waitForURL(origin+'/screenshot/upload/success/'+createdGame),screenshotForm.locator('button[type=submit]').click()]);
        assert.equal((await editorPage.goto(screenshotUrl)).status(),200);
        assert.equal(await editorPage.locator('.rm-screenshot-slot[aria-current=page] img').count(),1);
        await versionsLayout('screenshot occupied');
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),editorPage.locator('.rm-screenshot-slot[href$="/create/16"]').click()]);
        assert.equal(await editorPage.locator('.rm-screenshot-slot[aria-current=page]').getAttribute('href'),origin+'/games/'+createdGame+'/screenshot/create/16');
        await screenshotForm.locator('#file').setInputFiles({name:'ci-screen-16.png',mimeType:'image/png',buffer:screenshotPng});
        await Promise.all([editorPage.waitForURL(origin+'/screenshot/upload/success/'+createdGame),screenshotForm.locator('button[type=submit]').click()]);
        assert.equal((await editorPage.goto(origin+'/games/'+createdGame)).status(),200);
        assert.equal(await editorPage.locator('.carousel-inner img[src$="/screenshot/preview/16/960"]').count(),1);
        assert.equal(await editorPage.locator('.rm-game-thumbnails [data-bs-slide-to="1"] img[src$="/screenshot/preview/16/240"]').count(),1);
        const originalTrigger=editorPage.locator('.carousel-item.active [data-gallery-trigger]');
        await originalTrigger.focus();
        await editorPage.keyboard.press('Enter');
        const galleryDialog=editorPage.locator('[data-gallery-dialog]');
        await galleryDialog.waitFor({state:'visible'});
        await galleryDialog.locator('[data-gallery-original]').waitFor({state:'visible'});
        assert.equal(await galleryDialog.locator('[data-gallery-original]').evaluate(i=>i.naturalWidth),32);
        assert.ok(await galleryDialog.locator('[data-gallery-close]').evaluate(e=>e===document.activeElement));
        await editorPage.keyboard.press('ArrowRight');
        await editorPage.waitForFunction(()=>{const href=document.querySelector('[data-gallery-dialog] [data-gallery-link]')?.href; return href && new URL(href).pathname.endsWith('/screenshot/show/16/16') && new URL(href).searchParams.get('strict')==='1';});
        await galleryDialog.locator('[data-gallery-original]').waitFor({state:'visible'});
        await galleryDialog.locator('[data-gallery-zoom]').click();
        assert.equal(await galleryDialog.locator('[data-gallery-original]').evaluate(i=>i.clientWidth),32);
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            assert.ok(await galleryDialog.evaluate(e=>e.getBoundingClientRect().width<=innerWidth));
        }
        await editorPage.keyboard.press('Escape');
        await galleryDialog.waitFor({state:'hidden'});
        assert.ok(await originalTrigger.evaluate(e=>e===document.activeElement));
        console.log('Isolated game edit relations, screenshot upload, sparse slot gallery, original-size keyboard lightbox and responsive views passed.');
        // Report moderation is a distinct policy-gated page.
        assert.equal((await editorPage.goto(origin+'/reported/comments')).status(),200);
        const reportCard=editorPage.locator('.rm-report-card').filter({hasText:'CI moderation fixture'});
        assert.equal(await reportCard.count(),1);
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                await editorPage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Moderation overflow '+width+' '+theme);
            }
        }
        const reportNote = reportCard.locator('textarea[name=closed_remarks]');
        // Exercise server-side limits independently of native maxlength.
        await reportNote.evaluate(el=>el.removeAttribute('maxlength'));
        await reportNote.fill('n'.repeat(5001));
        await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            reportCard.locator('form[action$="/note"] button[type=submit]').click(),
        ]);
        assert.equal(await reportNote.getAttribute('aria-invalid'),'true');
        assert.equal((await reportNote.inputValue()).length,5001);
        await reportNote.fill('CI reviewed note');
        await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            reportCard.locator('form[action$="/note"] button[type=submit]').click(),
        ]);
        assert.equal(await reportCard.locator('textarea[name=closed_remarks]').inputValue(),'CI reviewed note');
        await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            reportCard.locator('form[action$="/status"] button[type=submit]').click(),
        ]);
        assert.equal(await reportCard.locator('.rm-report-status').getAttribute('data-status'),'closed');
        console.log('Isolated report moderation, note, status and responsive views passed.');
        // Events: existing admin-only access, actual form create/edit and registration.
        assert.equal((await editorPage.goto(origin+'/')).status(),200);
        assert.equal(await editorPage.locator('#rm-home-events').count(),1);
        assert.equal(await editorPage.locator('#rm-navigation a[href$="/events"]').count(),1);
        assert.equal((await editorPage.goto(origin+'/events')).status(),200);
        const eventLayout=async label=>{
            for(const width of [320,390,768,1024,1440]){
                await editorPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await editorPage.locator('#rm-theme-footer').selectOption(theme);
                    await editorPage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                    assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Event '+label+' overflow '+width+' '+theme);
                }
            }
        };
        await eventLayout('empty hub');
        assert.equal((await editorPage.goto(origin+'/events/create')).status(),200);
        await editorPage.waitForFunction(()=>window.rmarchivEditors?.desc && document.querySelector('#desc')?.dataset.editorInitialized==='ready');
        await eventLayout('create');
        const eventForm=editorPage.locator('.rm-event-form');
        const fixtureDate=days=>new Date(Date.now()+days*86400000).toISOString().slice(0,10);
        await eventForm.locator('#title').fill('CI community event');
        await editorPage.evaluate(()=>window.rmarchivEditors.desc.setData('Synthetic event description'));
        await eventForm.locator('#start').fill(fixtureDate(2)+'T12:00');
        await eventForm.locator('#end').fill(fixtureDate(3)+'T12:00');
        await eventForm.locator('#slots').fill('1');
        await eventForm.locator('#reg_allowed').check();
        await eventForm.locator('#reg_start').fill(fixtureDate(-1));
        await eventForm.locator('#reg_end').fill(fixtureDate(1));
        const [eventResponse]=await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            eventForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(eventResponse.status(),200);
        assert.match(new URL(editorPage.url()).pathname,/^\/events\/\d+$/);
        const eventUrl=editorPage.url();
        await eventLayout('detail');
        await editorPage.locator('main a[href$="/edit"]').click();
        await editorPage.waitForFunction(()=>window.rmarchivEditors?.desc && document.querySelector('#desc')?.dataset.editorInitialized==='ready');
        await eventLayout('edit');
        await eventForm.locator('#title').fill('CI community event edited');
        await Promise.all([editorPage.waitForURL(eventUrl),eventForm.locator('button[type=submit]').click()]);
        const registerUrl=await editorPage.locator('main a[href*="/events/register/"]').first().getAttribute('href');
        assert.equal((await editorPage.goto(registerUrl)).status(),200);
        await eventLayout('registration');
        await Promise.all([editorPage.waitForURL(eventUrl),eventForm.locator('button[type=submit]').click()]);
        assert.equal(await editorPage.locator('main a[href*="/events/register/"]').count(),0);
        assert.ok(await editorPage.locator('main .rm-event-status[data-status="full"]').count());
        assert.equal((await editorPage.goto(origin+'/events')).status(),200);
        await eventLayout('populated hub');
        assert.ok(await editorPage.locator('.rm-event-card').filter({hasText:'CI community event edited'}).count());
        console.log('Isolated event hub, create, edit, registration and responsive views passed.');
        // Awards: create website, award, category and game placement using actual forms.
        assert.equal((await editorPage.goto(origin+'/awards/create')).status(),200);
        await editorPage.locator('#row_awardpage .aa-Form').waitFor({state:'visible'});
        await editorPage.locator('#row_awardname .aa-Form').waitFor({state:'visible'});
        assert.equal(await editorPage.locator('main form form').count(),0,'Award searches must not be nested in POST forms');
        const awardPageForm = editorPage.locator('form[action$="/awards/store/page"]');
        const awardCatForm = editorPage.locator('form[action$="/awards/store/cat"]');
        const awardSubForm = editorPage.locator('form[action$="/awards/store/subcat"]');
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'Awards form overflow '+width+' '+theme);
                const ids = await editorPage.locator('main [id]').evaluateAll(nodes=>nodes.map(node=>node.id));
                assert.equal(new Set(ids).size,ids.length);
            }
        }
        const submitAwardForm = async form => {
            await Promise.all([
                editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
                form.locator('.rm-form-actions button[type=submit]').click(),
            ]);
        };
        await awardPageForm.locator('#awardpage-title').fill('CI Award Website');
        await submitAwardForm(awardPageForm);
        await awardCatForm.locator('#awardpage-id').selectOption({label:'CI Award Website'});
        await awardCatForm.locator('#awardname').fill('CI Award');
        await awardCatForm.locator('#awarddate_year').selectOption('2020');
        await submitAwardForm(awardCatForm);
        await awardSubForm.locator('#award').selectOption({label:'2020 – CI Award Website – CI Award'});
        await awardSubForm.locator('#awardsubcat').fill('CI Award Category');
        await submitAwardForm(awardSubForm);
        assert.equal((await editorPage.goto(origin+'/awards')).status(),200);
        await editorPage.getByRole('link',{name:'CI Award',exact:true}).click();
        await editorPage.locator('main a[href*="/awards/gameadd/"]').click();
        const awardGameForm=editorPage.locator('.rm-award-game-form');
        const awardGameSearch=awardGameForm.locator('#row_game input');
        await awardGameSearch.waitFor({state:'visible'});
        assert.equal(await editorPage.locator('main form form').count(),0);
        const awardCandidates=await editorPage.evaluate(async()=> {
            const response=await fetch('/ac_games/'+encodeURIComponent('Synthetic Public Game'));
            if(!response.ok) throw new Error('Award search HTTP '+response.status);
            return response.json();
        });
        const awardCandidate=awardCandidates.find(item=>item.value==='Synthetic Public Game');
        assert.ok(awardCandidate);
        await awardGameSearch.fill('Synthetic Public Game');
        await editorPage.locator('.aa-Item').filter({hasText:'Synthetic Public Game'}).first().click();
        // Algolia resolves its pre-selection input refresh asynchronously.
        await editorPage.waitForFunction(id=>document.querySelector('.rm-award-game-form #game')?.value===String(id),awardCandidate.id);
        assert.equal(await awardGameForm.locator('#game').inputValue(),String(awardCandidate.id));
        await awardGameForm.locator('#place').fill('1');
        await awardGameForm.locator('#desc').fill('CI placement notes');
        await submitAwardForm(awardGameForm);
        assert.ok(await editorPage.locator('.rm-catalog-row').filter({hasText:'CI placement notes'}).isVisible());
        console.log('Isolated award website, category and game placement passed.');
        // CDC: preserve native input and verify optional autocomplete selection.
        assert.equal((await editorPage.goto(origin+'/cdc/create')).status(),200);
        const cdcForm = editorPage.locator('.rm-cdc-form');
        const cdcSearch = cdcForm.locator('#row_game input');
        await cdcSearch.waitFor({state:'visible'});
        assert.equal(await editorPage.locator('main form form').count(),0);
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'CDC form overflow '+width+' '+theme);
            }
        }
        await cdcSearch.fill('Synthetic Public Game');
        await editorPage.locator('.aa-Item').filter({hasText:'Synthetic Public Game'}).first().click();
        await editorPage.waitForFunction(()=>document.querySelector('.rm-cdc-form #gamename')?.value==='Synthetic Public Game');
        assert.equal(await cdcForm.locator('#gamename').inputValue(),'Synthetic Public Game');
        await Promise.all([
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            cdcForm.locator('.rm-form-actions button[type=submit]').click(),
        ]);
        assert.equal((await editorPage.goto(origin+'/cdc')).status(),200);
        assert.ok(await editorPage.locator('.rm-catalog-row').filter({hasText:'Synthetic Public Game'}).locator('.rm-cdc-awarded time').isVisible());
        console.log('Isolated CDC search selection, submission and history passed.');
        // Shoutbox: warm home and history, post from the existing home form.
        await editorPage.goto(origin+'/', {waitUntil:'domcontentloaded'});
        const shoutForm = editorPage.locator('.rm-shout-form');
        const shoutDisclosure = editorPage.locator('details.rm-landing-disclosure').filter({has:shoutForm});
        await shoutDisclosure.locator('summary').click();
        await shoutForm.locator('#onelinermsg').fill('CI shoutbox fixture');
        const [shoutPost, shoutHome] = await Promise.all([
            editorPage.waitForResponse(r=>new URL(r.url()).pathname==='/shoutbox' && r.request().method()==='POST'),
            editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
            shoutForm.locator('button[type=submit]').click(),
        ]);
        assert.equal(shoutPost.status(),302,'Shoutbox POST must redirect successfully');
        assert.equal(shoutHome.status(),200,'Shoutbox redirect must render home');
        assert.equal(editorPage.url(),origin+'/');
        assert.ok(await editorPage.locator('.rm-shout-widget').textContent().then(t=>t.includes('CI shoutbox fixture')));
        assert.equal((await editorPage.goto(origin+'/shoutbox')).status(),200);
        assert.ok(await editorPage.locator('.rm-shout-entry').first().textContent().then(t=>t.includes('CI shoutbox fixture')));
        for(const width of [320,390,768,1024,1440]){
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'shoutbox overflow '+width+' '+theme);
            }
        }
        console.log('Isolated shoutbox post, fresh history and responsive layout passed.');
        // FAQ: actual editor, save, public keyboard disclosure and edit form.
        assert.equal((await editorPage.goto(origin + '/faq/create')).status(), 200);
        await editorPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        for (const width of [320,390,768,1024,1440]) {
            await editorPage.setViewportSize({width,height:900});
            for (const theme of ['classic','modern']) {
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                await editorPage.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'FAQ form overflow '+width+' '+theme);
            }
        }
        await editorPage.locator('#cat').fill('CI FAQ category');
        await editorPage.locator('#title').fill('CI FAQ question');
        await editorPage.evaluate(()=>window.rmarchivEditors.msg.setData('**CI FAQ answer**'));
        await Promise.all([
            editorPage.waitForURL(origin+'/faq'),
            editorPage.locator('form:has(#msg) button[type=submit]').click(),
        ]);
        const faqEntry = editorPage.locator('.rm-faq-item').filter({hasText:'CI FAQ question'});
        const faqSummary = faqEntry.locator('summary');
        await faqSummary.focus();
        await editorPage.keyboard.press('Enter');
        assert.ok(await faqEntry.locator('.rm-faq-answer').isVisible());
        await editorPage.keyboard.press('Enter');
        assert.equal(await faqEntry.locator('.rm-faq-answer').isVisible(),false);
        const faqEdit = await faqEntry.locator('.rm-faq-edit').getAttribute('href');
        assert.equal((await editorPage.goto(new URL(faqEdit,origin).href)).status(),200);
        assert.equal(await editorPage.locator('#title').inputValue(),'CI FAQ question');
        const noJsFaq = await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true,viewport:{width:320,height:900}});
        await noJsFaq.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        try {
            const guestFaq = await noJsFaq.newPage();
            assert.equal((await guestFaq.goto(origin+'/faq')).status(),200);
            const question = guestFaq.locator('.rm-faq-item').filter({hasText:'CI FAQ question'});
            await question.locator('summary').click();
            assert.ok(await question.locator('.rm-faq-answer').isVisible());
            assert.equal(await question.locator('.rm-faq-edit').count(),0);
            assert.ok(await guestFaq.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
        } finally { await noJsFaq.close(); }
        console.log('Isolated FAQ editor, keyboard disclosure and no-JS guest access passed.');
        // Resource wizard: actual POST transitions and server-side validation recovery.
        const wizardPath = origin + '/resources/create';
        assert.equal((await editorPage.goto(wizardPath)).status(), 200);
        const wizard = editorPage.locator('.rm-resource-wizard');
        const nextStep = async () => {
            await Promise.all([
                editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),
                wizard.locator('button[type=submit]').click(),
            ]);
        };
        const wizardLayout = async step => {
            assert.equal(await wizard.locator('input[name=step]').inputValue(),String(step+1));
            assert.equal(await wizard.locator('[role=progressbar]').first().getAttribute('aria-valuenow'),(step*25).toFixed(2));
            for (const width of [320,390,768,1024,1440]) {
                await editorPage.setViewportSize({width,height:900});
                for (const theme of ['classic','modern']) {
                    await editorPage.locator('#rm-theme-footer').selectOption(theme);
                    assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),
                        'resource wizard overflow '+step+' '+width+' '+theme);
                }
            }
        };
        await wizardLayout(1);
        await wizard.locator('#type').selectOption('gfx');
        await nextStep();
        await wizardLayout(2);
        await wizard.locator('#cat').selectOption('charset');
        await nextStep();
        await wizardLayout(3);
        await wizard.locator('#title').fill('CI resource wizard');
        await wizard.locator('#desc').fill('Synthetic description');
        await wizard.locator('#content_type').selectOption('url');
        await nextStep();
        await wizardLayout(4);
        await wizard.locator('#url').fill('ftp://example.invalid/resource');
        await nextStep();
        assert.equal(await wizard.locator('#url').inputValue(),'ftp://example.invalid/resource');
        assert.equal(await wizard.locator('#url').getAttribute('aria-invalid'),'true');
        assert.equal(await wizard.locator('input[name=title]').inputValue(),'CI resource wizard');
        assert.equal(await wizard.locator('input[name=desc]').inputValue(),'Synthetic description');
        assert.ok(await wizard.locator('#url-error').isVisible());
        console.log('Isolated resource wizard steps, responsive layout and URL error recovery passed.');
        // File branch: use the real FineUploader multipart request, not a mock.
        assert.equal((await editorPage.goto(wizardPath)).status(),200);
        await wizard.locator('#type').selectOption('gfx');
        await nextStep();
        await wizard.locator('#cat').selectOption('charset');
        await nextStep();
        await wizard.locator('#title').fill('CI resource image fixture');
        await wizard.locator('#desc').fill('Synthetic upload description');
        await wizard.locator('#content_type').selectOption('image');
        await nextStep();
        const fileInput = wizard.locator('#fine-uploader input[type=file]');
        await fileInput.waitFor({state:'attached'});
        await wizardLayout(4);
        const png = Buffer.from(await editorPage.evaluate(() => {
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 16;
            canvas.getContext('2d').fillRect(0,0,16,16);
            return canvas.toDataURL('image/png').split(',')[1];
        }), 'base64');
        const uploadResponse = editorPage.waitForResponse(r => new URL(r.url()).pathname === '/resources/upload' && r.request().method() === 'POST');
        await fileInput.setInputFiles({name:'ci-resource-fixture.png',mimeType:'image/png',buffer:png});
        const staged = await uploadResponse;
        assert.equal(staged.status(),200);
        const stagedData = await staged.json();
        assert.equal(stagedData.success,true);
        await wizard.locator('input[name=uuid]').waitFor({state:'attached'});
        assert.equal(await wizard.locator('input[name=uuid]').count(),1);
        assert.equal(await wizard.locator('input[name=uuid]').inputValue(),stagedData.uuid);
        assert.equal(await wizard.locator('input[name=ext]').inputValue(),'png');
        await wizardLayout(4);
        await Promise.all([
            editorPage.waitForURL(origin+'/resources'),
            wizard.locator('button[type=submit]').click(),
        ]);
        assert.ok(await editorPage.getByRole('link',{name:'CI resource image fixture',exact:true}).isVisible());
        console.log('Isolated resource wizard file upload and publication passed.');
        await editorPage.getByRole('link',{name:'CI resource image fixture',exact:true}).click();
        await editorPage.waitForFunction(()=>document.querySelector('#msg')?.dataset.editorInitialized==='ready');
        assert.equal(await editorPage.locator('#resource-reply').count(),1);
        assert.equal(await editorPage.locator('[data-resource-average]').innerText(),'0.00');
        assert.ok(await editorPage.locator('.rm-resource-main a[download]').isVisible());
        const resourceDetailUrl = editorPage.url();
        for (const width of [320,390,768,1024,1440]) {
            await editorPage.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                await editorPage.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1),'resource detail overflow');
            }
        }
        await editorPage.locator('#rating-up').check();
        await editorPage.evaluate(()=>window.rmarchivEditors.msg.setData('CI resource rating fixture'));
        await Promise.all([editorPage.waitForNavigation({waitUntil:'domcontentloaded'}),editorPage.locator('#resource-reply button[type=submit]').click()]);
        const confirmation = editorPage.locator('main [data-state=success]');
        assert.equal(await confirmation.getAttribute('role'),'status');
        assert.equal(new URL(await confirmation.locator('a').getAttribute('href'),origin).href,resourceDetailUrl);
        await editorPage.goto(resourceDetailUrl);
        assert.equal(await editorPage.locator('[data-resource-average]').innerText(),'1.00');
        assert.equal(await editorPage.locator('[data-resource-comment]').count(),1);
        assert.equal(await editorPage.locator('#rating-up').count(),0);
        const infoGuestContext=await newContext();
        const infoGuest=await infoGuestContext.newPage();
        for(const path of ['/impressum','/datenschutz','/gratz']){
            assert.equal((await infoGuest.goto(origin+path)).status(),200);
            if(path!='/gratz') assert.equal(await infoGuest.locator('[data-legal-text][lang=de]').count(),1);
            for(const width of [320,390,768,1024,1440]){
                await infoGuest.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await infoGuest.locator('#rm-theme-footer').selectOption(theme);
                    assert.ok(await infoGuest.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
                }
            }
        }
        await infoGuest.locator('#rm-celebration-toggle').click();
        assert.ok(await infoGuest.locator('#rm-celebration-canvas').isVisible());
        await infoGuest.emulateMedia({reducedMotion:'reduce'});
        await infoGuest.locator('#rm-celebration-reduced').waitFor();
        assert.ok(!(await infoGuest.locator('#rm-celebration-canvas').isVisible()));
        await infoGuest.goto(resourceDetailUrl);
        assert.equal(await infoGuest.locator('#resource-reply').count(),0);
        assert.equal(await infoGuest.locator('[data-resource-average]').innerText(),'1.00');
        // Explicit audio enable and decode of a silent, synthetic WAV only.
        let originalAudioRequests=0,previewAudioRequests=0;
        await infoGuestContext.route('**/storage/resources/**',r=>{originalAudioRequests++;return r.abort();});
        infoGuest.on('request',r=>{if(new URL(r.url()).pathname.startsWith('/storage/resource-audio/'))previewAudioRequests++;});
        assert.equal((await infoGuest.goto(origin+'/resources?content_type=audio&view=grid')).status(),200);
        assert.equal(await infoGuest.locator('[data-resource-audio]').count(),0);
        await infoGuest.getByRole('link',{name:'Synthetic PCM preview sample',exact:true}).click();
        assert.equal(await infoGuest.locator('[data-resource-audio]').count(),0);
        assert.equal(previewAudioRequests,0);
        await infoGuest.locator('[data-resource-audio-enable]').press('Enter');
        await infoGuest.waitForURL(u=>u.searchParams.get('audio_preview')==='1');
        const audio=infoGuest.locator('[data-resource-audio]');
        assert.equal(await audio.count(),1);
        assert.equal(await audio.getAttribute('preload'),'none');
        assert.equal(await audio.getAttribute('autoplay'),null);
        assert.ok(await audio.evaluate(a=>a.paused&&a.currentTime===0));
        await audio.evaluate(a=>{a.muted=true;return a.play();});
        await infoGuest.waitForFunction(()=>{const a=document.querySelector('[data-resource-audio]');return a&&a.currentTime>0&&!a.paused;});
        assert.equal(await audio.evaluate(a=>a.duration),30);
        await audio.evaluate(a=>a.pause());
        assert.ok(await audio.evaluate(a=>a.paused));
        assert.ok(previewAudioRequests>=1);
        assert.equal(originalAudioRequests,0);
        // Explicit inert source preview: markup stays literal text, never DOM.
        assert.equal((await infoGuest.goto(origin+'/resources/scripts?content_type=archive&view=grid')).status(),200);
        await infoGuest.getByRole('link',{name:'Synthetic inert source sample',exact:true}).click();
        assert.equal(await infoGuest.locator('code[data-resource-source]').count(),0);
        await infoGuest.locator('[data-resource-source-enable]').press('Enter');
        await infoGuest.waitForURL(u=>u.searchParams.get('source_preview')==='1');
        const sourcePreview=infoGuest.locator('code[data-resource-source]');
        assert.equal(await sourcePreview.textContent(),'const example = \'<script id="ci-source-marker">void 0</script>\';\nreturn example;\n');
        assert.equal(await sourcePreview.locator('strong').count(),2);
        assert.equal(await infoGuest.locator('#ci-source-marker').count(),0);
        assert.equal(await sourcePreview.locator('*:not(strong)').count(),0);
        assert.equal(originalAudioRequests,0);
        await infoGuestContext.close();
        console.log('Isolated information pages, reduced motion and resource comment/rating passed.');
        console.log('Isolated explicit silent PCM audio preview, 30-second decode and no original requests passed.');
        const catalog = await editorPage.evaluate(async () => (await fetch('/api/v3/games')).json());
        const game = catalog.data.find(game => game.title === 'Synthetic Public Game');
        assert.ok(game);
        // The player UI shell is not a runtime/gameplay release test.
        assert.equal((await editorPage.goto(origin+'/games/'+game.id+'/gamefiles')).status(),200);
        const fileLabel=await editorPage.locator('.rm-gamefile-card').first().getAttribute('aria-labelledby');
        const playerFileId=fileLabel.match(/^rm-gamefile-(\d+)$/)[1];
        const playerBlock=route=>route.abort();
        await editorPage.route('**/index.js',playerBlock);
        try {
            assert.equal((await editorPage.goto(origin+'/player/'+playerFileId+'/play')).status(),200);
            assert.equal(await editorPage.locator('#canvas').getAttribute('tabindex'),'0');
            assert.ok(await editorPage.locator('#controls-fullscreen').getAttribute('aria-label'));
            for(const width of [320,390,768,1024,1440]){
                await editorPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await editorPage.locator('#rm-theme-footer').selectOption(theme);
                    assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
                }
            }
            const capture=await editorPage.evaluate(()=>{
                const test=el=>{el.focus();const event=new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true,cancelable:true});el.dispatchEvent(event);return event.defaultPrevented};
                return {outside:test(document.getElementById('controls-fullscreen')),inside:test(document.getElementById('canvas'))};
            });
            assert.deepEqual(capture,{outside:false,inside:true});
        } finally {await editorPage.unroute('**/index.js',playerBlock);}
        assert.equal((await editorPage.goto(origin+'/playermv/'+playerFileId+'/play')).status(),503);
        assert.equal(await editorPage.locator('#mv-frame').count(),0);
        assert.ok(await editorPage.locator('main [data-state=disabled]').isVisible());
        const errorContext=await newContext();
        const errorPage=await errorContext.newPage();
        for(const [path,status] of [['/games/2147483647',404],['/logo/admin',403],['/logout',405]]){
            const result=await errorPage.goto(origin+path);
            assert.equal(result.status(),status);
            assert.equal(result.headers()['x-robots-tag'],'noindex, nofollow');
            assert.equal(await errorPage.locator('meta[name=robots]').getAttribute('content'),'noindex, nofollow');
            for(const width of [320,390,768,1024,1440]){
                await errorPage.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await errorPage.locator('#rm-theme-footer').selectOption(theme);
                    assert.ok(await errorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1));
                }
            }
        }
        await errorContext.close();
        console.log('Isolated Player UI shell, disabled MV and error layouts passed.');
        // Verify the real editor layout in the isolated authenticated environment.
        for (const width of [320,390,768,1024,1440]) {
            await editorPage.setViewportSize({width,height:900});
            assert.equal((await editorPage.goto(origin + '/games/' + game.id + '/edit')).status(),200);
            await editorPage.waitForFunction(()=>window.rmarchivEditors?.msg && document.querySelector('#msg')?.dataset.editorInitialized==='ready');
            assert.equal(await editorPage.locator('#title').count(),1);
            assert.equal(await editorPage.locator('#subtitle').count(),1);
            assert.ok(await editorPage.locator('label[for="subtitle"]').isVisible());
            assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1), 'game edit overflow at '+width);
            for (const theme of ['classic','modern']) {
                await editorPage.locator('#rm-theme-footer').selectOption(theme);
                assert.ok(await editorPage.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=1), 'game edit '+theme+' overflow at '+width);
            }
        }
        await editorPage.setViewportSize({width:1440,height:900});
        for (const [kind, path, editorName] of [
            ['game', '/games/' + game.id + '/edit', 'msg'],
            ['event', '/events/create', 'desc'],
            ['comment', '/games/' + game.id, 'msg'],
            ['list', '/lists/create', 'desc'],
        ]) {
            assert.equal((await editorPage.goto(origin + path, { waitUntil: 'domcontentloaded' })).status(), 200);
            await editorPage.waitForFunction(name => window.rmarchivEditors?.[name] && document.getElementById(name)?.dataset.editorInitialized === 'ready', editorName);
            assert.equal(await editorPage.locator('#' + editorName).getAttribute('data-upload-url'), '/attachment/content/' + kind);
            await uploadFixture(editorPage, editorName);
            await editorPage.waitForFunction(name => window.rmarchivEditors[name].getData().includes('/storage/content-attachments/'), editorName);
            const markdown = await editorPage.evaluate(name => window.rmarchivEditors[name].getData(), editorName);
            const mediaPath = markdown.match(/\/storage\/content-attachments\/[a-f0-9-]+\.png/)[0];
            assert.equal((await fetchMedia(editorPage, mediaPath)).status, 200);
            assert.equal((await fetchMedia(recipientPage, mediaPath)).status, 404);
            console.log('Isolated ' + kind + ' editor upload and private draft passed.');
        }
        await editorContext.close();
        await recipientContext.close();

        // Replaying the pre-login guest session cannot authenticate a second browser.
        const replay = await newContext();
        await replay.addCookies([guestCookie]);
        const replayPage = await replay.newPage();
        await replayPage.goto(origin + '/user_settings');
        assert.equal(replayPage.url(), origin + '/login');
        await replay.close();

        // Dropping only the session cookie exercises the actual remember-me recaller.
        await context.clearCookies({ name: sessionName });
        await page.goto(origin + '/user_settings', { waitUntil: 'domcontentloaded' });
        assert.equal(page.url(), origin + '/user_settings');
        const deniedLogout = await page.evaluate(async () => (await fetch('/logout', {
            method: 'POST', redirect: 'manual',
        })).status);
        assert.equal(deniedLogout, 419);
        // Submit the real rendered CSRF form, independent of navigation dropdown visibility.
        const logout = page.locator('form[action$="/logout"]').first();
        assert.equal(await logout.count(), 1);
        await Promise.all([
            page.waitForURL(url => url.pathname !== '/user_settings'),
            logout.evaluate(form => form.requestSubmit()),
        ]);
        await page.goto(origin + '/user_settings');
        assert.equal(page.url(), origin + '/login');
        // Logout must invalidate a previously issued remember cookie too.
        const oldRemember = await newContext();
        await oldRemember.addCookies([remember]);
        const oldPage = await oldRemember.newPage();
        await oldPage.goto(origin + '/user_settings');
        assert.equal(oldPage.url(), origin + '/login');
        await oldRemember.close();
        await context.close();
        console.log('Isolated HTTPS browser login, intended redirect, CSRF, session replay, remember-me and logout passed.');

        // Real isolated assisted signup; the synthetic code never enters logs.
        const fs = require('node:fs');
        const fixturePath = require('node:path').join(process.env.RUNNER_TEMP, 'rm-assisted-fixture.code');
        const invitationCode = fs.readFileSync(fixturePath,'utf8');
        fs.unlinkSync(fixturePath);
        assert.ok(/^[a-f0-9]{64}$/.test(invitationCode));
        const assistedContext = await newContext();
        try {
            const registration = await assistedContext.newPage();
            assert.equal((await registration.goto(origin+'/register')).status(),200);
            await registration.locator('a[href$="method=assisted"]').click();
            await registration.waitForURL(/\/register\?method=assisted$/);
            assert.equal(await registration.locator('input[name=captcha]').count(),0);
            assert.equal(await registration.locator('label[for=registration_code]').count(),1);
            const fill = async(email, name) => {
                await registration.locator('#name').fill(name);
                await registration.locator('#email').fill(email);
                await registration.locator('#password').fill('fixture-password-not-for-deployment');
                await registration.locator('#password-confirm').fill('fixture-password-not-for-deployment');
                await registration.locator('#registration_code').fill(invitationCode);
                await registration.waitForTimeout(6500); // Honeytime compares integer timestamps strictly greater than five seconds.
            };
            await fill('ci-assisted-other@example.invalid','ci-assisted-other');
            await Promise.all([registration.waitForNavigation({waitUntil:'domcontentloaded'}),registration.locator('.rm-auth-form button[type=submit]').click()]);
            assert.ok(await registration.locator('#registration_code-error').isVisible());
            assert.ok(await registration.locator('#registration_code').inputValue()==='');
            await fill('ci-assisted-signup@example.invalid','ci-assisted-signup');
            await Promise.all([registration.waitForURL(origin+'/'),registration.locator('.rm-auth-form button[type=submit]').click()]);
            assert.equal((await registration.goto(origin+'/user_settings')).status(),200);
            assert.equal(new URL(registration.url()).pathname,'/user_settings');
            assert.equal((await registration.goto(origin+'/users/perm/role')).status(),403);
        } finally {await assistedContext.close();}
        const reusedContext=await newContext();
        try {
            const reuse=await reusedContext.newPage();
            await reuse.goto(origin+'/register?method=assisted');
            await reuse.waitForTimeout(6500);
            const result=await reuse.evaluate(async(code)=>{
                const body=new URLSearchParams(new FormData(document.querySelector('.rm-auth-form')));
                body.set('name','ci-assisted-replay');
                body.set('email','ci-assisted-replay@example.invalid');
                body.set('password','fixture-password-not-for-deployment');
                body.set('password_confirmation','fixture-password-not-for-deployment');
                body.set('registration_code',code);
                const response=await fetch('/register',{method:'POST',headers:{Accept:'application/json'},body});
                return {status:response.status,codeRejected:Boolean((await response.json()).errors?.registration_code)};
            },invitationCode);
            assert.deepEqual(result,{status:422,codeRejected:true});
        } finally {await reusedContext.close();}
        console.log('Isolated assisted registration, email binding and ordinary account permissions passed.');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
