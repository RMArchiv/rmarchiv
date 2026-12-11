'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {EXPECTED,audit,readSafe}=require('../../scripts/qa-resource-ingress-probe.cjs');
const agent='RMArchiv-DEV-RESOURCE-QA-synthetic';
const wrap=row=>JSON.stringify({log:JSON.stringify(row)+'\n',stream:'stdout'})+'\n';
const meta=(file,bytes,ino=1)=>({file,dev:1,ino,bytes:Buffer.from(bytes)});
function data(){
 const nginx=EXPECTED.map(([probe,method,status])=>wrap({probe,method,status,user_agent:agent})).join('');
 const traefik=EXPECTED.map(([probe,method,status])=>wrap({RequestMethod:method,DownstreamStatus:status,
 OriginStatus:status,'request_User-Agent':agent,'request_X-Rmarchive-Qa-Probe':probe,
 'request_X-Rmarchiv-Qa-Probe':probe})).join('');
 return {before:{nginx:meta('n',''),traefik:meta('t',''),app:meta('a','old\n')},
 after:{nginx:meta('n',nginx),traefik:meta('t',traefik),app:meta('a','old\n')}};
}
test('exact ten ordinal receipts and aggregate-only output',()=>{
 const {before,after}=data();
 const report=audit(before,after,agent,new Set(['private synthetic title']));
 assert.deepEqual(report,{pass:true,probes:10,nginxReceipts:10,traefikReceipts:10,appLogBytes:0,sources:3,canaryHits:0,outputRedacted:true});
 assert.ok(!JSON.stringify(report).includes(agent));
});
test('wrong-status duplicates and missing receipts fail',()=>{
 const {before,after}=data();
 after.nginx.bytes=Buffer.concat([after.nginx.bytes,Buffer.from(wrap({probe:'01',method:'GET',status:500,user_agent:agent}))]);
 assert.equal(audit(before,after,agent,new Set()).pass,false);
 after.nginx.bytes=Buffer.alloc(0);
 assert.equal(audit(before,after,agent,new Set()).pass,false);
});
test('canaries in encoded app log and escaped proxy envelope are detected',()=>{
 const {before,after}=data(),secret='private title & x';
 after.app.bytes=Buffer.from('old\n'+encodeURIComponent(secret)+'\n');
 after.traefik.bytes=Buffer.concat([after.traefik.bytes,Buffer.from(wrap({msg:'another private token'}))]);
 const report=audit(before,after,agent,new Set([secret,'another private token']));
 assert.equal(report.pass,false);assert.equal(report.canaryHits,2);
 assert.ok(!JSON.stringify(report).includes(secret));
});
test('log replacement, truncation, changed source set and malformed envelope refuse',()=>{
 const {before,after}=data();
 assert.throws(()=>audit(before,{...after,app:meta('a','old\n',2)},agent,new Set()));
 assert.throws(()=>audit(before,{...after,app:meta('a','')},agent,new Set()));
 assert.throws(()=>audit(before,{...after,extra:meta('e','')},agent,new Set()));
 assert.throws(()=>audit(before,{...after,nginx:meta('n','not-json\n')},agent,new Set()));
});
test('bounded log read rejects symlinks, hardlinks and oversized files',()=>{
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'qa-ingress-test-'));
 try{
  const log=path.join(dir,'log'),link=path.join(dir,'link');
  fs.writeFileSync(log,'synthetic');
  assert.equal(readSafe(log).bytes.toString(),'synthetic');
  assert.throws(()=>readSafe(log,1));
  fs.symlinkSync(log,link);assert.throws(()=>readSafe(link));
  fs.unlinkSync(link);fs.linkSync(log,link);assert.throws(()=>readSafe(log));
 }finally{fs.rmSync(dir,{recursive:true,force:true});}
});
test('compose contains only digest-pinned isolated proxies without published ports',()=>{
 const root=path.resolve(__dirname,'../..');
 const compose=fs.readFileSync(path.join(root,'ops/qa-resource-ingress/compose.yml'),'utf8');
 const nginx=fs.readFileSync(path.join(root,'ops/qa-resource-ingress/nginx.conf'),'utf8');
 const traefik=fs.readFileSync(path.join(root,'ops/qa-resource-ingress/traefik.yml'),'utf8');
 assert.match(compose,/image: nginx@sha256:[a-f0-9]{64}/);
 assert.match(compose,/image: traefik@sha256:[a-f0-9]{64}/);
 assert.match(compose,/name: rmarchiv_qa_clone_net_20261211/);
 assert.doesNotMatch(compose,/^\s*ports\s*:|docker\.sock/m);
 assert.equal((compose.match(/read_only: true/g)||[]).length,3);
 assert.match(compose,/image: sha256:[a-f0-9]{64}/);
 assert.match(compose,/hostname: rmarchiv-qa-resource-app/);
 assert.match(compose,/audit-storage:\/var\/www\/storage/);
 assert.match(compose,/type: tmpfs\s+device: tmpfs/);
 assert.match(compose,/name: rmarchiv_qa_resource_ingress_storage/);
 assert.match(nginx,/fastcgi_pass rmarchiv-qa-resource-app:9000;/);
 assert.doesNotMatch(nginx,/fastcgi_pass rmarchiv-test-app:/);
 const probe=fs.readFileSync(path.join(root,'scripts/qa-resource-ingress-probe.cjs'),'utf8');
 assert.match(probe,/const STORAGE='\/audit\/storage'/);
 assert.match(probe,/const RECEIPT=STORAGE\+'\/app\/private\/qa-resource-ingress\/current.json'/);
 assert.match(nginx,/\$http_x_rmarchiv_qa_probe/);
 assert.doesNotMatch(nginx,/\$request_uri|\$http_cookie|\$http_authorization|\$remote_addr/);
 assert.match(traefik,/defaultMode: drop/);
 assert.doesNotMatch(traefik,/RequestPath|ClientAddr|Authorization|Cookie/);
});
