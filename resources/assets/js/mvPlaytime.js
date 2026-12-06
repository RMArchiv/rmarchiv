import {panelClient} from './playerPlaytimePanel';
import {MvPlaytimeSignal} from './mvPlaytimeSignal';

function setup() {
    const panel=document.querySelector('[data-mv-playtime]');
    const frame=document.getElementById('mv-frame');
    if (!panel || !frame || !window.crypto?.randomUUID || !window.AbortController) return;
    const clock=()=>performance.now();
    const signal=new MvPlaytimeSignal(frame,panel.dataset.channel);
    const client=panelClient(panel,clock,{'X-MV-Ticket':panel.dataset.ticket,'X-MV-Bridge':panel.dataset.channel});
    const button=panel.querySelector('button');
    let lastPoll=clock();
    const available=()=>frame.dataset.runtimeState==='initialized' && clock()-lastPoll<=20000;
    const focused=()=>available() && !document.hidden && document.hasFocus()
        && document.activeElement===frame && navigator.onLine;
    const armed=()=>['waiting','active','paused'].includes(client.state);
    button.addEventListener('click',event=>{
        if (!event.isTrusted) return;
        signal.reset();
        if (['off','stopped','failed'].includes(client.state)) {
            if (available()) void client.arm();
        } else void client.stop();
    });
    window.addEventListener('message',event=>{
        if (!armed()) return;
        const now=clock();
        if (signal.receive(event,now,focused()) && !signal.active) void client.tick(false);
    });
    function pause() {signal.reset();void client.tick(false);}
    function fail() {
        signal.reset();
        if (['arming','waiting','active','paused'].includes(client.state)) client.close(true);
    }
    function poll() {
        const now=clock();
        if (now-lastPoll>20000 || frame.dataset.runtimeState==='failed') fail();
        lastPoll=now;
        const focus=focused();
        if (!focus) signal.reset();
        void client.tick(signal.eligible(now,focus));
        if (['off','stopped','failed'].includes(client.state)) button.disabled=!available();
    }
    frame.addEventListener('rm-mv-runtime-failed',fail);
    document.addEventListener('visibilitychange',pause);
    window.addEventListener('blur',pause);
    window.addEventListener('offline',fail);
    function teardown() {signal.reset();client.close(false,true);}
    window.addEventListener('pagehide',teardown);
    window.addEventListener('beforeunload',teardown);
    // A replacement document must not inherit tracking consent.
    frame.addEventListener('load',()=>{
        if (frame.dataset.runtimeState==='failed') fail();
        else pause();
    });
    setInterval(poll,1000);
    button.disabled=!available();
    panel.hidden=false;
}
if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',setup,{once:true});
else setup();
