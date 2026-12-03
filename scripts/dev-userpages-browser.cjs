// Read-only live DEV QA check. Never submit moderation actions or log account data.
const {chromium}=require('playwright');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
let stage='setup';
(async()=>{let browser;try{
    const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
    browser=await chromium.launch({headless:true});
    const newContext=async()=>{const context=await browser.newContext();
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        return context;
    };
    const context=await newContext(), page=await context.newPage();
    const guestContext=await newContext(), guest=await guestContext.newPage();
    let layouts=0;
    async function layout(p){
        for(const width of [320,390,768,1024,1440]){
            await p.setViewportSize({width,height:900});
            for(const theme of ['classic','modern']){
                await p.locator('#rm-theme-footer').selectOption(theme);
                await p.evaluate(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))));
                assert.equal(await p.locator('html').getAttribute('data-rm-theme'),theme);
                assert.ok(await p.locator('main .rm-page-heading h1').isVisible());
                assert.ok(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'overflow');
                layouts++;
            }
        }
    }
    stage='public comment candidates';
    await guest.goto(origin+'/users/activity',{waitUntil:'domcontentloaded'});
    const ids=await guest.locator('[data-community-activity] a').evaluateAll(as=>[...new Set(as.map(a=>a.pathname.match(/^\/users\/(\d+)$/)?.[1]).filter(Boolean))]);
    await guest.goto(origin+'/users',{waitUntil:'domcontentloaded'});
    const memberIds=await guest.locator('[data-community-member]').evaluateAll(nodes=>nodes.map(el=>el.dataset.communityMember));
    let populated=null, empty=null;
    for(const id of [...new Set([...ids,...memberIds])].slice(0,30)){
        const url=origin+'/users/'+id+'/comments';
        assert.equal((await guest.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
        const count=await guest.locator('[data-user-comment]').count();
        if(count>0 && !populated)populated=url;
        if(!count && !empty)empty=url;
        if(populated && empty)break;
    }
    assert.ok(populated || empty);
    for(const url of [populated,empty].filter(Boolean)){
        stage='public history';
        await guest.goto(url,{waitUntil:'domcontentloaded'});
        await layout(guest);
        if(url===populated)assert.ok(await guest.locator('[data-user-comment] h2 a').count()>0);
        else assert.ok(await guest.locator('main [data-state="empty"]').isVisible());
        const back=guest.locator('main .rm-page-actions a');
        assert.equal(await back.count(),1);
        assert.equal(new URL(await back.getAttribute('href'),origin).pathname,new URL(url).pathname.replace('/comments',''));
    }
    stage='missing profile';
    assert.equal((await guest.goto(origin+'/users/2147483647/comments',{waitUntil:'domcontentloaded'})).status(),404);
    stage='QA login';
    await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('#email').fill(c.email??c.username??c.login);
    await page.locator('#password').fill(c.password);
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
    assert.notEqual(new URL(page.url()).pathname,'/login');
    stage='moderation candidates';
    assert.equal((await page.goto(origin+'/users/perm/user',{waitUntil:'domcontentloaded'})).status(),200);
    const targets=await page.locator('[data-assignment-user] a').evaluateAll(as=>as.map(a=>a.pathname.split('/').pop()));
    let active=null,banned=null;
    for(const id of targets.slice(0,25)){
        const url=origin+'/banuser/'+id;
        assert.equal((await page.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
        if(await page.locator('[data-ban-form]').count())active??=url;
        if(await page.locator('[data-ban-status]').count())banned??=url;
        if(active&&banned)break;
    }
    assert.ok(active||banned);
    for(const url of [active,banned].filter(Boolean)){
        stage='moderation view';
        await page.goto(url,{waitUntil:'domcontentloaded'});
        await layout(page);
        if(url===active){
            assert.equal(await page.locator('#banreason[required]').count(),1);
            assert.equal(await page.locator('#duration[required] option').count(),5);
        }
        const summary=page.locator('main details summary');
        await summary.focus();await page.keyboard.press('Enter');
        assert.ok(await page.locator('main details button[type=submit]').isVisible());
        await page.keyboard.press('Enter');
        assert.ok(!(await page.locator('main details button[type=submit]').isVisible()));
    }
    stage='guest moderation protection';
    const result=await guest.goto(active??banned,{waitUntil:'domcontentloaded'});
    assert.ok(result.status()===403||new URL(guest.url()).pathname==='/login');
    console.log('PASS '+layouts+' layouts; public populated '+Boolean(populated)+', public empty '+Boolean(empty)+', active moderation '+Boolean(active)+', banned moderation '+Boolean(banned)+'. No moderation writes.');
}catch(e){console.error('FAIL '+stage+' '+e.name);process.exitCode=1;}finally{if(browser)await browser.close();}})();
