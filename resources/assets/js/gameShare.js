function initializeGameShare() {
    document.querySelectorAll('[data-game-share], [data-collection-share], [data-checksum-copy-panel]').forEach(panel => {
        const input = panel.querySelector('[data-share-url]');
        const button = panel.querySelector('[data-share-copy]');
        const status = panel.querySelector('[data-share-status]');
        if (!input || !button || !status || !navigator.clipboard?.writeText) return;
        button.hidden = false;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(input.value);
                status.textContent = panel.dataset.copySuccess;
            } catch {
                input.focus();
                input.select();
                status.textContent = panel.dataset.copyFailure;
            }
        });
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeGameShare, {once:true});
else initializeGameShare();
