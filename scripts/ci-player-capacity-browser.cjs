'use strict';
const assert=require('node:assert/strict');
const {spawn}=require('node:child_process');

function startHolder(){
 const child=spawn('php',['scripts/ci-player-capacity-lock.php'],{stdio:['pipe','pipe','pipe']});
 let output='',released=false;
 child.stderr.resume();
 child.stdin.on('error',()=>{});
 const done=new Promise(resolve=>{
  child.once('error',()=>resolve(null));
  child.once('close',code=>resolve(code));
 });
 const ready=new Promise((resolve,reject)=>{
  const timer=setTimeout(()=>reject(Error('Capacity holder readiness timeout')),10000);
  child.stdout.on('data',bytes=>{
   output+=bytes.toString();
   if(output==='READY\n'){clearTimeout(timer);resolve();}
   else if(output.length>64){clearTimeout(timer);reject(Error('Unexpected capacity holder output'));}
  });
  done.then(()=>{clearTimeout(timer);reject(Error('Capacity holder exited before release'));});
 });
 return {ready,release:async()=>{
  if(!released){released=true;child.stdin.end('R');}
  const code=await done;
  assert.equal(code,0,'Capacity holder failed');
 },stop:async()=>{
  if(!released){released=true;child.stdin.end('R');}
  // The PHP holder independently times out even on abnormal browser exit.
  const timer=setTimeout(()=>child.kill('SIGKILL'),3000);
  try{await done;}finally{clearTimeout(timer);}
 }};
}

async function verifyPlayerCapacity(page,base,chosen){
 if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'
     ||process.env.APP_URL!=='https://dev.rmarchiv.de:8443'
     ||new URL(page.url()).origin!==process.env.APP_URL
     ||!/^\/player\/\d+\/games\/default\/$/.test(base))throw Error('Disposable HTTPS CI only.');
 const holders=[];
 // Use the already pinned Chromium context, not Playwright's separate
 // APIRequestContext (which would bypass its loopback resolver/TLS pin).
 const request=path=>page.evaluate(async path=>{
  const response=await fetch(path,{headers:{Accept:'application/json'},cache:'no-store',
   redirect:'error',signal:AbortSignal.timeout(10000)});
  const result={status:response.status,retry:response.headers.get('retry-after'),
   cache:response.headers.get('cache-control')};
  if(response.ok){
   if(path.endsWith('/index.json'))result.selected=(await response.json())['chipset/qa'];
   else result.sha256=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',await response.arrayBuffer())),
    b=>b.toString(16).padStart(2,'0')).join('');
  }
  return result;
 },path);
 try{
  for(let i=0;i<4;i++){const holder=startHolder();holders.push(holder);await holder.ready;}
  // Actual HTTP against a separate PHP web process, all four kernel slots
  // held by distinct PHP processes. This is not an FPM throughput benchmark.
  const busy=await Promise.all([request(base+'index.json'),request(base+chosen.id)]);
  for(const response of busy){
   assert.equal(response.status,503);
   assert.equal(response.retry,'2');
   assert.match(response.cache,/no-store/);
  }
  await holders[0].release();
  // Honor the advertised delay, then perform a real client retry.
  await new Promise(resolve=>setTimeout(resolve,2000));
  const index=await request(base+'index.json');
  assert.equal(index.status,200);
  assert.equal(index.selected,chosen.id);
  const asset=await request(base+chosen.id);
  assert.equal(asset.status,200);
  assert.equal(asset.sha256,chosen.sha256);
  await Promise.all(holders.slice(1).map(holder=>holder.release()));
  console.log('Four independent PHP capacity holders, actual HTTPS 503/Retry-After and exact-byte retry PASS');
 }finally{
  await Promise.all(holders.map(holder=>holder.stop()));
 }
}

module.exports={verifyPlayerCapacity};
