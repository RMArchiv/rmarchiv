// A visual preference only. No account data, cookies, or network requests.
const KEY = 'rmarchiv.theme.v1';
// The approved editorial look is the default. Keep explicit Classic choices.
const DEFAULT = 'modern';
const valid = value => value === 'classic' || value === 'modern' ? value : DEFAULT;
let theme = DEFAULT;
try { theme = valid(window.localStorage.getItem(KEY)); } catch (_) { /* default fallback */ }

function apply(value) {
    theme = valid(value);
    document.documentElement.dataset.rmTheme = theme;
    document.querySelectorAll('[data-rm-theme-select]').forEach(select => { select.value = theme; });
}
apply(theme);

function initialize() {
    document.querySelectorAll('[data-rm-theme-control]').forEach(control => {
        const select = control.querySelector('[data-rm-theme-select]');
        const note = control.querySelector('[data-rm-theme-note]');
        if (!select) return;
        select.value = theme;
        control.hidden = false;
        select.addEventListener('change', () => {
            apply(select.value);
            let persisted = true;
            try { window.localStorage.setItem(KEY, theme); } catch (_) { persisted = false; }
            document.querySelectorAll('[data-rm-theme-note]').forEach(message => { message.hidden = persisted; });
        });
        if (note) note.hidden = true;
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once: true });
else initialize();
window.addEventListener('storage', event => {
    if (event.key === KEY || event.key === null) apply(event.newValue);
});
