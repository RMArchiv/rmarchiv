// Live DEV search/tag smoke; no content mutations or credentials in output.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const newContext=async opts=>{
        const context=await browser.newContext(opts);
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        return context;
    };
    const context=await newContext(), page=await context.newPage();
    let layouts=0;
    async function layout(){
        for(const width of [320,390,768,1024,1440]){
            await page.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                assert.ok(await page.locator('main .rm-page-heading h1').isVisible());
                assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
                layouts++;
            }
        }
    }
    const term='Final';
    stage='no-JS search';
    const noJs=await newContext({javaScriptEnabled:false});
    const native=await noJs.newPage();
    await native.goto(origin+'/search',{waitUntil:'domcontentloaded'});
    await native.locator('#rm-page-term').fill(term);
    await Promise.all([native.waitForNavigation({waitUntil:'domcontentloaded'}),native.locator('[data-rm-page-search] button[type=submit]').click()]);
    assert.ok(await native.locator('[data-search-count]').isVisible());
    assert.equal(await native.locator('#rm-page-term').inputValue(),term);
    assert.ok(await native.locator('.rm-catalog-row').count()>0);
    await noJs.close();
    stage='login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    stage='search page';
    assert.equal((await page.goto(origin+'/search',{waitUntil:'domcontentloaded'})).status(),200);
    await layout();
    stage='search suggestions';
    const input=page.locator('#rm-page-term');
    await input.waitFor();
    await page.waitForFunction(()=>document.querySelector('#rm-page-term')?.getAttribute('role')==='combobox');
    for(const id of ['rm-page-term','rm-global-term']){
        const field=page.locator('#'+id);
        await field.fill(term);
        const list=page.locator('#'+(id==='rm-page-term'?'rm-page-results':'rm-global-results'));
        await list.locator('[role=option]').first().waitFor({timeout:15000});
        await field.press('ArrowDown');
        const active=await field.getAttribute('aria-activedescendant');
        assert.ok(active && active.startsWith(id==='rm-page-term'?'rm-page-results-option-':'rm-global-option-'));
        await field.press('Escape');
        assert.equal(await field.getAttribute('aria-expanded'),'false');
        assert.ok(!(await list.isVisible()));
    }
    await input.fill(term);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('[data-rm-page-search] button[type=submit]').click()]);
    stage='results';
    assert.ok(await page.locator('[data-search-count]').isVisible());
    assert.ok(await page.locator('.rm-catalog-row').count()>0);
    await layout();
    const sort=page.locator('.rm-catalog-sorting a').first();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),sort.click()]);
    assert.equal(await input.inputValue(),term);
    stage='empty results';
    await page.goto(origin+'/search/title/asc/rm-no-results-fixture-827364',{waitUntil:'domcontentloaded'});
    assert.ok(await page.locator('main [data-state="empty"]').isVisible());
    await layout();
    stage='tags';
    assert.equal((await page.goto(origin+'/tags',{waitUntil:'domcontentloaded'})).status(),200);
    const tags=page.locator('[data-tag-card]');
    assert.ok(await tags.count()>0 && await tags.count()<=60);
    const tagUrl=await tags.first().locator('a').getAttribute('href');
    await layout();
    if(await page.locator('main .pagination a[rel="next"]').count()){
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('main .pagination a[rel="next"]').click()]);
        assert.equal(new URL(page.url()).searchParams.get('page'),'2');
    }
    stage='tag detail';
    assert.equal((await page.goto(tagUrl,{waitUntil:'domcontentloaded'})).status(),200);
    assert.ok(await page.locator('[data-tag-count]').isVisible());
    assert.ok(await page.locator('.rm-catalog-row').count()>0);
    await layout();
    console.log('PASS '+layouts+' authenticated responsive layouts, no-JS native search, independent keyboard suggestions, sort, empty state and tag navigation.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
