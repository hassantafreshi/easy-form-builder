/**
 * QA r8 D3: runs bin/fetch-public-assets.sh for scenario b6-local. Its stderr was thrown away (stdio 'ignore'), so a
 * failed download left no cause. Now:
 *  - when the script fails, its stderr (the last 40 lines) is printed;
 *  - a network error (a host that cannot be reached, a reset, a time-out, a 5xx/429 answer) is retried once, with a
 *    clear line; any other failure is not retried;
 *  - the error thrown carries the exit code and the stderr.
 * Test: tests/test-b6-fetch-assets.js.
 */
'use strict';
const { spawnSync } = require('child_process');

// curl's own messages and exit codes (6 resolve, 7 connect, 18 partial, 28 time-out, 35 TLS, 52 empty reply, 55/56
// send/receive), git's "unable to access" / "RPC failed" / "early EOF", python's urllib errors, a 5xx or 429 answer.
const NETWORK = /Could not resolve|Failed to connect|Connection (?:reset|refused|timed out)|timed out|Recv failure|SSL_|TLS|unable to access|RPC failed|early EOF|Empty reply|Temporary failure in name resolution|ECONNRESET|ETIMEDOUT|EAI_AGAIN|URLError|RemoteDisconnected|IncompleteRead|curl: \((?:6|7|16|18|28|35|52|55|56|92)\)|returned error: (?:5\d\d|429)|HTTP Error (?:5\d\d|429)/i;

function fetchAssets(script, dest, opts = {}) {
  const log = opts.log || ((s) => console.log(s));
  for (let attempt = 1; ; attempt++) {
    const r = spawnSync('bash', [script, dest], { encoding: 'utf8', timeout: opts.timeout || 600000, maxBuffer: 64 * 1024 * 1024 });
    if (r.status === 0) return;
    const stderr = String(r.stderr || '').trim();
    const how = r.status === null ? (r.error ? r.error.code || r.error.message : 'signal ' + r.signal) : 'exit ' + r.status;
    const net = NETWORK.test(stderr);
    const tail = stderr ? stderr.split('\n').slice(-40).map((l) => '    ' + l).join('\n') : '    (nothing on stderr)';
    log(`[fetch-public-assets] try ${attempt} failed (${how})${net ? ', a network error' : ''}; its stderr:\n${tail}`);
    if (net && attempt === 1) {
      const pause = opts.pause === undefined ? 5000 : opts.pause; // a moment for a dropped connection to come back
      log(`[fetch-public-assets] network error: retrying once in ${pause / 1000} s`);
      Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, pause);
      continue;
    }
    throw new Error(`bin/fetch-public-assets.sh failed (${how}${net ? ', network error after one retry' : ''}): ${stderr.split('\n').slice(-5).join(' | ') || 'nothing on stderr'}`);
  }
}

module.exports = { fetchAssets, NETWORK };
