'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');

const origin='https://dev.rmarchiv.de:8443';
if (process.env.GITHUB_ACTIONS!=='true' || process.env.RMARCHIV_TEST_ISOLATED!=='1' || process.env.APP_URL!==origin) {
    throw new Error('Disposable CI only.');
}
const f=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const player=(file,id,slot=3)=>'/player/'+file+'/play?load-game-id='+slot+'&resume-save-id='+id;
const resume=id=>'/library/resume/'+id;
// A draw call alone does not establish a composed, visible scene (#644).
const canvasVisualReady=()=>{
    const c=document.getElementById('canvas');
    if (!c || c.tagName!=='CANVAS' || !c.isConnected || !c.width || !c.height || ABORT) return false;
    const rect=c.getBoundingClientRect(),style=getComputedStyle(c);
    return rect.width>0 && rect.height>0 && style.visibility==='visible' && style.display!=='none';
};
const privateHeaders=response=>{
    assert.equal(response.headers()['x-rmarchiv-test-proxy'],'loopback-only');
    assert.match(response.headers()['cache-control']??'',/no-store/);
    assert.equal(response.headers()['referrer-policy'],'no-referrer');
};

(async()=>{
    const browser=await chromium.launch({headless:true,args:[
        '--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost',
        '--no-proxy-server','--use-gl=angle','--use-angle=swiftshader','--enable-unsafe-swiftshader',
    ]});
    try {
        const newContext=async()=>{
            const ctx=await browser.newContext({ignoreHTTPSErrors:true,serviceWorkers:'block',acceptDownloads:false,viewport:{width:1280,height:960}});
            await ctx.route('**/*',route=>{
                const req=route.request(),u=new URL(req.url());
                if (u.origin!==origin) return route.abort();
                if (req.method()==='POST' && u.pathname==='/login') return route.continue();
                if (!['GET','HEAD'].includes(req.method())) return route.abort();
                if (/^\/player\//.test(u.pathname) && !f.files.some(id=>u.pathname.startsWith('/player/'+id+'/'))) return route.abort();
                if (/\/(?:download|export)(?:\/|$)/.test(u.pathname)) return route.abort();
                return route.continue();
            });
            return ctx;
        };
        const guest=await newContext();
        try {
            const page=await guest.newPage();
            await page.goto(origin+resume(f.saves.member),{waitUntil:'domcontentloaded'});
            assert.equal(new URL(page.url()).pathname,'/login');
            console.log('Resume guest denied.');
        } finally {await guest.close();}
        for (const [role,other,map] of [['member','admin',2],['admin','member',3]]) {
            const ctx=await newContext();
            await ctx.addInitScript(()=>{
                // Count real renderer calls, without replacing the game or its responses.
                window.rmSyntheticDraws=0;
                for (const [type,names] of [
                    [window.WebGLRenderingContext,['drawArrays','drawElements']],
                    [window.WebGL2RenderingContext,['drawArrays','drawElements']],
                    [window.CanvasRenderingContext2D,['putImageData','drawImage']],
                ]) if(type) for(const name of names) {
                    const original=type.prototype[name];
                    if(typeof original!=='function') continue;
                    type.prototype[name]=function(...args){
                        const result=original.apply(this,args);
                        if(this.canvas?.id==='canvas') window.rmSyntheticDraws++;
                        return result;
                    };
                }
            });
            const page=await ctx.newPage();
            const diagnostics=[];
            const resources=[];
            page.on('response',r=>{const u=new URL(r.url());if(u.origin===origin && (u.pathname.startsWith('/player/') || /\.(wasm|js)$/.test(u.pathname))) resources.push([u.pathname,r.status()]);});
            page.on('requestfailed',r=>{const u=new URL(r.url());if(u.origin===origin) diagnostics.push('request failed '+u.pathname+' '+r.failure()?.errorText);});
            page.on('console',m=>{if (['warning','error','log','debug','info'].includes(m.type())) diagnostics.push(m.text().slice(0,500));});
            page.on('pageerror',e=>diagnostics.push(e.message.slice(0,500)));
            page.on('dialog',d=>{diagnostics.push('dialog: '+d.message().slice(0,300));d.dismiss();});
            try {
                await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
                await page.locator('input[name=email]').fill(f.accounts[role].email);
                await page.locator('input[name=password]').fill(f.password);
                await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form').filter({has:page.locator('input[name=password]')}).locator('button[type=submit]').click()]);
                const deny=async(path)=>{
                    const r=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
                    assert.equal(r.status(),404,path);
                    privateHeaders(r);
                    assert.equal(await page.locator('[data-resume-session-notice]').count(),0);
                };
                await deny(resume(f.saves[other]));
                await deny(player(f.file,f.saves[other]));
                await deny(player(f.files[1],f.saves[role]));
                await deny(player(f.file,f.saves[role],4));
                if (role==='member') {
                    await deny(resume(f.bad));
                    await deny(player(f.file,f.bad,4));
                }
                console.log(role+': foreign save, direct launch, wrong version and slot denied'+(role==='member'?', incompatible map denied.':'.'));
                const library=await page.goto(origin+'/library',{waitUntil:'domcontentloaded'});
                assert.equal(library.status(),200);
                const link=page.locator('[data-library-resume]');
                assert.equal(await link.count(),1);
                assert.ok((await link.getAttribute('href')).endsWith(resume(f.saves[role])));
                const seen=new Set();
                page.on('response',r=>{
                    const u=new URL(r.url());
                    if (u.origin===origin && r.status()===200) seen.add(u.pathname);
                });
                const [launch]=await Promise.all([
                    page.waitForResponse(r=>new URL(r.url()).pathname==='/player/'+f.file+'/play'&&r.request().isNavigationRequest()),
                    link.click(),
                ]);
                assert.equal(launch.status(),200);
                privateHeaders(launch);
                assert.equal(new URL(launch.url()).searchParams.get('load-game-id'),'3');
                assert.equal(new URL(launch.url()).searchParams.get('resume-save-id'),String(f.saves[role]));
                await page.waitForURL(launch.url(),{waitUntil:'domcontentloaded',timeout:15000});
                await page.locator('[data-resume-session-notice]').waitFor({state:'visible',timeout:15000});
                assert.equal(await page.locator('[data-resume-session-notice]').count(),1);
                assert.equal(await page.locator('link[rel=canonical]').count(),0);
                await page.waitForFunction(()=>{
                    const viewport=document.getElementById('viewport');
                    const canvas=document.getElementById('canvas');
                    return viewport?.getBoundingClientRect().height>0 && canvas?.getBoundingClientRect().height>0;
                },{}, {timeout:10000});
                await page.waitForFunction(()=>typeof FS!=='undefined'&&typeof Module!=='undefined'&&Module.calledRun
                    &&document.getElementById('rm-easyrpg-resume')&&!document.getElementById('rm-easyrpg-resume').hasAttribute('data-save'),{},{timeout:30000});
                const proof=await page.evaluate(async()=>{
                    const bytes=FS.readFile('/easyrpg/Save/Save03.lsd');
                    const digest=await crypto.subtle.digest('SHA-256',bytes);
                    return {hash:Array.from(new Uint8Array(digest),n=>n.toString(16).padStart(2,'0')).join(''),
                        entries:FS.readdir('/easyrpg/Save').filter(n=>n!=='.'&&n!=='..'),
                        volatile:FS.lookupPath('/easyrpg/Save').node.mount.type===MEMFS};
                });
                assert.equal(proof.hash,f.saveHashes[role]);
                assert.deepEqual(proof.entries,['Save03.lsd']);
                assert.equal(proof.volatile,true);
                const mapPath='/player/'+f.file+'/games/default/'+f.mapMembers[map];
                await page.bringToFront();
                await page.locator('#canvas').click({timeout:10000});
                if (!seen.has(mapPath)) await page.waitForResponse(r=>new URL(r.url()).pathname===mapPath&&r.status()===200,{timeout:45000});
                assert.ok(seen.has(mapPath),'Exact saved map not delivered.');
                assert.ok(!seen.has('/player/'+f.file+'/games/default/'+f.mapMembers[map===2?3:2]),'Other account map fetched.');
                await page.waitForFunction(map=>FS.analyzePath('/easyrpg/map'+String(map).padStart(4,'0')+'.lmu').exists,map,{timeout:10000});
                await page.waitForFunction(()=>window.rmSyntheticDraws>10&&document.getElementById('canvas')?.tagName==='CANVAS'&&!ABORT,{},{timeout:30000});
                const frame=await page.evaluate(()=>window.rmSyntheticDraws);
                await page.waitForFunction(n=>window.rmSyntheticDraws>n+30&&!ABORT
                    &&document.getElementById('canvas')?.tagName==='CANVAS',frame,{timeout:15000});
                // Deterministic failure-class regression: the real resumed engine can
                // render while its containing layout is temporarily hidden. A draw
                // counter must not make that state eligible for visual acceptance.
                if (role==='admin') {
                    const old=await page.evaluate(()=>{
                        const viewport=document.getElementById('viewport');
                        const value=viewport.style.display;
                        viewport.style.display='none';
                        return value;
                    });
                    try {
                        assert.equal(await page.evaluate(canvasVisualReady),false);
                        assert.equal(await page.locator('#canvas').isVisible(),false);
                        await assert.rejects(page.waitForFunction(canvasVisualReady,{}, {timeout:600}),{name:'TimeoutError'});
                        // Reproduce the original screenshot visibility failure, not just a mocked predicate.
                        await assert.rejects(page.locator('#canvas').screenshot({timeout:600}),{name:'TimeoutError'});
                    } finally {
                        await page.evaluate(value=>document.getElementById('viewport').style.display=value,old);
                    }
                    await page.waitForFunction(canvasVisualReady,{}, {timeout:10000});
                    const afterReveal=await page.evaluate(()=>window.rmSyntheticDraws);
                    await page.waitForFunction(n=>window.rmSyntheticDraws>n+30&&!ABORT,afterReveal,{timeout:15000});
                    console.log('Resume visibility regression: hidden real canvas rejected, restored layout and advancing frames PASS.');
                }
                // The engine can still be fading in when its first draw calls occur.
                // Require positive backing/display geometry and the actual expected map color.
                let visual=null;
                for(let attempt=0;attempt<12;attempt++){
                    await page.waitForFunction(canvasVisualReady,{}, {timeout:10000});
                    const png=await page.locator('#canvas').screenshot({timeout:15000});
                    visual=await page.evaluate(async base64=>{
                        const img=new Image();
                        img.src='data:image/png;base64,'+base64;
                        await img.decode();
                        const c=document.createElement('canvas');c.width=img.width;c.height=img.height;
                        const x=c.getContext('2d');x.drawImage(img,0,0);
                        const pixels=x.getImageData(0,0,c.width,c.height).data;
                        let green=0,red=0,colored=0,lit=0;
                        for(let i=0;i<pixels.length;i+=4){
                            const [r,g,b]=[pixels[i],pixels[i+1],pixels[i+2]];
                            if(g>r+40&&g>b+40) green++;
                            if(r>g+40&&r>b+40) red++;
                            if(Math.max(r,g,b)-Math.min(r,g,b)>30) colored++;
                            if(Math.max(r,g,b)>30) lit++;
                        }
                        return {green,red,colored,lit,total:c.width*c.height};
                    },png.toString('base64'));
                    if(visual[map===2?'green':'red']>visual.total/20) break;
                    const draws=await page.evaluate(()=>window.rmSyntheticDraws);
                    await page.waitForFunction(n=>window.rmSyntheticDraws>n+60&&!ABORT,draws,{timeout:10000});
                }
                assert.ok(visual[map===2?'green':'red']>visual.total/20,'Expected colored game scene not rendered: '+JSON.stringify(visual));
                assert.ok(diagnostics.includes('Loaded Map Map'+String(map).padStart(4,'0')+'.lmu'),'Missing actual engine map-load confirmation.');
                assert.ok(!diagnostics.includes('Loaded Map Map'+String(map===2?3:2).padStart(4,'0')+'.lmu'),'Engine loaded other account map.');
                console.log(role+': actual EasyRPG WASM resumed own slot 3, version 1, map '+map+', exact SHA-256, volatile filesystem and advancing rendered frames PASS.');
            } catch(e) {
                console.error('Synthetic resume diagnostics for '+role+': '+JSON.stringify(diagnostics.slice(-50)));
                console.error('Synthetic runtime resources: '+JSON.stringify(resources.slice(-80)));
                console.error('Synthetic canvas geometry: '+JSON.stringify(await page.evaluate(()=>{
                    const canvas=document.getElementById('canvas');
                    if (!canvas) return null;
                    const chain=[];
                    for(let node=canvas;node && chain.length<8;node=node.parentElement){
                        const style=getComputedStyle(node),rect=node.getBoundingClientRect();
                        chain.push({tag:node.tagName,id:node.id,display:style.display,visibility:style.visibility,
                            width:rect.width,height:rect.height});
                    }
                    return {backingWidth:canvas.width,backingHeight:canvas.height,visibility:document.visibilityState,chain};
                }).catch(()=>null)));
                console.error('Synthetic engine state: '+JSON.stringify(await page.evaluate(()=>({status:document.getElementById('status')?.textContent,canvas:document.getElementById('canvas')?.tagName,frames:typeof Browser==='undefined'?null:Browser.mainLoop.currentFrameNumber,args:typeof Module==='undefined'?null:Module.arguments,abort:typeof ABORT==='undefined'?null:ABORT,cwd:typeof FS==='undefined'?null:FS.cwd(),files:typeof FS==='undefined'?null:FS.readdir('/easyrpg'),logs:typeof FS==='undefined'?null:['/easyrpg/easyrpg_log.txt','/easyrpg/Save/easyrpg_log.txt','/home/web_user/.config/EasyRPG/easyrpg_log.txt'].map(p=>{try{return [p,FS.readFile(p,{encoding:'utf8'}).slice(-6000)]}catch{return [p,null]}})})).catch(()=>null)));
                throw e;
            } finally {await ctx.close();}
        }
        console.log('Isolated EasyRPG resume browser PASS: two accounts, distinct saved maps, foreign/incompatible/forged launches denied.');
    } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
