/* Run with Node.js; local fictional DOM and mocked AJAX only. */
'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../admin.js'), 'utf8');
function setup(response) {
    const calls = [];
    const elements = Object.fromEntries([
        'hg-lh-automatic', 'hg-lh-run', 'hg-lh-stop', 'hg-lh-progress'
    ].map(id => [id, { hidden: true, disabled: false, dataset: {operation: 'start'}, textContent: '',
        addEventListener(name, callback) { this[name] = callback; } }]));
    let reloads = 0;
    const ctx = {
        window: { hgLinkHealth: {url: '/wp-admin/admin-ajax.php', nonce: 'fictional_nonce'},
            location: { reload() { reloads++; } } },
        document: {getElementById: id => elements[id]},
        URLSearchParams,
        fetch: async function(url, req) {
            calls.push({url, req});
            return response(calls.length, elements);
        },
        setTimeout: f => f(),
        Promise
    };
    vm.runInNewContext(script, ctx);
    return { calls, elements, reloads: () => reloads };
}
(async () => {
    const ok = obj => ({ok:true,json:async()=>({success:true,data:obj})});
    let a = setup(n => ok(n === 1 ? {phase:'discover',posts:2,discovered:1} : n === 2 ? {phase:'check',checked:0,links:1} : {phase:'complete'}));
    await a.elements['hg-lh-run'].click();
    assert.equal(a.calls.length,3);
    assert.deepEqual(a.calls.map(c=>c.req.body.get('operation')), ['start','next','next']);
    assert.ok(a.calls.every(c=>c.req.method==='POST'&&c.req.credentials==='same-origin'&&c.req.body.get('nonce')==='fictional_nonce'));
    assert.equal(a.reloads(),1);
    a=setup((n,e)=> { e['hg-lh-stop'].click(); return ok({phase:'check',checked:1,links:20}); });
    await a.elements['hg-lh-run'].click();
    assert.equal(a.calls.length,1);
    assert.equal(a.elements['hg-lh-run'].dataset.operation,'next');
    assert.match(a.elements['hg-lh-progress'].textContent,/paused/);
    assert.equal(a.reloads(),0);
    a=setup(()=>({ok:false,json:async()=>({success:false,data:{message:'fixture error'}})}));
    await a.elements['hg-lh-run'].click();
    assert.equal(a.calls.length,1);
    assert.match(a.elements['hg-lh-progress'].textContent,/No automatic retry/);
    console.log('PASS: automatic sequential batches, nonce and same-origin POST, resume/pause, failure stops without retries (10 assertions)');
})().catch(e=> { console.error(e); process.exitCode=1; });
