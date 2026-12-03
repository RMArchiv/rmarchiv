// Explicit opt-in; no network, account ID, results, timestamps or typed suggestions stored.
const KEY = 'rmarchiv.search-history.v1';
const CATEGORIES = ['games', 'developers', 'resources', 'forum'];
const LIMIT = 10;
const normalize = (term, category) => {
    if (typeof term !== 'string' || !CATEGORIES.includes(category) ||
        /[\x00-\x1f\x7f]/.test(term)) return null;
    term = term.trim();
    if (!term || [...term].length > 255) return null;
    return {term, category};
};
const same = (a,b) => a.term === b.term && a.category === b.category;
function read() {
    const raw = localStorage.getItem(KEY);
    if (raw === null) return {enabled:false,items:[]};
    if (raw.length > 20000) throw Error('Invalid storage');
    const data = JSON.parse(raw);
    if (data?.enabled !== true || !Array.isArray(data.items)) throw Error('Invalid storage');
    const items = [];
    for (const value of data.items) {
        const item = normalize(value?.term, value?.category);
        if (item && !items.some(old=>same(old,item))) items.push(item);
        if (items.length >= LIMIT) break;
    }
    return {enabled:true,items};
}
function write(items) { localStorage.setItem(KEY, JSON.stringify({enabled:true,items})); }

function initialize() {
    const forms = [...document.querySelectorAll('[data-rm-global-search], [data-rm-page-search]')];
    const panel = document.querySelector('[data-rm-search-history]');
    const pageForm = document.querySelector('[data-rm-page-search]');
    forms.forEach(form => form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        try {
            const state = read();
            if (!state.enabled) return;
            const item = normalize(form.querySelector('[name=term]')?.value,
                form.querySelector('[name=category]')?.value ?? 'games');
            if (item) write([item,...state.items.filter(old=>!same(old,item))].slice(0,LIMIT));
        } catch (_) { /* A storage failure must never block the actual search. */ }
    }));
    if (!panel || !pageForm) return;
    const enabled = panel.querySelector('#rm-history-enable');
    const content = panel.querySelector('[data-rm-history-content]');
    const list = panel.querySelector('[data-rm-history-list]');
    const empty = panel.querySelector('[data-rm-history-empty]');
    const clear = panel.querySelector('[data-rm-history-clear]');
    const status = panel.querySelector('[data-rm-history-status]');
    const fail = () => {
        enabled.checked = false;
        content.hidden = true;
        list.replaceChildren();
        status.textContent = panel.dataset.unavailable;
    };
    const render = () => {
        const state = read();
        enabled.checked = state.enabled;
        content.hidden = !state.enabled;
        list.replaceChildren();
        empty.hidden = state.items.length !== 0;
        clear.disabled = state.items.length === 0;
        if (!state.enabled) return;
        state.items.forEach((item,index) => {
            const row = document.createElement('li');
            row.className = 'd-flex flex-wrap gap-2 align-items-start';
            const open = document.createElement('button');
            open.type = 'button';
            open.className = 'btn btn-secondary flex-grow-1 text-start text-break';
            open.dataset.historyReplay = '';
            open.textContent = item.term + ' · ' + pageForm.dataset['label'+item.category];
            open.addEventListener('click', () => {
                pageForm.querySelector('[name=term]').value = item.term;
                pageForm.querySelector('[name=category]').value = item.category;
                pageForm.requestSubmit();
            });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-secondary';
            remove.dataset.historyRemove = '';
            remove.textContent = panel.dataset.remove;
            remove.setAttribute('aria-label',panel.dataset.remove+': '+item.term+' · '+pageForm.dataset['label'+item.category]);
            remove.addEventListener('click', () => {
                try {
                    const current = read();
                    if (!current.enabled) { render(); enabled.focus(); return; }
                    write(current.items.filter(old=>!same(old,item)));
                    render();
                    status.textContent = panel.dataset.removed;
                    const remaining = list.querySelectorAll('[data-history-remove]');
                    (remaining[Math.min(index,remaining.length-1)] ?? enabled).focus();
                } catch (_) { fail(); enabled.focus(); }
            });
            row.append(open,remove);
            list.append(row);
        });
    };
    enabled.addEventListener('change', () => {
        try {
            if (enabled.checked) {
                // A fresh opt-in also resets corrupt or obsolete stored data.
                write([]);
                status.textContent = '';
            } else {
                localStorage.removeItem(KEY);
                status.textContent = panel.dataset.cleared;
            }
            render();
        } catch (_) { fail(); }
    });
    clear.addEventListener('click', () => {
        try {
            if (read().enabled) write([]);
            render();
            status.textContent = panel.dataset.cleared;
            enabled.focus();
        } catch (_) { fail(); enabled.focus(); }
    });
    window.addEventListener('storage', event => {
        if (event.key !== KEY && event.key !== null) return;
        try { render(); status.textContent = ''; } catch (_) { fail(); }
    });
    window.addEventListener('pageshow', () => {
        try { render(); } catch (_) { fail(); }
    });
    panel.hidden = false;
    try { render(); } catch (_) { fail(); }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true});
else initialize();
