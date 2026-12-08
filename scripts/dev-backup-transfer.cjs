'use strict';

// Independent acceptance probe, not a backup writer. No production mode.
// Expected size and digest must come from the original synthetic fixture.
const {createHash, timingSafeEqual} = require('node:crypto');
const {open} = require('node:fs/promises');
const {constants} = require('node:fs');

const endpoint = 'https://dev.rmarchiv.de/tako/downlbla';

async function verifyTransfer({id, size, sha256, token}, transport = fetch) {
    if (!Number.isSafeInteger(id) || id < 1 ||
        !Number.isSafeInteger(size) || size < 1 ||
        typeof sha256 !== 'string' || sha256.length !== 64 || /[^a-f0-9]/.test(sha256) ||
        typeof token !== 'string' || token.length < 32 || token.length > 4096 || /[^\x21-\x7e]/.test(token)) {
        throw new Error('Invalid transfer parameters');
    }
    const response = await transport(endpoint, {
        method: 'POST',
        redirect: 'error',
        credentials: 'omit',
        headers: {
            Authorization: 'Bearer ' + token,
            'Content-Type': 'application/json',
            Accept: 'application/octet-stream',
            'Accept-Encoding': 'identity',
        },
        body: JSON.stringify({id}),
        signal: AbortSignal.timeout(120000),
    });
    try {
        if (response.status !== 200 || response.redirected || !response.body) {
            throw new Error('Backup HTTP response rejected');
        }
        const length = response.headers.get('content-length');
        if (length !== null && length !== String(size)) {
            throw new Error('Backup size mismatch');
        }
        const hash = createHash('sha256');
        let bytes = 0;
        for await (const chunk of response.body) {
            bytes += chunk.byteLength;
            if (bytes > size) throw new Error('Backup size mismatch');
            hash.update(chunk);
        }
        if (bytes !== size) throw new Error('Backup size mismatch');
        if (!timingSafeEqual(hash.digest(), Buffer.from(sha256, 'hex'))) {
            throw new Error('Backup digest mismatch');
        }
        return {verified: true, bytes, sha256};
    } finally {
        // Release rejected bodies without reading error pages or logging secrets.
        if (response.body && !response.body.locked) {
            await response.body.cancel().catch(() => {});
        }
    }
}

async function main() {
    const [id, size, sha256, tokenFile, ...extra] = process.argv.slice(2);
    if (!tokenFile || extra.length || !/^\d+$/.test(id ?? '') || !/^\d+$/.test(size ?? '')) {
        throw new Error('Invalid arguments');
    }
    const handle = await open(tokenFile, constants.O_RDONLY | constants.O_NOFOLLOW);
    let token;
    try {
        const stat = await handle.stat();
        if (!stat.isFile() || (stat.mode & 0o077) !== 0 || stat.size > 4097) {
            throw new Error('Private token file required');
        }
        token = (await handle.readFile('utf8')).replace(/\r?\n$/, '');
    } finally {
        await handle.close();
    }
    const receipt = await verifyTransfer({id: Number(id), size: Number(size), sha256, token});
    console.log(JSON.stringify(receipt));
}

if (require.main === module) {
    main().catch(() => {
        console.error('DEV backup transfer verification failed');
        process.exitCode = 1;
    });
}
module.exports = {verifyTransfer};
