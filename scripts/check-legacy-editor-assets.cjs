'use strict';
const fs = require('node:fs');
const path = require('node:path');
const root = process.cwd();
const exists = p => fs.existsSync(path.join(root, p));
const fail = message => { console.error(message); process.exitCode = 1; };
const removed = [
  'public/vendor/adminlte',
  'public/lib/codemirror/package.json',
  'public/lib/codemirror/bower.json',
];
for (const item of removed) if (exists(item)) fail('Legacy development payload returned: ' + item);
const retained = [
  'public/licenses/ADMINLTE-MIT.txt',
  'public/lib/codemirror/LICENSE',
  'public/lib/codemirror/AUTHORS',
  'public/lib/codemirror/codemirror.min.js',
  'public/lib/codemirror/codemirror.min.css',
  'public/lib/codemirror/modes.min.js',
  'public/lib/codemirror/addons.min.js',
  'public/lib/codemirror/lib/codemirror.js',
  'public/lib/codemirror/lib/codemirror.css',
];
for (const item of retained) if (!exists(item)) fail('Required runtime asset or license missing: ' + item);
const cm = path.join(root, 'public/lib/codemirror');
for (const dir of ['mode', 'addon']) {
  const base = path.join(cm, dir);
  if (!fs.existsSync(base)) { fail('Required CodeMirror runtime directory missing: ' + dir); continue; }
  const walk = d => {
    for (const entry of fs.readdirSync(d, {withFileTypes:true})) {
      const file = path.join(d, entry.name);
      if (entry.isDirectory()) walk(file);
      else if (/^(index\.html|.*_test\.js|test\.js)$/.test(entry.name)) fail('CodeMirror demo/test payload returned: ' + path.relative(root, file));
    }
  };
  walk(base);
}
const editorBundle = fs.readFileSync(path.join(root, 'public/js/all.js'), 'utf8');
for (const marker of ['codemirror/codemirror.min', 'codemirror/modes.min', 'codemirror/addons.min']) {
  if (!editorBundle.includes(marker)) fail('Editor.md runtime contract changed unexpectedly: ' + marker);
}
const sources = ['resources/views','resources/assets','app','routes','vite.config.js','package.json','package-lock.json'];
const forbidden = /public\/vendor\/adminlte|\/vendor\/adminlte|AdminLTE\.min\.(?:css|js)/i;
for (const source of sources) {
  const full = path.join(root, source);
  if (!fs.existsSync(full)) continue;
  const walk = d => {
    for (const entry of fs.readdirSync(d, {withFileTypes:true})) {
      const file = path.join(d, entry.name);
      if (entry.isDirectory()) walk(file);
      else if (/\.(?:php|blade\.php|js|mjs|css|scss|json)$/.test(entry.name)) {
        const content = fs.readFileSync(file, 'utf8');
        if (forbidden.test(content)) fail('Active source references removed AdminLTE payload: ' + path.relative(root,file));
      }
    }
  };
  if (fs.statSync(full).isDirectory()) walk(full);
  else if (forbidden.test(fs.readFileSync(full,'utf8'))) fail('Build manifest references removed AdminLTE payload: ' + source);
}
if (!process.exitCode) console.log('Legacy AdminLTE/CodeMirror development payload absent. CodeMirror runtime and MIT license evidence retained.');
