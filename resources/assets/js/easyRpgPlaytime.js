import {easyRpgReady} from './playtimeClient';
import {panelClient} from './playerPlaytimePanel';

function setup() {
    const panel = document.querySelector('[data-easyrpg-playtime]');
    if (!panel || !window.crypto?.randomUUID || !window.AbortController) return;
    const button = panel.querySelector('button');
    const viewport = document.getElementById('viewport');
    const sample = {frame:null,changed:-Infinity};
    const clock = () => performance.now();
    let lastInput = -Infinity;
    let lastPoll = clock();
    const visible = () => !document.hidden && document.hasFocus() && navigator.onLine;
    const runtimeReady = now => easyRpgReady({
        initialized: window.runtimeInitialized === true && window.Module?.calledRun === true,
        aborted: window.ABORT === true || window.runtimeExited === true,
        frame: typeof window.rmEasyRpgRenderFrame==='function' ? window.rmEasyRpgRenderFrame() : null
    }, document.getElementById('canvas'), sample, now);

    if (!panel.dataset.launchToken) return;
    const client = panelClient(panel,clock,{'X-RM-Playtime-Launch':panel.dataset.launchToken});

    button.addEventListener('click',event=>{
        if (!event.isTrusted) return;
        if (['off','stopped','failed'].includes(client.state)) {
            lastInput=-Infinity;
            void client.arm();
        } else void client.stop();
    });
    function input(event) {
        if (!event.isTrusted || !visible() || !viewport.contains(event.target) || !runtimeReady(clock())) return;
        lastInput=clock();
    }
    for (const type of ['pointerdown','touchstart','keydown']) viewport.addEventListener(type,input,{capture:true,passive:true});
    function poll() {
        const now=clock();
        if (now-lastPoll>20000 && ['waiting','active','paused'].includes(client.state)) client.close(true);
        if (window.ABORT===true || window.runtimeExited===true || document.getElementById('canvas')?.tagName!=='CANVAS') client.close(true);
        lastPoll=now;
        const ready=runtimeReady(now);
        if (!visible() || !ready) lastInput=-Infinity;
        if (visible() && ready && ['waiting','active','paused'].includes(client.state)) {
            try {
                if (Array.from(navigator.getGamepads?.() || []).some(p=>p && (p.buttons.some(b=>b.pressed) || p.axes.some(a=>Math.abs(a)>0.25)))) lastInput=now;
            } catch (_) { /* Unsupported gamepad API is not activity. */ }
        }
        void client.tick(visible() && ready && now-lastInput<30000);
    }
    function pause() {lastInput=-Infinity;void client.tick(false);}
    document.addEventListener('visibilitychange',pause);
    window.addEventListener('blur',pause);
    window.addEventListener('offline',()=>{if (['arming','waiting','active','paused'].includes(client.state)) client.fail();});
    function teardown() {lastInput=-Infinity;client.close(false,true);}
    window.addEventListener('pagehide',teardown);
    // Chromium can run beforeunload without pagehide on tab disposal. Idempotent.
    window.addEventListener('beforeunload',teardown);
    window.addEventListener('error',()=>client.close(true));
    window.addEventListener('unhandledrejection',()=>client.close(true));
    viewport.addEventListener('webglcontextlost',()=>client.close(true),true);
    setInterval(poll,1000);
    panel.hidden=false;
}
if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',setup,{once:true});
else setup();
