'use strict';
// Only the reserved internal DEV game and QA account. No file publication.
// No credentials, cookies, upload UUIDs or response bodies are printed.
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const https=require('node:https');
const {randomUUID,createHash}=require('node:crypto');
const {Readable}=require('node:stream');
const {pipeline}=require('node:stream/promises');
const origin='https://dev.rmarchiv.de';
const LIMIT=64*1024*1024;
const ZIP='UEsDBBQAAAAAAAAAIShOMbyrJwAAACcAAAALAAAAZml4dHVyZS50eHRSTUFyY2hpdi1RQS1URVNUIGFyY2hpdmUgbGlmZWN5Y2xlIDQ2MgpQSwECFAMUAAAAAAAAACEoTjG8qycAAAAnAAAACwAAAAAAAAAAAAAAgAEAAAAAZml4dHVyZS50eHRQSwUGAAAAAAEAAQA5AAAAUAAAAAAA';
function fixture(marker){
    assert.match(marker,/^[a-f0-9]{32}$/);
    const zip=Buffer.from(ZIP,'base64'),comment=Buffer.from('RMArchiv-QA-TEST-469-'+marker);
    const length=Buffer.alloc(2);length.writeUInt16LE(comment.length);
    return Buffer.concat([zip.subarray(0,-2),length,comment]);
}
function multipart(kind,delta,boundary){
    assert.ok(['file','body'].includes(kind)&&[-1,1].includes(delta));
    assert.match(boundary,/^[a-zA-Z0-9-]+$/);
    const head=Buffer.from('--'+boundary+'\r\nContent-Disposition: form-data; name="qqfile"; filename="RMArchiv-QA-TEST-469-invalid.zip"\r\nContent-Type: application/octet-stream\r\n\r\n');
    const tail=Buffer.from('\r\n--'+boundary+'--\r\n');
    const fileBytes=LIMIT+delta-(kind==='body'?head.length+tail.length:0);
    const bodyBytes=head.length+fileBytes+tail.length;
    const zeros=Buffer.alloc(1024*1024);
    async function* chunks(){
        yield head;
        for(let left=fileBytes;left>0;left-=Math.min(left,zeros.length))yield zeros.subarray(0,Math.min(left,zeros.length));
        yield tail;
    }
    return {fileBytes,bodyBytes,chunks};
}
function verdict(status,data,sent,expected){
    if(status===413)return 'http-413';
    if(status===422&&sent===expected&&data?.success===false&&data.error==='Unsupported or invalid file format.')
        return 'laravel-format-rejection';
    return 'unproven';
}
async function transfer(path,cookie,csrf,kind,delta){
    const boundary='rmarchiv-qa-469-'+randomUUID();
    const m=multipart(kind,delta,boundary);
    let req,sent=0;
    const response=new Promise((resolve,reject)=>{
        req=https.request(new URL(path,origin),{method:'POST',headers:{
            Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':csrf,Cookie:cookie,
            'User-Agent':'RMArchiv-DEV-QA-469',
            'Content-Type':'multipart/form-data; boundary='+boundary,'Content-Length':String(m.bodyBytes)
        }},r=>{
            const parts=[];let total=0;
            r.on('data',chunk=>{total+=chunk.length;if(total>65536)r.destroy(Error('Response too large'));else parts.push(chunk);});
            r.on('error',reject);
            r.on('end',()=>{let data=null;try{data=JSON.parse(Buffer.concat(parts));}catch(_){}
                resolve({status:r.statusCode,data});});
        });
        req.setTimeout(120000,()=>req.destroy(Error('Transfer timeout')));
        req.on('error',reject);
    });
    async function* counted(){for await(const chunk of m.chunks()){sent+=chunk.length;yield chunk;}}
    const upload=pipeline(Readable.from(counted()),req);
    const [r,w]=await Promise.allSettled([response,upload]);
    if(r.status!=='fulfilled')throw Error('HTTP response unavailable');
    const result=r.value;
    const outcome=verdict(result.status,result.data,w.status==='fulfilled'?sent:0,m.bodyBytes);
    return {kind,delta,fileBytes:m.fileBytes,bodyBytes:m.bodyBytes,http:result.status,outcome};
}
async function main(){
    const {chromium}=require('playwright');
    const {launchReadyChromium}=require('./browser-network-ready.cjs');
    const credentialPath=process.argv[2],game=process.argv[3],marker=process.argv[4];
    assert.match(game,/^[1-9][0-9]{0,9}$/);
    const bytes=fixture(marker),management='/games/'+game+'/gamefiles',upload=management+'/upload';
    const credentials=JSON.parse(await fs.readFile(credentialPath,'utf8'));
    let browser,ctx,page,stage='startup';
    try{
        browser=await launchReadyChromium(chromium);
        ctx=await browser.newContext({locale:'de-DE',viewport:{width:1440,height:900},serviceWorkers:'block',acceptDownloads:false});
        await ctx.route('**/*',r=>{
            const q=r.request(),u=new URL(q.url()),m=q.method();
            if(u.origin!==origin||/^\/(?:player|playermv|mv-runtime|savegames)\//.test(u.pathname)||u.pathname.startsWith('/games/download/')||u.pathname.includes('/export'))return r.abort();
            return ['GET','HEAD'].includes(m)||(m==='POST'&&['/login','/logout',upload].includes(u.pathname))?r.continue():r.abort();
        });
        page=await ctx.newPage();
        stage='login';
        assert.equal((await page.goto(origin+'/login')).status(),200);
        await page.locator('#email').fill(credentials.email??credentials.username??credentials.login);
        await page.locator('#password').fill(credentials.password);
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('.rm-auth-form button[type=submit]').click()]);
        assert.notEqual(new URL(page.url()).pathname,'/login');
        await page.locator('#rm-account-menu .rm-account-name').waitFor();
        assert.equal((await page.locator('#rm-account-menu .rm-account-name').innerText()).trim(),'RMArchiv-QA');
        stage='reserved game identity';
        assert.equal((await page.goto(origin+'/games/'+game)).status(),200);
        assert.match(await page.locator('main h1').innerText(),/RMArchiv-QA-TEST archive lifecycle 462/);
        stage='actual widget form';
        assert.equal((await page.goto(origin+management)).status(),200);
        const form=page.locator('form').filter({has:page.locator('#fine-uploader')});
        assert.equal(await form.count(),1);
        const save=form.locator('[data-gamefile-save]');
        const input=page.locator('#fine-uploader input[type=file]');
        await input.waitFor({state:'attached'});
        assert.ok(await save.isDisabled());
        // Four intentionally invalid ZIP files. PHP owns its temporary upload
        // files and removes them at request completion. No valid UUID can stage.
        const csrf=await form.locator('input[name="_token"]').inputValue();
        const cookie=(await ctx.cookies(origin)).map(c=>c.name+'='+c.value).join('; ');
        for(const kind of ['body','file'])for(const delta of [-1,1]){
            stage='64 MiB '+kind+' '+delta;
            const result=await transfer(upload,cookie,csrf,kind,delta);
            console.log(JSON.stringify(result));
            assert.ok(['laravel-format-rejection','http-413'].includes(result.outcome));
        }
        stage='real widget valid synthetic ZIP';
        const [response]=await Promise.all([
            page.waitForResponse(r=>r.url()===origin+upload&&r.request().method()==='POST'),
            input.setInputFiles({name:'RMArchiv-QA-TEST-469.zip',mimeType:'application/zip',buffer:bytes})
        ]);
        assert.equal(response.status(),200);
        const data=await response.json();
        assert.equal(data.success,true);
        assert.equal(data.ext,'zip');
        await page.locator('#fine-uploader input[name=uuid]').waitFor({state:'attached'});
        assert.equal(await page.locator('#fine-uploader input[name=uuid]').inputValue(),data.uuid);
        assert.equal(await page.locator('#fine-uploader input[name=ext]').inputValue(),'zip');
        assert.equal(await page.locator('#fine-uploader input[name=filename]').inputValue(),'file');
        assert.ok(await save.isEnabled());
        stage='reset widget without publication';
        await page.locator('#gamefile-upload-reset').click();
        assert.ok(await save.isDisabled());
        assert.equal(await page.locator('#fine-uploader input[name=uuid]').count(),0);
        console.log(JSON.stringify({widget:true,reset:true,published:false,fixtureBytes:bytes.length,sha256:createHash('sha256').update(bytes).digest('hex')}));
    }catch(error){console.error('DEV QA probe failed: '+stage+' '+error.name);process.exitCode=1;}
    finally{
        if(page){
            try{
                await page.goto(origin+'/',{waitUntil:'domcontentloaded'});
                const logout=page.locator('form[action$="/logout"]');
                if(await logout.count()===1)await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),logout.evaluate(f=>f.requestSubmit())]);
            }catch(_){console.error('DEV QA logout could not be confirmed');process.exitCode=1;}
        }
        if(ctx)await ctx.close();
        if(browser)await browser.close();
    }
}
module.exports={fixture,multipart,verdict};
if(require.main===module)main().catch(e=>{console.error('DEV QA probe setup failed: '+e.name);process.exitCode=1;});
