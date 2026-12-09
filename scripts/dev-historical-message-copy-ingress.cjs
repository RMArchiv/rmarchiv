// Read-only DEV proof. Emits counts and status codes, never a path, key or body.
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const https=require('node:https');
const assert=require('node:assert/strict');
const origin='https://dev.rmarchiv.de';
const sha=bytes=>crypto.createHash('sha256').update(bytes).digest('hex');
function head(url){
 return new Promise((resolve,reject)=>{
  const req=https.request(origin+url,{method:'HEAD',agent:false,timeout:10000},res=>{
   res.resume();
   resolve({status:res.statusCode,cache:res.headers['cache-control']??'',
     validators:Boolean(res.headers.etag||res.headers['last-modified'])});
  });
  req.on('timeout',()=>req.destroy(new Error('timeout')));
  req.on('error',reject);req.end();
 });
}
(async()=>{
 try{
  const registry=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
  const root=process.argv[3];
  const copies=Object.entries(registry.bindings).filter(([,v])=>v.kind==='message_copy');
  assert.equal(copies.length,1);
  const [key,copy]=copies[0];
  assert.match(key,/^[0-9a-f]{64}$/);
  const names=fs.readdirSync(root);
  assert.ok(names.length<=200000);
  const matches=names.filter(name=>sha(name)===copy.source_key);
  assert.equal(matches.length,1);
  const name=matches[0];
  assert.match(name,/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,250}\.(?:png|jpe?g|gif|webp)$/i);
  const source=path.join(root,name),info=fs.lstatSync(source);
  assert.ok(info.isFile()&&info.nlink===1&&info.size>0&&info.size<=2097152);
  assert.equal(fs.realpathSync(source),source);
  const bytes=fs.readFileSync(source),protectedBytes=Buffer.from(copy.bytes,'base64');
  assert.ok(bytes.equals(protectedBytes));
  const original=await head('/storage/attachments/'+encodeURIComponent(name));
  const denied=await head('/storage/message-attachments/historical/'+key);
  assert.equal(original.status,200);assert.equal(denied.status,404);
  assert.match(denied.cache,/\bprivate\b/i);assert.match(denied.cache,/\bno-store\b/i);
  assert.equal(denied.validators,false);
  console.log(JSON.stringify({original_status:original.status,copy_guest_status:denied.status,
    copy_private_no_store:true,bytes_equal:true,copy_bytes:bytes.length}));
 }catch(e){console.error('DEV historical message copy ingress proof failed: '+e.name);process.exitCode=1;}
})();
