'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {snapshot,audit}=require('../../scripts/dev-mv-ingress-logs.cjs');
test('DEV ingress audit requires both exact access receipts and detects secrets even in errors',()=>{
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'rm-mv-audit-'));
 try{
  const files=Object.fromEntries(['nginx','traefikAccess','traefikError','phpDocker'].map(n=>[n,path.join(dir,n)]));
  for(const p of Object.values(files))fs.writeFileSync(p,'old unrelated bytes\n');
  const before=snapshot(files),agent='RMArchiv-DEV-MV-QA-0123456789abcdef';
  const secrets=new Set(['a'.repeat(64),'b'.repeat(64)]),url='/mv-player/42/resource';
  const expected=[{url,status:200},{url,status:404}];
  for(const status of [200,404]){
   fs.appendFileSync(files.nginx,JSON.stringify({stream:'stdout',log:'0 - - [time] "POST '+url+' HTTP/1.1" '+status+' 0 "-" "'+agent+'"\n'})+'\n');
   fs.appendFileSync(files.traefikAccess,JSON.stringify({RequestHost:'dev.rmarchiv.de',RequestMethod:'POST',RequestPath:url,DownstreamStatus:status,'request_User-Agent':agent})+'\n');
  }
  assert.equal(audit(before,{secrets,agent,expected}).pass,true);
  assert.equal(audit(before,{secrets,agent,expected:[{url,status:419}]}).complete,false);
  fs.appendFileSync(files.traefikError,'unexpected '+('a'.repeat(64))+'\n');
  const leak=audit(before,{secrets,agent,expected});
  assert.equal(leak.pass,false);assert.equal(leak.leaked,true);
  assert.ok(!JSON.stringify(leak).includes('a'.repeat(64)));
  fs.renameSync(files.phpDocker,files.phpDocker+'.old');fs.writeFileSync(files.phpDocker,'new log');
  assert.throws(()=>audit(before,{secrets,agent,expected}),/Log rotated/);
 }finally{fs.rmSync(dir,{recursive:true,force:true});}
});
