// Local plain-text composition only. No network, storage or public URL.
export function yearShareText({heading,period,limits,fields}, selected) {
    const lines=['added','saves','games','time']
        .filter(key=>selected.has(key) && typeof fields[key]==='string')
        .map(key=>fields[key]);
    return lines.length ? [heading,period,'',...lines,'',limits].join('\n') : '';
}

function initializeYearShare() {
    document.querySelectorAll('[data-year-share]').forEach(panel=>{
        const boxes=Array.from(panel.querySelectorAll('[data-year-share-field]'));
        const preview=panel.querySelector('[data-year-share-preview]');
        const copy=panel.querySelector('[data-year-share-copy]');
        const status=panel.querySelector('[data-year-share-status]');
        if (!boxes.length || !preview || !copy || !status) return;
        const fields=Object.fromEntries(boxes.map(box=>[box.dataset.yearShareField,box.dataset.shareLine]));
        const render=()=>{
            preview.value=yearShareText({heading:panel.dataset.heading,period:panel.dataset.period,limits:panel.dataset.limits,fields},
                new Set(boxes.filter(box=>box.checked).map(box=>box.dataset.yearShareField)));
            copy.disabled=!preview.value;
            status.textContent='';
        };
        function reset() {
            boxes.forEach(box=>{box.checked=false;});
            render();
        }
        boxes.forEach(box=>box.addEventListener('change',render));
        copy.addEventListener('click',async ()=>{
            const value=preview.value;
            if (!value) return;
            try {
                await navigator.clipboard.writeText(value);
                if (preview.value===value) status.textContent=panel.dataset.copySuccess;
            } catch {
                if (preview.value===value) {
                    preview.focus();
                    preview.select();
                    status.textContent=panel.dataset.copyFailure;
                }
            }
        });
        // Do not preserve selection through history restoration.
        window.addEventListener('pageshow',event=>{if(event.persisted) reset();});
        reset();
        panel.hidden=false;
    });
}
if (typeof document!=='undefined') {
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',initializeYearShare,{once:true});
    else initializeYearShare();
}
