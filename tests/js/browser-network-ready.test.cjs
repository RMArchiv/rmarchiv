'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const {parseIPv6Flags,waitForIPv6Ready}=require('../../scripts/browser-network-ready.cjs');
const state=flags=>'fe800000000000000000000000000001 02 40 20 '+flags+' eth0\n';
function clock(sequence){
 let time=0,reads=0;
 return {read:async()=>sequence[Math.min(reads++,sequence.length-1)],now:()=>time,sleep:async n=>{time+=n},limitMs:100,intervalMs:20};
}
test('DAD tentative c0 must become permanent 80 before launch',async()=>{
 const result=await waitForIPv6Ready(clock([state('c0'),state('c0'),state('80')]));
 assert.deepEqual(result,{observedTentative:true,waitMs:40});
});
test('NODAD global address is ready but a simultaneous tentative link-local is not',async()=>{
 assert.deepEqual(parseIPv6Flags(state('82')+state('c0')),[{tentative:false,failed:false},{tentative:true,failed:false}]);
 assert.deepEqual(await waitForIPv6Ready(clock([state('82')+state('c0'),state('82')+state('80')])),{observedTentative:true,waitMs:20});
});
test('IPv4-only and already ready namespaces do not wait',async()=>{
 for(const sample of ['',state('80')])assert.deepEqual(await waitForIPv6Ready(clock([sample])),{observedTentative:false,waitMs:0});
});
test('DAD failure, malformed proc state and deadline fail closed',async()=>{
 await assert.rejects(waitForIPv6Ready(clock([state('88')])),/duplicate address detection failed/);
 await assert.rejects(waitForIPv6Ready(clock(['malformed'])),/Invalid Linux/);
 await assert.rejects(waitForIPv6Ready(clock([state('c0')])),/readiness deadline exceeded/);
 await assert.rejects(waitForIPv6Ready({...clock(['']),read:async()=>{throw Error('EACCES')}}),/EACCES/);
});
