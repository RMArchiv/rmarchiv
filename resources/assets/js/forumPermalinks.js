// Old external links contain only #c123. The server cannot see the fragment.
export function legacyPostId(hash) {
    const match = /^#c([1-9][0-9]{0,9})$/.exec(hash);
    return match && Number(match[1]) <= 4294967295 ? match[1] : null;
}

export function legacyPostNavigation(currentUrl, threadBase, hasPost) {
    const current = new URL(currentUrl);
    const id = legacyPostId(current.hash);
    if (!id || hasPost) return null;
    const target = new URL(threadBase, current);
    if (target.origin !== current.origin || target.pathname !== current.pathname
        || !/^\/board\/thread\/[1-9][0-9]*$/.test(target.pathname)) return null;
    target.search = '';
    target.hash = '';
    target.searchParams.set('post', id);
    // A previous resolution of this ID must not trigger another automatic hop.
    const retry = current.searchParams.get('resolved_post') === id;
    target.searchParams.set('legacy_fragment', '1');
    return { href: target.href, retry };
}

export function initializeForumPermalinks(root = document, win = window) {
    const thread = root.querySelector('[data-forum-legacy-base]');
    const fallback = thread?.querySelector('[data-forum-legacy-fallback]');
    const retry = fallback?.querySelector('[data-forum-legacy-retry]');
    if (!thread || !fallback || !retry) return;
    const resolve = () => {
        fallback.hidden = true;
        retry.removeAttribute('href');
        const id = legacyPostId(win.location.hash);
        const post = id && root.getElementById('c' + id);
        const navigation = legacyPostNavigation(win.location.href,
            thread.dataset.forumLegacyBase, Boolean(post && thread.contains(post)));
        if (!navigation) return;
        // The resolver validates the post against this thread. Never use a
        // user-supplied destination or automatically submit any form.
        if (!navigation.retry) {
            win.location.replace(navigation.href);
            return;
        }
        retry.href = navigation.href;
        fallback.hidden = false;
    };
    resolve();
    win.addEventListener('hashchange', resolve);
    win.addEventListener('pageshow', event => { if (event.persisted) resolve(); });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initializeForumPermalinks(), { once: true });
    } else {
        initializeForumPermalinks();
    }
}
