// No third-party document is created before an explicit activation.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-embed-load], [data-embed-unload]');
    if (!button) return;
    const container = button.closest('[data-external-embed]');
    if (!container) return;
    const target = container.querySelector('[data-embed-target]');
    const placeholder = container.querySelector('[data-embed-placeholder]');
    const load = container.querySelector('[data-embed-load]');
    const unload = container.querySelector('[data-embed-unload]');
    if (button === unload) {
        target.replaceChildren();
        target.classList.remove('ratio', 'ratio-16x9');
        unload.hidden = true;
        placeholder.hidden = false;
        load.focus();
        return;
    }
    if (target.firstChild) return;

    const src = container.dataset.src;
    const provider = container.dataset.provider;
    const youtube = provider === 'YouTube' && /^https:\/\/www\.youtube-nocookie\.com\/embed\/[A-Za-z0-9_-]{11}$/.test(src);
    const discord = provider === 'Discord' && src === 'https://discord.com/widget?id=269382903450959872&theme=dark';
    if (!youtube && !discord) return;

    const frame = document.createElement('iframe');
    frame.title = provider;
    frame.referrerPolicy = 'no-referrer';
    frame.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox');
    frame.className = 'w-100 border-0';
    if (youtube) {
        frame.setAttribute('allow', 'encrypted-media; picture-in-picture; fullscreen');
        frame.allowFullscreen = true;
        target.classList.add('ratio', 'ratio-16x9');
    } else {
        frame.height = '500';
    }
    frame.src = src;
    target.append(frame);
    placeholder.hidden = true;
    unload.hidden = false;
    unload.focus();
});
