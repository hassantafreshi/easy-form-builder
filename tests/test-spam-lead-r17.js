/**
 * QA r17 V1 (owner: an instant send completes in under 3 s; "never held" stays absolute, decisions 22 + 23).
 * Round 16 counted the anti-spam wait from the prepare answer's responseStart: never early, but one answer trip late,
 * so a real 250 ms round trip gave 3.30 s median / 3.39 s p95 for an instant send.
 * Since round 16 the server waits out a post that arrives at most Spam::GRACE_MS (500 ms) early instead of holding
 * it. The prepare answer now says so (grace_ms), and the page starts counting a little before responseStart: by the
 * measured trip of that answer (responseStart - requestStart - elapsed_ms), never more than 300 ms and never more
 * than grace_ms - 200. Whatever the network does, the send can then be at most 300 ms early: inside the grace.
 *  1. every round-15/16 case and a 4,000-case random sweep (asymmetric trips, queues, new connections, no timing
 *     entry, slow WordPress start or none): never held; the server never waits more than 500 ms;
 *  2. an even 250 ms round trip: the send reaches the server within 60 ms of its minimum (round 16: ~150 ms late);
 *  3. a server without grace_ms (older): no early start at all (round 16's rule);
 *  4. the server sends grace_ms = Spam::GRACE_MS in the prepare answer.
 *
 * Run: node tests/test-spam-lead-r17.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const src = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'request-health-efb.js'), 'utf8');
const pub = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-Emsfb-public.php'), 'utf8');
const spam = fs.readFileSync(path.join(__dirname, '..', 'includes', 'class-Emsfb-spam.php'), 'utf8');
const ORIGIN = 'https://shop.example';
const REST = ORIGIN + '/wp-json/efb/v1/';
const M = 2600; // the server's minimum from when it took the prepare in (3 s less SHOWN_MS)
const GRACE = 500;

function entry(name, start, o) {
  const conn = o.conn || 0, dls = start + (o.stall || 0), rs = dls + conn, fb = rs + o.trip;
  return { name, initiatorType: o.type || 'fetch', startTime: start, domainLookupStart: dls, connectEnd: dls + conn, requestStart: rs, responseStart: fb, responseEnd: fb + (o.tail || 0), transferSize: 300 };
}

// p: the prepare (stall, conn, out = to the server incl. its queue, el = server time until wait_ms, flush, back, tail).
// s: the send (stall, out, boot = WordPress start-up before the server reads its clock). Returns where the send is
// read by the server relative to its minimum D (read - D: < 0 early, < -GRACE held).
function run(c) {
  const B = 1000;
  let T = B;
  const entries = [];
  const p = c.p;
  const rs = B + (p.stall || 0) + (p.conn || 0);
  const t0 = rs + (p.out || 0);
  const C = t0 + p.el;
  const fb = C + (p.flush === undefined ? 3 : p.flush) + (p.back || 0);
  const arrival = fb + (p.tail || 0) + 1;
  const D = t0 + M;
  const answer = { nonce: 'n', sid: 's1', runtime_token: 'r', wait: 3, wait_ms: Math.ceil(D - C) };
  if (c.el !== false) answer.elapsed_ms = Math.ceil(p.el);
  if (c.grace !== false) answer.grace_ms = GRACE;
  const win = { location: { search: '', href: ORIGIN + '/contact/' }, addEventListener() {} };
  const perf = { now: () => T, getEntriesByName: (n) => entries.filter((e) => e.name === n), getEntriesByType: () => entries.slice() };
  const ctx = {
    window: win, URL, URLSearchParams, setTimeout: (f) => Promise.resolve().then(f), clearTimeout() {},
    Date: { now: () => 1.7e12 + T }, performance: perf, location: win.location,
    efb_request_health: { url: ORIGIN + '/wp-admin/admin-ajax.php', rest_url: REST },
    document: { readyState: 'complete', addEventListener() {}, querySelector: () => null, querySelectorAll: () => [] },
    fetch: async (url) => {
      if (!c.noEntry) entries.push(entry(new URL(url, ORIGIN).href, B + 0.05, { stall: p.stall, conn: p.conn, trip: fb - rs, tail: p.tail }));
      T = arrival;
      return { ok: true, status: 200, json: async () => answer };
    },
  };
  ctx.window.crypto = { getRandomValues: (a) => a };
  vm.createContext(ctx);
  vm.runInContext(src, ctx);
  return ctx.window.EFBRuntime.prepare(7).then(() => {
    const click = arrival + (c.click || 0);
    T = click;
    const depart = click + ctx.window.EFBRuntime.waitMs(7);
    const s = c.s || {};
    const read = depart + (s.stall || 0) + (s.out || 0) + (s.boot === undefined ? 20 : s.boot);
    const rel = read - D;
    return { held: rel < -GRACE - 0.001, rel: Math.round(rel), serverWait: Math.max(0, Math.round(-rel)), clickToRead: Math.round(read - click) };
  });
}

const CASES = [
  ['A2', { p: { el: 40, out: 130, back: 50 }, s: { out: 50 } }],
  ['A3', { p: { el: 40, out: 200, back: 50 }, s: { out: 50 } }],
  ['A4', { p: { el: 40, out: 150 }, s: {} }],
  ['A4b (WordPress start-up 5 ms)', { p: { el: 40, out: 150 }, s: { boot: 5 } }],
  ['B3', { p: { el: 40, out: 150, back: 100 }, s: {} }],
  ['B6', { p: { el: 40, out: 150, back: 100 }, s: {}, click: 50 }],
  ['B7', { p: { el: 40, out: 60, back: 100 }, s: {} }],
  ['prepare +500 ms on the way out, send 0 boot', { p: { el: 40, out: 500, back: 50 }, s: { out: 50, boot: 0 } }],
  ['prepare +900 ms out (busy server queue), nothing back, send instant', { p: { el: 40, out: 900 }, s: { boot: 0 } }],
  ['E4: 250 ms on the answers only', { p: { el: 40, back: 250 }, s: {} }],
  ['W7: even 125 ms each way', { p: { el: 40, out: 125, back: 125 }, s: { out: 125 } }],
  ['X1: 250 ms round trip, prepare +300 ms', { p: { el: 40, out: 425, back: 125 }, s: { out: 125 } }],
  ['six slow images: prepare queued 1,180 ms', { p: { stall: 1180, el: 40 }, s: {} }],
  ['answer first byte 800 ms late', { p: { el: 40, back: 800 }, s: {} }],
  ['new connection 400 ms', { p: { conn: 400, el: 40 }, s: {} }],
  ['no Resource Timing entry, prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, noEntry: true }],
  ['no elapsed_ms, prepare 250 ms out', { p: { el: 40, out: 250, back: 50 }, s: { out: 50 }, el: false }],
  ['slow server work (el 900 ms)', { p: { el: 900, out: 10, back: 10 }, s: { boot: 0 } }],
];

function rnd(seed) { let x = seed >>> 0; return () => { x = (x * 1664525 + 1013904223) >>> 0; return x / 4294967296; }; }

(async () => {
  for (const [name, c] of CASES) {
    const r = await run(c);
    t(name + ': never held; the server waits at most ' + GRACE + ' ms', !r.held && r.serverWait <= GRACE, r);
  }
  // Random sweep: anything the network, the browser or the server may do.
  const R = rnd(17);
  let worst = 0, held = 0, n = 0, firstBad = null;
  for (let i = 0; i < 4000; i++) {
    const pick = (max) => Math.round(R() * max);
    const c = {
      p: { stall: R() < 0.3 ? pick(1500) : 0, conn: R() < 0.3 ? pick(600) : 0, out: pick(1000), el: 5 + pick(900), flush: pick(20), back: pick(1000), tail: pick(50) },
      s: { stall: R() < 0.2 ? pick(500) : 0, out: R() < 0.3 ? 0 : pick(1000), boot: R() < 0.3 ? 0 : pick(80) },
      noEntry: R() < 0.1, el: R() < 0.1 ? false : undefined, click: R() < 0.5 ? 0 : pick(2500),
    };
    const r = await run(c);
    n++;
    if (r.held) { held++; if (!firstBad) firstBad = { c, r }; }
    worst = Math.max(worst, r.serverWait);
  }
  t('random sweep (' + n + ' cases): none held', held === 0, firstBad);
  t('random sweep: the server never waits more than ' + GRACE + ' ms (worst ' + worst + ' ms)', worst <= GRACE, worst);
  t('random sweep: the page is never more than 300 ms early (worst ' + worst + ' ms)', worst <= 300, worst);

  // Speed: an even 250 ms round trip (W7), instant send.
  const w7 = await run({ p: { el: 40, out: 125, back: 125 }, s: { out: 125 } });
  t('W7 even 250 ms round trip: the send reaches the server within 60 ms after its minimum (round 16: ~270 ms late)', w7.rel >= -GRACE && w7.rel <= 60, w7);
  const e4 = await run({ p: { el: 40, back: 250 }, s: {} });
  t('E4 (250 ms on the answers): within 60 ms after the minimum (round 16: ~270 ms late)', e4.rel >= -GRACE && e4.rel <= 60, e4);
  const local = await run({ p: { el: 40, out: 1, back: 1 }, s: { out: 1 } });
  t('no latency: no early start (the server does not need its grace)', local.rel >= 0, local);

  // An older server without grace_ms: round 16's rule (never early at all).
  for (const [name, c] of CASES) {
    const r = await run(Object.assign({}, c, { grace: false }));
    t('without grace_ms, ' + name + ': never early', r.rel >= 0, r);
  }
  t('the prepare answer carries grace_ms = Spam::GRACE_MS', /\$answer\['grace_ms'\]\s*=\s*\\Emsfb\\Spam::GRACE_MS/.test(pub), null);
  t('Spam::GRACE_MS stays 500', /const GRACE_MS = 500;/.test(spam), null);
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
