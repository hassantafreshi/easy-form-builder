/**
 * QA r11 (owner: a text form is sent and confirmed in under 3 seconds): the anti-spam minimum time made a visitor who
 * pressed Send soon after starting the form wait one second longer than the server needs. The page waited
 * (wait + 1) s from the prepare answer, because "wait" is in whole seconds; a 3 s minimum gave 4 s, and the
 * confirmation came after about 4 s (measured 3,994 to 4,047 ms in 5 runs).
 *
 * Now forms/session/prepare also answers wait_ms (the milliseconds left until the server accepts the send, from its
 * own clock), and the page waits that plus a small margin: never less than the server needs (the server check is
 * unchanged), never a whole second more. A server without wait_ms (an older version) keeps the old (wait + 1) s.
 *
 * Run: node tests/test-spam-wait-precise-r11.js
 */
'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const { webcrypto } = require('node:crypto');

const source = fs.readFileSync(path.join(__dirname, '..', 'public/assets/js/request-health-efb.js'), 'utf8');
let passed = 0, failed = 0;
const t = (name, fn) => { try { fn(); passed++; console.log('[PASS] ' + name); } catch (e) { failed++; console.log('[FAIL] ' + name + ': ' + e.message); } };

function boot(answer) {
  const sleeps = [];
  const window = { crypto: webcrypto, sessionStorage: { getItem: () => null, setItem: () => {} }, addEventListener: () => {} };
  const fetch = async (url) => {
    if (url.endsWith('prepare')) return { ok: true, status: 200, json: async () => Object.assign({ nonce: 'n', sid: 's', runtime_token: 'tok' }, answer) };
    return { ok: true, status: 200, json: async () => ({ success: true, data: {} }) };
  };
  // setTimeout records the wait and returns at once (no real waiting in the test).
  const sandbox = { window, fetch, URLSearchParams, Uint8Array, AbortSignal, efb_request_health: { url: '/ajax', rest_url: '/api/' },
    document: { addEventListener: () => {} }, efb_var: Object.freeze({ nonce: 'cached', sid: 'cached' }),
    setTimeout: (fn, ms) => { sleeps.push(ms); fn(); return 0; } };
  vm.createContext(sandbox); vm.runInContext(source, sandbox);
  return { runtime: window.EFBRuntime, sleeps };
}

(async () => {
  // 1. The server says 1,200 ms are left (3 s minimum, prepared 1.8 s ago in server time): the page waits about that.
  const a = boot({ wait: 2, wait_ms: 1200 });
  await a.runtime.prepare(7);
  const wa = a.runtime.waitMs(7);
  // QA r14 V1: no margin any more, and the wait counts from when it was issued: the few ms since then are not waited
  // again (the server's own clock reading for the send is the margin; tests/test-spam-issue-time-r14.php).
  t('wait_ms 1200 from the server: the page waits 1,200 ms less only the ms since (never less than the server needs)', () => assert.ok(wa >= 1180 && wa <= 1200, String(wa)));
  t('wait_ms 1200: …and not a whole second more (under 1,500 ms; it was (2 + 1) s = 3,000 ms)', () => assert.ok(wa < 1500, String(wa)));
  const da = {}; await a.runtime.decorate(da, 7, 'form');
  t('decorate() sleeps that wait once before the send', () => { assert.equal(a.sleeps.length, 1); assert.ok(a.sleeps[0] >= 1180 && a.sleeps[0] < 1500, String(a.sleeps)); });

  // 2. A fresh session with a 3 s minimum: about 3,000 ms, not 4,000.
  const b = boot({ wait: 3, wait_ms: 2400 });
  await b.runtime.prepare(8);
  const wb = b.runtime.waitMs(8);
  t('a fresh session (wait 3, wait_ms 2400): the page waits 2,400 ms, not 4,000 ms', () => assert.ok(wb >= 2380 && wb < 2700, String(wb)));

  // 3. Nothing left: no wait at all.
  const c = boot({ wait: 0, wait_ms: 0 });
  await c.runtime.prepare(9);
  t('wait_ms 0: no wait', () => assert.equal(c.runtime.waitMs(9), 0));
  const dc = {}; await c.runtime.decorate(dc, 9, 'form');
  t('wait_ms 0: decorate() does not sleep', () => assert.equal(c.sleeps.length, 0));

  // 4. An older server (no wait_ms): the whole-second rule is kept, so the server never refuses the send as too fast.
  const d = boot({ wait: 3 });
  await d.runtime.prepare(10);
  const wd = d.runtime.waitMs(10);
  t('an older server without wait_ms: (wait + 1) s as before (about 4,000 ms)', () => assert.ok(wd > 3900 && wd <= 4000, String(wd)));

  // 5. A broken value never shortens the wait below the whole-second rule's floor of the server's minimum.
  const e = boot({ wait: 3, wait_ms: 'x' });
  await e.runtime.prepare(11);
  t('a wait_ms that is not a number: the old rule (about 4,000 ms)', () => assert.ok(e.runtime.waitMs(11) > 3900, String(e.runtime.waitMs(11))));
  const f = boot({ wait: 3, wait_ms: 99999999 });
  await f.runtime.prepare(12);
  t('a wait_ms above the whole-second rule is capped by it (never longer than before)', () => assert.ok(f.runtime.waitMs(12) <= 4000, String(f.runtime.waitMs(12))));

  // 6. The server sends wait_ms next to wait (forms/session/prepare) from the spam rule's own clock.
  const php = fs.readFileSync(path.join(__dirname, '..', 'includes/class-Emsfb-public.php'), 'utf8');
  const prep = php.slice(php.indexOf('public function prepare_form_session_api'), php.indexOf('public function operation_status_api'));
  t("forms/session/prepare answers wait_ms from Spam::wait_left_ms() next to wait", () => assert.ok(/\$answer\['wait_ms'\]\s*=\s*\\Emsfb\\Spam::wait_left_ms\(/.test(prep), 'no wait_ms in the prepare answer'));

  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
