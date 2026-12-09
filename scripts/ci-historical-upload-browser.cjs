'use strict';
// Actual HTTP multipart, never a DEV endpoint. Large bodies streamed without
// a multi-hundred-megabyte Buffer or a Playwright serialization of the body.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const http=require('node:http');
const {randomUUID}=require('node:crypto');
const {Readable}=require('node:stream');
const {pipeline}=require('node:stream/promises');
const origin='http://127.0.0.1:8001';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin||!process.env.RUNNER_TEMP)
    throw Error('Disposable direct HTTP CI only.');
let stage='setup';
(async()=>{
    const f=JSON.parse(await fs.readFile(process.env.RUNNER_TEMP+'/rm-historical-upload.json','utf8'));
    assert.equal(f.resourceLimit,268435456);
    assert.equal(f.gameLimit,2147483647);
    assert.ok(Number.isInteger(f.game)&&f.game>0);
    const game='/games/'+f.game+'/gamefiles/upload',resource='/resources/upload';
    const browser=await chromium.launch({headless:true,args:['--no-proxy-server']});
    const proof={};
    const login=async(role)=>{
        const context=await browser.newContext();
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        const page=await context.newPage();
        assert.equal((await page.goto(origin+'/login',{waitUntil:'domcontentloaded'})).status(),200);
        await page.locator('#email').fill('ci-qa-test-469-'+role+'@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form[action$="/login"] button[type=submit]').click()]);
        assert.equal(new URL(page.url()).origin,origin);
        assert.equal(new URL(page.url()).pathname,'/');
        return {context,page};
    };
    const small=async(account,path,ext,bytes)=>account.page.evaluate(async({path,ext,base64})=>{
        const url=new URL(path,location.origin);
        if(url.origin!==location.origin)throw Error('Request boundary.');
        const token=document.querySelector('input[name="_token"]')?.value;
        if(!token)throw Error('Missing CSRF control.');
        const binary=Uint8Array.from(atob(base64),c=>c.charCodeAt(0));
        const body=new FormData();
        body.append('qqfile',new Blob([binary],{type:'application/octet-stream'}),'RMArchiv-QA-TEST-469.'+ext);
        const r=await fetch(url,{method:'POST',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':token},body,credentials:'same-origin',redirect:'error'});
        return {status:r.status,data:await r.json()};
    },{path,ext,base64:bytes.toString('base64')});
    const expect=(result,status,ext,key)=>{
        if(result.status!==status){console.error('Expected HTTP '+status+' received '+result.status);throw Error('HTTP mismatch.');}
        if(status===200){
            assert.equal(result.data.success,true);
            assert.equal(result.data.ext,ext);
            assert.equal(result.data.uploadName,'file');
            assert.ok(/^[a-f0-9-]{36}$/.test(result.data.uuid));
            assert.ok(!Object.values(proof).includes(result.data.uuid));
            proof[key]=result.data.uuid;
        }else assert.equal(result.data.success,false);
    };
    const mutate=(bytes,index,mask)=>{const copy=Buffer.from(bytes);copy[index]^=mask;return copy;};
    const archives=f.archives.map(a=>({...a,bytes:Buffer.from(a.bytes,'base64')}));
    const [rar4,rar5,seven,lha,gzip,zip]=archives.map(a=>a.bytes);
    const bad=[
        ['rar',rar4.subarray(0,19)],['rar',rar5.subarray(0,14)],
        ['7z',seven.subarray(0,31)],['7z',mutate(seven,8,1)],
        ['lzh',lha.subarray(0,30)],['lzh',mutate(lha,1,1)],
        ['gz',gzip.subarray(0,18)],['gz',mutate(gzip,3,32)],
        ['zip',zip.subarray(0,20)],['rar',seven],
    ];
    // Real multipart Content-Length and streamed body. Session and CSRF are
    // exclusively from the authenticated disposable account, never logged.
    const large=async(account,path,size)=>{
        const token=await account.page.locator('input[name="_token"]').first().inputValue();
        const cookie=(await account.context.cookies(origin)).map(c=>c.name+'='+c.value).join('; ');
        const boundary='rmarchiv-qa-469-'+randomUUID();
        const head=Buffer.from('--'+boundary+'\r\nContent-Disposition: form-data; name="qqfile"; filename="RMArchiv-QA-TEST-469.gz"\r\nContent-Type: application/octet-stream\r\n\r\n');
        const tail=Buffer.from('\r\n--'+boundary+'--\r\n');
        const zeros=Buffer.alloc(1024*1024);
        async function* body(){
            yield head;yield gzip;
            for(let left=size-gzip.length;left>0;left-=Math.min(left,zeros.length))yield zeros.subarray(0,Math.min(left,zeros.length));
            yield tail;
        }
        const url=new URL(path,origin);
        assert.equal(url.origin,origin);
        let req;
        const response=new Promise((resolve,reject)=>{
            req=http.request(url,{method:'POST',headers:{
                Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':token,Cookie:cookie,
                'Content-Type':'multipart/form-data; boundary='+boundary,'Content-Length':String(head.length+size+tail.length),
            }},r=>{
                const parts=[];let total=0;
                r.on('data',chunk=>{total+=chunk.length;if(total>65536)r.destroy(Error('Unexpected response size.'));else parts.push(chunk);});
                r.on('error',reject);
                r.on('end',()=>{try{resolve({status:r.statusCode,data:JSON.parse(Buffer.concat(parts).toString('utf8'))});}catch(e){reject(e);}});
            });
            req.on('error',reject);
            req.setTimeout(120000,()=>req.destroy(Error('Upload timeout.')));
        });
        const [result]=await Promise.all([response,pipeline(Readable.from(body()),req)]);
        return result;
    };
    try{
        for(const [role,path] of [['game',game],['resource',resource]]){
            stage=role+' login';
            const a=await login(role);
            try{
                for(const archive of archives){
                    stage=role+' valid '+archive.name;
                    expect(await small(a,path,archive.ext,archive.bytes),200,archive.ext,role+'-'+archive.name);
                }
            }finally{await a.context.close();}
        }
        for(const [role,path] of [['bad-game',game],['bad-resource',resource]]){
            stage=role+' login';
            const a=await login(role);
            try{
                for(const [index,[ext,bytes]] of bad.entries()){
                    stage=role+' rejected '+index;
                    expect(await small(a,path,ext,bytes),422);
                }
            }finally{await a.context.close();}
        }
        stage='limits login';
        const a=await login('limits');
        try{
            stage='resource exact limit';
            expect(await large(a,resource,f.resourceLimit),200,'gz','resource-exact');
            stage='resource limit plus one';
            const over=await large(a,resource,f.resourceLimit+1);
            expect(over,422);
            assert.equal(over.data.error,'Upload exceeds the allowed size.');
            stage='game above resource limit';
            expect(await large(a,game,f.resourceLimit+1),200,'gz','game-above-resource');
        }finally{await a.context.close();}
        await fs.writeFile(process.env.RUNNER_TEMP+'/rm-historical-upload-proof.json',JSON.stringify(proof),{flag:'wx',mode:0o600});
        console.log('Historical upload HTTP PASS: 12 valid, 20 invalid, resource exact and plus one, game above resource limit.');
    }finally{await browser.close();}
})().catch(e=>{console.error('Historical upload HTTP FAIL '+stage+' '+e.name);process.exitCode=1;});
