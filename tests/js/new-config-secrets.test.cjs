'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {execFileSync}=require('node:child_process');
const {scan,scanRange,addedLines}=require('../../scripts/check-new-config-secrets.cjs');
const literal='synthetic-not-a-real-credential';
const hits=(file,lines,changed)=>scan(file,lines.join('\n'),new Set(changed||lines.map((_,i)=>i+1)));
test('Compose scalar/list/flow, JSON, env and Dockerfile literals are rejected, without values',()=>{
 const examples=[
 ['compose.yml','      MYSQL_ROOT_PASSWORD: '+literal],
 ['compose.yaml','      - COMPOSER_TOKEN='+literal],
 ['compose.yaml','      - "MYSQL_PASSWORD='+literal+'"'],
 ['compose.yml','    environment: { MYSQL_PASSWORD: "'+literal+'", NORMAL: yes }'],
 ['compose.yml','    environment: ["MYSQL_PASSWORD='+literal+'", "MODE=dev"]'],
 ['compose.yml','    MYSQL_PASSWORD: ${DB_PASSWORD},'+literal],
 ['config.json','{"clientSecret":"'+literal+'","other":42}'],
 ['.env.example','export DB_PASSWORD='+literal],
 ['Dockerfile','ENV API_KEY '+literal],
 ['Dockerfile','ARG API_KEY='+literal],
 ['config.toml','private_key = "'+literal+'"'],
 ['config.ini','password='+literal],
 ];
 for(const [file,line] of examples){
  const found=hits(file,[line]);assert.equal(found.length,1,file);
  assert.equal(found[0].rule,'literal-credential');
  assert.ok(!JSON.stringify(found).includes(literal));
 }
});
test('environment references, empty placeholders, comments and boolean switches are accepted',()=>{
 const lines=[
 'MYSQL_PASSWORD: ${DB_PASSWORD}',
 'MYSQL_ROOT_PASSWORD: "${DB_ROOT_PASSWORD:?missing variable}"',
 'DB_PASSWORD: ${PASSWORD:-}',
 'COMPOSER_TOKEN: ${{ secrets.COMPOSER_TOKEN }}',
 '- "MYSQL_PASSWORD=${DB_PASSWORD}"',
 'environment: { MYSQL_PASSWORD: ${DB_PASSWORD}, NORMAL: yes }',
 'MYSQL_PASSWORD: ""',
 'MARIADB_RANDOM_ROOT_PASSWORD: 1',
 '# MYSQL_PASSWORD: '+literal,
 ];
 assert.deepEqual(hits('compose.yml',lines),[]);
 assert.deepEqual(hits('.env.example',['DB_PASSWORD=','DB_PASSWORD=$DB_PASSWORD']),[]);
 assert.deepEqual(hits('config.json',['{','  "password": "${DB_PASSWORD}",','  "enabled": true','}']),[]);
 assert.equal(hits('.env',['DB_PASSWORD=\'${DB_PASSWORD}\'']).length,1);
 assert.equal(hits('compose.yml',['MYSQL_PASSWORD: ${DB_PASSWORD:-'+literal+'}']).length,1);
});
test('new multiline literal and changed continuation under unchanged key are rejected',()=>{
 assert.equal(hits('compose.yml',['environment:','  PASSWORD: |','    '+literal],[3]).length,1);
 assert.equal(hits('compose.yml',['environment:','  PASSWORD:','    "'+literal+'"'],[3]).length,1);
 assert.deepEqual(hits('compose.yml',['PASSWORD: '+literal,'PORT: 80'],[2]),[]);
});
test('known secret form is checked in added text outside configuration',()=>{
 // Compose the synthetic signature at runtime to avoid looking like a real secret in this test file.
 const token='gh'+'p_'+'a'.repeat(36);
 assert.equal(hits('note.txt',[token]).length,1);
 assert.ok(!JSON.stringify(hits('note.txt',[token])).includes(token));
 assert.equal(hits('note.txt',['-----BEGIN '+'PRIVATE KEY-----']).length,1);
});
test('zero-context diff tracks only target additions',()=>{
 assert.deepEqual([...addedLines('@@ -2,1 +2,2 @@\n-old\n+one\n+two\n@@ -9 +10 @@\n-previous\n+new\n')],[2,3,10]);
});
test('Git range rejects a secret even if removed by a later commit, with redacted output',()=>{
 const root=fs.mkdtempSync(path.join(os.tmpdir(),'rm-config-guard-'));
 const git=(...args)=>execFileSync('git',args,{cwd:root,encoding:'utf8',stdio:['ignore','pipe','pipe']}).trim();
 const write=content=>fs.writeFileSync(path.join(root,'compose.yml'),content+'\n');
 const commit=message=>{git('add','compose.yml');git('commit','-m',message);return git('rev-parse','HEAD');};
 try{
  git('init','-q');git('config','user.name','Synthetic QA');git('config','user.email','qa@example.invalid');
  write('MYSQL_PASSWORD: ${DB_PASSWORD}');const base=commit('baseline');
  write('MYSQL_PASSWORD: '+literal);const bad=commit('synthetic bad configuration');
  write('MYSQL_PASSWORD: ${DB_PASSWORD}');const head=commit('remove synthetic credential');
  const result=scanRange(root,base,head);
  assert.equal(result.commits,2);assert.equal(result.findings.length,1);assert.equal(result.findings[0].commit,bad);
  assert.ok(!JSON.stringify(result).includes(literal));
  assert.deepEqual(scanRange(root,bad,head),{commits:1,findings:[]});
  assert.throws(()=>scanRange(root,'0'.repeat(40),head),/invalid exact Git comparison range/);
 }finally{fs.rmSync(root,{recursive:true,force:true});}
});
