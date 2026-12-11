// Read-only Chromium acceptance against the isolated QA clone; uses Node's built-in WebSocket/CDP.
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');

const origin = process.env.RMARCHIV_QA_ORIGIN || 'http://rmarchiv-test-app:8001';
const gameId = Number(process.env.RMARCHIV_QA_GAME_ID);
const chrome = process.env.CHROMIUM_PATH || '/ms-playwright/chromium-1194/chrome-linux/chrome';
assert.ok(Number.isSafeInteger(gameId) && gameId > 0, 'Fixture game ID is required');

const cases = {
  de: { language: 'de-DE', labels: ['Mitwirkende Person unbekannt', 'Art der Mitwirkung unbekannt'] },
  en: { language: 'en-US', labels: ['Unknown contributor', 'Unknown contribution type'] },
  es: { language: 'es-ES', labels: ['Colaborador desconocido', 'Tipo de colaboración desconocido'] },
};

const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
async function waitForVersion() {
  for (let attempt = 0; attempt < 60; attempt++) {
    try {
      const response = await fetch('http://127.0.0.1:9222/json/version');
      if (response.ok) return response.json();
    } catch (_) { /* Chrome is starting. */ }
    await sleep(250);
  }
  throw new Error('Chromium remote debugging did not start.');
}

async function runLocale(locale, spec) {
  const child = spawn(chrome, [
    '--headless', '--no-sandbox', '--disable-dev-shm-usage',
    '--disable-background-networking', '--disable-component-update', '--disable-sync',
    '--no-first-run', '--no-default-browser-check', '--disable-features=Translate',
    '--remote-debugging-port=9222', '--remote-debugging-address=127.0.0.1',
    '--user-data-dir=/tmp/rm-credit-' + locale, '--lang=' + spec.language, 'about:blank',
  ], { stdio: 'ignore' });

  let socket;
  try {
    const version = await waitForVersion();
    socket = new WebSocket(version.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
      socket.addEventListener('open', resolve, { once: true });
      socket.addEventListener('error', reject, { once: true });
    });
    let nextId = 0;
    const pending = new Map();
    const requests = [];
    const failures = [];
    const exceptions = [];
    const requestUrls = new Map();
    let blockedExternal = 0;
    socket.addEventListener('message', event => {
      const message = JSON.parse(event.data);
      if (message.method === 'Fetch.requestPaused') {
        const allowed = new URL(message.params.request.url).origin === origin;
        if (!allowed) blockedExternal++;
        command(allowed ? 'Fetch.continueRequest' : 'Fetch.failRequest',
          allowed ? { requestId: message.params.requestId }
            : { requestId: message.params.requestId, errorReason: 'BlockedByClient' }).catch(() => {});
      }
      if (message.method === 'Network.requestWillBeSent') {
        requests.push(message.params.request);
        requestUrls.set(message.params.requestId, message.params.request.url);
      }
      if (message.method === 'Network.loadingFailed') failures.push({ url: requestUrls.get(message.params.requestId), error: message.params.errorText });
      if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails.text);
      if (message.id && pending.has(message.id)) {
        const { resolve, reject } = pending.get(message.id);
        pending.delete(message.id);
        if (message.error) reject(new Error(message.error.message));
        else resolve(message.result);
      }
    });
    const send = (method, params = {}) => new Promise((resolve, reject) => {
      const id = ++nextId;
      pending.set(id, { resolve, reject });
      socket.send(JSON.stringify({ id, method, params }));
    });
    const target = await send('Target.createTarget', { url: 'about:blank' });
    const attached = await send('Target.attachToTarget', { targetId: target.targetId, flatten: true });
    const sessionId = attached.sessionId;
    const command = (method, params = {}) => new Promise((resolve, reject) => {
      const id = ++nextId;
      pending.set(id, { resolve, reject });
      socket.send(JSON.stringify({ id, method, params, sessionId }));
    });

    await command('Page.enable');
    await command('Runtime.enable');
    await command('Network.enable');
    await command('Network.setExtraHTTPHeaders', { headers: { 'Accept-Language': locale } });
    await command('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] });
    await command('Page.navigate', { url: origin + '/games/' + gameId });
    let state;
    for (let attempt = 0; attempt < 80; attempt++) {
      const result = await command('Runtime.evaluate', {
        expression: `(() => ({
          ready: document.readyState === 'complete',
          lang: document.documentElement.lang,
          text: document.body?.innerText || '',
          credits: document.querySelectorAll('[data-context-credit]').length,
          unknownContributor: document.querySelectorAll('[data-context-credit] [data-context-credit-unknown]').length,
          unknownType: (document.body?.innerText || '').includes(${JSON.stringify(spec.labels[1])}),
          orphanSafe: (() => { const row = [...document.querySelectorAll('[data-context-credit]')].find(x => x.querySelector('[data-context-credit-unknown]')); return !!row && row.querySelectorAll('a,img').length === 0; })(),
          rawIdAbsent: !(document.body?.innerText || '').includes('2147483000'),
          selectorCount: document.querySelectorAll('#rm-theme-footer').length,
          controlHidden: document.querySelector('#rm-theme-footer')?.closest('[data-rm-theme-control]')?.hidden
        }))()`,
        returnByValue: true,
      });
      state = result.result.value;
      if (state?.ready && state?.credits === 2 && state?.selectorCount === 1 && state?.controlHidden === false) break;
      await sleep(250);
    }
    assert.equal(state.lang, locale);
    assert.ok(state.text.includes('RMARCHIV QA SYNTHETIC CREDIT FALLBACK 849'));
    assert.equal(state.credits, 2);
    assert.equal(state.unknownContributor, 1);
    assert.ok(state.unknownType);
    assert.ok(state.orphanSafe);
    assert.ok(state.rawIdAbsent);
    assert.equal(state.controlHidden, false);

    for (const theme of ['classic', 'modern']) {
      const result = await command('Runtime.evaluate', {
        expression: `(() => { const select = document.querySelector('#rm-theme-footer'); const control = select?.closest('[data-rm-theme-control]'); select.value = ${JSON.stringify(theme)}; select.dispatchEvent(new Event('change', { bubbles: true })); return { theme: document.documentElement.dataset.rmTheme, value: select.value, hidden: control?.hidden, options: [...select.options].map(x => x.value) }; })()`,
        returnByValue: true,
      });
      assert.equal(result.result.value.theme, theme, JSON.stringify({ ...result.result.value, failures, exceptions }));
      const visible = await command('Runtime.evaluate', {
        expression: `document.querySelector('#game-contributions')?.getBoundingClientRect().height > 0`,
        returnByValue: true,
      });
      assert.equal(visible.result.value, true);
    }
    const externalAttempts = requests.filter(request => {
      const url = new URL(request.url);
      return ['http:', 'https:'].includes(url.protocol) && url.origin !== origin;
    });
    assert.equal(externalAttempts.length, blockedExternal, JSON.stringify({ externalAttempts: externalAttempts.map(x => x.url), blockedExternal }));
    for (const request of requests.filter(request => new URL(request.url).origin === origin)) {
      assert.ok(['GET', 'HEAD'].includes(request.method), 'Unexpected non-read-only browser request');
    }
    return { locale, themes: 2, sameOriginReadRequests: requests.length - externalAttempts.length, externalRequestsBlocked: blockedExternal };
  } finally {
    if (socket) socket.close();
    child.kill('SIGTERM');
  }
}

(async () => {
  const results = [];
  for (const [locale, spec] of Object.entries(cases)) results.push(await runLocale(locale, spec));
  console.log(JSON.stringify({ layouts: results.length * 2, results, contentWrites: 0, externalNetworkRequests: 0 }));
})().catch(error => {
  console.error('QA credit fallback browser acceptance failed:', error.message);
  process.exitCode = 1;
});
