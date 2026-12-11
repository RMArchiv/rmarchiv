'use strict';
// Run only in the temporary internal QA probe container with read-only mounts.
const fs=require('node:fs');
const http=require('node:http');
const crypto=require('node:crypto');
const assert=require('node:assert/strict');
const path=require('node:path');
const {setTimeout:delay}=require('node:timers/promises');

const HOST='rmarchiv-test-app:8080';
const ORIGIN='http://'+HOST;
const TARGET='rmarchiv-qa-resource-traefik';
const STORAGE='/audit/storage';
const RECEIPT=STORAGE+'/app/private/qa-resource-ingress/current.json';
const LIMIT=8*1024*1024;
const EXPECTED=[
 ['01','GET',200],['02','POST',303],['03','POST',303],['04','POST',303],
 ['05','POST',303],['06','GET',401],['07','GET',404],['08','GET',200],
 ['09','GET',200],['10','HEAD',200]
];
let stage='preflight';

function readSafe(file,limit=LIMIT){
 const before=fs.lstatSync(file);
 assert.ok(before.isFile()&&!before.isSymbolicLink()&&before.nlink===1&&before.size<=limit);
 assert.equal(fs.realpathSync(file),file);
 const fd=fs.openSync(file,fs.constants.O_RDONLY|fs.constants.O_NOFOLLOW);
 try{
  const open=fs.fstatSync(fd);
  assert.equal(open.dev,before.dev);assert.equal(open.ino,before.ino);
  const buffer=Buffer.alloc(before.size+1);
  let length=0;
  while(length<buffer.length){
   const count=fs.readSync(fd,buffer,length,buffer.length-length,length);
   if(count===0)break;
   length+=count;
  }
  const bytes=buffer.subarray(0,length);
  const after=fs.fstatSync(fd),current=fs.lstatSync(file);
  for(const meta of [open,after,current]){
   assert.ok(meta.isFile()&&meta.nlink===1);
   assert.equal(meta.dev,before.dev);assert.equal(meta.ino,before.ino);assert.equal(meta.size,before.size);
  }
  assert.equal(bytes.length,before.size);
  return {dev:before.dev,ino:before.ino,bytes};
 }finally{fs.closeSync(fd);}
}
function dockerFile(dir){
 const names=fs.readdirSync(dir).filter(name=>/^[a-f0-9]{64}-json\.log$/.test(name));
 assert.equal(names.length,1);
 return path.join(dir,names[0]);
}
function sources(){
 const logs=STORAGE+'/logs';
 const files={nginx:dockerFile('/audit/nginx'),traefik:dockerFile('/audit/traefik'),app:logs+'/laravel.log'};
 for(const name of fs.readdirSync(logs)){
  if(name==='php-deprecation-warnings.log')files.deprecations=logs+'/'+name;
  else if(name!=='laravel.log')throw Error('unexpected_app_log_source');
 }
 return files;
}
function snapshot(files){
 return Object.fromEntries(Object.entries(files).map(([key,file])=>[key,{file,...readSafe(file)}]));
}
function appended(before,after){
 assert.equal(after.file,before.file);
 assert.equal(after.dev,before.dev);assert.equal(after.ino,before.ino);
 assert.ok(after.bytes.length>=before.bytes.length);
 assert.ok(after.bytes.subarray(0,before.bytes.length).equals(before.bytes));
 return after.bytes.subarray(before.bytes.length);
}
function decodeDocker(bytes){
 const rows=[],decoded=[];
 for(const line of bytes.toString('utf8').split('\n')){
  if(!line)continue;
  const envelope=JSON.parse(line);
  assert.equal(typeof envelope.log,'string');
  decoded.push(envelope.log);
  for(const inner of envelope.log.split('\n')){
   if(!inner.startsWith('{'))continue;
   rows.push(JSON.parse(inner));
  }
 }
 return {rows,decoded:decoded.join('\n')};
}
function requestHeader(row,name){
 const wanted=('request_'+name).toLowerCase();
 return Object.entries(row).find(([key])=>key.toLowerCase()===wanted)?.[1];
}
function variants(secret){
 return [...new Set([secret,encodeURIComponent(secret),new URLSearchParams({v:secret}).toString().slice(2),
  JSON.stringify(secret).slice(1,-1)])].filter(Boolean);
}
function audit(before,after,agent,secrets){
 assert.deepEqual(Object.keys(after).sort(),Object.keys(before).sort());
 const chunks=Object.fromEntries(Object.keys(before).map(key=>[key,appended(before[key],after[key])]));
 const nginx=decodeDocker(chunks.nginx),traefik=decodeDocker(chunks.traefik);
 const all=[...Object.values(chunks),Buffer.from(nginx.decoded),Buffer.from(traefik.decoded)];
 const hits=[...secrets].filter(secret=>variants(secret).some(value=>all.some(bytes=>bytes.includes(Buffer.from(value))))).length;
 const nginxMatches=EXPECTED.map(([probe])=>nginx.rows.filter(row=>
  row.probe===probe&&row.user_agent===agent));
 const traefikMatches=EXPECTED.map(([probe])=>traefik.rows.filter(row=>
  requestHeader(row,'X-RMArchiv-QA-Probe')===probe&&requestHeader(row,'User-Agent')===agent));
 const nginxCounts=EXPECTED.map(([,method,status],i)=>nginxMatches[i].filter(row=>
  row.method===method&&Number(row.status)===status).length);
 const traefikCounts=EXPECTED.map(([,method,status],i)=>traefikMatches[i].filter(row=>
  row.RequestMethod===method&&Number(row.DownstreamStatus)===status&&Number(row.OriginStatus)===status).length);
 const exact=[...nginxCounts,...traefikCounts,...nginxMatches.map(rows=>rows.length),...traefikMatches.map(rows=>rows.length)].every(count=>count===1);
 return {pass:hits===0&&exact,probes:EXPECTED.length,nginxReceipts:nginxCounts.reduce((a,b)=>a+b,0),
  traefikReceipts:traefikCounts.reduce((a,b)=>a+b,0),appLogBytes:chunks.app.length,
  sources:Object.keys(chunks).length,canaryHits:hits,outputRedacted:true};
}
function inputValue(html,name){
 for(const tag of html.match(/<input\b[^>]*>/gi)??[]){
  const attributes=Object.fromEntries([...tag.matchAll(/([a-zA-Z_:-]+)\s*=\s*(?:"([^"]*)"|'([^']*)')/g)]
    .map(match=>[match[1].toLowerCase(),match[2]??match[3]]));
  if(attributes.name===name&&attributes.value!==undefined)return attributes.value;
 }
 throw Error('missing_form_field');
}
function downloadLink(html){
 for(const tag of html.match(/<a\b[^>]*>/gi)??[]){
  if(!/\bdownload(?:\s|=|>)/i.test(tag))continue;
  const href=tag.match(/\bhref\s*=\s*["']([^"']+)["']/i)?.[1];
  if(href&&href.includes('/storage/resources/'))return href.replace(/&amp;/g,'&');
 }
 throw Error('missing_download_link');
}
function privateHeaders(response){
 assert.match(response.headers['cache-control']??'',/no-store/i);
 assert.match(response.headers['cache-control']??'',/private/i);
 assert.equal(response.headers['referrer-policy'],'no-referrer');
 assert.match(response.headers['x-robots-tag']??'',/noindex/i);
 assert.equal(response.headers.etag,undefined);
 assert.equal(response.headers['last-modified'],undefined);
}
function redirect(response,expected){
 assert.equal(response.status,303);privateHeaders(response);
 const target=new URL(response.headers.location,ORIGIN);
 assert.equal(target.origin,ORIGIN);assert.equal(target.pathname,expected);
 assert.equal(target.search,'');assert.equal(target.hash,'');
}
function client(agent,canaries,secrets){
 return (route,{method='GET',form=null,jar=new Map(),probe='00'}={})=>new Promise((resolve,reject)=>{
  assert.ok(route.startsWith('/')&&!route.startsWith('//'));
  const body=form?new URLSearchParams(form).toString():null;
  const headers={Host:HOST,Accept:'text/html','Accept-Language':'de-DE,de;q=0.9',
   'User-Agent':agent,'X-RMArchiv-QA-Probe':probe,'X-RMArchiv-QA-Canary-A':canaries[0],
   'X-RMArchiv-QA-Canary-B':canaries[1],'X-Forwarded-Proto':'https','X-Forwarded-Host':'spoof.invalid'};
  if(jar.size)headers.Cookie=[...jar].map(([key,value])=>key+'='+value).join('; ');
  if(body!==null){headers['Content-Type']='application/x-www-form-urlencoded';headers['Content-Length']=Buffer.byteLength(body);
   headers.Origin=ORIGIN;headers.Referer=ORIGIN+'/login';}
  const req=http.request({hostname:TARGET,port:8080,path:route,method,headers,agent:false},res=>{
   for(const cookie of res.headers['set-cookie']??[]){
    const first=cookie.split(';',1)[0],eq=first.indexOf('=');
    if(eq>0){const value=first.slice(eq+1);jar.set(first.slice(0,eq),value);
     if(value.length>20){secrets.add(value);try{secrets.add(decodeURIComponent(value));}catch{}}}
   }
   const chunks=[];let total=0;
   res.on('data',chunk=>{total+=chunk.length;if(total>2*1024*1024)res.destroy(Error('response_limit'));else chunks.push(chunk);});
   res.once('end',()=>resolve({status:res.statusCode,headers:res.headers,body:Buffer.concat(chunks).toString('utf8'),bytes:total}));
   res.once('error',reject);res.once('aborted',()=>reject(Error('incomplete_response')));
  });
  req.setTimeout(10000,()=>req.destroy(Error('timeout')));
  req.once('error',reject);if(body!==null)req.write(body);req.end();
 });
}
async function run(){
 assert.equal(process.env.RMARCHIV_QA_RESOURCE_INGRESS,'1');
 const f=JSON.parse(readSafe(RECEIPT,8192).bytes.toString());
 assert.equal(f.version,1);assert.equal(f.marker,'RMArchiv QA Resource Ingress 845');
 assert.match(f.nonce,/^[a-f0-9]{16}$/);
 for(const key of ['collection_id','foreign_collection_id','resource_id'])assert.ok(Number.isSafeInteger(f[key])&&f[key]>0);
 assert.notEqual(f.collection_id,f.foreign_collection_id);
 assert.equal(f.resource_type,'tools');assert.equal(f.resource_category,'fixture');
 assert.equal(f.filename,'qa-ingress-'+f.nonce+'.txt');
 assert.equal(f.initial_title,f.marker+' '+f.nonce);assert.equal(f.renamed_title,f.marker+' Renamed '+f.nonce);
 assert.equal(f.foreign_title,f.marker+' Foreign '+f.nonce);
 assert.ok(Number.isSafeInteger(f.generation)&&f.generation>=0);
 const credentials=JSON.parse(readSafe('/run/qa-credentials.json',4096).bytes.toString());
 for(const key of ['email','password'])assert.ok(typeof credentials[key]==='string'&&credentials[key].length>0);
 const agent='RMArchiv-DEV-RESOURCE-QA-'+f.nonce;
 const canaries=[crypto.randomBytes(24).toString('base64url'),crypto.randomBytes(24).toString('base64url')];
 const secrets=new Set([...canaries,f.initial_title,f.renamed_title,f.foreign_title,credentials.email,credentials.password]);
 const before=snapshot(sources());
 const request=client(agent,canaries,secrets),owner=new Map(),guest=new Map();
 stage='login';
 const page=await request('/login',{jar:owner});assert.equal(page.status,200);
 const loginToken=inputValue(page.body,'_token');secrets.add(loginToken);
 const login=await request('/login',{method:'POST',jar:owner,form:{_token:loginToken,email:credentials.email,password:credentials.password}});
 assert.ok([302,303].includes(login.status));assert.equal(new URL(login.headers.location,ORIGIN).origin,ORIGIN);
 const collection='/library/resource-collections/'+f.collection_id;
 const detail='/resources/tools/fixture/'+f.resource_id;
 stage='owner read';
 const own=await request(collection,{jar:owner,probe:'01'});assert.equal(own.status,200);privateHeaders(own);
 assert.ok(own.body.includes(f.initial_title));assert.ok(!own.body.includes(f.foreign_title));
 const token=inputValue(own.body,'_token');secrets.add(token);
 assert.equal(inputValue(own.body,'revision'),'0');assert.equal(inputValue(own.body,'generation'),String(f.generation));
 stage='rename';
 redirect(await request(collection+'/rename',{method:'POST',jar:owner,probe:'02',form:{
  _token:token,title:f.renamed_title,revision:'0',generation:String(f.generation)}}),collection);
 stage='resource detail';
 const resource=await request(detail,{jar:owner});assert.equal(resource.status,200);privateHeaders(resource);
 const resourceToken=inputValue(resource.body,'_token');secrets.add(resourceToken);
 const generation=inputValue(resource.body,'generation');assert.equal(generation,String(f.generation));
 stage='membership add';
 const membership=collection+'/items/'+f.resource_id;
 redirect(await request(membership,{method:'POST',jar:owner,probe:'03',form:{_token:resourceToken,value:'1',generation}}),collection);
 stage='membership remove';
 redirect(await request(membership,{method:'POST',jar:owner,probe:'04',form:{_token:resourceToken,value:'0',generation}}),collection);
 stage='favorite';
 redirect(await request('/library/resource-favorites/'+f.resource_id,{method:'POST',jar:owner,probe:'05',
  form:{_token:resourceToken,value:'1',generation}}),'/library/resource-favorites');
 stage='guest denial';
 const denied=await request('/library/resource-collections',{jar:guest,probe:'06'});
 assert.equal(denied.status,401);privateHeaders(denied);assert.ok(!denied.body.includes(f.foreign_title));
 stage='foreign denial';
 const foreign=await request('/library/resource-collections/'+f.foreign_collection_id,{jar:owner,probe:'07'});
 assert.equal(foreign.status,404);privateHeaders(foreign);assert.ok(!foreign.body.includes(f.foreign_title));
 stage='catalog';
 assert.equal((await request('/resources',{jar:guest,probe:'08'})).status,200);
 stage='public detail';
 const publicDetail=await request(detail,{jar:guest,probe:'09'});assert.equal(publicDetail.status,200);
 assert.ok(!publicDetail.body.includes(f.initial_title)&&!publicDetail.body.includes(f.renamed_title)&&!publicDetail.body.includes(f.foreign_title));
 const download=new URL(downloadLink(publicDetail.body),ORIGIN);
 assert.equal(download.origin,ORIGIN);assert.equal(download.pathname,'/storage/resources/'+f.filename);
 assert.equal(download.search,'');assert.equal(download.hash,'');
 stage='download HEAD';
 const head=await request(download.pathname,{method:'HEAD',jar:guest,probe:'10'});
 assert.equal(head.status,200);assert.equal(head.bytes,0);
 assert.match(head.headers['cache-control'],/private/);assert.match(head.headers['cache-control'],/no-store/);
 assert.equal(head.headers['x-content-type-options'],'nosniff');
 assert.match(head.headers['content-security-policy'],/sandbox; default-src 'none'/);
 assert.match(head.headers['content-type'],/application\/octet-stream/);
 assert.match(head.headers['content-disposition'],/attachment/);
 assert.ok(Number(head.headers['content-length'])>0);
 stage='logout';
 const logout=await request('/logout',{method:'POST',jar:owner,form:{_token:resourceToken}});
 assert.ok([302,303].includes(logout.status));
 stage='log audit';
 let report;
 for(let attempt=0;attempt<10;attempt++){
  await delay(500);
  report=audit(before,snapshot(sources()),agent,secrets);
  if(report.pass||report.canaryHits)break;
 }
 assert.equal(report.pass,true);
 console.log(JSON.stringify({phase:'before-cleanup',...report,redirectsChecked:4,downloadHead:200,originalMediaGets:0}));
 // Remain in the current bounded test process, with transient canaries only in memory.
 // The operator verifies and removes the exact fixture through the guarded Artisan command.
 stage='cleanup confirmation';
 for(let attempt=0;attempt<120&&fs.existsSync(RECEIPT);attempt++)await delay(1000);
 assert.ok(!fs.existsSync(RECEIPT));
 stage='post-cleanup audit';
 report=audit(before,snapshot(sources()),agent,secrets);
 assert.equal(report.pass,true);
 console.log(JSON.stringify({phase:'after-cleanup',...report,receiptAbsent:true}));
}
if(require.main===module)run().catch(()=>{console.error('QA ingress failed at '+stage+'; no raw response or log data emitted.');process.exitCode=1;});
module.exports={EXPECTED,audit,readSafe,appended,decodeDocker};
