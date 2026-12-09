'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {fixture,multipart,verdict}=require('../../scripts/dev-staged-upload-probe.cjs');

test('fixture comment is unique, bounded and exact',()=>{
 const marker='a'.repeat(32),bytes=fixture(marker),comment=Buffer.from('RMArchiv-QA-TEST-469-'+marker);
 assert.deepEqual(bytes.subarray(-comment.length),comment);
 assert.equal(bytes.readUInt16LE(bytes.length-comment.length-2),comment.length);
 assert.notDeepEqual(bytes,fixture('b'.repeat(32)));
 assert.throws(()=>fixture('../bad'));
});
test('real generated multipart body and file sizes straddle 64 MiB independently',async()=>{
 for(const kind of ['body','file'])for(const delta of [-1,1]){
  const m=multipart(kind,delta,'qa-boundary-469');
  assert.equal(kind==='body'?m.bodyBytes:m.fileBytes,64*1024*1024+delta);
  let length=0;
  for await(const chunk of m.chunks()){length+=chunk.length;assert.ok(chunk.length<=1024*1024);}
  assert.equal(length,m.bodyBytes);
  assert.ok(m.bodyBytes>m.fileBytes);
 }
});
test('only completed body with exact Laravel format error proves accepted upload',()=>{
 const data={success:false,error:'Unsupported or invalid file format.'};
 assert.equal(verdict(422,data,100,100),'laravel-format-rejection');
 assert.equal(verdict(422,data,99,100),'unproven');
 assert.equal(verdict(422,{success:false,error:'No valid non-empty upload received.'},100,100),'unproven');
 assert.equal(verdict(413,null,0,100),'http-413');
 assert.equal(verdict(403,null,100,100),'unproven');
});
