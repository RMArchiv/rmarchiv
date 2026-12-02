// DEV-only, guest UI; no account or archive changes.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const origin = 'https://dev.rmarchiv.de';
const widths = process.argv.slice(2).map(Number);
const profiles = widths.length ? widths : [320, 390, 768, 1024, 1440];
const contrast = (a,b) => {
    const lum = rgb => rgb.map(x => x / 255).map(x => x <= .04045 ? x/12.92 : ((x+.055)/1.055)**2.4)
        .reduce((s,x,i) => s+x*[.2126,.7152,.0722][i],0);
    const l = [lum(a),lum(b)].sort((a,b)=>b-a);
    return (l[0]+.05)/(l[1]+.05);
};
(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        for (const width of profiles) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, locale: 'de-DE', reducedMotion: 'reduce', serviceWorkers: 'block' });
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            try {
                const page = await context.newPage();
                const go = async path => {
                    const response = await page.goto(origin+path, { waitUntil:'load', timeout:30000 });
                    assert.equal(response.status(),200,path);
                    await page.locator('#rm-theme-footer').waitFor();
                    const overflow = await page.evaluate(() => document.documentElement.scrollWidth-innerWidth);
                    if (overflow > 1) {
                        const offenders = await page.evaluate(() => [...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1).slice(0,12).map(el=>[el.tagName,el.id,typeof el.className==='string'?el.className:'',el.parentElement?.className,el.parentElement?.parentElement?.className]));
                        throw Error(JSON.stringify({width,path,theme:await page.locator('html').getAttribute('data-rm-theme'),overflow,offenders}));
                    }
                };
                await go('/design-system');
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),'classic');
                const report = [];
                for (const theme of ['classic','modern']) {
                    await page.locator('#rm-theme-preview').selectOption(theme);
                    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                    assert.equal(await page.locator('#rm-theme-footer').inputValue(),theme);
                    assert.equal(await page.evaluate(()=>localStorage.getItem('rmarchiv.theme.v1')),theme);
                    await page.reload({waitUntil:'load'});
                    await page.locator('#rm-theme-preview').waitFor();
                    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                    assert.equal(await page.locator('#rm-theme-preview').inputValue(),theme);
                    const colors = await page.evaluate(() => {
                        const rgb = color => {
                            if (color.startsWith('#')) return color.slice(1).match(/../g).map(x=>parseInt(x,16));
                            return color.match(/[\d.]+/g).slice(0,3).map(Number);
                        };
                        const root = getComputedStyle(document.documentElement);
                        const val = name => rgb(root.getPropertyValue('--rm-'+name).trim());
                        const actual = selector => {
                            const style = getComputedStyle(document.querySelector(selector));
                            return [rgb(style.color),rgb(style.backgroundColor)];
                        };
                        return {
                            body:actual('body'),
                            link:[val('accent'),val('surface')],
                            muted:[val('muted'),val('surface')],
                            primary:actual('#design-controls .btn-primary'),
                            secondary:actual('#design-controls .btn-secondary'),
                            input:actual('#design-field'),
                            ...Object.fromEntries(['success','warning','error','info'].map(k=>[k,[val(k),val('surface')]])),
                        };
                    });
                    const ratios = Object.fromEntries(Object.entries(colors).map(([k,[a,b]])=>[k,Math.round(contrast(a,b)*100)/100]));
                    assert.ok(Object.values(ratios).every(r=>r>=4.5),JSON.stringify({theme,ratios}));
                    const focus = page.locator('#design-field');
                    await focus.focus();
                    await page.keyboard.press('Tab');
                    const outline = await page.evaluate(()=>({style:getComputedStyle(document.activeElement).outlineStyle,width:getComputedStyle(document.activeElement).outlineWidth}));
                    assert.notEqual(outline.style,'none'); assert.ok(parseFloat(outline.width)>=2);
                    assert.equal(await page.locator('.rm-state').count(),7);
                    assert.equal(await page.locator('[role=progressbar]').getAttribute('aria-valuenow'),'64.00');
                    assert.ok(await page.locator('#design-controls .btn-primary').getAttribute('aria-label'));
                    assert.equal(await page.locator('#design-controls .btn-primary i').getAttribute('aria-hidden'),'true');
                    assert.equal(await page.locator('#design-controls button:disabled').count(),1);
                    for (const path of ['/login','/games','/games/2759','/stats','/tags','/']) {
                        await go(path);
                        assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                        if(path==='/login') {
                            await page.locator('#email').fill('synthetic@example.invalid');
                            await page.locator('#password').fill('not-submitted');
                            assert.equal(await page.locator('#password').inputValue(),'not-submitted');
                            assert.ok(await page.locator('form[action$="/login"] input[name="_token"]').count());
                        }
                    }
                    report.push({theme,ratios,focus:outline});
                    await go('/design-system');
                }
                await page.locator('#rm-theme-preview').selectOption('classic');
                await page.reload({waitUntil:'load'});
                await page.locator('#rm-theme-preview').waitFor();
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),'classic');
                await page.evaluate(()=>localStorage.setItem('rmarchiv.theme.v1','invalid'));
                await page.reload({waitUntil:'load'});
                await page.locator('#rm-theme-preview').waitFor();
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),'classic');
                console.log(JSON.stringify({width,report}));
            } finally { await context.close(); }
        }
        // Localized labels and preference are tested in the actual DEV browser.
        for (const [locale, title] of [['de-DE','Erscheinungsbild'],['en-US','Appearance'],['es-ES','Apariencia']]) {
            const ctx=await browser.newContext({locale, viewport:{width:390,height:844},serviceWorkers:'block'});
            await ctx.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
            try {
                const localized=await ctx.newPage();
                await localized.goto(origin+'/design-system',{waitUntil:'load'});
                await localized.locator('#rm-theme-preview').waitFor();
                assert.equal(await localized.locator('html').getAttribute('lang'),locale.slice(0,2));
                assert.equal(await localized.locator('label[for=rm-theme-preview]').textContent(),title);
                await localized.locator('#rm-theme-preview').selectOption('modern');
                assert.equal(await localized.locator('html').getAttribute('data-rm-theme'),'modern');
                console.log('Localized theme passed',locale);
            } finally { await ctx.close(); }
        }
        // Storage-disabled and script-disabled fallbacks, without any real account.
        const denied = await browser.newContext({viewport:{width:390,height:844},serviceWorkers:'block'});
        await denied.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        await denied.addInitScript(()=>Object.defineProperty(window,'localStorage',{get(){throw Error('disabled')}}));
        const page=await denied.newPage();
        await page.goto(origin+'/design-system',{waitUntil:'load'});
        await page.locator('#rm-theme-preview').waitFor();
        await page.locator('#rm-theme-preview').selectOption('modern');
        assert.equal(await page.locator('html').getAttribute('data-rm-theme'),'modern');
        assert.ok(await page.locator('[data-rm-theme-note]').first().isVisible());
        await denied.close();
        const noJs=await browser.newContext({javaScriptEnabled:false,serviceWorkers:'block'});
        await noJs.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
        const fallback=await noJs.newPage();
        assert.equal((await fallback.goto(origin+'/design-system')).status(),200);
        assert.equal(await fallback.locator('html').getAttribute('data-rm-theme'),'classic');
        assert.equal(await fallback.locator('[data-rm-theme-control]:visible').count(),0);
        await noJs.close();
        console.log('Storage-disabled and no-JS fallbacks passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error.message);process.exitCode=1;});
