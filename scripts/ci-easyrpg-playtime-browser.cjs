'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const {X509Certificate,createHash}=require('node:crypto');
const origin='https://dev.rmarchiv.de:8443';
if (process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin) throw new Error('Disposable CI only.');
const f=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const mode=process.argv[3];
assert.ok(['off','on'].includes(mode));
// Trust only the ephemeral loopback certificate even after the page target closes.
const cert=new X509Certificate(fs.readFileSync(process.env.RMARCHIV_CI_TLS_CERT));
const pin=createHash('sha256').update(cert.publicKey.export({type:'spki',format:'der'})).digest('base64');
const prefix='/playtime/data/sessions/';
const proof=[];
const log=[];
const playerPath=role=>'/library/resume/'+f.trackingSaves[role];
const fileFor=role=>f.files[role==='member'?0:1];
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const record=(role,data)=>proof.push({role,key:data.session_key,seconds:data.seconds,sequence:data.sequence});
const privateResponse=r=>{
    assert.equal(r.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    assert.match(r.headers()['cache-control']??'',/no-store/);
    assert.equal(r.headers()['referrer-policy'],'no-referrer');
};
const post=async(page,kind,body,headers)=>page.evaluate(async({path,body,headers})=>{
    const r=await fetch(path,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
        headers:{Accept:'application/json','Content-Type':'application/json',...headers},body:JSON.stringify(body)});
    const json=await r.json().catch(()=>({}));
    return {status:r.status,data:json.data};
},{path:prefix+kind,body,headers});
const totals=async page=>page.evaluate(async game=>{
    const r=await fetch('/playtime/data/games/'+game,{headers:{Accept:'application/json'},cache:'no-store'});
    if(!r.ok) throw Error('Totals unavailable');
    return (await r.json()).data;
},f.game);
const headers=async page=>page.locator('[data-easyrpg-playtime]').evaluate(el=>({
    'X-CSRF-TOKEN':el.dataset.csrf,'X-RM-Playtime-Launch':el.dataset.launchToken,
}));
const panel=page=>page.locator('[data-easyrpg-playtime]');
const state=async(page,name)=>page.waitForFunction(name=>{
    const p=document.querySelector('[data-easyrpg-playtime]');
    return p && p.querySelector('[role=status]').textContent===p.dataset[name+'Label'];
},name,{timeout:15000});
const pulse=async(page)=>{await page.locator('#canvas').click();await page.locator('#canvas').press('ArrowRight');};
const isMutation=(r,kind,event)=>new URL(r.url()).pathname===prefix+kind && r.request().method()==='POST'
    && (event===undefined||r.request().postDataJSON()?.event===event);
const observe=async(page,kind,event,action)=>{
    const pending=page.waitForResponse(r=>isMutation(r,kind,event),{timeout:25000});
    if(action) await action();
    const response=await pending;
    assert.equal(response.status(),200,kind+' '+(event??''));
    privateResponse(response);
    return {data:(await response.json()).data,body:response.request().postDataJSON()};
};
(async()=>{
    const browser=await chromium.launch({headless:true,args:[
        // Independent egress barrier: only the exact synthetic HTTPS origin
        // bypasses the deliberately unusable loopback proxy.
        '--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, MAP * ~NOTFOUND',
        '--proxy-server=http://127.0.0.1:1','--proxy-bypass-list=dev.rmarchiv.de:8443;<-loopback>',
        '--ignore-certificate-errors-spki-list='+pin,
        '--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader',
    ]});
    async function context(role) {
        const ctx=await browser.newContext({locale:'en-US',serviceWorkers:'block',acceptDownloads:false,viewport:{width:1280,height:960}});
        // Do not trap native keepalive during teardown in a disposed page's CDP route.
        // Only this exact loopback-origin POST endpoint bypasses test interception;
        // auth, CSRF, capability, file and generation checks remain on the server.
        await ctx.route(u=>u.origin!==origin||u.pathname!==prefix+'close'||u.search!=='',route=>{
            const req=route.request(),u=new URL(req.url());
            if(u.origin!==origin) return route.abort();
            if(req.method()==='POST' && (u.pathname==='/login'||['start','event','close'].some(k=>u.pathname===prefix+k))) return route.continue();
            if(!['GET','HEAD'].includes(req.method())) return route.abort();
            if(/^\/player\//.test(u.pathname)&&!f.files.some(id=>u.pathname.startsWith('/player/'+id+'/'))) return route.abort();
            if(/\/(?:download|export)(?:\/|$)/.test(u.pathname)) return route.abort();
            return route.continue();
        });
        let page=await ctx.newPage();
        // Register once: launch() can navigate this same page more than once.
        page.on('dialog',d=>d.dismiss());
        await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
        await page.locator('input[name=email]').fill(f.accounts[role].email);
        await page.locator('input[name=password]').fill(f.password);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form').filter({has:page.locator('input[name=password]')}).locator('button[type=submit]').click()]);
        const opener=page;
        if(role==='admin' && mode==='on') {
            // A script-opened real browser tab may close itself natively. This
            // avoids DevTools forcibly disposing the renderer during unload.
            const popup=ctx.waitForEvent('page');
            await opener.evaluate(()=>{window.open('about:blank','_blank');});
            page=await popup;
            assert.equal(await page.opener(),opener);
            page.on('dialog',d=>d.dismiss());
        }
        return {ctx,page,opener};
    }
    async function launch(page,role) {
        const msgs=[];
        const listen=m=>{if(['debug','info','warning','error','log'].includes(m.type())) msgs.push(m.text().slice(0,200));};
        page.on('console',listen);
        const response=await page.goto(origin+playerPath(role),{waitUntil:'domcontentloaded'});
        assert.equal(response.status(),200);
        privateResponse(response);
        assert.equal(new URL(page.url()).pathname,'/player/'+fileFor(role)+'/play');
        await page.bringToFront();
        await page.locator('#canvas').click({timeout:15000});
        const expected='Loaded Map Map000'+(role==='member'?2:3)+'.lmu';
        if(!msgs.includes(expected)) await page.waitForEvent('console',{predicate:m=>m.text()===expected,timeout:30000});
        await page.waitForFunction(()=>window.runtimeInitialized===true&&window.Module?.calledRun===true
            &&typeof window.rmEasyRpgRenderFrame==='function'&&window.rmEasyRpgRenderFrame()>10&&!window.ABORT,{},{timeout:20000});
        const n=await page.evaluate(()=>window.rmEasyRpgRenderFrame());
        await page.waitForFunction(n=>window.rmEasyRpgRenderFrame()>n+20,n,{timeout:15000});
        page.off('console',listen);
        assert.equal(await page.evaluate(()=>document.hidden||!document.hasFocus()),false);
    }
    async function arm(page,role,requests) {
        const count=requests.length;
        await panel(page).waitFor({state:'visible'});
        await state(page,'off');
        await pulse(page);
        await sleep(2200);
        assert.equal(requests.length,count,'Unarmed input must not create sessions');
        await panel(page).locator('button').click();
        await state(page,'waiting');
        await sleep(2200);
        assert.equal(requests.length,count,'Opt-in alone must not create sessions');
        const started=await observe(page,'start',undefined,()=>pulse(page));
        await state(page,'active');
        assert.equal(started.body.game_id,f.game);
        assert.equal(started.body.gamefile_id,fileFor(role));
        assert.deepEqual(Object.keys(started.body).sort(),['game_id','gamefile_id','generation','session_key']);
        assert.equal(started.data.seconds,0);
        assert.equal(started.data.sequence,0);
        assert.equal(started.data.state,'active');
        const heartbeat=await observe(page,'event','heartbeat');
        assert.equal(heartbeat.data.session_key,started.data.session_key);
        assert.equal(heartbeat.data.sequence,1);
        assert.ok(heartbeat.data.seconds>=14 && heartbeat.data.seconds<=25,'Heartbeat must reflect bounded real elapsed server time');
        return {started,heartbeat};
    }
    try {
        let memberKey,memberHeaders,memberStart;
        for(const role of ['member','admin']) {
            const {ctx,page,opener}=await context(role);
            const requests=[];
            ctx.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname.startsWith(prefix)) requests.push(new URL(r.url()).pathname);});
            // Status only: never print headers, cookies, launch capabilities or payloads.
            ctx.on('response',r=>{if(isMutation(r,'close')) console.log('Close HTTP response: '+r.status());});
            ctx.on('requestfailed',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname===prefix+'close') console.log('Close network failure: '+(r.failure()?.errorText??'unknown'));});
            try {
                await launch(page,role);
                if(mode==='off'){
                    assert.equal(await panel(page).count(),0);
                    await pulse(page);
                    await sleep(2200);
                    assert.equal(requests.length,0);
                    assert.equal((await totals(page)).automatic_seconds,0);
                    console.log(role+': real EasyRPG runtime with tracking flag OFF: no panel, no requests, no time PASS.');
                    continue;
                }
                const own=await headers(page);
                const {started,heartbeat}=await arm(page,role,requests);
                if(role==='member') {
                    // A second tab takes actual Chromium focus. No mocked visibility or clock.
                    const pausePending=observe(page,'event','pause');
                    const second=await ctx.newPage();
                    await second.goto(origin+'/library',{waitUntil:'domcontentloaded'});
                    await second.bringToFront();
                    const paused=await pausePending;
                    assert.equal(paused.data.state,'paused');
                    await state(page,'paused');
                    await page.bringToFront();
                    const before=requests.length;
                    await sleep(2200);
                    assert.equal(requests.length,before,'Focus alone must not resume');
                    const resumed=await observe(page,'event','resume',()=>pulse(page));
                    assert.equal(resumed.data.seconds,paused.data.seconds);
                    assert.equal(resumed.data.sequence,paused.data.sequence+1);
                    await second.close();
                    const ended=await observe(page,'event','end',()=>panel(page).locator('button').click());
                    await state(page,'stopped');
                    assert.equal(ended.data.state,'ended');
                    assert.equal(ended.data.sequence,resumed.data.sequence+1);
                    assert.ok(ended.data.seconds>=heartbeat.data.seconds&&ended.data.seconds<=45);
                    record(role,ended.data);
                    assert.deepEqual((await post(page,'event',ended.body,own)).data,ended.data);
                    assert.deepEqual((await post(page,'start',started.body,own)).data,ended.data);
                    const wrong={...ended.body,event:'heartbeat',sequence:ended.data.sequence+1};
                    assert.equal((await post(page,'event',wrong,own)).status,409);
                    assert.equal((await post(page,'event',{...wrong,seconds:3600},own)).status,422);
                    assert.equal((await post(page,'event',{...wrong,generation:started.body.generation+1},own)).status,409);
                    assert.equal((await post(page,'start',{...started.body,gamefile_id:f.files[1]},own)).status,404);
                    assert.equal((await post(page,'start',started.body,{...own,'X-RM-Playtime-Launch':'invalid'})).status,404);
                    assert.equal((await post(page,'event',ended.body,{...own,'X-CSRF-TOKEN':'invalid'})).status,419);
                    assert.deepEqual((await post(page,'close',{session_key:started.data.session_key,generation:started.body.generation},own)).data,ended.data);
                    memberKey=started.data.session_key;memberHeaders=own;memberStart=started.body;
                    assert.equal((await totals(page)).automatic_seconds,ended.data.seconds);
                    console.log('member: real start/heartbeat, tab pause/resume, explicit end, replay, generation, version, duration, capability and CSRF guards PASS.');
                    // Fresh actual runtime; force real GPU context loss, not a synthetic event.
                    await launch(page,role);
                    const interrupted=await arm(page,role,requests);
                    const closed=await observe(page,'close',undefined,()=>page.evaluate(()=>{
                        const ext=window.GLctx?.getExtension('WEBGL_lose_context');
                        if(!ext) throw Error('Real context loss unavailable');
                        ext.loseContext();
                    }));
                    await state(page,'failed');
                    assert.equal(closed.data.state,'ended');
                    assert.equal(closed.data.seconds,interrupted.heartbeat.data.seconds);
                    record(role,closed.data);
                    const count=requests.length;
                    await sleep(2200);
                    assert.equal(requests.length,count,'Runtime failure must not restart');
                    assert.equal((await totals(page)).automatic_seconds,ended.data.seconds+closed.data.seconds);
                    console.log('member: actual WebGL context loss, no-credit abort and no restart PASS.');
                } else {
                    assert.equal((await post(page,'event',{session_key:memberKey,sequence:1,event:'heartbeat',generation:started.body.generation},own)).status,404);
                    assert.equal((await post(page,'start',memberStart,{...own,'X-RM-Playtime-Launch':memberHeaders['X-RM-Playtime-Launch']})).status,404);
                    assert.equal((await totals(page)).automatic_seconds,heartbeat.data.seconds);
                    // Native close of the actual script-opened player tab. No
                    // synthetic pagehide or manual close request is permitted.
                    // Keep the opener alive and remove CDP interception immediately
                    // before close, with the loopback egress and pinned TLS intact.
                    const replacement=opener;
                    await page.bringToFront();
                    await ctx.unrouteAll({behavior:'wait'});
                    const closed=page.waitForEvent('close',{timeout:15000});
                    await page.evaluate(()=>{setTimeout(()=>window.close(),50);});
                    await closed;
                    assert.ok(page.isClosed() && !replacement.isClosed());
                    await replacement.goto(origin+playerPath(role),{waitUntil:'domcontentloaded'});
                    await panel(replacement).waitFor({state:'visible'});
                    const replacementHeaders=await headers(replacement);
                    let replay;
                    for(let i=0;i<4;i++){
                        replay=await post(replacement,'start',started.body,replacementHeaders);
                        assert.equal(replay.status,200);
                        if(replay.data.state==='ended') break;
                        await sleep(700);
                    }
                    assert.equal(replay.data.state,'ended','Real tab close must reach terminal server state; observed close requests: '+requests.filter(p=>p===prefix+'close').length);
                    assert.ok(replay.data.seconds>=heartbeat.data.seconds&&replay.data.seconds<=heartbeat.data.seconds+10);
                    record(role,replay.data);
                    const t=await totals(replacement);
                    assert.equal(t.automatic_seconds,replay.data.seconds);
                    assert.deepEqual(t.files,{[String(fileFor(role))]:replay.data.seconds});
                    console.log('admin: independent version 2, foreign account/capability rejected, actual tab close terminal and own totals PASS.');
                }
            } finally {await ctx.close();}
        }
        if(mode==='on') {
            assert.equal(proof.length,3);
            fs.writeFileSync(process.argv[4],JSON.stringify(proof),{flag:'wx',mode:0o600});
            console.log('Isolated EasyRPG playtime browser PASS: two accounts, distinct versions, three real sessions, heartbeat, pause/resume, end, context loss and tab close.');
        }
    } finally {await browser.close();}
})().catch(e=>{console.error(e.message);process.exitCode=1;});
