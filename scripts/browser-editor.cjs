// Isolated browser test of the built editor, no live application or account.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const root = path.resolve(process.argv[2]);
const origin = 'https://editor-fixture.invalid';

(async () => {
    const manifest = JSON.parse(await fs.readFile(path.join(root, 'manifest.json'), 'utf8'));
    const entry = manifest['resources/assets/js/ckeditorSetup.js'];
    const html = '<!doctype html><meta charset="utf-8">' +
        (entry.css || []).map(css => '<link rel="stylesheet" href="/'+css+'">').join('') +
        '<form action="/submit" method="post"><textarea class="editor form-control" name="msg" id="msg" data-rmarchiv-editor data-upload-url="/attachment/upload" data-csrf-token="fixture">**Existing** &amp; text</textarea><button type="submit">Save</button></form>' +
        '<script type="module" src="/'+entry.file+'"></script>';
    const browser = await chromium.launch({headless:true, args:['--no-sandbox']});
    try {
        for (const enabled of [true, false]) {
            const ctx = await browser.newContext({javaScriptEnabled: enabled});
            let submitted;
            await ctx.route('**/*', async route => {
                const url = new URL(route.request().url());
                if (url.origin !== origin) return route.abort();
                if (url.pathname === '/') return route.fulfill({contentType:'text/html', body:html});
                if (url.pathname === '/submit') {
                    submitted = new URLSearchParams(route.request().postData()).get('msg');
                    return route.fulfill({contentType:'text/html',body:'Saved'});
                }
                const file = path.resolve(root, '.'+url.pathname);
                if (!file.startsWith(root+path.sep)) return route.abort();
                try {
                    const contentType = file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : 'application/octet-stream';
                    return route.fulfill({contentType, body:await fs.readFile(file)});
                } catch { return route.abort(); }
            });
            const page = await ctx.newPage();
            page.on('pageerror', e => console.log('pageerror', e.message));
            page.on('console', m => { if (m.type() === 'error') console.log('console error',m.text().slice(0,500)); });
            await page.goto(origin);
            if (enabled) {
                await page.waitForFunction(() => ['ready','failed'].includes(document.querySelector('textarea').dataset.editorInitialized), undefined, {timeout:20000});
                assert.equal(await page.locator('textarea').getAttribute('data-editor-initialized'), 'ready');
                const editable = page.locator('.ck-editor__editable[contenteditable=true]');
                await editable.waitFor();
                assert.ok((await editable.innerText()).includes('Existing & text'));
                await editable.fill('Editor regression fixture');
                await page.waitForFunction(() => document.querySelector('textarea').value.includes('Editor regression fixture'));
            } else {
                await page.locator('textarea').fill('Fallback regression fixture');
            }
            await Promise.all([page.waitForURL(origin+'/submit'), page.locator('button[type=submit]').click()]);
            assert.ok(submitted.includes(enabled ? 'Editor regression fixture' : 'Fallback regression fixture'));
            console.log(enabled ? 'CKEditor typing and native form submission passed' : 'Native textarea fallback and submission passed');
            await ctx.close();
        }
    } finally { await browser.close(); }
})().catch(e => { console.error(e.message); process.exitCode = 1; });
