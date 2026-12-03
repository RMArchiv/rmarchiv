// Native dialog supplies modal focus containment; links remain normal without JS.
function initializeGallery(gallery) {
    const dialog = gallery.querySelector('[data-gallery-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const links = Array.from(gallery.querySelectorAll('[data-gallery-open]'));
    let image = dialog.querySelector('[data-gallery-original]');
    const stage = dialog.querySelector('[data-gallery-stage]');
    const loading = dialog.querySelector('[data-gallery-loading]');
    const error = dialog.querySelector('[data-gallery-error]');
    const position = dialog.querySelector('[data-gallery-position]');
    const original = dialog.querySelector('[data-gallery-link]');
    const zoom = dialog.querySelector('[data-gallery-zoom]');
    const prev = dialog.querySelector('[data-gallery-prev]');
    const next = dialog.querySelector('[data-gallery-next]');
    let index = 0, trigger = null, generation = 0;
    function setZoom(enabled) {
        stage.classList.toggle('rm-gallery-native', enabled);
        zoom.setAttribute('aria-pressed', String(enabled));
        stage.scrollTop = stage.scrollLeft = 0;
    }
    function show(i) {
        index = (i + links.length) % links.length;
        const link = links[index];
        const request = ++generation;
        image.hidden = true;
        loading.hidden = false;
        error.hidden = true;
        zoom.disabled = true;
        setZoom(false);
        original.href = link.href;
        position.textContent = (index + 1) + ' / ' + links.length + ' · ' + link.dataset.galleryLabel;
        const pending = new Image();
        pending.onload = () => {
            if (request !== generation || !dialog.open) return;
            pending.dataset.galleryOriginal = '';
            pending.alt = link.dataset.galleryLabel;
            image.replaceWith(pending);
            image = pending;
            loading.hidden = true;
            zoom.disabled = false;
            position.textContent += ' · ' + pending.naturalWidth + ' × ' + pending.naturalHeight;
        };
        pending.onerror = () => {
            if (request !== generation || !dialog.open) return;
            loading.hidden = true;
            error.hidden = false;
        };
        pending.src = link.href;
    }
    prev.disabled = next.disabled = links.length < 2;
    gallery.addEventListener('slid.bs.carousel', event => {
        gallery.querySelectorAll('[data-bs-slide-to]').forEach(button => {
            const active = Number(button.dataset.bsSlideTo) === event.to;
            button.classList.toggle('active', active);
            if (active) button.setAttribute('aria-current','true');
            else button.removeAttribute('aria-current');
        });
    });
    gallery.querySelectorAll('[data-gallery-open], [data-gallery-trigger]').forEach(link => link.addEventListener('click', event => {
        const i = links.findIndex(item => item.dataset.gallerySlot === link.dataset.gallerySlot);
        if (i < 0) return;
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.defaultPrevented) return;
        try { dialog.showModal(); } catch { return; }
        event.preventDefault();
        trigger = link;
        show(i);
        dialog.querySelector('[data-gallery-close]').focus();
    }));
    prev.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    zoom.addEventListener('click', () => setZoom(zoom.getAttribute('aria-pressed') !== 'true'));
    dialog.querySelector('[data-gallery-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('keydown', event => {
        if (links.length < 2 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (event.target === stage && stage.classList.contains('rm-gallery-native')) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            event.stopPropagation();
            show(index + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    });
    dialog.addEventListener('close', () => {
        ++generation;
        image.removeAttribute('src');
        image.hidden = true;
        loading.hidden = error.hidden = true;
        setZoom(false);
        if (trigger && trigger.isConnected) trigger.focus();
        trigger = null;
    });
}
function initialize() {
    document.querySelectorAll('[data-game-gallery]').forEach(initializeGallery);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true});
else initialize();
