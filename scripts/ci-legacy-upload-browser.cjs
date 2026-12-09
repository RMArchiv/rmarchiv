'use strict';
// Reconstructed historical protocol, not the unavailable original client.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const origin='http://127.0.0.1:8001';
if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'||process.env.APP_URL!==origin)
    throw Error('Disposable direct loopback CI only.');
let stage='setup';
(async()=>{
    const browser=await chromium.launch({headless:true,args:[
        '--no-proxy-server'
    ]});
    const login=async(role)=>{
        const context=await browser.newContext();
        await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
        const page=await context.newPage();
        const response=await page.goto(origin+'/login',{waitUntil:'domcontentloaded'});
        assert.equal(response.status(),200);
        assert.equal(new URL(response.url()).origin,origin);
        await page.locator('#email').fill('ci-legacy-upload-'+role+'@example.invalid');
        await page.locator('#password').fill('fixture-password-not-for-deployment');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form[action$="/login"] button[type=submit]').click()]);
        assert.equal(new URL(page.url()).pathname,'/');
        return {page,context};
    };
    const call=async(account,path,method='GET',fields={},part=null,csrf=true)=>{
        const result=await account.page.evaluate(async({path,method,fields,part,csrf})=>{
            const url=new URL(path,location.origin);
            if(url.origin!==location.origin)throw Error('Request boundary.');
            const headers={Accept:'*/*','X-Requested-With':'XMLHttpRequest'};
            let body;
            if(method!=='GET'){
                if(csrf){
                    const token=document.querySelector('input[name="_token"]')?.value;
                    if(!token)throw Error('Missing CSRF control.');
                    headers['X-CSRF-TOKEN']=token;
                }
                if(part){
                    body=new FormData();
                    for(const [key,value] of Object.entries(fields))body.append(key,value);
                    let blob;
                    if(part.image){
                        const canvas=document.createElement('canvas');
                        canvas.width=640;canvas.height=480;
                        const ctx=canvas.getContext('2d');
                        ctx.fillStyle='#336699';ctx.fillRect(0,0,640,480);
                        blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
                    }else blob=new Blob([part.bytes],{type:'application/octet-stream'});
                    body.append('qqfile',blob,part.name);
                }else{headers['Content-Type']='application/json';body=JSON.stringify(fields);}
            }
            const r=await fetch(url,{method,headers,body,credentials:'same-origin',redirect:'error',cache:'no-store'});
            const type=r.headers.get('content-type')||'';
            let data=null;
            if(type.includes('application/json'))data=await r.json();
            let image=null;
            if(r.status===200&&type.includes('image/png')){
                const bitmap=await createImageBitmap(await r.blob());
                image=[bitmap.width,bitmap.height];bitmap.close();
            }
            return {status:r.status,origin:new URL(r.url).origin,cache:r.headers.get('cache-control'),contentType:type,nosniff:r.headers.get('x-content-type-options'),data,image};
        },{path,method,fields,part,csrf});
        assert.equal(result.origin,origin);
        return result;
    };
    const expect=(result,status)=>{
        if(result.status!==status){console.error('Expected HTTP '+status+' received '+result.status);throw Error('HTTP mismatch.');}
        if(result.data!==null && (status===200 || status===422)){
            assert.ok(result.contentType.startsWith('application/json'));
            assert.ok(result.cache.includes('private')&&result.cache.includes('no-store'));
            assert.equal(result.nosniff,'nosniff');
        }
        return result.data;
    };
    const uuid=id=>assert.ok(typeof id==='string'&&/^[a-f0-9-]{36}$/.test(id));
    try{
        const owner=await login('owner'),other=await login('other');
        const request={qquuid:randomUUID(),qqtotalparts:'3',qqtotalfilesize:'9',qqfilename:'fixture.zip',base_directory:'games',sub_directory:'fixture',optimus_uploader_allowed_extensions:'zip,png',optimus_uploader_size_limit:'9'};
        const send=(account,index,bytes,extra={},csrf=true)=>call(account,'/gameupload','POST',
            {...request,qqpartindex:String(index),...extra},{name:'blob',bytes},csrf);
        const remove=(account,id,path=id)=>call(account,'/gameupload/delete/'+id,'DELETE',{upload_path:path});
        const list=(account,path)=>call(account,'/gameupload/session?optimus_uploader_files%5B%5D='+encodeURIComponent(path));
        stage='missing CSRF';
        expect(await send(owner,0,'abc',{},false),419);
        stage='client restrictions';
        expect(await send(owner,0,'abc',{optimus_uploader_size_limit:'8'}),422);
        expect(await send(owner,0,'abc',{optimus_uploader_allowed_extensions:'png'}),422);
        stage='first part';
        const first=expect(await send(owner,0,'abc'),200);
        uuid(first.uuid);assert.equal(first.chunk,true);
        stage='retry and conflicts';
        assert.equal(expect(await send(owner,0,'abc'),200).uuid,first.uuid);
        expect(await send(owner,0,'xxx'),422);
        expect(await send(owner,1,'def',{qqtotalfilesize:'10'}),422);
        expect(await send(owner,1,'def',{optimus_uploader_size_limit:'0'}),422);
        assert.equal(expect(await send(owner,2,'ghi'),200).chunk,true);
        stage='separate account';
        const otherPart=expect(await send(other,0,'abc'),200);
        uuid(otherPart.uuid);assert.notEqual(otherPart.uuid,first.uuid);
        stage='native DELETE ownership';
        expect(await remove(other,first.uuid),404);
        expect(await remove(other,otherPart.uuid),200);
        stage='complete and list';
        const completed=expect(await send(owner,1,'def',{optimus_uploader_allowed_extensions:'PNG,ZIP,zip'}),200);
        assert.equal(completed.uuid,first.uuid);assert.equal(completed.type,'upload');
        assert.equal(completed.upload_path,'games/fixture/'+first.uuid);
        assert.equal(completed.original_name,'fixture.zip');
        assert.equal(expect(await send(owner,2,'ghi'),200).uuid,first.uuid);
        expect(await send(owner,2,'xxx'),422);
        assert.equal(expect(await list(owner,completed.upload_path+'.zip'),200)[0].type,'session');
        assert.equal(expect(await list(other,completed.upload_path+'.zip'),200)[0].error_code,'S0001');
        stage='private thumbnail';
        const img=expect(await call(owner,'/gameupload','POST',{}, {name:'fixture.png',image:true}),200);
        uuid(img.uuid);assert.equal(img.file_type,'image');
        assert.equal(img.thumbnailUrl,'/gameupload/thumbnail/'+img.uuid);
        const preview=await call(owner,img.thumbnailUrl);
        assert.equal(preview.status,200);assert.deepEqual(preview.image,[320,240]);
        assert.ok(preview.cache.includes('private')&&preview.cache.includes('no-store'));
        expect(await call(other,img.thumbnailUrl),404);
        stage='cleanup';
        assert.deepEqual(expect(await remove(owner,first.uuid,completed.upload_path+'.zip'),200).deleted,[completed.upload_path+'.zip']);
        expect(await remove(owner,img.uuid),200);
        assert.equal(expect(await list(owner,completed.upload_path+'.zip'),200)[0].error_code,'S0001');
        expect(await call(owner,img.thumbnailUrl),404);
        await owner.context.close();await other.context.close();
        console.log('Legacy upload isolated direct HTTP protocol PASS: CSRF, out-of-order multipart, retry, conflict, private session and thumbnail, cancellation, deletion.');
    }finally{await browser.close();}
})().catch(()=>{console.error('Legacy upload protocol failed: '+stage);process.exitCode=1;});
