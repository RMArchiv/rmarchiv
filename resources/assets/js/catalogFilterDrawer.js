// The same native form is always available, including without JavaScript.
// On initial mobile entry collapse only the outer disclosure. Tag search
// remains open for choosing results; resizing never hides focused controls.
function initialize() {
    const drawer = document.querySelector('[data-catalog-filter-drawer]');
    if (!drawer) return;
    const mobile = window.matchMedia('(max-width: 767.98px)');
    if (mobile.matches && !drawer.hasAttribute('data-catalog-keep-open')
        && !drawer.contains(document.activeElement)) {
        drawer.open = false;
    }
    mobile.addEventListener('change', event => {
        if (!event.matches) drawer.open = true;
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once:true });
else initialize();
