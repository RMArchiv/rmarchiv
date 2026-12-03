// Browser-local named catalog filters, never a permission or a stored result set.
const KEY = 'rmarchiv.catalog.presets.v1';
const MAX = 12;
const allowed = new Set(['maker','language','tag','file_type','year_from','year_to','min_rating',
    'file_available','genre','include_subtags','tag_mode','letter','view']);
const routePattern = /^\/games\/index\/(title|developer\.name|release_date|created_at|voteup|votedown|avg|views|comments)\/(asc|desc)$/;
function validPath(path) {
    if (typeof path !== 'string' || path.length > 1800 || !path.startsWith('/games/index/')) return false;
    try {
        const url = new URL(path, location.origin);
        return url.origin === location.origin && !url.hash && !url.username && !url.password
            && routePattern.test(url.pathname)
            && Array.from(url.searchParams.keys()).every(key => allowed.has(key) || /^tags\[[0-9]\]$/.test(key));
    } catch (_) { return false; }
}
const validName = name => typeof name === 'string' && name.trim() === name && name.length >= 1
    && name.length <= 60 && !/[\x00-\x1f\x7f]/.test(name);
function read() {
    const raw = localStorage.getItem(KEY);
    if (raw === null) return [];
    if (raw.length > 48000) throw new Error('Invalid preset storage');
    const data = JSON.parse(raw);
    if (!Array.isArray(data) || data.length > MAX || data.some(item => !item || !validName(item.name) || !validPath(item.path))
        || new Set(data.map(item => item.name)).size !== data.length) throw new Error('Invalid preset storage');
    return data.map(({name,path}) => ({name,path}));
}
function initialize() {
    const root = document.querySelector('[data-catalog-presets]');
    if (!root || !validPath(root.dataset.currentPath)) return;
    const controls = root.querySelector('[data-preset-controls]');
    const fallback = root.querySelector('[data-preset-fallback]');
    const form = root.querySelector('[data-preset-form]');
    const input = root.querySelector('#catalog-preset-name');
    const list = root.querySelector('[data-preset-list]');
    const empty = root.querySelector('[data-preset-empty]');
    const status = root.querySelector('[data-preset-status]');
    const announce = key => { status.textContent = root.dataset[key]; };
    function render(items) {
        list.replaceChildren();
        empty.textContent = items.length ? '' : root.dataset.empty;
        items.forEach(item => {
            const row = document.createElement('li');
            row.className = 'list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2';
            const link = document.createElement('a');
            link.href = item.path;
            link.textContent = item.name;
            link.className = 'text-break';
            link.dataset.presetLink = '';
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            summary.className = 'btn btn-sm btn-secondary';
            summary.textContent = root.dataset.remove;
            summary.setAttribute('aria-label', root.dataset.remove + ': ' + item.name);
            const confirm = document.createElement('button');
            confirm.type = 'button';
            confirm.className = 'btn btn-sm btn-danger mt-2';
            confirm.textContent = root.dataset.confirm;
            confirm.dataset.presetDelete = '';
            confirm.setAttribute('aria-label', root.dataset.confirm + ': ' + item.name);
            confirm.addEventListener('click', () => {
                try {
                    const remaining = read().filter(entry => entry.name !== item.name || entry.path !== item.path);
                    localStorage.setItem(KEY, JSON.stringify(remaining));
                    render(remaining);
                    input.focus();
                    announce('removed');
                } catch (_) { announce('error'); }
            });
            details.append(summary,confirm);
            row.append(link,details);
            list.append(row);
        });
    }
    function refresh() {
        try {
            render(read());
            fallback.hidden = true;
            controls.hidden = false;
        } catch (_) {
            controls.hidden = true;
            fallback.hidden = false;
        }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        const name = input.value.trim();
        if (!validName(name)) { announce('invalid'); return; }
        try {
            const items = read();
            if (items.some(item => item.name === name)) { announce('duplicate'); return; }
            if (items.length >= MAX) { announce('limit'); return; }
            items.push({name,path:root.dataset.currentPath});
            localStorage.setItem(KEY, JSON.stringify(items));
            render(items);
            input.value = '';
            input.focus();
            announce('saved');
        } catch (_) { announce('error'); }
    });
    refresh();
    window.addEventListener('storage', event => { if (event.key === KEY || event.key === null) refresh(); });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, { once:true });
else initialize();
