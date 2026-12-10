import test from 'node:test';
import assert from 'node:assert/strict';
import { DRAFT_STORAGE_KEY, validDraft, readDrafts, saveDraft, deleteDraft, clearDrafts } from '../../resources/assets/js/forumDrafts.js';

const a = 'a'.repeat(64), b = 'b'.repeat(64);
const storage = () => {
    const data = new Map();
    return {getItem: key => data.get(key) ?? null, setItem: (key, value) => data.set(key, value), removeItem: key => data.delete(key)};
};
const reply = body => ({title:'',body});

test('nothing stored until explicit save, scopes and distinct forms remain separate', () => {
    const s = storage();
    assert.deepEqual(readDrafts(s,a).drafts,{});
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
    const literal = 'Ä😀\n**bold**\n<script>literal</script>';
    assert.equal(saveDraft(s,a,'reply:1',reply(literal)),true);
    assert.equal(saveDraft(s,a,'topic:1',{title:'Título',body:'Draft'}),true);
    assert.equal(readDrafts(s,a).drafts['reply:1'].body,literal);
    assert.equal(readDrafts(s,a).drafts['topic:1'].title,'Título');
    assert.equal(readDrafts(s,a).drafts['reply:2'],undefined);
    assert.deepEqual(readDrafts(s,b).drafts,{});
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
    assert.equal(saveDraft(s,b,'reply:1',reply('Other')),true);
    assert.equal(readDrafts(s,''),null);
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
});

test('guest clearing, delete one copy, and delete all copies', () => {
    const s=storage();
    saveDraft(s,a,'reply:1',reply('One'));
    saveDraft(s,a,'reply:2',reply('Two'));
    deleteDraft(s,a,'reply:1');
    assert.deepEqual(readDrafts(s,a).drafts,{'reply:2':reply('Two')});
    clearDrafts(s,a);
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
    saveDraft(s,a,'reply:1',reply('One'));
    assert.equal(readDrafts(s,''),null);
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
});

test('bounded Unicode text, canonical keys, malformed data and quota failures', () => {
    const s=storage();
    assert.equal(validDraft('reply:1',reply('😀'.repeat(8000))),true);
    assert.equal(validDraft('reply:1',reply('😀'.repeat(8001))),false);
    assert.equal(validDraft('reply:4294967296',reply('x')),false);
    assert.equal(validDraft('reply:01',reply('x')),false);
    assert.equal(validDraft('reply:1',{title:'x',body:'x'}),false);
    assert.equal(validDraft('topic:1',{title:'a'.repeat(256),body:'x'}),false);
    assert.equal(validDraft('reply:1',reply('  ')),false);
    for(let i=1;i<=10;i++) assert.equal(saveDraft(s,a,'reply:'+i,reply('x')),true);
    assert.equal(saveDraft(s,a,'reply:11',reply('x')),false);
    assert.equal(saveDraft(s,a,'reply:1',reply('replacement')),true);
    assert.equal(Object.keys(readDrafts(s,a).drafts).length,10);
    s.setItem(DRAFT_STORAGE_KEY,'{broken');
    assert.deepEqual(readDrafts(s,a).drafts,{});
    assert.equal(s.getItem(DRAFT_STORAGE_KEY),null);
    s.setItem(DRAFT_STORAGE_KEY,JSON.stringify({scope:a,drafts:{'reply:1':{body:7,title:''}}}));
    assert.deepEqual(readDrafts(s,a).drafts,{});
    const denied={getItem(){throw Error('denied');}};
    assert.throws(()=>readDrafts(denied,a),/denied/);
    const quota=storage();
    quota.setItem=()=>{throw Error('quota');};
    assert.throws(()=>saveDraft(quota,a,'reply:1',reply('text')),/quota/);
});
