'use strict';
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const trees = ['public/vendor/adminlte', 'public/lib/codemirror'];
const retired = /^(?:package(?:-lock)?\.json|npm-shrinkwrap\.json|bower\.json|yarn\.lock|pnpm-lock\.yaml|gruntfile\.[cm]?js|gulpfile\.[cm]?js|\.jshintrc|\.csslintrc|node_modules|bower_components)$/i;
const oldDevPackage = /^(?:admin-lte|codemirror|grunt(?:-.+)?|bower|phantomjs(?:-prebuilt)?|node-static|blint|r2)$/i;

function gitBlob(bytes) {
  return crypto.createHash('sha1').update('blob ' + bytes.length + '\0').update(bytes).digest('hex');
}

function readManifest(root) {
  const lines = fs.readFileSync(path.join(root, 'scripts/legacy-editor-assets.git-blobs'), 'utf8').trimEnd().split('\n');
  const entries = new Map();
  for (const line of lines) {
    const m = /^([0-9a-f]{40})  ((?:public\/vendor\/adminlte|public\/lib\/codemirror)\/[^\r\n]+)$/.exec(line);
    if (!m || m[2].split('/').some(s => !s || s === '.' || s === '..') || entries.has(m[2])) {
      throw new Error('Invalid or duplicate retained asset manifest entry');
    }
    entries.set(m[2], m[1]);
  }
  // The explicitly reviewed pre-cleanup inventory. Changing the retention
  // contract requires a deliberate review of both code and manifest.
  if (entries.size !== 1264) throw new Error('Unexpected retained asset inventory size');
  return entries;
}

function check(root, entries) {
  const errors = [];
  const fail = message => errors.push(message);
  for (const [file, hash] of entries) {
    try {
      const full = path.join(root, file);
      if (!fs.lstatSync(full).isFile() || gitBlob(fs.readFileSync(full)) !== hash) {
        fail('Retained asset changed: ' + file);
      }
    } catch (e) {
      if (e.code !== 'ENOENT') throw e;
      fail('Retained asset missing: ' + file);
    }
  }
  for (const tree of trees) {
    const walk = rel => {
      for (const entry of fs.readdirSync(path.join(root, rel), {withFileTypes: true})) {
        const file = rel + '/' + entry.name;
        if (retired.test(entry.name)) fail('Legacy development payload returned: ' + file);
        if (entry.isSymbolicLink()) fail('Unexpected legacy asset symlink: ' + file);
        if (tree === trees[1] && /^(?:index\.html|.*_test\.js|test\.js)$/.test(entry.name) && /\/(?:mode|addon)\//.test(file)) {
          fail('CodeMirror demo/test payload returned: ' + file);
        }
        if (entry.isDirectory() && !retired.test(entry.name)) walk(file);
      }
    };
    if (!fs.existsSync(path.join(root, tree))) fail('Retained tree missing: ' + tree);
    else walk(tree);
  }
  // The relocated duplicate notice is kept for compatibility as well.
  try {
    if (gitBlob(fs.readFileSync(path.join(root, 'public/licenses/ADMINLTE-MIT.txt'))) !== entries.get('public/vendor/adminlte/LICENSE')) {
      fail('AdminLTE duplicate MIT notice differs from original');
    }
  } catch (e) {
    if (e.code !== 'ENOENT') throw e;
    fail('AdminLTE duplicate MIT notice missing');
  }
  const editorBundle = fs.readFileSync(path.join(root, 'public/js/all.js'), 'utf8');
  for (const marker of ['codemirror/codemirror.min', 'codemirror/modes.min', 'codemirror/addons.min']) {
    if (!editorBundle.includes(marker)) fail('Editor.md runtime contract changed unexpectedly: ' + marker);
  }
  const pkg = JSON.parse(fs.readFileSync(path.join(root, 'package.json'), 'utf8'));
  const lock = JSON.parse(fs.readFileSync(path.join(root, 'package-lock.json'), 'utf8'));
  if (!lock.packages || !Object.hasOwn(lock.packages, '')) fail('Missing root npm lock package inventory');
  for (const [location, spec] of [['package.json', pkg], ...Object.entries(lock.packages || {})]) {
    const name = location.split('node_modules/').pop();
    if (oldDevPackage.test(name)) fail('Historical dependency returned: ' + location);
    for (const section of ['dependencies', 'devDependencies', 'optionalDependencies', 'peerDependencies']) {
      for (const dependency of Object.keys(spec[section] || {})) {
        if (oldDevPackage.test(dependency)) fail('Historical dependency returned: ' + location + ' ' + dependency);
      }
    }
  }
  return errors;
}

if (require.main === module) {
  const root = path.resolve(__dirname, '..');
  const entries = readManifest(root);
  const errors = check(root, entries);
  if (errors.length) {
    for (const error of errors) console.error(error);
    process.exitCode = 1;
  } else console.log('Legacy development payload absent. ' + entries.size + ' retained original assets and licenses verified byte-for-byte.');
}
module.exports = {check, gitBlob};
