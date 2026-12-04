import {test} from 'node:test';
import assert from 'node:assert/strict';
import {yearShareText} from '../../resources/assets/js/yearShare.js';

const fixture={
    heading:'Review 2026 · RMArchiv',period:'Europe/Berlin; current year incomplete.',
    limits:'Only attributable retained records.',
    fields:{added:'Entries: 7',saves:'Slots: 13',games:'Games: 2',time:'Time: 45 s',
        title:'Private title',owner:'Private owner',note:'Private note'}
};
test('no selection and unknown keys produce no share text',()=>{
    assert.equal(yearShareText(fixture,new Set()),'');
    assert.equal(yearShareText(fixture,new Set(['owner','note','title'])),'');
});
test('only expressly selected aggregates appear in stable order',()=>{
    assert.equal(yearShareText(fixture,new Set(['time','title','added'])),
        [fixture.heading,fixture.period,'','Entries: 7','Time: 45 s','',fixture.limits].join('\n'));
});
test('removing a choice removes its line and clearing removes all text',()=>{
    const chosen=new Set(['saves','games']);
    assert.ok(yearShareText(fixture,chosen).includes('Slots: 13'));
    chosen.delete('saves');
    assert.ok(!yearShareText(fixture,chosen).includes('Slots: 13'));
    chosen.clear();
    assert.equal(yearShareText(fixture,chosen),'');
});
test('zero is a valid explicit choice; absent field is not fabricated',()=>{
    const data={...fixture,fields:{added:'Entries: 0'}};
    assert.ok(yearShareText(data,new Set(['added','time'])).includes('Entries: 0'));
    assert.equal(yearShareText(data,new Set(['time'])),'');
});
