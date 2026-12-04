import {test} from 'node:test';
import assert from 'node:assert/strict';
import {PlaytimeClient,easyRpgReady} from '../../resources/assets/js/playtimeClient.js';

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

test('EasyRPG readiness needs actual advancing frame counter and canvas',()=>{
    const canvas={tagName:'CANVAS',isConnected:true};
    const sample={frame:null,changed:-Infinity};
    const runtime={initialized:true,aborted:false,loop:{scheduler:()=>{},currentFrameNumber:0}};
    assert.equal(easyRpgReady(runtime,canvas,sample,0),false);
    runtime.loop.currentFrameNumber++;
    assert.equal(easyRpgReady(runtime,canvas,sample,1000),true);
    assert.equal(easyRpgReady(runtime,canvas,sample,3001),false);
    runtime.loop.currentFrameNumber++;
    assert.equal(easyRpgReady(runtime,canvas,sample,4000),true);
    runtime.aborted=true;
    assert.equal(easyRpgReady(runtime,canvas,sample,4001),false);
    runtime.aborted=false;
    assert.equal(easyRpgReady(runtime,{...canvas,tagName:'IMG'},sample,4002),false);
});
