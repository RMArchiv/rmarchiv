// Only use the already loaded bounded raster. Layout is chosen by the visitor,
// never inferred from filenames, dimensions or unverified engine metadata.
const layouts = Object.freeze({
    'single3': {columns:3, rows:4, characters:1, frames:3, sequence:[0,1,2,1]},
    'sheet8': {columns:12, rows:8, characters:8, frames:3, sequence:[0,1,2,1]},
    'single4': {columns:4, rows:4, characters:1, frames:4, sequence:[0,1,2,3]},
});
export function charsetFrame(width, height, layout, character, direction, step) {
    const spec = Object.hasOwn(layouts, layout) ? layouts[layout] : null;
    if (!spec || ![width,height,character,direction,step].every(Number.isInteger)
        || width < 1 || height < 1 || width > 480 || height > 480
        || width % spec.columns || height % spec.rows
        || character < 0 || character >= spec.characters || direction < 0 || direction > 3 || step < 0) return null;
    const w=width/spec.columns, h=height/spec.rows;
    const frame=spec.sequence[step%spec.sequence.length];
    return {x:((character%4)*spec.frames+frame)*w,y:(Math.floor(character/4)*4+direction)*h,w,h};
}
export function initializeCharset(root) {
    const image=root.querySelector('[data-resource-preview]');
    const controls=root.querySelector('[data-charset-controls]');
    const layout=root.querySelector('[data-charset-layout]');
    const character=root.querySelector('[data-charset-character]');
    const direction=root.querySelector('[data-charset-direction]');
    const canvas=root.querySelector('[data-charset-frame]');
    const play=root.querySelector('[data-charset-play]');
    const pause=root.querySelector('[data-charset-pause]');
    const next=root.querySelector('[data-charset-next]');
    const status=root.querySelector('[data-charset-status]');
    const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
    const context=canvas.getContext('2d');
    if (!context) return;
    let timer=null, step=0;
    function frame() {
        return image.complete ? charsetFrame(image.naturalWidth,image.naturalHeight,layout.value,Number(character.value),Number(direction.value),step) : null;
    }
    function stop() {
        if (timer!==null) window.clearInterval(timer);
        timer=null;
        pause.disabled=true;
        play.disabled=!frame() || reduced.matches || document.hidden;
    }
    function render() {
        const f=frame();
        canvas.hidden=!f;
        next.disabled=!f;
        if (!f) {
            stop();
            status.textContent=layout.value ? status.dataset.invalid : status.dataset.choose;
            return false;
        }
        canvas.width=f.w; canvas.height=f.h;
        context.imageSmoothingEnabled=false;
        context.clearRect(0,0,f.w,f.h);
        context.drawImage(image,f.x,f.y,f.w,f.h,0,0,f.w,f.h);
        status.textContent=reduced.matches ? status.dataset.reduced : '';
        return true;
    }
    function reset() {
        stop();
        step=0;
        const multiple=layout.value==='sheet8';
        character.disabled=!multiple;
        if (!multiple) character.value='0';
        render();
        stop();
    }
    for (const select of [layout,character,direction]) select.addEventListener('change',reset);
    image.addEventListener('load',reset);
    image.addEventListener('error',reset);
    next.addEventListener('click',()=>{stop();step++;render();});
    play.addEventListener('click',()=>{
        if (timer!==null || reduced.matches || document.hidden || !frame()) return;
        play.disabled=true;pause.disabled=false;
        timer=window.setInterval(()=>{step++;if(!render())stop();},250);
    });
    pause.addEventListener('click',stop);
    reduced.addEventListener('change',()=>{stop();render();});
    document.addEventListener('visibilitychange',stop);
    window.addEventListener('pagehide',stop);
    controls.hidden=false;
    reset();
}
function initialize() {
    document.querySelectorAll('[data-charset-preview]').forEach(initializeCharset);
}
if (typeof document !== 'undefined') {
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',initialize,{once:true});
    else initialize();
}
