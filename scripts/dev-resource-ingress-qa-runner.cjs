'use strict';
// Preparation runner for P07-03 ingress acceptance. Live DEV mode is deliberately disabled.
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const crypto=require('node:crypto');
const assert=require('node:assert/strict');
const {snapshot,audit}=require('./dev-mv-ingress-logs.cjs');

const probes=[
 {probe:1,action:'owner-collection-read',method:'GET',status:200},
 {probe:2,action:'collection-rename',method:'POST',status:303},
 {probe:3,action:'collection-membership-add',method:'POST',status:303},
 {probe:4,action:'collection-membership-remove',method:'POST',status:303},
 {probe:5,action:'favorite-add',method:'POST',status:303},
 {probe:6,action:'guest-private-denial',method:'GET',status:401},
 {probe:7,action:'foreign-collection-denial',method:'GET',status:404},
 {probe:8,action:'public-catalog-control',method:'HEAD',status:200},
];

function isolatedGuard(){
 return process.env.GITHUB_ACTIONS==='true'
  &&process.env.APP_ENV==='testing'
  &&process.env.RMARCHIV_TEST_ISOLATED==='1'
  &&process.env.APP_URL==='http://127.0.0.1:8004'
  &&process.env.DB_HOST==='127.0.0.1'
  &&process.env.DB_DATABASE==='rmarchiv_test'
  &&process.env.DB_USERNAME==='rmarchiv_test'
  &&process.env.RMARCHIV_RESOURCE_LIBRARY_BROWSER_ENABLED!=='true'
  &&process.env.RMARCHIV_RESOURCE_COLLECTIONS_BROWSER_ENABLED!=='true';
}

function plan(){
 return {
  mode:'plan-only',
  probes:probes.map(({probe,action,method,status})=>({probe,action,method,expected_status:status})),
  gates:{
   operator_approval_required:true,
   verified_dev_backup_required:true,
   marked_synthetic_fixture_required:true,
   read_only_log_access_only:true,
   dev_requests_sent:false,
   live_logs_read:false,
   feature_flags_changed:false,
   proxy_changed:false,
   secrets_emitted:false,
  },
 };
}

function synthetic(){
 assert.ok(isolatedGuard(),'Synthetic ingress runner requires the exact disposable CI loopback context.');
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'rm-resource-ingress-'));
 try{
  const sources={
   nginx:path.join(dir,'nginx.json.log'),
   traefikAccess:path.join(dir,'traefik-access.log'),
   traefikError:path.join(dir,'traefik-error.log'),
   traefikDocker:path.join(dir,'traefik-docker.json.log'),
   phpDocker:path.join(dir,'php-docker.json.log'),
   laravel:path.join(dir,'laravel.log'),
   phpWarnings:path.join(dir,'php-warnings.log'),
  };
  for(const file of Object.values(sources))fs.writeFileSync(file,'baseline synthetic bytes\n',{flag:'wx',mode:0o600});
  const before=snapshot(sources);
  const agent='RMArchiv-DEV-RESOURCE-QA-'+crypto.randomBytes(8).toString('hex');
  const secrets=new Set([crypto.randomBytes(24).toString('base64url'),crypto.randomBytes(24).toString('base64url')]);
  const expected=[
   {method:'GET',url:'/library/resource-collections/987654321',status:200},
   {method:'POST',url:'/library/resource-collections/987654321/rename',status:303},
   {method:'POST',url:'/library/resource-collections/987654321/items/123456789',status:303},
   {method:'POST',url:'/library/resource-collections/987654321/remove',status:303},
   {method:'POST',url:'/library/resource-favorites/123456789',status:303},
   {method:'GET',url:'/library/resource-collections',status:401},
   {method:'GET',url:'/library/resource-collections/987654322',status:404},
   {method:'HEAD',url:'/resources/gfx/tiles/123456789',status:200},
  ];
  for(const {method,url,status} of expected){
   const nginx={stream:'stdout',log:'127.0.0.1 - - [synthetic] "'+method+' '+url+' HTTP/1.1" '+status+' 0 "-" "'+agent+'"'};
   const traefik={RequestHost:'dev.rmarchiv.de',RequestMethod:method,RequestPath:url,
    DownstreamStatus:status,'request_User-Agent':agent};
   fs.appendFileSync(sources.nginx,JSON.stringify(nginx)+'\n');
   fs.appendFileSync(sources.traefikAccess,JSON.stringify(traefik)+'\n');
  }
  const clean=audit(before,{secrets,agent,expected});
  assert.equal(clean.pass,true);
  assert.equal(clean.controls.length,expected.length);
  const cleanText=JSON.stringify(clean);
  for(const value of [...secrets,agent,...expected.map(x=>x.url)])assert.equal(cleanText.includes(value),false);

  fs.appendFileSync(sources.laravel,[...secrets][0]+'\n');
  const leak=audit(before,{secrets,agent,expected});
  assert.equal(leak.pass,false);
  assert.equal(leak.leaked,true);
  const leakText=JSON.stringify(leak);
  for(const value of [...secrets,agent,...expected.map(x=>x.url)])assert.equal(leakText.includes(value),false);

  fs.renameSync(sources.phpDocker,sources.phpDocker+'.rotated');
  fs.writeFileSync(sources.phpDocker,'new synthetic log\n',{flag:'wx',mode:0o600});
  assert.throws(()=>audit(before,{secrets,agent,expected}),/Log rotated, linked or truncated/);

  return {
   mode:'synthetic-isolated',
   pass:true,
   receipts:clean.controls.length,
   sources:Object.keys(sources).length,
   canaryLeakDetected:true,
   rotatedLogRejected:true,
   outputRedacted:true,
   devRequestsSent:false,
   liveLogsRead:false,
  };
 }finally{
  fs.rmSync(dir,{recursive:true,force:true});
 }
}

function main(){
 const mode=process.argv[2]??'plan';
 if(mode==='plan'){
  process.stdout.write(JSON.stringify(plan())+'\n');
  return;
 }
 if(mode==='synthetic'){
  process.stdout.write(JSON.stringify(synthetic())+'\n');
  return;
 }
 if(mode==='live'){
  process.stderr.write('Live DEV ingress QA is disabled pending explicit operator approval. No request or log access was attempted.\n');
  process.exitCode=2;
  return;
 }
 throw new Error('Expected plan, synthetic or live mode.');
}

try{main();}catch(error){
 process.stderr.write('Resource ingress QA runner refused or failed. No live access was attempted.\n');
 process.exitCode=1;
}
