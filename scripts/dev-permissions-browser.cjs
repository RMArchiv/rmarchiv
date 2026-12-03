// Read-only live DEV QA check. Never submit administrative changes or log account data.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const context=await browser.newContext();
    await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
    const page=await context.newPage();
    stage='guest';
    const guest=await page.goto(origin+'/users/perm/role',{waitUntil:'domcontentloaded'});
    assert.ok(guest.status()===403 || new URL(page.url()).pathname==='/login');
    stage='QA login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    let layouts=0;
    async function layout(){
        for(const width of [320,390,768,1024,1440]){
            await page.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await page.locator('#rm-theme-footer').selectOption(theme);
                await page.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.equal(await page.locator('html').getAttribute('data-rm-theme'),theme);
                assert.ok(await page.locator('main .rm-page-heading h1').isVisible());
                const overflow=await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth);
                if(overflow>1) console.error('Overflow '+width+' '+theme+' '+overflow);
                assert.ok(overflow<=1);
                layouts++;
            }
        }
    }
    stage='role list';
    assert.equal((await page.goto(origin+'/users/perm/role',{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('main nav a[aria-current="page"]').count(),1);
    assert.equal(await page.locator('main input#name[required]').count(),1);
    assert.equal(await page.locator('main label[for="dname"]').count(),1);
    const roleUrl=await page.locator('[data-permission-item] a').first().getAttribute('href');
    await layout();
    stage='role detail';
    assert.equal((await page.goto(roleUrl,{waitUntil:'domcontentloaded'})).status(),200);
    await layout();
    if(await page.locator('[data-assigned-permission] summary').count()){
        const item=page.locator('[data-assigned-permission]').first();
        const summary=item.locator('summary');
        if(await summary.count()){
            await summary.focus();await page.keyboard.press('Enter');
            assert.ok(await item.locator('button[type=submit]').isVisible());
            await page.keyboard.press('Enter');
        }
    }
    stage='permission list';
    assert.equal((await page.goto(origin+'/users/perm/permissions',{waitUntil:'domcontentloaded'})).status(),200);
    await layout();
    stage='user assignment index';
    assert.equal((await page.goto(origin+'/users/perm/user',{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('main label[for="q"]').count(),1);
    const assignmentUrl=await page.locator('[data-assignment-user] a').first().getAttribute('href');
    await layout();
    stage='assignment details';
    assert.equal((await page.goto(assignmentUrl,{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('main fieldset').count(),2);
    assert.ok(await page.locator('main input[type=checkbox]').count()>0);
    await layout();
    stage='legacy role assignment';
    const userId=new URL(assignmentUrl,origin).pathname.split('/').pop();
    assert.equal((await page.goto(origin+'/users/admin/'+userId,{waitUntil:'domcontentloaded'})).status(),200);
    assert.equal(await page.locator('main select#perm[required]').count(),1);
    await layout();
    console.log('PASS '+layouts+' authenticated responsive layouts, guest protection, labelled fields and confirmation. No administrative writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
