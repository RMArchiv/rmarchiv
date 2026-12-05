import {test} from 'node:test';
import assert from 'node:assert/strict';
import {PlaytimeClient,easyRpgReady} from '../../resources/assets/js/playtimeClient.js';
import {MvPlaytimeSignal} from '../../resources/assets/js/mvPlaytimeSignal.js';

function fixture() {
    let time=0, generation=4, fail=false;
    const calls=[];
    const client=new PlaytimeClient({gameId:11,fileId:22,uuid:()=> 'fixture-key',clock:()=>time,
        request:async(kind,body)=>{
            calls.push([kind,body]);
            if(fail) throw new Error('network');
            if(kind==='privacy') return {generation};
            return {session_key:body.session_key,sequence:body.sequence??0,seconds:0,
                state:({pause:'paused',end:'ended'})[body.event]??'active'};
        }});
    return {client,calls,advance:n=>{time+=n;},fail:()=>{fail=true;},generation:n=>{generation=n;}};
}

test('explicit arm, active input, heartbeat, pause, resume, stop',async()=>{
    const f=fixture(), c=f.client;
    await c.tick(true);
    assert.equal(f.calls.length,0);
    await c.arm();
    await c.tick(false);
    assert.equal(c.state,'waiting');
    assert.equal(f.calls.length,1);
    await c.tick(true);
    assert.deepEqual(f.calls[1],['start',{game_id:11,gamefile_id:22,session_key:'fixture-key',generation:4}]);
    f.advance(14999);await c.tick(true);assert.equal(f.calls.length,2);
    f.advance(1);await c.tick(true);assert.equal(f.calls[2][1].event,'heartbeat');
    await c.tick(false);assert.equal(c.state,'paused');
    f.advance(10000);await c.tick(false);assert.equal(f.calls.length,4);
    await c.tick(true);assert.equal(f.calls[4][1].event,'resume');
    await c.stop();assert.equal(c.state,'stopped');
    assert.deepEqual(f.calls.slice(2).map(x=>x[1].sequence),[1,2,3,4]);
    await c.tick(true);assert.equal(f.calls.length,6);
});

test('network or conflict does not retry or silently rearm',async()=>{
    const f=fixture(),c=f.client;
    await c.arm();await c.tick(true);
    f.fail();f.advance(15000);await c.tick(true);
    assert.equal(c.state,'failed');
    f.generation(5);await c.tick(true);await c.stop();
    assert.equal(f.calls.length,3);
    assert.equal(f.calls[2][1].generation,4);
});

test('long scheduling gap fails closed without crediting a pause',async()=>{
    const f=fixture(),c=f.client;
    await c.arm();await c.tick(true);
    f.advance(21000);await c.tick(false);
    assert.equal(c.state,'failed');
    assert.equal(f.calls.length,2);
});

test('terminal response stops, including superseded tab',async()=>{
    const f=fixture(),c=f.client;
    await c.arm();
    c.request=async()=>({session_key:'fixture-key',sequence:0,seconds:0,state:'superseded'});
    await c.tick(true);assert.equal(c.state,'failed');
});

test('hide during pending start sends pause only after acknowledged start',async()=>{
    const f=fixture(),c=f.client;
    await c.arm();
    let release;
    const original=c.request;
    c.request=(kind,body)=>kind==='start'?new Promise(resolve=>{release=resolve;}):original(kind,body);
    const pending=c.tick(true);
    await c.tick(false);
    assert.equal(f.calls.length,1);
    release({session_key:'fixture-key',sequence:0,seconds:0,state:'active'});
    await pending;
    assert.equal(c.state,'paused');
    assert.equal(f.calls[1][1].event,'pause');
    assert.equal(f.calls[1][1].sequence,1);
});

test('stop while arming does not start a session',async()=>{
    const f=fixture(),c=f.client;
    let release;
    c.request=()=>new Promise(resolve=>{release=resolve;});
    const pending=c.arm();
    await c.stop();
    release({generation:4});
    await pending;
    assert.equal(c.state,'stopped');
});

test('page teardown sends independent no-credit close during an in-flight event and ignores late acknowledgement',async()=>{
    const f=fixture(),c=f.client;
    await c.arm();await c.tick(true);
    let release;
    const original=c.request;
    c.request=(kind,body)=>kind==='event'?new Promise(resolve=>{release=resolve;}):original(kind,body);
    f.advance(15000);
    const pending=c.tick(true);
    c.close();
    assert.equal(c.state,'stopped');
    assert.deepEqual(f.calls.at(-1),['close',{session_key:'fixture-key',generation:4}]);
    release({session_key:'fixture-key',sequence:1,seconds:15,state:'active'});
    await pending;
    await c.tick(true);c.close();
    assert.equal(c.state,'stopped');
    assert.equal(f.calls.filter(c=>c[0]==='close').length,1);
});

test('native page teardown and observable runtime abort use distinct close transports only once',async()=>{
    for (const [failed,unloading] of [[false,true],[true,false]]) {
        const f=fixture(),c=f.client;
        const original=c.request,closes=[];
        c.request=(kind,body,native)=>{
            if(kind==='close') closes.push([body,native]);
            return original(kind,body);
        };
        await c.arm();await c.tick(true);
        c.close(failed,unloading);c.close(failed,unloading);
        await c.tick(true);
        assert.equal(c.state,failed?'failed':'stopped');
        assert.deepEqual(closes,[[{session_key:'fixture-key',generation:4},unloading]]);
    }
});

test('EasyRPG readiness needs actual advancing renderer calls and canvas',()=>{
    const canvas={tagName:'CANVAS',isConnected:true};
    const sample={frame:null,changed:-Infinity};
    const runtime={initialized:true,aborted:false,frame:1};
    assert.equal(easyRpgReady(runtime,canvas,sample,0),false);
    runtime.frame++;
    assert.equal(easyRpgReady(runtime,canvas,sample,1000),true);
    assert.equal(easyRpgReady(runtime,canvas,sample,3001),false);
    runtime.frame++;
    assert.equal(easyRpgReady(runtime,canvas,sample,4000),true);
    runtime.aborted=true;
    assert.equal(easyRpgReady(runtime,canvas,sample,4001),false);
    runtime.aborted=false;
    assert.equal(easyRpgReady(runtime,{...canvas,tagName:'IMG'},sample,4002),false);
});

test('MV pulse is bound to the opaque frame and channel, with strict shape',()=>{
    const frame={contentWindow:{}};
    const signal=new MvPlaytimeSignal(frame,'fixture-channel');
    const valid={source:frame.contentWindow,origin:'null',data:{channel:'fixture-channel',type:'playtime-pulse',active:true}};
    for (const event of [{...valid,source:{}},{...valid,origin:'https://example.invalid'},
        {...valid,data:{...valid.data,channel:'foreign'}},{...valid,data:{...valid.data,active:1}},
        {...valid,data:{...valid.data,seconds:1000}}]) {
        assert.equal(signal.receive(event,1000,true),false);
    }
    assert.equal(signal.receive(valid,1000,false),false);
    assert.equal(signal.eligible(1000,true),false);
    assert.equal(signal.receive(valid,1000,true),true);
    assert.equal(signal.eligible(1000,false),false);
    assert.equal(signal.receive(valid,1100,true),false);
    assert.equal(signal.eligible(3500,true),true);
    assert.equal(signal.eligible(3501,true),false);
    signal.reset();
    assert.equal(signal.eligible(1000,true),false);
});

test('MV stop pulse takes effect immediately even within rate window',()=>{
    const frame={contentWindow:{}}, signal=new MvPlaytimeSignal(frame,'fixture');
    const event=active=>({source:frame.contentWindow,origin:'null',data:{channel:'fixture',type:'playtime-pulse',active}});
    assert.equal(signal.receive(event(true),1000,true),true);
    assert.equal(signal.receive(event(false),1001,true),true);
    assert.equal(signal.eligible(1001,true),false);
    assert.equal(signal.receive(event(true),1002,true),false);
    assert.equal(signal.receive(event(true),1501,true),true);
});
