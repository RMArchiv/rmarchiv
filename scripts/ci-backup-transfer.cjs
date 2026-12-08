'use strict';
const assert=require('node:assert/strict');
const https=require('node:https');
const {readFileSync}=require('node:fs');
const {Readable}=require('node:stream');
const {verifyTransfer}=require('./dev-backup-transfer.cjs');

const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'
    ||process.env.APP_URL!==origin||!process.env.RUNNER_TEMP)throw Error('Disposable HTTPS CI only.');
const fixture=JSON.parse(readFileSync(process.env.RUNNER_TEMP+'/rm-backup-transfer.json','utf8'));
const ca=readFileSync(process.env.RUNNER_TEMP+'/test-tls.crt');
const token=process.env.BACKUP_DOWNLOAD_TOKEN;
if(typeof token!=='string'||!/^[a-f0-9]{64}$/.test(token))throw Error('Synthetic token required.');
const allowed=new Set([fixture.id,fixture.forbidden,fixture.absent]);

// The production-facing probe remains DEV-only. This test transport maps
// its exact URL to the disposable TLS listener without changing the client
// or permitting DNS, redirect following, cookies or external connections.
let observed;
const transport=(url,options)=>new Promise((resolve,reject)=>{
    assert.equal(url,'https://dev.rmarchiv.de/tako/downlbla');
    assert.equal(options.method,'POST');
    assert.equal(options.redirect,'error');
    assert.equal(options.credentials,'omit');
    const body=JSON.parse(options.body);
    assert.deepEqual(Object.keys(body),['id']);
    assert.ok(allowed.has(body.id));
    const req=https.request({
        hostname:'127.0.0.1',port:8443,servername:'dev.rmarchiv.de',
        ca,rejectUnauthorized:true,agent:false,
        path:'/tako/downlbla',method:'POST',
        headers:{...options.headers,Host:'dev.rmarchiv.de:8443',
            'Content-Length':Buffer.byteLength(options.body)},
        signal:options.signal,
    },res=>{
        observed={status:res.statusCode,headers:res.headers};
        try{
            resolve(new Response(Readable.toWeb(res),{status:res.statusCode,headers:res.headers}));
        }catch(e){res.destroy();reject(e);}
    });
    req.on('error',reject);
    req.end(options.body);
});
const params={id:fixture.id,size:fixture.size,sha256:fixture.sha256,token};
(async()=>{
    const receipt=await verifyTransfer(params,transport);
    assert.deepEqual(receipt,{verified:true,bytes:fixture.size,sha256:fixture.sha256});
    assert.equal(observed.status,200);
    assert.equal(observed.headers['x-rmarchiv-test-proxy'],'loopback-only');
    assert.match(observed.headers['cache-control'],/no-store/);
    assert.match(observed.headers['cache-control'],/private/);
    assert.match(observed.headers['content-disposition'],new RegExp('^attachment; filename="?'+fixture.id+'"?$'));
    for(const [patch,status] of [[{token:'x'.repeat(64)},403],[{id:fixture.forbidden},403],[{id:fixture.absent},404]]){
        observed=null;
        await assert.rejects(verifyTransfer({...params,...patch},transport),/HTTP response rejected/);
        assert.equal(observed.status,status);
    }
    await assert.rejects(verifyTransfer({...params,sha256:'0'.repeat(64)},transport),/digest mismatch/);
    assert.deepEqual(await verifyTransfer(params,transport),receipt);
    console.log('Isolated real TLS backup client: exact ZIP size/SHA256, private numeric download, wrong token, forbidden/missing version, digest refusal and retry PASS');
})().catch(()=>{console.error('Isolated backup transport verification failed.');process.exitCode=1;});
