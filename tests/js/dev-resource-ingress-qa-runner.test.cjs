'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const script=path.join(__dirname,'../../scripts/dev-resource-ingress-qa-runner.cjs');

test('plan mode describes only ordinal probes and keeps all live gates closed',()=>{
 const result=spawnSync(process.execPath,[script,'plan'],{encoding:'utf8'});
 assert.equal(result.status,0,result.stderr);
 const report=JSON.parse(result.stdout);
 assert.equal(report.mode,'plan-only');
 assert.equal(report.probes.length,8);
 assert.equal(report.gates.operator_approval_required,true);
 assert.equal(report.gates.verified_dev_backup_required,true);
 assert.equal(report.gates.dev_requests_sent,false);
 assert.equal(report.gates.live_logs_read,false);
 assert.equal(report.gates.feature_flags_changed,false);
 assert.equal(report.gates.proxy_changed,false);
 assert.equal(report.gates.secrets_emitted,false);
 assert.doesNotMatch(result.stdout,/987654321|123456789|\/audit|RMArchiv-DEV-RESOURCE-QA/);
});

test('live mode is permanently refused until a separately reviewed authorization change',()=>{
 const result=spawnSync(process.execPath,[script,'live'],{encoding:'utf8'});
 assert.equal(result.status,2);
 assert.match(result.stderr,/disabled pending explicit operator approval/);
 assert.match(result.stderr,/No request or log access was attempted/);
 assert.doesNotMatch(result.stderr,/\/audit|dev\.rmarchiv\.de/);
});

test('synthetic runner is restricted to isolated CI and proves receipt redaction, canary detection and rotation refusal',()=>{
 const env={...process.env,GITHUB_ACTIONS:'true',APP_ENV:'testing',RMARCHIV_TEST_ISOLATED:'1',
  APP_URL:'http://127.0.0.1:8004',DB_HOST:'127.0.0.1',DB_DATABASE:'rmarchiv_test',DB_USERNAME:'rmarchiv_test',
  RMARCHIV_RESOURCE_LIBRARY_BROWSER_ENABLED:'false',RMARCHIV_RESOURCE_COLLECTIONS_BROWSER_ENABLED:'false'};
 const result=spawnSync(process.execPath,[script,'synthetic'],{encoding:'utf8',env});
 assert.equal(result.status,0,result.stderr);
 const report=JSON.parse(result.stdout);
 assert.equal(report.mode,'synthetic-isolated');
 assert.equal(report.pass,true);
 assert.equal(report.receipts,8);
 assert.equal(report.sources,7);
 assert.equal(report.canaryLeakDetected,true);
 assert.equal(report.rotatedLogRejected,true);
 assert.equal(report.outputRedacted,true);
 assert.equal(report.devRequestsSent,false);
 assert.equal(report.liveLogsRead,false);
 assert.doesNotMatch(result.stdout,/987654321|123456789|RMArchiv-DEV-RESOURCE-QA|PRIVATE/);
});

test('synthetic runner refuses non-loopback or non-isolated execution',()=>{
 const env={...process.env,GITHUB_ACTIONS:'true',APP_ENV:'dev',RMARCHIV_TEST_ISOLATED:'0',
  APP_URL:'https://dev.rmarchiv.de',DB_HOST:'production',DB_DATABASE:'production',DB_USERNAME:'production'};
 const result=spawnSync(process.execPath,[script,'synthetic'],{encoding:'utf8',env});
 assert.equal(result.status,1);
 assert.match(result.stderr,/No live access was attempted/);
 assert.doesNotMatch(result.stderr,/production|dev\.rmarchiv\.de|\/audit/);
});

test('live baseline refuses without explicit opt-in, in CI and for malformed ingress address',()=>{
 const base={...process.env,GITHUB_ACTIONS:'false',RMARCHIV_TEST_ISOLATED:'0',RMARCHIV_DEV_RESOURCE_INGRESS_BASELINE:'0'};
 for(const [env,ip] of [[base,'127.0.0.1'],
  [{...base,RMARCHIV_DEV_RESOURCE_INGRESS_BASELINE:'1',GITHUB_ACTIONS:'true'},'127.0.0.1'],
  [{...base,RMARCHIV_DEV_RESOURCE_INGRESS_BASELINE:'1',RMARCHIV_TEST_ISOLATED:'1'},'127.0.0.1'],
  [{...base,RMARCHIV_DEV_RESOURCE_INGRESS_BASELINE:'1'},'invalid.example.invalid']]){
  const result=spawnSync(process.execPath,[script,'baseline',ip],{encoding:'utf8',env});
  assert.equal(result.status,1);
  assert.equal(result.stdout,'');
  assert.match(result.stderr,/No raw log data emitted/);
  assert.doesNotMatch(result.stderr,/\/audit|dev\.rmarchiv\.de|invalid\.example\.invalid/);
 }
});
