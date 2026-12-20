/**
 * QA r15 V1 (decisions 22 + 23: a real person is never held as "possible spam" because of the page's own timing).
 * Round 14 counted the anti-spam wait from when the prepare request left (Date.now() before fetch) + elapsed_ms. When
 * the prepare waited in the browser's queue (six slow images holding every HTTP/1.1 connection) or was otherwise
 * delayed on its way out more than the later send, the page sent early (up to 600 ms) and the server stored the
 * visitor's entry as too_fast: the owner was not notified. A late answer body also made the wait longer than needed.
 *
 * request-health-efb.js now takes the prepare's own Resource Timing entry: it left at requestStart (not counting the
 * time queued in the browser, unless every request of the page queues like that), the server's answer had begun by
 * responseStart (so the server issued the wait no later than that: the clamp), and a round trip longer than the
 * page's fastest one is taken as spent on the way out (the safe side). No entry (another origin, a full buffer) keeps
 * the old rule: from the answer's arrival.
 *
 * Pure: the script runs in a VM with a simulated clock, fetch and Resource Timing. For each case the server's real
 * deadline (when it took the prepare in + 2.6 s) is compared with when the send's clock read reaches the server.
 *  1. never held: in every case the send reaches the server's clock at or after the deadline;
 *  2. not slower than needed where the timing shows the network is even (latency on every request, Chrome-style
 *     latency on the answers, a late body): since QA r16 V1 the wait counts from responseStart only, so the send
 *     leaves at most one answer trip (+ the send's own trip) after the earliest safe moment (round 15: 30 ms);
 *  3. the fallbacks (no entry, another origin, two prepares at once, an older server) are on the safe side.
 *
 * Run: node tests/test-spam-issue-from-r15.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const src = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'request-health-efb.js'), 'utf8');
const ORIGIN = 'https://shop.example';
const REST = ORIGIN + '/wp-json/efb/v1/';
const M = 2600; // the server's minimum from when it took the prepare in (3 s less SHOWN_MS)

// A resource entry as Chrome reports it. stall: queued before the request went out; conn: DNS + connect; trip: from
// when the request went out to the first byte of the answer.
function entry(name, start, o) {
  const conn = o.conn || 0, dls = start + (o.stall || 0), rs = dls + conn, fb = rs + o.trip;
  if (o.zero) return { name, initiatorType: o.type || 'fetch', startTime: start, domainLookupStart: 0, connectEnd: 0, requestStart: 0, responseStart: 0, responseEnd: fb + (o.tail || 0), transferSize: 0 };
  return { name, initiatorType: o.type || 'fetch', startTime: start, domainLookupStart: dls, connectEnd: dls + conn, requestStart: rs, responseStart: fb, responseEnd: fb + (o.tail || 0), transferSize: o.cached ? 0 : 300 };
}

// c: the case. p: the prepare (stall, conn, out = on the wire to the server incl. a server queue, el, flush, back,
// tail). s: the send (stall, out, boot = WordPress start-up before the server reads its clock). refs: the page's
// other requests. Returns {held, late}: late = ms the send left after the earliest moment that is safe.
function run(c) {
  const B = 1000; // the prepare leaves 1 s after the page started (its assets loaded meanwhile)
  let T = B;
  const entries = [];
  c.refs.forEach((r) => entries.push(entry(ORIGIN + '/wp-includes/js/' + Math.random() + '.js', r.start === undefined ? 100 : r.start, Object.assign({ type: 'script' }, r))));
  const p = c.p;
  const rs = B + (p.stall || 0) + (p.conn || 0);
  const t0 = rs + (p.out || 0); // the server takes the prepare in
  const C = t0 + p.el; // and works out wait_ms
  const fb = C + (p.flush || 3) + (p.back || 0);
  const arrival = fb + (p.tail || 0) + 1;
  const D = t0 + M;
  const answer = { nonce: 'n', sid: 's1', runtime_token: 'r', wait: 3, wait_ms: Math.ceil(D - C) };
  if (c.el !== false) answer.elapsed_ms = p.el;
  const win = { location: { search: '', href: ORIGIN + '/contact/' }, addEventListener() {} };
  const perf = {
    now: () => T,
    getEntriesByName: (n) => entries.filter((e) => e.name === n),
    getEntriesByType: (k) => (k === 'resource' ? entries.slice() : []),
  };
  const ctx = {
    window: win, URL, URLSearchParams, setTimeout: (f) => Promise.resolve().then(f), clearTimeout() {},
    Date: { now: () => 1.7e12 + T }, performance: c.noPerf ? undefined : perf, location: win.location,
    efb_request_health: { url: ORIGIN + '/wp-admin/admin-ajax.php', rest_url: REST },
    document: { readyState: 'complete', addEventListener() {}, querySelector: () => null, querySelectorAll: () => [] },
    fetch: async (url) => {
      const name = new URL(url, ORIGIN).href;
      if (!c.noEntry) entries.push(entry(name, B + 0.05, { stall: p.stall, conn: p.conn, trip: fb - rs, tail: p.tail, zero: c.zero }));
      if (c.twin) entries.push(entry(name, B + 0.6, { stall: 0, conn: 0, trip: 5 }));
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
    const s = c.s;
    const read = depart + (s.stall || 0) + (s.out || 0) + (s.boot === undefined ? 20 : s.boot);
    const safe = Math.max(click, D - ((s.stall || 0) + (s.out || 0) + (s.boot === undefined ? 20 : s.boot)));
    return { held: read < D - 0.001, early: Math.round(D - read), late: Math.round(depart - safe), wait: Math.round(depart - click) };
  });
}

const ref = (trip, stall) => ({ trip, stall: stall || 0 });
const refs = (trip, stall) => [ref(trip + 1, stall), ref(trip, stall), ref(trip + 4, stall), { trip, stall, conn: 300 }];
const CASES = [
  // [name, case, check speed]
  ['latency 250 ms before every request (the test route): prepare and send both wait 250 ms', { p: { stall: 250, el: 40 }, s: { stall: 250 }, refs: refs(2, 250) }, true],
  ['latency 100 ms before every request', { p: { stall: 100, el: 40 }, s: { stall: 100 }, refs: refs(2, 100) }, true],
  ['no latency', { p: { el: 35 }, s: {}, refs: refs(2) }, true],
  ['Chrome latency emulation 250 ms (on the answers)', { p: { el: 40, back: 250 }, s: {}, refs: refs(252) }, true],
  ['even wire 125 ms each way', { p: { el: 40, out: 125, back: 125 }, s: { out: 125 }, refs: refs(252) }, true],
  ['the answer body arrives 900 ms late (first byte on time)', { p: { el: 40, out: 50, back: 50, tail: 900 }, s: { out: 50 }, refs: refs(102) }, true],
  ['six slow images: the prepare queued 1,180 ms in the browser, the send does not', { p: { stall: 1180, el: 40 }, s: {}, refs: refs(3) }, false],
  ['latency 100 ms + the prepare held 150 ms more on its way out', { p: { stall: 250, el: 40 }, s: { stall: 100 }, refs: refs(2, 100) }, false],
  ['latency 100 ms + the prepare held 300 ms more on its way out', { p: { stall: 400, el: 40 }, s: { stall: 100 }, refs: refs(2, 100) }, false],
  ['the prepare waited 800 ms for a busy server (a worker queue), the send does not', { p: { el: 40, out: 800 }, s: {}, refs: refs(3) }, false],
  ['the prepare waited 150 ms for a busy server on a 100 ms link', { p: { el: 40, out: 200, back: 50 }, s: { out: 50 }, refs: refs(102) }, false],
  ['the answer\'s first byte 800 ms late on its way back', { p: { el: 40, back: 800 }, s: {}, refs: refs(3) }, false],
  ['a new connection for the prepare (DNS + TLS 400 ms), the send reuses it', { p: { conn: 400, el: 40 }, s: {}, refs: refs(3) }, false],
  ['every page asset came from the browser cache (no reference) and the server queued the prepare 300 ms', { p: { el: 40, out: 300 }, s: {}, refs: [{ trip: 0, cached: true }, { trip: 0, cached: true }] }, false],
  ['no Resource Timing entry (a full buffer) and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), noEntry: true }, false],
  ['the REST route on another origin (timing all zero) and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), zero: true }, false],
  ['two prepares of the same address at once (which entry is ours is unclear) and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), twin: true }, false],
  ['an older server (no elapsed_ms) and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), el: false }, false],
  ['no performance API at all and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), noPerf: true }, false],
  ['the visitor presses Send 1.2 s after the answer, prepare queued 1,180 ms', { p: { stall: 1180, el: 40 }, s: {}, refs: refs(3), click: 1200 }, false],
];

(async () => {
  for (const [name, c, fast] of CASES) {
    let r;
    try { r = await run(c); } catch (e) { t(name + ': runs', false, String(e && e.stack || e)); continue; }
    t(name + ': never held (send reaches the server at or after its minimum)', !r.held, r);
    // QA r16 V1: the wait counts from the answer's first byte (never held, by design), so where the network is even
    // the send leaves at most the answer's way back + the send's own trip + 40 ms after the earliest safe moment.
    const bound = (c.p.back || 0) + (c.p.flush || 3) + (c.s.out || 0) + (c.s.stall || 0) + (c.s.boot === undefined ? 20 : c.s.boot) + 40;
    if (fast) t(name + ': not slower than one answer trip more than needed (' + bound + ' ms)', r.late <= bound, r);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
