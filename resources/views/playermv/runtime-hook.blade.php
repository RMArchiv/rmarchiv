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
            if (typeof start === 'function') start.call(window);
            send({type:'initialized'});
        } catch (_) { fail(); }
    });
    window.addEventListener('load', () => send({type:'ready'}), {once:true});
})();
</script>
