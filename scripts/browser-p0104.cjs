// Real Chromium + HTTP acceptance, exclusively synthetic isolated server.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const {randomUUID} = require('node:crypto');

const target = process.argv[2];
if (target !== 'http://rmarchiv-test-web:8000') throw new Error('Isolated test server required.');
const fixture = JSON.parse(process.argv[3]);

(async () => {
    const browser = await chromium.launch({headless:true,args:['--no-sandbox']});
    try {
        const login = async (name) => {
            const ctx = await browser.newContext({acceptDownloads:true,viewport:{width:1440,height:900}});
            await ctx.route('**/*', route => new URL(route.request().url()).origin === target ? route.continue() : route.abort());
            const page = await ctx.newPage();
            assert.equal((await page.goto(target+'/login')).status(),200);
            await page.locator('#email').fill('browser-'+name+'@example.invalid');
            await page.locator('#password').fill('fixture-password-not-for-deployment');
            await Promise.all([page.waitForNavigation(),page.locator('form[action$="/login"] button[type=submit]').click()]);
            assert.equal(new URL(page.url()).pathname,'/');
            return {ctx,page,token:await page.locator('input[name="_token"]').first().inputValue()};
        };
        const owner = await login('user');
        const admin = await login('admin');
        const moderator = await login('moderator');
        const game = fixture.game.game;
        const old = fixture.game.file;
        const management = '/games/'+game+'/gamefiles';
        const machine=await login('backup');
        assert.equal((await machine.page.goto(target+'/user_settings/backup')).status(),200);
        await Promise.all([machine.page.waitForNavigation(),machine.page.locator('[data-backup-rotate] button').click()]);
        const backupToken=await machine.page.locator('[data-backup-token-once]').textContent();
        assert.ok(/^[a-f0-9]{64}$/.test(backupToken));
        await machine.ctx.close();
        const backup = (file, token=backupToken) => owner.ctx.request.post(target+'/tako/downlbla',{
            headers:{Accept:'application/json',Authorization:'Bearer '+token},data:{id:file},maxRedirects:0
        });
        assert.equal((await backup(old,'wrong')).status(),403);
        const initial = await backup(old);
        assert.equal(initial.status(),200);
        assert.equal(await initial.text(),'browser-test-archive\n');

        // FineUploader's actual JS widget must upload real ZIP bytes, then
        // submit the actual management form and return a downloadable version.
        const page = owner.page;
        assert.equal((await page.goto(target+management)).status(),200);
        const bytes = Buffer.from(fixture.upload.bytes,'base64');
        const form = page.locator('form').filter({has:page.locator('#fine-uploader')});
        assert.equal(await form.count(),1);
        await form.locator('#filetype').selectOption({index:1});
        await form.locator('#version').fill('browser-upload-acceptance');
        await form.locator('#releasedate_day').selectOption('1');
        await form.locator('#releasedate_month').selectOption('1');
        await form.locator('#releasedate_year').selectOption('2000');
        await form.locator('#language').selectOption({index:1});
        const [upload] = await Promise.all([
            page.waitForResponse(r=>r.url()===target+management+'/upload' && r.request().method()==='POST'),
            page.locator('#fine-uploader input[type=file]').setInputFiles({name:'fixture.zip',mimeType:'application/zip',buffer:bytes}),
        ]);
        assert.equal(upload.status(),200);
        assert.equal((await upload.json()).success,true);
        await page.locator('#fine-uploader input[name=uuid]').waitFor({state:'attached'});
        await Promise.all([page.waitForNavigation(),form.locator('button[type=submit]').click()]);
        assert.equal(new URL(page.url()).pathname,management);
        const row = page.locator('tr').filter({hasText:'browser-upload-acceptance'});
        assert.equal(await row.count(),1,'Published archive row');
        const href = await row.locator('a.down_l').getAttribute('href');
        const id = Number(new URL(href,target).pathname.split('/')[3]);
        assert.ok(Number.isInteger(id) && id>0 && id!==old);
        const [download] = await Promise.all([page.waitForEvent('download'),row.locator('a.down_l').click()]);
        assert.deepEqual(await fs.readFile(await download.path()),bytes);
        const uploadedBackup = await backup(id);
        assert.equal(uploadedBackup.status(),200);
        assert.deepEqual(await uploadedBackup.body(),bytes);
        const invalid = await owner.ctx.request.post(target+management+'/upload',{
            headers:{Accept:'application/json','X-CSRF-TOKEN':owner.token},
            multipart:{qqfile:{name:'bad.zip',mimeType:'application/zip',buffer:Buffer.from('not a zip')}}
        });
        assert.equal(invalid.status(),422);
        console.log('FineUploader widget, publish, download byte comparison and invalid ZIP passed');

        // Actual confirmation controls, old download URL revocation and
        // restoration, original content and saved game remain intact.
        const withdraw = management+'/delete/'+old;
        const restore = management+'/restore/'+old;
        const adminPage = admin.page;
        assert.equal((await adminPage.goto(target+management)).status(),200);
        const action = path => adminPage.locator('form[action$="'+path+'"]');
        const control = action(withdraw).locator('button[type=submit]');
        for (const width of [320,390,768,1024,1440]) {
            await adminPage.setViewportSize({width,height:900});
            await control.scrollIntoViewIfNeeded();
            assert.ok(await control.isVisible());
            const rect = await control.boundingBox();
            assert.ok(rect && rect.x>=0 && rect.x+rect.width<=width+1,'Withdraw control viewport '+width);
        }
        const originalUrl = await action(withdraw).locator('xpath=ancestor::tr').locator('a.down_l').getAttribute('href');
        adminPage.once('dialog', d=>d.dismiss());
        await control.click();
        assert.equal(await action(withdraw).count(),1,'Cancel must preserve original');
        const confirm = async path => {
            adminPage.once('dialog', d=>d.accept());
            const [response] = await Promise.all([
                adminPage.waitForResponse(r=>r.url()===target+path && r.request().method()==='POST'),
                adminPage.waitForNavigation(),
                action(path).locator('button[type=submit]').click(),
            ]);
            assert.equal(response.status(),302);
        };
        await confirm(withdraw);
        assert.equal(await action(withdraw).count(),0);
        assert.equal(await action(restore).count(),1);
        assert.equal((await backup(old)).status(),404);
        assert.equal((await owner.ctx.request.get(new URL(originalUrl,target).href,{maxRedirects:0})).status(),404);
        const save = await owner.ctx.request.get(target+'/savegames/manager/save/'+fixture.save+'/download');
        assert.equal(save.status(),200);
        assert.equal(await save.text(),'synthetic-save-data');
        // Ordinary owner may not restore even with a valid CSRF token.
        assert.equal((await owner.ctx.request.post(target+restore,{headers:{Accept:'application/json','X-CSRF-TOKEN':owner.token},maxRedirects:0})).status(),403);
        await confirm(restore);
        assert.equal(await action(restore).count(),0);
        assert.equal(await action(withdraw).count(),1);
        const restored = await backup(old);
        assert.equal(restored.status(),200);
        assert.equal(await restored.text(),'browser-test-archive\n');
        console.log('Actual confirmation, withdrawal, restoration, saved-game export and original bytes passed');

        // Retired client has no current page. Exercise its real HTTP
        // multipart/session/delete contract from authenticated contexts.
        const send = (account, values, content, name='fixture.zip') => account.ctx.request.post(target+'/gameupload',{
            headers:{Accept:'application/json','X-CSRF-TOKEN':account.token},
            multipart:{...values,qqfile:{name,mimeType:'application/octet-stream',buffer:content}}
        });
        const params = {qquuid:randomUUID(),qqtotalparts:'3',qqtotalfilesize:String(bytes.length),qqfilename:'fixture.zip'};
        const a = bytes.subarray(0,8), b = bytes.subarray(8,16), c = bytes.subarray(16);
        const part = (index,data) => send(owner,{...params,qqpartindex:String(index)},data,'blob');
        const first = await part(0,a);
        assert.equal(first.status(),200);
        const partial = await first.json();
        assert.equal(partial.chunk,true);
        assert.equal((await (await part(0,a)).json()).uuid,partial.uuid);
        assert.equal((await part(0,Buffer.from('conflict'))).status(),422);
        assert.equal((await part(2,c)).status(),200);
        const done = await part(1,b);
        assert.equal(done.status(),200);
        const complete = await done.json();
        assert.equal(complete.uuid,partial.uuid);
        assert.equal(complete.type,'upload');
        const session = account=>account.ctx.request.get(target+'/gameupload/session?optimus_uploader_files%5B%5D='+encodeURIComponent(complete.upload_path+'.zip'));
        assert.equal((await (await session(owner)).json())[0].type,'session');
        assert.equal((await (await session(moderator)).json())[0].error_code,'S0001');
        const png = await (await owner.ctx.request.get(target+'/storage/resources/browser-fixture.png')).body();
        const pic = await send(owner,{},png,'fixture.png');
        assert.equal(pic.status(),200);
        const image = await pic.json();
        assert.equal(image.file_type,'image');
        assert.equal((await owner.ctx.request.get(target+image.thumbnailUrl)).status(),200);
        assert.equal((await moderator.ctx.request.get(target+image.thumbnailUrl)).status(),404);
        const remove = (account,uuid) => account.ctx.request.delete(target+'/gameupload/delete/'+uuid,{
            headers:{Accept:'application/json','X-CSRF-TOKEN':account.token}
        });
        assert.equal((await remove(moderator,partial.uuid)).status(),404);
        assert.equal((await remove(owner,partial.uuid)).status(),200);
        assert.equal((await remove(owner,image.uuid)).status(),200);
        console.log('Legacy multipart retry/resume, session, private thumbnail and delete HTTP contract passed');
    } finally { await browser.close(); }
})().catch(err=>{console.error(err.message);process.exitCode=1;});
