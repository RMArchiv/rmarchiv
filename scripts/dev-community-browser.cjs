// Read-only live DEV QA check, never log member data or credentials.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const paths=[['/users','data-community-member'],['/users/online','data-community-online'],['/users/activity','data-community-activity']];
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const context=await browser.newContext();
    await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
    const page=await context.newPage();
    let layouts=0;
    for(const mode of ['guest','member']){
        if(mode==='member'){
            stage='QA login';
            await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
            await page.locator('#email').fill(c.email??c.username??c.login);
            await page.locator('#password').fill(c.password);
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
            assert.notEqual(new URL(page.url()).pathname,'/login');
        }
        for(const [path,marker] of paths){
            stage=mode+' '+path;
            assert.equal((await page.goto(origin+path,{waitUntil:'domcontentloaded'})).status(),200);
            const entries=page.locator('main ['+marker+']');
            assert.ok(await entries.count()<=25);
            assert.ok(await entries.count() || await page.locator('main [data-state="empty"]').isVisible());
            assert.equal(await page.locator('main nav a[aria-current="page"]').count(),1);
            if(path==='/users' && await entries.count()){
                const entry=entries.first();
                await entry.locator('summary').focus();
                await page.keyboard.press('Enter');
                assert.ok(await entry.locator('[data-community-post-count]').isVisible());
                await page.keyboard.press('Enter');
                assert.ok(!(await entry.locator('[data-community-post-count]').isVisible()));
                if(mode==='guest')assert.equal(await page.locator('main [data-community-member] a[href*="/messages/create"]').count(),0);
            }
            if(path==='/users/online'){
                const links=await entries.locator('p a').evaluateAll(nodes=>nodes.map(a=>({origin:a.origin,pathname:a.pathname,search:a.search,hash:a.hash})));
                assert.ok(links.every(a=>a.origin===origin&&!a.search&&!a.hash&&/^\/(?:|games(?:\/[0-9]+)?|developer(?:\/[0-9]+)?|board(?:\/(?:cat|thread)\/[0-9]+)?|news|cdc|resources|tags|stats|faq|users)$/.test(a.pathname)));
            }
            for(const width of [320,390,768,1024,1440]){
                await page.setViewportSize({width,height:900});
                for(const theme of ['classic','modern']){
                    await page.locator('#rm-theme-footer').selectOption(theme);
                    await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                    assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
                    layouts++;
                }
            }
        }
    }
    console.log('PASS '+layouts+' guest/member Classic/Modern layouts; keyboard disclosure and safe presence links.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
