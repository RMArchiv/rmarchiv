// Deliberate tab-local copies only. Never send or automatically restore drafts.
export const DRAFT_STORAGE_KEY = 'rmarchiv.forum-drafts.v1';
const MAX_DRAFTS = 10;
const MAX_SERIALIZED = 600000;
const validScope = scope => typeof scope === 'string' && /^[a-f0-9]{64}$/.test(scope);
const validKey = key => typeof key === 'string' && /^(reply|topic):[1-9][0-9]{0,9}$/.test(key)
    && Number(key.split(':')[1]) <= 4294967295;
const size = value => Array.from(value).length;

export function validDraft(key, value) {
    return validKey(key) && value !== null && typeof value === 'object'
        && typeof value.body === 'string' && typeof value.title === 'string'
        && size(value.body) <= 8000 && size(value.title) <= 255
        && (!key.startsWith('reply:') || value.title === '')
        && Boolean(value.body.trim() || value.title.trim());
}

/** The scope is a non-authenticating digest of the server-rendered login session.
 * A new or guest session drops the previous tab's saved copies. This is not
 * encryption, nor a security boundary against scripts or device users.
 */
export function readDrafts(storage, scope) {
    const raw = storage.getItem(DRAFT_STORAGE_KEY);
    if (!validScope(scope)) {
        if (raw !== null) storage.removeItem(DRAFT_STORAGE_KEY);
        return null;
    }
    const empty = { scope, drafts: {} };
    if (raw === null) return empty;
    let state;
    try {
        if (raw.length <= MAX_SERIALIZED) state = JSON.parse(raw);
    } catch { /* malformed storage must never enter an editor */ }
    if (!state || state.scope !== scope || !state.drafts
        || typeof state.drafts !== 'object' || Array.isArray(state.drafts)
        || Object.keys(state.drafts).length > MAX_DRAFTS
        || !Object.entries(state.drafts).every(([key, draft]) => validDraft(key, draft))) {
        storage.removeItem(DRAFT_STORAGE_KEY);
        return empty;
    }
    return { scope, drafts: state.drafts };
}

export function saveDraft(storage, scope, key, draft) {
    if (!validScope(scope) || !validDraft(key, draft)) return false;
    const state = readDrafts(storage, scope);
    if (!Object.hasOwn(state.drafts, key) && Object.keys(state.drafts).length >= MAX_DRAFTS) return false;
    state.drafts[key] = { title: draft.title, body: draft.body };
    const raw = JSON.stringify(state);
    if (raw.length > MAX_SERIALIZED) return false;
    storage.setItem(DRAFT_STORAGE_KEY, raw);
    return true;
}

export function deleteDraft(storage, scope, key) {
    if (!validScope(scope) || !validKey(key)) return;
    const state = readDrafts(storage, scope);
    delete state.drafts[key];
    if (Object.keys(state.drafts).length === 0) storage.removeItem(DRAFT_STORAGE_KEY);
    else storage.setItem(DRAFT_STORAGE_KEY, JSON.stringify(state));
}

export function clearDrafts(storage, scope) {
    if (!validScope(scope)) return;
    readDrafts(storage, scope);
    storage.removeItem(DRAFT_STORAGE_KEY);
}

export function initializeForumDrafts(root = document) {
    const scope = root.body?.dataset.forumDraftScope || '';
    const panel = root.querySelector('[data-forum-draft]');
    const manager = root.querySelector('[data-forum-draft-manager]');
    const section = panel || manager;
    const status = section?.querySelector('[data-draft-status]');
    const message = name => { if (status) status.textContent = section.dataset[name] || ''; };
    let storage;
    const disable = () => {
        if (!section || !validScope(scope)) return;
        section.hidden = false;
        for (const button of section.querySelectorAll('button')) button.disabled = true;
        message('draftUnavailable');
    };
    try {
        storage = window.sessionStorage;
        readDrafts(storage, scope);
    } catch { disable(); return; }
    if (!section || !validScope(scope)) return;
    section.hidden = false;

    // A cached document can represent a previous login. Never let its
    // controls read, restore or rewrite the current tab's draft envelope.
    window.addEventListener('pageshow', event => {
        if (event.persisted) section.hidden = true;
    });

    if (manager) {
        const button = manager.querySelector('[data-draft-clear-all]');
        button.disabled = Object.keys(readDrafts(storage, scope).drafts).length === 0;
        button.addEventListener('click', () => {
            if (section.hidden || !window.confirm(manager.dataset.draftConfirm)) return;
            try {
                clearDrafts(storage, scope);
                button.disabled = true;
                message('draftCleared');
            } catch { disable(); }
        });
        return;
    }

    const form = panel.closest('form');
    const textarea = form?.querySelector('textarea[data-rmarchiv-editor][name="msg"]');
    const title = form?.querySelector('[name="topic"]');
    const key = panel.dataset.forumDraft;
    const save = panel.querySelector('[data-draft-save]');
    const restore = panel.querySelector('[data-draft-restore]');
    const remove = panel.querySelector('[data-draft-delete]');
    if (!textarea || !validKey(key) || key.startsWith('topic:') !== Boolean(title)) {
        panel.hidden = true;
        return;
    }

    const editor = () => {
        if (textarea.dataset.editorInitialized !== 'ready') return null;
        const instance = window.rmarchivEditors?.[textarea.id];
        if (!instance) throw Error('Editor unavailable');
        return instance;
    };
    const current = () => ({ title: title?.value || '', body: editor()?.getData() ?? textarea.value });
    const getDraft = () => readDrafts(storage, scope).drafts[key];
    const refresh = () => {
        if (section.hidden) return false;
        try {
            const exists = Boolean(getDraft());
            const pending = textarea.dataset.editorInitialized === 'pending';
            save.disabled = pending;
            restore.disabled = pending || !exists;
            remove.disabled = !exists;
            return exists;
        } catch { disable(); return false; }
    };
    if (refresh()) message('draftAvailable');
    new MutationObserver(refresh).observe(textarea, { attributes: true, attributeFilter: ['data-editor-initialized'] });
    save.addEventListener('click', () => {
        if (panel.hidden || textarea.dataset.editorInitialized === 'pending') return;
        try {
            if (!saveDraft(storage, scope, key, current())) { message('draftLimit'); return; }
            refresh();
            message('draftSaved');
        } catch { disable(); }
    });
    restore.addEventListener('click', () => {
        if (panel.hidden || textarea.dataset.editorInitialized === 'pending') return;
        try {
            const draft = getDraft();
            if (!draft) { refresh(); return; }
            const before = current();
            if (before.title !== '' || before.body !== '') { message('draftNotEmpty'); return; }
            const instance = editor();
            if (instance) {
                instance.setData(draft.body);
                instance.updateSourceElement();
                instance.editing.view.focus();
            } else {
                textarea.value = draft.body;
                textarea.dispatchEvent(new Event('input', { bubbles: true }));
                textarea.focus();
                textarea.setSelectionRange(textarea.value.length, textarea.value.length);
            }
            if (title) {
                title.value = draft.title;
                title.dispatchEvent(new Event('input', { bubbles: true }));
            }
            message('draftRestored');
        } catch { disable(); }
    });
    remove.addEventListener('click', () => {
        if (panel.hidden) return;
        try {
            deleteDraft(storage, scope, key);
            refresh();
            message('draftDeleted');
        } catch { disable(); }
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initializeForumDrafts(), { once: true });
    } else initializeForumDrafts();
}
