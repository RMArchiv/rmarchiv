'use strict';
const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {check, gitBlob} = require('../../scripts/check-legacy-editor-assets.cjs');

test('legacy asset guard accepts intact fixture and rejects actual retention/tooling violations', () => {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'rm-legacy-assets-'));
  const put = (file, data) => {
    fs.mkdirSync(path.dirname(path.join(root, file)), {recursive:true});
    fs.writeFileSync(path.join(root, file), data);
  };
  const assets = {
    'public/vendor/adminlte/LICENSE':'original MIT',
    'public/vendor/adminlte/plugins/ckeditor/LICENSE.md':'third party notice',
    'public/vendor/adminlte/dist/js/app.js':'runtime',
    'public/lib/codemirror/theme/monokai.css':'theme',
    'public/lib/codemirror/mode/markdown/markdown.js':'mode',
    'public/lib/codemirror/addon/search/search.js':'addon',
    'public/lib/codemirror/LICENSE':'CodeMirror MIT',
    'public/lib/codemirror/AUTHORS':'authors'
  };
  const entries = new Map(Object.entries(assets).map(([file, value]) => [file, gitBlob(Buffer.from(value))]));
  const verify = () => check(root, entries);
  try {
    for (const [file, value] of Object.entries(assets)) put(file, value);
    put('public/licenses/ADMINLTE-MIT.txt', assets['public/vendor/adminlte/LICENSE']);
    put('public/js/all.js','codemirror/codemirror.min codemirror/modes.min codemirror/addons.min');
    put('package.json','{}');
    put('package-lock.json','{"packages":{"":{}}}');
    assert.deepEqual(verify(), []);
    const theme = 'public/lib/codemirror/theme/monokai.css';
    fs.unlinkSync(path.join(root, theme));
    assert.deepEqual(verify(), ['Retained asset missing: ' + theme]);
    put(theme, assets[theme]);
    const license = 'public/vendor/adminlte/plugins/ckeditor/LICENSE.md';
    put(license, 'changed');
    assert.deepEqual(verify(), ['Retained asset changed: ' + license]);
    put(license, assets[license]);
    const manifest = 'public/vendor/adminlte/package.json';
    put(manifest, '{"devDependencies":{"grunt":"0.4.5"}}');
    assert.deepEqual(verify(), ['Legacy development payload returned: ' + manifest]);
    fs.unlinkSync(path.join(root, manifest));
    const nested = 'public/lib/codemirror/addon/search/yarn.lock';
    put(nested,'old lock');
    assert.deepEqual(verify(), ['Legacy development payload returned: ' + nested]);
    fs.unlinkSync(path.join(root, nested));
    put('package-lock.json','{"packages":{"":{},"node_modules/phantomjs":{}}}');
    assert.deepEqual(verify(), ['Historical dependency returned: node_modules/phantomjs']);
    put('package-lock.json','{"packages":{"":{}}}');
    assert.deepEqual(verify(), []);
  } finally { fs.rmSync(root,{recursive:true,force:true}); }
});
