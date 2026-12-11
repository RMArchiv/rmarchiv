'use strict';
// Exact incremental read-only log audit. No raw lines or capability values are
// returned, persisted or printed. Shared ingress is inspected only for the
// selected DEV QA request identities and the exact transient secret values.
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');

function dockerLog(dir){
 const names=fs.readdirSync(dir).filter(n=>/^[a-f0-9]{64}-json\.log$/.test(n));
 assert.equal(names.length,1,'Docker JSON log identity');
 return path.join(dir,names[0]);
}
function liveSources(){
 return {
  nginx:dockerLog('/audit/nginx'),
  traefikAccess:'/audit/traefik/access.log',
  traefikError:'/audit/traefik/traefik.log',
  traefikDocker:dockerLog('/audit/traefik-docker'),
  phpDocker:dockerLog('/audit/php'),
  laravel:'/audit/laravel/laravel.log',
  phpWarnings:'/audit/laravel/php-deprecation-warnings.log'
 };
}
function snapshot(sources){
 const result={};
 for(const [name,file] of Object.entries(sources)){
  const s=fs.lstatSync(file);
  assert.ok(s.isFile()&&!s.isSymbolicLink(),'Regular log required: '+name);
  fs.accessSync(file,fs.constants.R_OK);
  result[name]={file,dev:s.dev,ino:s.ino,size:s.size};
 }
 return result;
}
function audit(before,{secrets,agent,expected}){
 assert.ok(secrets instanceof Set&&secrets.size>=2&&[...secrets].every(x=>typeof x==='string'&&x.length>=24));
 assert.match(agent,/^RMArchiv-DEV-(?:MV|PRIVACY|RESOURCE)-QA-[a-f0-9]{16}$/);
 const resource=agent.startsWith('RMArchiv-DEV-RESOURCE-QA-');
 if(resource){
  // Only literal canonical resource QA paths, never a query containing private values.
  assert.ok(expected.length>0&&expected.every(({method='POST',url,status})=>
   ['GET','HEAD','POST'].includes(method)&&typeof url==='string'&&
   /^\/(?:library\/resource-favorites(?:\/[1-9][0-9]{0,9})?|library\/resource-collections(?:\/[1-9][0-9]{0,18}(?:\/(?:rename|remove|items\/[1-9][0-9]{0,9}))?)?|resources(?:\/(?:gfx|sfx|scripts|tools)\/[a-zA-Z0-9_-]+\/[1-9][0-9]{0,9})?)$/.test(url)&&
   Number.isInteger(status)&&status>=200&&status<=599),'Invalid resource QA receipt');
  assert.ok([...secrets].every(x=>/^[A-Za-z0-9_-]{24,256}$/.test(x)),'Resource QA canaries must be ASCII URL-safe');
 }
 const counters={},nginx=new Map(),traefik=new Map();
 const key=(method,url,status)=>method+' '+url+' '+status;
 const increment=(map,k)=>map.set(k,(map.get(k)||0)+1);
 let leaked=false;
 for(const [name,start] of Object.entries(before)){
  const fd=fs.openSync(start.file,fs.constants.O_RDONLY|(fs.constants.O_NOFOLLOW||0));
  try{
   const end=fs.fstatSync(fd);
   assert.ok(end.isFile()&&end.nlink===1&&end.dev===start.dev&&end.ino===start.ino&&end.size>=start.size,'Log rotated, linked or truncated: '+name);
   const length=end.size-start.size;
   assert.ok(length<=128*1024*1024,'Log window exceeds bounded audit: '+name);
   const buffer=Buffer.alloc(64*1024);
   let pos=start.size,pending='',overlap='',lines=0,errorLines=0,secretHits=0;
   while(pos<end.size){
    const read=fs.readSync(fd,buffer,0,Math.min(buffer.length,end.size-pos),pos);
    assert.ok(read>0,'Log read incomplete: '+name);
    pos+=read;
    const raw=buffer.toString('utf8',0,read);
    // Capabilities are ASCII (hex/UUID/base64). Retain overlap across chunks.
    const searchable=(overlap+raw).toLowerCase();
    for(const value of secrets)if(searchable.includes(value.toLowerCase())){secretHits++;leaked=true;}
    overlap=searchable.slice(-Math.max(1024,...[...secrets].map(s=>s.length)));
    pending+=raw;
    let newline;
    while((newline=pending.indexOf('\n'))!==-1){
     const line=pending.slice(0,newline);pending=pending.slice(newline+1);lines++;
     if(name==='nginx'){
      let row;
      try{row=JSON.parse(line);}catch(_){throw Error('Malformed Nginx Docker log');}
      if(row.stream==='stderr'){errorLines++;continue;}
      if(!String(row.log).includes(agent))continue;
      const match=String(row.log).match(/"([A-Z]+) ([^ ]+) HTTP\/[0-9.]+" ([0-9]{3}) /);
      if(match)increment(nginx,key(match[1],match[2],Number(match[3])));
     }else if(name==='traefikAccess'){
      let row;
      try{row=JSON.parse(line);}catch(_){throw Error('Malformed Traefik access log');}
      if(row.RequestHost!=='dev.rmarchiv.de'||!String(row['request_User-Agent']).includes(agent))continue;
      increment(traefik,key(row.RequestMethod,row.RequestPath,Number(row.DownstreamStatus)));
     }else errorLines++;
    }
    assert.ok(pending.length<=2*1024*1024,'Unexpected oversized log line: '+name);
   }
   // A log append can end with an incomplete line. Secrets were still scanned;
   // do not count a partial line as a positive access receipt.
   const after=fs.lstatSync(start.file);
   assert.ok(after.isFile()&&!after.isSymbolicLink()&&after.nlink===1
    &&after.ino===start.ino&&after.dev===start.dev&&after.size>=end.size,'Log changed identity: '+name);
   counters[name]={bytes:length,lines,errorLines,secretHits};
  }finally{fs.closeSync(fd);}
 }
 const controls=expected.map(({method='POST',url,status})=>({method,url,status,nginx:nginx.get(key(method,url,status))||0,traefik:traefik.get(key(method,url,status))||0}));
 const complete=controls.length>0&&controls.every(x=>x.nginx>0&&x.traefik>0);
 // Collection and resource IDs are intentionally not copied into a resource
 // audit report. Access logs can still contain these paths: this is a
 // bounded payload-leak probe, not proof of path redaction at ingress.
 const receipts=resource?controls.map(({method,status,nginx,traefik},i)=>({probe:i+1,method,status,nginx,traefik})):controls;
 return {pass:!leaked&&complete,leaked,complete,counters,controls:receipts};
}
module.exports={liveSources,snapshot,audit};
