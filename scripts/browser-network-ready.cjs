'use strict';
// Linux Docker IPv6 DAD can still be running when Chromium starts. Its
// address-ready netlink notification invalidates active HTTP/2 sessions,
// including sessions using a fixed IPv4 address. Wait before launching, not
// after a failed navigation. Do not disable IPv6, change the network or retry.
const fs = require('node:fs/promises');
const {performance} = require('node:perf_hooks');
const {setTimeout: delay} = require('node:timers/promises');

function parseIPv6Flags(content) {
  return content.split('\n').filter(line => line.trim()).map(line => {
    const m = /^([a-f0-9]{32})\s+([a-f0-9]+)\s+([a-f0-9]+)\s+([a-f0-9]+)\s+([a-f0-9]+)\s+(\S+)$/i.exec(line.trim());
    if (!m) throw Error('Invalid Linux IPv6 address-state record');
    const flags = Number.parseInt(m[5],16);
    return {tentative: Boolean(flags & 0x40), failed: Boolean(flags & 0x08)};
  });
}
async function readLinuxIPv6() {
  try { return await fs.readFile('/proc/net/if_inet6','utf8'); }
  catch (error) {
    // IPv6-disabled Linux kernels/namespaces may have no if_inet6 file.
    // A missing proc mount or permission error is not readiness.
    if (error.code !== 'ENOENT') throw error;
    await fs.access('/proc/net/route');
    return '';
  }
}
async function waitForIPv6Ready({read=readLinuxIPv6, now=()=>performance.now(), sleep=delay, limitMs=5000, intervalMs=20}={}) {
  const started=now();
  let observedTentative=false;
  for (;;) {
    const states=parseIPv6Flags(await read());
    if (states.some(s=>s.failed)) throw Error('IPv6 duplicate address detection failed before browser launch');
    const elapsed=now()-started;
    if (elapsed>=limitMs) throw Error('IPv6 address readiness deadline exceeded before browser launch');
    if (!states.some(s=>s.tentative)) return {observedTentative,waitMs:Math.round(elapsed)};
    observedTentative=true;
    await sleep(Math.min(intervalMs,limitMs-elapsed));
  }
}
async function launchReadyChromium(chromium,options={}) {
  if(process.platform==='linux'){
    const state=await waitForIPv6Ready();
    console.log(JSON.stringify({browserNetworkReady:true,...state}));
  }
  return chromium.launch(options);
}
module.exports={parseIPv6Flags,waitForIPv6Ready,launchReadyChromium};
