import test from 'node:test';
import assert from 'node:assert/strict';
import {charsetFrame} from '../../resources/assets/js/charsetPreview.js';

test('single character uses the selected row and bounded walking sequence',()=>{
    assert.deepEqual([0,1,2,3,4].map(step=>charsetFrame(72,128,'single3',0,2,step)),[0,24,48,24,0].map(x=>({x,y:64,w:24,h:32})));
    assert.deepEqual(charsetFrame(128,192,'single4',0,3,3),{x:96,y:144,w:32,h:48});
});
test('eight character grid crops only the selected character and direction',()=>{
    for(let character=0;character<8;character++)for(let row=0;row<4;row++)for(let step=0;step<4;step++){
        const f=charsetFrame(288,256,'sheet8',character,row,step);
        assert.equal(f.w,24);assert.equal(f.h,32);
        assert.ok(f.x>=character%4*72&&f.x+f.w<=(character%4+1)*72);
        assert.equal(f.y,(Math.floor(character/4)*4+row)*32);
    }
});
test('invalid or ambiguous dimensions and non-allowlisted choices fail closed',()=>{
    for(const args of [[73,128,'single3',0,0,0],[288,255,'sheet8',0,0,0],[481,480,'single3',0,0,0],[0,0,'single3',0,0,0],[72,128,'__proto__',0,0,0],[72,128,'single3',1,0,0],[288,256,'sheet8',8,0,0],[72,128,'single3',0,4,0],[72,128,'single3',0,0,-1],[72,128,'single3',0,0,1.5],[72,128,'single3','0',0,0]])assert.equal(charsetFrame(...args),null);
});
