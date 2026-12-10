import test from 'node:test';
import assert from 'node:assert/strict';
import { legacyPostId, legacyPostNavigation } from '../../resources/assets/js/forumPermalinks.js';

const base = '/board/thread/42';
const origin = 'https://example.invalid';
const nav = (suffix, exists = false, route = base) => legacyPostNavigation(origin + base + suffix, route, exists);

test('only canonical historical post fragments within the unsigned ID range', () => {
    assert.equal(legacyPostId('#c1'), '1');
    assert.equal(legacyPostId('#c4294967295'), '4294967295');
    for (const hash of ['', '#thread-reply', '#c0', '#c01', '#c-1', '#c4294967296', '#c123x', '#c%31', '#c123?x=1', '#C1']) {
        assert.equal(legacyPostId(hash), null);
    }
});

test('missing anchors resolve only within the current thread and existing anchors stay unchanged', () => {
    assert.deepEqual(nav('?page=3#c123'), {
        href: origin + base + '?post=123&legacy_fragment=1', retry: false,
    });
    assert.equal(nav('?page=3#c123', true), null);
    assert.equal(nav('?page=3#thread-reply'), null);
    assert.equal(nav('#c123', false, '/board/thread/43'), null);
    assert.equal(nav('#c123', false, 'https://other.invalid' + base), null);
    assert.equal(nav('#c123', false, 'javascript:alert(1)'), null);
});

test('one-hop marker prevents automatic loops and still offers manual retry', () => {
    assert.deepEqual(nav('?page=2&resolved_post=123#c123'), {
        href: origin + base + '?post=123&legacy_fragment=1', retry: true,
    });
    assert.equal(nav('?page=2&resolved_post=123#c123', true), null);
    assert.equal(nav('?page=2&resolved_post=123#c124').retry, false);
});
