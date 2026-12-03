// Live DEV read-only smoke. Do not submit category or poll changes.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const newContext=async opts=>{
        const ctx=await browser.newContext(opts);
        await ctx.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        return ctx;
    };
    const ctx=await newContext(), page=await ctx.newPage();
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
    stage='stats';
    assert.equal((await page.goto(origin+'/stats')).status(),200);
    await page.waitForFunction(()=>window.Chart?.getChart('releasePerYear'));
    const charts=await page.locator('[data-stat-chart]:not([hidden])').count();
    assert.ok(charts>=1);
    assert.equal(await page.locator('main .rm-file-stats tbody tr').count(),5);
    await layout();
    assert.ok(await page.evaluate(()=>Object.values(Chart.instances).every(c=>c.options.color===getComputedStyle(document.documentElement).getPropertyValue('--rm-fg').trim())));
    const summary=page.locator('[data-stat-data] summary').first();
    await summary.focus();await page.keyboard.press('Enter');
    assert.ok(await summary.locator('..').locator('table').isVisible());
    await page.keyboard.press('Enter');
    assert.ok(!(await summary.locator('..').locator('table').isVisible()));
    stage='no-JS stats';
    const native=await newContext({javaScriptEnabled:false,viewport:{width:320,height:900}});
    const nativePage=await native.newPage();
    await nativePage.goto(origin+'/stats');
    assert.ok(await nativePage.locator('[data-stat-data] table').first().isVisible());
    assert.equal(await nativePage.locator('[data-stat-chart]:not([hidden])').count(),0);
    assert.ok(await nativePage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    await native.close();
    stage='guest category protection';
    const guest=await page.goto(origin+'/board/create',{waitUntil:'domcontentloaded'});
    assert.ok(guest.status()===403||new URL(page.url()).pathname==='/login');
    stage='QA login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    stage='category form';
    assert.equal((await page.goto(origin+'/board/create',{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('[data-forum-category-form] input[required]').count(),2);
    assert.ok(await page.locator('[data-forum-category]').count()>0);
    await layout();
    const categoryUrls=await page.locator('[data-forum-category] h3 a').evaluateAll(as=>as.map(a=>a.href));
    let pollUrl=null;
    for(const category of categoryUrls.slice(0,8)){
        stage='poll candidate category';
        await page.goto(category,{waitUntil:'domcontentloaded'});
        const threads=await page.locator('main a[href*="/board/thread/"]').evaluateAll(as=>[...new Set(as.map(a=>a.pathname.match(/^\/board\/thread\/(\d+)$/)?.[1]).filter(Boolean))]);
        for(const id of threads.slice(0,4)){
            const url=origin+'/board/thread/'+id+'/vote/create';
            const result=await page.goto(url,{waitUntil:'domcontentloaded'});
            if(result.status()===200&&await page.locator('[data-forum-poll-form]').count()){pollUrl=url;break;}
        }
        if(pollUrl)break;
    }
    if(pollUrl){
        stage='poll form';
        assert.equal(await page.locator('[data-forum-poll-form] input[required]').count(),3);
        assert.equal(await page.locator('[data-forum-poll-form] input[name^=answer]').count(),10);
        await layout();
    }
    console.log('PASS '+layouts+' responsive layouts; charts '+charts+', no-JS statistics, keyboard data disclosure, category protection, poll form '+Boolean(pollUrl)+'. No forum writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
