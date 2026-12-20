/**
 * QA r16 V1 (decisions 22 + 23, owner default of round 16: a real visitor must NEVER be held as possible spam because
 * of the page's timing math). Round 15 counted the wait from requestStart + elapsed_ms, corrected by the page's
 * fastest same-origin asset trip. When every same-origin static file is slow to answer (a busy static server, a CDN
 * on the same host, Chrome throttling), that "fastest trip" is long, the correction is 0, and a prepare that was only
 * 60-150 ms slower on its way out than the later send made the page send early: the entry was stored as too_fast
 * 10/10 (critic cases A2, A3, A4, A4b, B3, B6, B7) and the owner was not notified.
 *
 * The page now counts the wait from the prepare answer's responseStart only (the server had issued the wait by then,
 * whatever the network did): provably never early. The cost is about one answer trip (0.1-0.3 s).
 *  1. the critic's held cases: never held;
 *  2. every round-15 case: never held;
 *  3. the code: issuedAt() has no asset-trip correction and no ROUND_TRIP_MAX.
 *
 * Run: node tests/test-spam-issue-from-r16.js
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
  // The critic's round-15 held cases (static files' first byte slow, so the fastest asset trip is long).
  ['A2: 100 ms round trip, static files\' first byte +400 ms, prepare +80 ms on the way out', { p: { el: 40, out: 130, back: 50 }, s: { out: 50 }, refs: refs(500) }],
  ['A3: same, prepare +150 ms', { p: { el: 40, out: 200, back: 50 }, s: { out: 50 }, refs: refs(500) }],
  ['A4: no latency, static files\' first byte +250 ms, prepare +150 ms', { p: { el: 40, out: 150 }, s: {}, refs: refs(250) }],
  ['A4b: same, send WordPress start-up only 5 ms', { p: { el: 40, out: 150 }, s: { boot: 5 }, refs: refs(250) }],
  ['B3: Chrome throttling (100 ms on the answers, slow assets) + prepare +150 ms on the network', { p: { el: 40, out: 150, back: 100 }, s: {}, refs: refs(900) }],
  ['B6: same, Send long after the scripts load', { p: { el: 40, out: 150, back: 100 }, s: {}, refs: refs(900), click: 50 }],
  ['B7: same, prepare only +60 ms', { p: { el: 40, out: 60, back: 100 }, s: {}, refs: refs(900) }],
  ['static files slow + prepare +500 ms on the way out', { p: { el: 40, out: 500, back: 50 }, s: { out: 50, boot: 0 }, refs: refs(600) }],
  // Round 15's cases stay safe.
  ['latency 250 ms before every request', { p: { stall: 250, el: 40 }, s: { stall: 250 }, refs: refs(2, 250) }],
  ['Chrome latency emulation 250 ms (on the answers)', { p: { el: 40, back: 250 }, s: {}, refs: refs(252) }],
  ['even wire 125 ms each way', { p: { el: 40, out: 125, back: 125 }, s: { out: 125 }, refs: refs(252) }],
  ['six slow images: the prepare queued 1,180 ms in the browser', { p: { stall: 1180, el: 40 }, s: {}, refs: refs(3) }],
  ['the prepare waited 800 ms for a busy server', { p: { el: 40, out: 800 }, s: {}, refs: refs(3) }],
  ['a new connection for the prepare (DNS + TLS 400 ms)', { p: { conn: 400, el: 40 }, s: {}, refs: refs(3) }],
  ['the answer\'s first byte 800 ms late on its way back', { p: { el: 40, back: 800 }, s: {}, refs: refs(3) }],
  ['no Resource Timing entry and the prepare queued 500 ms', { p: { stall: 500, el: 40 }, s: {}, refs: refs(3), noEntry: true }],
  ['an older server (no elapsed_ms), prepare 200 ms slower out', { p: { el: 40, out: 250, back: 50 }, s: { out: 50 }, refs: refs(500), el: false }],
];

(async () => {
  for (const [name, c] of CASES) {
    let r;
    try { r = await run(c); } catch (e) { t(name + ': runs', false, String(e && e.stack || e)); continue; }
    t(name + ': never held (send reaches the server at or after its minimum)', !r.held, r);
    // Not absurdly slow either: at most the answer's way back + the send's own trip + 40 ms after the safe moment.
    const bound = (c.p.back || 0) + (c.p.flush || 3) + (c.s.out || 0) + (c.s.stall || 0) + (c.s.boot === undefined ? 20 : c.s.boot) + (c.p.tail || 0) + 40;
    if (!c.noEntry && c.el !== false) t(name + ': waits at most one answer trip more than needed (' + bound + ' ms)', r.late <= bound, r);
  }
  const fn = src.slice(src.indexOf('function issuedAt('), src.indexOf('function timeout('));
  t('issuedAt() has no fastest-asset trip correction', fn.length > 0 && !/trip/.test(fn) && !/getEntriesByType/.test(fn), fn.slice(0, 300));
  t('issuedAt() returns responseStart', /return fb;\s*\}\s*$/.test(fn.trim() + '\n') || /return fb;\s*}$/.test(fn.trim()), fn.trim().slice(-80));
  t('no ROUND_TRIP_MAX any more', !/ROUND_TRIP_MAX/.test(src));
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
