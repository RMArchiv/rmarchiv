'use strict';
const assert=require('node:assert/strict');

async function verifyPlayerBoundary(page,f){
 const origin='https://dev.rmarchiv.de:8443';
 if(process.env.GITHUB_ACTIONS!=='true'||process.env.RMARCHIV_TEST_ISOLATED!=='1'
     ||process.env.APP_URL!==origin||new URL(page.url()).origin!==origin)throw Error('Disposable HTTPS CI only.');
 const result=await page.evaluate(async f=>{
  const base=file=>'/player/'+file+'/games/default/';
  const read=async(file,id,accept='application/json')=>{
   const response=await fetch(base(file)+id,{headers:{Accept:accept},cache:'no-store',
    redirect:'error',signal:AbortSignal.timeout(10000)});
   const bytes=await response.arrayBuffer();
   return {status:response.status,error:response.headers.get('x-rm-player-error'),
    cache:response.headers.get('cache-control'),type:response.headers.get('content-type'),
    nosniff:response.headers.get('x-content-type-options'),
    digest:Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),b=>b.toString(16).padStart(2,'0')).join(''),
    message:response.ok?'':new TextDecoder().decode(bytes)};
  };
  const denied={};
  for(const key of ['directory','volume','link','traversal','missing_member','large']){
   denied[key]=await read(f.file,f.ids[key]);
  }
  denied.missing_archive=await read(f.absent,f.ids.missing_archive);
  denied.missing_html=await read(f.absent,f.ids.missing_archive,'text/html');
  denied.cross_version=await read(f.absent,f.ids.valid);
  return {denied,valid:await read(f.file,f.ids.valid)};
 },f);
 for(const key of ['directory','volume','link','traversal','missing_member','cross_version']){
  assert.equal(result.denied[key].status,404,key);
 }
 for(const [key,status,marker] of [['large',413,'member-too-large'],['missing_archive',404,'archive-unavailable'],['missing_html',404,'archive-unavailable']]){
  const r=result.denied[key];
  assert.equal(r.status,status,key);
  assert.equal(r.error,marker,key);
  assert.match(r.cache,/no-store/,key);
 }
 for(const r of Object.values(result.denied)){
  assert.doesNotMatch(r.message,/fixture\/(?:large|valid|directory|link|volume)\.?(?:bin)?|RMArchiv-QA-TEST-player-boundary-452/);
 }
 assert.equal(result.valid.status,200);
 assert.equal(result.valid.digest,f.valid);
 assert.equal(result.valid.type,'application/octet-stream');
 assert.equal(result.valid.nosniff,'nosniff');
 assert.match(result.valid.cache,/no-store/);
 console.log('Actual HTTPS player boundary: malformed DOS directory, volume, symlink, traversal, missing member/archive, 64 MiB ceiling, cross-version denial and exact regular bytes PASS');
}
module.exports={verifyPlayerBoundary};
