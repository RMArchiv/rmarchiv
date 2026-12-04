import {PlaytimeClient, easyRpgReady} from './playtimeClient';

function setup() {
    const panel = document.querySelector('[data-easyrpg-playtime]');
    if (!panel || !window.crypto?.randomUUID || !window.AbortController) return;
    const button = panel.querySelector('button');
    const status = panel.querySelector('[role=status]');
    const viewport = document.getElementById('viewport');
    const sample = {frame:null,changed:-Infinity};
    const clock = () => performance.now();
    let lastInput = -Infinity;
    let lastPoll = clock();
    const visible = () => !document.hidden && document.hasFocus() && navigator.onLine;
    const runtimeReady = now => easyRpgReady({
        initialized: window.runtimeInitialized === true && window.Module?.calledRun === true,
        aborted: window.ABORT === true || window.runtimeExited === true,
        loop: window.Browser?.mainLoop
    }, document.getElementById('canvas'), sample, now);

    const client = new PlaytimeClient({
        gameId:Number(panel.dataset.gameId),fileId:Number(panel.dataset.fileId),
        uuid:()=>crypto.randomUUID(),clock,
        request:async (kind, body) => {
            const url = new URL(panel.dataset[kind+'Url'],location.origin);
            if (url.origin !== location.origin) throw new Error('origin');
            const controller = new AbortController();
            const timeout = setTimeout(()=>controller.abort(),5000);
            try {
                const response = await fetch(url,{
                    method:body ? 'POST' : 'GET',credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':panel.dataset.csrf},
                    body:body ? JSON.stringify(body) : undefined,signal:controller.signal,
                    keepalive:kind==='event' && body.event==='end'
                });
                if (!response.ok) throw new Error('request');
                return (await response.json()).data;
            } finally {clearTimeout(timeout);}
        },
        changed:state=>{
            status.textContent=panel.dataset[state+'Label'];
            button.textContent=panel.dataset[['off','stopped','failed'].includes(state)?'enableLabel':'disableLabel'];
            button.disabled=state==='arming';
        }
    });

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
        if (now-lastPoll>20000 && ['waiting','active','paused'].includes(client.state)) client.fail();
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
    window.addEventListener('pagehide',()=>{lastInput=-Infinity;void client.stop();});
    window.addEventListener('error',()=>{if (['arming','waiting','active','paused'].includes(client.state)) client.fail();});
    window.addEventListener('unhandledrejection',()=>{if (['arming','waiting','active','paused'].includes(client.state)) client.fail();});
    viewport.addEventListener('webglcontextlost',()=>client.fail(),true);
    setInterval(poll,1000);
    panel.hidden=false;
}
if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',setup,{once:true});
else setup();
