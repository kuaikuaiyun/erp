const test = require('node:test');
const assert = require('node:assert/strict');
const {readFileSync} = require('node:fs');
const {join} = require('node:path');
const {runInNewContext} = require('node:vm');

const window = {};
for (const module of ['settings','assignment']) {
    const file = join(__dirname,'../../public/js/assistant-domain-stores-v2-'+module+'.js');
    runInNewContext(readFileSync(file,'utf8'),{window},{filename:file});
}
const permissions = window.storePreviewPermissions;
const {access, assign, reschedule} = window.StoreAssignmentPreview;
const at = day=>'2026-12-'+String(day).padStart(2,'0')+'T09:00';
const first = {id:'a',department:'0',team:'A',region:'X',actor:'admin',at:at(2)};
const second = {id:'b',department:'1',team:'B',region:'Y',actor:'staff',at:at(6)};
const item = {history:[first,second],access:['a','b']};

test('The six legacy flags map to ten actions without granting quick-option management',()=>{
    const keys = ['create','import','export','edit','assign_owner','delete'];
    for (let mask=0;mask<64;mask++) {
        const legacy = Object.fromEntries(keys.map((key,i)=>[key,!!(mask & (1<<i))]));
        const mapped = permissions(legacy);
        assert.equal(Object.keys(mapped).length,10);
        for (const key of ['create','import','export','edit','delete']) assert.equal(mapped[key],legacy[key]);
        for (const key of ['batch','check','no_renewal']) assert.equal(mapped[key],legacy.edit);
        assert.equal(mapped.assign,legacy.edit || legacy.assign_owner);
        assert.equal(mapped.quick,false);
    }
});

test('Explicit overrides, including disabled flags, survive fallback and edit linkage',()=>{
    const v2 = permissions({edit:1,delete:'1'},{batch:false,check:0,no_renewal:'0',assign:false,delete:'0'});
    assert.equal(v2.assign,true);
    for (const key of ['batch','check','no_renewal','delete']) assert.equal(v2[key],false);
    assert.equal(permissions({edit:false},{check:true}).check,true);
    assert.equal(permissions({assign_owner:1},{assign:false}).assign,false);
    assert.equal(permissions({},{edit:true}).batch,false);
    assert.equal(permissions({edit:'0',delete:'false'},{quick:null}).quick,false);
    assert.ok(Object.values(permissions()).every(value=>value === false));
});

test('Access previews are idempotent and report the loss of the last department',()=>{
    assert.equal(access(item,'grant',['a']).delta.length,0);
    assert.equal(access(item,'revoke',['a']).lost,false);
    assert.equal(access(item,'revoke',['a','b']).lost,true);
    assert.deepEqual(item.access,['a','b']);
});

test('A backdated assignment preserves the current owner and occupied dates cannot be overwritten',()=>{
    const third = {id:'c',department:'2'};
    assert.equal(assign(item,third,at(2)).kind,'conflict');
    const preview = assign(item,third,at(4));
    assert.equal(preview.kind,'history');
    assert.equal(preview.history.length,3);
    assert.equal(preview.result,second);
    assert.equal(preview.history[1].team,'A');
    assert.equal(item.history.length,2);
});

test('Moving a boundary preserves actors, reports uncovered ranges and rejects stale edits',()=>{
    assert.equal(reschedule(item.history,second,at(2),at(9)).error,'occupied');
    assert.equal(reschedule(item.history,second,at(10),at(9)).error,'time_error');
    assert.equal(reschedule(item.history,{...second},at(5),at(9)).error,'stale');
    const plan = reschedule(item.history,second,at(1),at(9));
    assert.equal(plan.next[0].actor,'staff');
    assert.equal(plan.next.at(-1),first);
    assert.equal(plan.impact.length,2);
    assert.equal(plan.impact[0].before,undefined);
    assert.equal(plan.impact[1].after,first);
    assert.equal(second.at,at(6));
});
