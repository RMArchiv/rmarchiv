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

test('resource receipts redact private paths and require exact DEV access evidence and no payload canaries',()=>{
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'rm-resource-audit-'));
 try{
  const files=Object.fromEntries(['nginx','traefikAccess','laravel','phpDocker'].map(n=>[n,path.join(dir,n)]));
  for(const p of Object.values(files))fs.writeFileSync(p,'old unrelated bytes\n');
  const before=snapshot(files),agent='RMArchiv-DEV-RESOURCE-QA-0123456789abcdef';
  const title='RMArchiv_QA_Title_'+('a'.repeat(32)),token='RMArchiv_QA_Token_'+('b'.repeat(32));
  const secrets=new Set([title,token]);
  const expected=[
   {method:'GET',url:'/library/resource-collections/987654321',status:200},
   {method:'POST',url:'/library/resource-collections/987654321/rename',status:303},
   {method:'POST',url:'/library/resource-favorites/123456789',status:409},
   {method:'HEAD',url:'/resources/gfx/tiles/123456789',status:200}
  ];
  for(const {method,url,status} of expected){
   fs.appendFileSync(files.nginx,JSON.stringify({stream:'stdout',log:'0 - - [time] "'+method+' '+url+' HTTP/1.1" '+status+' 0 "-" "'+agent+'"\n'})+'\n');
   fs.appendFileSync(files.traefikAccess,JSON.stringify({RequestHost:'other.invalid',RequestMethod:method,RequestPath:url,DownstreamStatus:status,'request_User-Agent':agent})+'\n');
  }
  assert.equal(audit(before,{secrets,agent,expected}).complete,false);
  for(const {method,url,status} of expected){
   fs.appendFileSync(files.traefikAccess,JSON.stringify({RequestHost:'dev.rmarchiv.de',RequestMethod:method,RequestPath:url,DownstreamStatus:status,'request_User-Agent':agent})+'\n');
  }
  const clean=audit(before,{secrets,agent,expected});
  assert.equal(clean.pass,true);
  assert.deepEqual(clean.controls,expected.map(({method,status},i)=>({probe:i+1,method,status,nginx:1,traefik:1})));
  for(const value of [title,token,'987654321','123456789',agent])assert.ok(!JSON.stringify(clean).includes(value));
  assert.throws(()=>audit(before,{secrets,agent,expected:[{method:'GET',url:expected[0].url+'?title='+title,status:200}]}),/Invalid resource QA receipt/);
  assert.throws(()=>audit(before,{secrets,agent,expected:[{method:'GET',url:'/privacy-delivery',status:200}]}),/Invalid resource QA receipt/);
  assert.throws(()=>audit(before,{secrets:new Set([title,'x '.repeat(24)]),agent,expected}),/ASCII URL-safe/);
  // A transient marker crosses the read buffer boundary and is not on a complete line.
  fs.appendFileSync(files.laravel,'x'.repeat(65536-12)+title.toLowerCase());
  const leak=audit(before,{secrets,agent,expected});
  assert.equal(leak.pass,false);assert.equal(leak.leaked,true);
  assert.ok(leak.counters.laravel.secretHits>0);
  assert.ok(!JSON.stringify(leak).toLowerCase().includes(title.toLowerCase()));
  fs.renameSync(files.phpDocker,files.phpDocker+'.old');fs.writeFileSync(files.phpDocker,'new log');
  assert.throws(()=>audit(before,{secrets,agent,expected}),/Log rotated/);
 }finally{fs.rmSync(dir,{recursive:true,force:true});}
});

test('ingress audit refuses a log path replaced by a symlink after snapshot',()=>{
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'rm-resource-audit-link-'));
 try{
  const files=Object.fromEntries(['nginx','traefikAccess','laravel','phpDocker'].map(n=>[n,path.join(dir,n)]));
  for(const p of Object.values(files))fs.writeFileSync(p,'old unrelated bytes\\n');
  const before=snapshot(files),agent='RMArchiv-DEV-RESOURCE-QA-0123456789abcdef';
  const secrets=new Set(['a'.repeat(32),'b'.repeat(32)]);
  const expected=[{method:'GET',url:'/library/resource-collections/987654321',status:200}];
  const target=files.phpDocker+'.target';
  fs.renameSync(files.phpDocker,target);
  fs.symlinkSync(target,files.phpDocker);
  assert.throws(()=>audit(before,{secrets,agent,expected}),/ELOOP|symbolic link|too many levels/i);
 }finally{fs.rmSync(dir,{recursive:true,force:true});}
});
