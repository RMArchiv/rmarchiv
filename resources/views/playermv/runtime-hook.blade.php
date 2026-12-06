<script>
(() => {
    'use strict';
    const channel = @json($bridge);
    const parentOrigin = @json($parentOrigin);
    if (window.parent === window) return;
    const send = data => window.parent.postMessage({channel, ...data}, parentOrigin);
    const start = window.onload;
    window.onload = null;
    const memory = new Map();
    const backups = new Map();
    let sequence = 0;
    let initialized = false;
    function fail() {
        const node = document.createElement('p');
        node.textContent = 'Player initialization failed. Reload the player or report a compatibility issue.';
        document.body.appendChild(node);
        send({type:'init-failed'});
    }
    window.addEventListener('message', event => {
        if (event.source !== window.parent || event.origin !== parentOrigin
            || !event.data || event.data.channel !== channel) return;
        if (event.data.type === 'failed') { fail(); return; }
        if (event.data.type !== 'loaded' || initialized) return;
        initialized = true;
        try {
            if (typeof StorageManager === 'undefined' || typeof DataManager === 'undefined' || typeof LZString === 'undefined') throw new Error('engine');
            const globalInfo = [];
            for (const [slot, raw] of Object.entries(event.data.saves)) {
                if (!/^[1-9][0-9]?$/.test(slot)) continue;
                const save = JSON.parse(raw);
                if (typeof save.global !== 'string' || typeof save.save !== 'string') throw new Error('save format');
                const json = LZString.decompressFromBase64(save.save);
                if (typeof json !== 'string') throw new Error('save data');
                memory.set(Number(slot), json);
                globalInfo[Number(slot)] = JSON.parse(save.global);
            }
            StorageManager.saveToWebStorage = function(slot, json) {
                memory.set(Number(slot), json);
                if (Number(slot) >= 1 && Number(slot) <= 99) {
                    const data = JSON.stringify({global: JSON.stringify(DataManager.makeSavefileInfo()), save: LZString.compressToBase64(json)});
                    send({type:'save', slot:Number(slot), id:++sequence, data});
                }
            };
            StorageManager.loadFromWebStorage = slot => memory.get(Number(slot)) ?? null;
            StorageManager.webStorageExists = slot => memory.has(Number(slot));
            StorageManager.removeWebStorage = slot => memory.delete(Number(slot));
            StorageManager.isLocalMode = () => false;
            StorageManager.backup = slot => { if (memory.has(Number(slot))) backups.set(Number(slot), memory.get(Number(slot))); };
            StorageManager.backupExists = slot => backups.has(Number(slot));
            StorageManager.restoreBackup = slot => { if (backups.has(Number(slot))) { memory.set(Number(slot), backups.get(Number(slot))); backups.delete(Number(slot)); } };
            StorageManager.cleanBackup = slot => backups.delete(Number(slot));
            DataManager.saveGlobalInfo(globalInfo);
            // An opaque-origin sandbox makes even the archive's HTTPS images cross-origin.
            // MV Bitmap/Graphics use new Image() and read back pixels from their canvases.
            // Set anonymous CORS before assigning src; the existing read-only runtime
            // responses already permit it without credentials. Never relax CSP or sandbox.
            window.Image = new Proxy(window.Image, {
                construct(target, args, newTarget) {
                    const image = Reflect.construct(target, args, newTarget);
                    image.crossOrigin = 'anonymous';
                    return image;
                }
            });
            if (typeof start === 'function') start.call(window);
            send({type:'initialized'});
            @if($playtimeTracking ?? false)
            // Hints only: this hook shares an untrusted realm with the archived game.
            // No website credentials, API paths, key values or activity timestamps are sent.
            let lastInput = -Infinity, lastFrame = null, lastFrameChange = -Infinity;
            let terminal = false;
            const running = () => {
                const manager = window.SceneManager;
                const scene = manager?._scene;
                const graphics = window.Graphics;
                // Official MV CoreScripts expose readiness on SceneManager, not Scene_Base.
                return !!scene && !!manager.isCurrentSceneStarted?.() && !!scene.isActive?.() && !!graphics?._canvas
                    && graphics._canvas.isConnected && Number.isFinite(graphics.frameCount);
            };
            for (const type of ['pointerdown','touchstart','keydown']) {
                window.addEventListener(type, event => {
                    if (!terminal && event.isTrusted && !document.hidden && document.hasFocus() && running()) lastInput=performance.now();
                }, {capture:true,passive:true});
            }
            const reset = () => {lastInput=-Infinity; if (!terminal) send({type:'playtime-pulse',active:false});};
            // An observable runtime fault is terminal, not a credit-bearing pause.
            // The sandbox can signal failure only for its own launch.
            const terminate = () => {
                if (terminal) return;
                terminal=true;
                lastInput=-Infinity;
                send({type:'runtime-failed'});
            };
            window.addEventListener('blur',reset);
            document.addEventListener('visibilitychange',reset);
            window.addEventListener('pagehide',reset);
            window.addEventListener('error',terminate);
            window.addEventListener('unhandledrejection',terminate);
            document.addEventListener('webglcontextlost',terminate,true);
            setInterval(() => {
                if (terminal) return;
                const now=performance.now();
                let active=false;
                try {
                    if (!document.hidden && document.hasFocus() && running()) {
                        const frame=Graphics.frameCount;
                        if (lastFrame!==null && frame!==lastFrame) lastFrameChange=now;
                        lastFrame=frame;
                        try {
                            if (Array.from(navigator.getGamepads?.() || []).some(p=>p && (p.buttons.some(b=>b.pressed) || p.axes.some(a=>Math.abs(a)>0.25)))) lastInput=now;
                        } catch (_) {}
                        active=now-lastFrameChange<=2000 && now-lastInput<30000;
                    } else {lastInput=-Infinity;lastFrame=null;lastFrameChange=-Infinity;}
                } catch (_) {lastInput=-Infinity;lastFrame=null;lastFrameChange=-Infinity;}
                send({type:'playtime-pulse',active});
            },1000);
            @endif
        } catch (_) { fail(); }
    });
    window.addEventListener('load', () => send({type:'ready'}), {once:true});
})();
</script>
