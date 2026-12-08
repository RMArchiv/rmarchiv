'use strict';
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');

const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'
    ||process.env.APP_URL!==origin||process.env.RMARCHIV_BACKUP_PROFILE_ENABLED!=='true'
    ||!process.env.RUNNER_TEMP)throw Error('Disposable HTTPS CI only.');
const f=JSON.parse(readFileSync(process.env.RUNNER_TEMP+'/rm-backup-transfer.json','utf8'));
const profile='/user_settings/backup';
let stage='launch', locale='none';
const safe=(condition,message)=>{if(!condition)throw Error(message);};
(async()=>{
    const browser=await chromium.launch({headless:true,args:[
        '--host-resolver-rules=MAP dev.rmarchiv.de 127.0.0.1, EXCLUDE localhost','--no-proxy-server'
    ]});
    try{
        const login=async(role)=>{
            const context=await browser.newContext({ignoreHTTPSErrors:true,locale,
                viewport:{width:1440,height:900}});
            await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
            const page=await context.newPage();
            assert.equal((await page.goto(origin+'/login')).status(),200);
            await page.locator('#email').fill('ci-backup-profile-'+locale+'-'+role+'@example.invalid');
            await page.locator('#password').fill('fixture-password-not-for-deployment');
            await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form[action$="/login"] button[type=submit]').click()]);
            assert.equal(new URL(page.url()).pathname,'/');
            return {context,page};
        };
        const open=async(page,path,status=200)=>{
            const res=await page.goto(origin+path,{waitUntil:'domcontentloaded'});
            assert.equal(res.status(),status);
            assert.equal(res.headers()['x-rmarchiv-test-proxy'],'loopback-only');
            return res;
        };
        const action=async(page,selector)=>{
            const [res]=await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator(selector).click()]);
            assert.equal(res.status(),200);
            return res;
        };
        const download=async(page,raw,expected)=>{
            // Same-origin actual browser HTTPS request, no web session cookies.
            // Only status, size and digest leave the browser execution context.
            const actual=await page.evaluate(async({raw,id})=>{
                const response=await fetch('/tako/downlbla',{method:'POST',credentials:'omit',
                    redirect:'error',headers:{Authorization:'Bearer '+raw,'Content-Type':'application/json'},
                    body:JSON.stringify({id})});
                const result={status:response.status,proxy:response.headers.get('x-rmarchiv-test-proxy')};
                if(response.status===200){
                    const bytes=await response.arrayBuffer();
                    result.size=bytes.byteLength;
                    result.sha256=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),b=>b.toString(16).padStart(2,'0')).join('');
                }
                return result;
            },{raw,id:f.id});
            assert.equal(actual.status,expected);
            assert.equal(actual.proxy,'loopback-only');
            if(expected===200){assert.equal(actual.size,f.size);assert.equal(actual.sha256,f.sha256);}
        };
        for(locale of ['de','en','es']){
            const pair=f.profiles[locale];
            stage='login';
            const owner=await login('owner'), member=await login('member');
            // Keep the secret-bearing profile's restrictive connect-src
            // intact. A separate guest browser page performs the transfer.
            const machineContext=await browser.newContext({ignoreHTTPSErrors:true,locale});
            await machineContext.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
            const machinePage=await machineContext.newPage();
            await open(machinePage,'/login');
            const assign='/users/perm/user/'+pair.member;
            const field='#permissions_'+f.permission;
            const save='form[action$="'+assign+'"] button[type=submit]';
            const setGrant=async(value)=>{
                await open(owner.page,assign);
                await owner.page.locator(field).setChecked(value);
                await action(owner.page,save);
                assert.equal(await owner.page.locator(field).isChecked(),value);
            };
            const issue=async()=>{
                const result=await action(member.page,'[data-backup-rotate] button');
                const headers=result.headers();
                safe(headers['cache-control'].includes('private')&&headers['cache-control'].includes('no-store'),'private response');
                assert.equal(headers['referrer-policy'],'no-referrer');
                assert.equal(headers['x-frame-options'],'DENY');
                safe(headers['content-security-policy'].includes("default-src 'none'"),'isolated response');
                const secret=member.page.locator('[data-backup-token-once]');
                assert.equal(await secret.count(),1);
                const raw=await secret.textContent();
                safe(/^[a-f0-9]{64}$/.test(raw),'one-time format');
                const markup=await member.page.content();
                safe(markup.split(raw).length===2,'exactly one cleartext occurrence');
                safe(!member.page.url().includes(raw),'no URL secret');
                safe(!await member.page.evaluate(value=>Object.values(localStorage).some(v=>v.includes(value))
                    ||Object.values(sessionStorage).some(v=>v.includes(value)),raw),'no browser storage secret');
                await member.page.locator('a[href$="/user_settings/backup"]').click();
                await member.page.waitForURL(origin+profile);
                await member.page.locator('[data-backup-token-status]').waitFor();
                await member.page.reload({waitUntil:'domcontentloaded'});
                assert.equal(await member.page.locator('[data-backup-token-once]').count(),0);
                safe(!(await member.page.content()).includes(raw),'no subsequent cleartext');
                return raw;
            };
            try{
                stage='initial-denial';
                await open(member.page,'/user_settings');
                assert.equal(await member.page.locator('[data-backup-token-link]').count(),0);
                await open(member.page,profile,403);
                stage='grant';
                await setGrant(true);
                await open(member.page,'/user_settings');
                await member.page.locator('[data-backup-token-link]').click();
                await member.page.waitForURL(origin+profile);
                await member.page.locator('[data-backup-token-status="absent"]').waitFor();
                stage='create';
                const first=await issue();
                await download(machinePage,first,200);
                await open(member.page,profile);
                assert.equal(await member.page.locator('[data-backup-date="created"] time').count(),1);
                assert.equal(await member.page.locator('[data-backup-date="last_used"] time').count(),1);
                // Both pages are actually rendered in each theme and viewport.
                stage='matrix';
                for(const theme of ['classic','modern']){
                    for(const width of [390,1440]){
                        for(const [page,path,selector] of [[owner.page,assign,field],[member.page,profile,'[data-backup-rotate] button']]){
                            await page.setViewportSize({width,height:900});
                            await page.evaluate(theme=>localStorage.setItem('rmarchiv.theme.v1',theme),theme);
                            await open(page,path);
                            await page.waitForFunction(t=>document.documentElement.dataset.rmTheme===t,theme);
                            assert.equal(await page.locator('html').getAttribute('lang'),locale);
                            safe(await page.locator(selector).isVisible(),'visible control');
                            safe(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'horizontal overflow');
                        }
                        console.log('Backup owner/profile browser layout PASS '+locale+' '+theme+' '+width);
                    }
                }
                stage='rotate';
                const second=await issue();
                safe(first!==second,'rotation must change token');
                await download(machinePage,first,403);
                await download(machinePage,second,200);
                stage='revoke-token';
                await action(member.page,'[data-backup-revoke] button');
                await member.page.locator('[data-backup-token-status="absent"]').waitFor();
                await download(machinePage,second,403);
                stage='revoke-permission';
                const third=await issue();
                await download(machinePage,third,200);
                await setGrant(false);
                await download(machinePage,third,403);
                await open(member.page,profile,403);
                stage='regrant';
                await setGrant(true);
                await open(member.page,profile);
                await member.page.locator('[data-backup-token-status="absent"]').waitFor();
                await download(machinePage,third,403);
                await setGrant(false);
                await open(member.page,profile,403);
                console.log('Actual Backup profile lifecycle PASS '+locale);
            }finally{
                await machineContext.close();
                await member.context.close();
                await owner.context.close();
            }
        }
        console.log('Backup browser matrix PASS: 12 owner/profile layout pairs, 3 actual grant/issue/rotate/revoke/regrant cycles.');
    }finally{await browser.close();}
})().catch(()=>{console.error('Backup profile browser failed: '+locale+' '+stage);process.exitCode=1;});
