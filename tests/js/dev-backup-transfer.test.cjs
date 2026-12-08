'use strict';
const {test} = require('node:test');
const assert = require('node:assert/strict');
const {randomBytes, createHash} = require('node:crypto');
const {verifyTransfer} = require('../../scripts/dev-backup-transfer.cjs');

const original = Buffer.from('synthetic archive fixture');
const params = {id: 42, size: original.length,
    sha256: createHash('sha256').update(original).digest('hex'),
    token: randomBytes(32).toString('hex')};
const response = (bytes, options = {}) => new Response(bytes, options);

test('streams exact bytes, independent digest, pinned DEV POST and no redirect', async () => {
    const result = await verifyTransfer(params, async (url, options) => {
        assert.equal(url, 'https://dev.rmarchiv.de/tako/downlbla');
        assert.equal(options.method, 'POST');
        assert.equal(options.redirect, 'error');
        assert.equal(options.credentials, 'omit');
        assert.ok(options.headers.Authorization === 'Bearer ' + params.token);
        assert.deepEqual(JSON.parse(options.body), {id:42});
        return response(new ReadableStream({
            start(controller) {
                controller.enqueue(original.subarray(0, 5));
                controller.enqueue(original.subarray(5));
                controller.close();
            },
        }), {headers: {'content-length': String(original.length)}});
    });
    assert.deepEqual(result, {verified:true, bytes:params.size, sha256:params.sha256});
});

test('rejects every non-200 response, including partial responses and redirects', async () => {
    for (const status of [206, 302, 403, 404, 422, 429, 500]) {
        await assert.rejects(verifyTransfer(params, async () => response(original, {status})),
            /HTTP response rejected/);
    }
    const redirected = response(original);
    Object.defineProperty(redirected, 'redirected', {value:true});
    await assert.rejects(verifyTransfer(params, async () => redirected), /HTTP response rejected/);
});

test('rejects truncated, oversized, tampered, and conflicting length responses', async () => {
    const modified = Buffer.from(original);
    modified[0] ^= 1;
    for (const bytes of [original.subarray(1), Buffer.concat([original, original])]) {
        await assert.rejects(verifyTransfer(params, async () => response(bytes)), /size mismatch/);
    }
    await assert.rejects(verifyTransfer(params, async () => response(modified)), /digest mismatch/);
    await assert.rejects(verifyTransfer(params, async () => response(original,
        {headers:{'content-length':'1'}})), /size mismatch/);
});

test('rejects interrupted streams and failed transport without success receipt', async () => {
    await assert.rejects(verifyTransfer(params, async () => response(new ReadableStream({
        start(controller) { controller.enqueue(original.subarray(0, 1)); controller.error(new Error('interrupted')); }
    }))), /interrupted/);
    await assert.rejects(verifyTransfer(params, async () => { throw new Error('network failed'); }), /network failed/);
});

test('invalid inputs never call transport', async () => {
    for (const patch of [{id:0}, {id:1.2}, {size:0}, {sha256:'bad'}, {token:'short'}, {token:'x'.repeat(32)+'\n'}]) {
        let called = false;
        await assert.rejects(verifyTransfer({...params,...patch}, async () => {called=true;}), /Invalid transfer parameters/);
        assert.equal(called,false);
    }
});
