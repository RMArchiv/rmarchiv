'use strict';
const assert=require('node:assert/strict');
const https=require('node:https');
const {readFileSync,lstatSync}=require('node:fs');
const {Readable}=require('node:stream');
const {randomBytes}=require('node:crypto');
const {verifyTransfer}=require('./dev-backup-transfer.cjs');

const origin='https://dev.rmarchiv.de:8443';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'
    ||process.env.APP_URL!==origin||!process.env.RUNNER_TEMP)throw Error('Disposable HTTPS CI only.');
const fixture=JSON.parse(readFileSync(process.env.RUNNER_TEMP+'/rm-backup-transfer.json','utf8'));
const ca=readFileSync(process.env.RUNNER_TEMP+'/test-tls.crt');
const tokenPath=process.env.RUNNER_TEMP+'/rm-backup-transfer.token';
const tokenStat=lstatSync(tokenPath);
if(!tokenStat.isFile()||(tokenStat.mode&0o077)!==0||tokenStat.size!==64)throw Error('Private synthetic token file required.');
const token=readFileSync(tokenPath,'utf8');
if(typeof token!=='string'||!/^[a-f0-9]{64}$/.test(token))throw Error('Synthetic token required.');
const allowed=new Set([fixture.id,fixture.forbidden,fixture.absent]);

// The production-facing probe remains DEV-only. This test transport maps
// its exact URL to the disposable TLS listener without changing the client
// or permitting DNS, redirect following, cookies or external connections.
let observed;
let stage='positive-transfer';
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
    stage='positive-receipt';
    assert.deepEqual(receipt,{verified:true,bytes:fixture.size,sha256:fixture.sha256});
    assert.equal(observed.status,200);
    stage='positive-proxy';
    assert.equal(observed.headers['x-rmarchiv-test-proxy'],'loopback-only');
    stage='positive-cache';
    const directives=observed.headers['cache-control'].split(',').map(value=>value.trim().toLowerCase());
    assert.ok(directives.includes('no-store'));
    assert.ok(directives.includes('private'));
    assert.ok(!directives.includes('public'));
    stage='positive-disposition';
    // Match the exact numeric filename parameter, independent of optional
    // RFC 6266 parameters or quoting, without accepting a different name.
    const disposition=observed.headers['content-disposition'];
    assert.equal(typeof disposition,'string');
    assert.match(disposition,/^attachment(?:;|$)/i);
    const names=Array.from(disposition.matchAll(/;\s*filename\s*=\s*(?:"([^"]*)"|([^;\s]+))/gi));
    assert.equal(names.length,1);
    assert.equal(names[0][1]??names[0][2],String(fixture.id));
    assert.ok(!/;\s*filename\*/i.test(disposition),'Unexpected alternate filename');
    for(const [patch,status] of [[{token:'x'.repeat(64)},403],[{token:randomBytes(32).toString('hex')},403],[{id:fixture.forbidden},403],[{id:fixture.absent},404]]){
        stage='negative-'+status+(patch.token?'wrong-token':patch.id===fixture.forbidden?'forbidden':'missing');
        observed=null;
        await assert.rejects(verifyTransfer({...params,...patch},transport),/HTTP response rejected/);
        assert.equal(observed.status,status);
    }
    stage='wrong-digest';
    await assert.rejects(verifyTransfer({...params,sha256:'0'.repeat(64)},transport),/digest mismatch/);
    stage='positive-retry';
    assert.deepEqual(await verifyTransfer(params,transport),receipt);
    console.log('Isolated real TLS backup client: exact ZIP size/SHA256, private numeric download, wrong token, forbidden/missing version, digest refusal and retry PASS');
})().catch(error=>{
    // Fixed stage, numeric status and allowlisted category only.
    // Never print exception messages, headers, response bodies or tokens.
    const category=error?.code==='ERR_ASSERTION'?'assertion':
        ['ECONNREFUSED','ECONNRESET','ERR_TLS_CERT_ALTNAME_INVALID','DEPTH_ZERO_SELF_SIGNED_CERT','CERT_HAS_EXPIRED','UNABLE_TO_VERIFY_LEAF_SIGNATURE'].includes(error?.code)?error.code:
        ['Backup HTTP response rejected','Backup size mismatch','Backup digest mismatch','Invalid transfer parameters'].includes(error?.message)?error.message:'transport-or-stream';
    console.error('Isolated backup transport verification failed: '+stage+' status='+ (Number.isInteger(observed?.status)?observed.status:'none')+' category='+category);
    process.exitCode=1;
});
