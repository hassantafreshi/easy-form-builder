/**
 * QA r14 V1 (owner: Send → confirmation in under 3 s, also for an instant send, on real hosts: decision 22). With a
 * network round trip of about 120 ms or more an instant send went over 3 s (3.57 s at 250 ms), because the page
 * counted the anti-spam wait from when the forms/session/prepare answer arrived, so the trip to the server was
 * counted twice. The page now counts it from when the server issued the time (its answer says how long it worked,
 * elapsed_ms; the request's own timing says when it left the browser). The server's minimum is unchanged.
 *
 * Real WordPress and a real browser, anti-spam minimum 3 s, honeypot on. Every request to the site is held LAT ms
 * by a Playwright route before it goes out (LATS, default 0,100,250,400).
 * Instant send: Send at once after the form is shown on screen (the page is opened at the form), autofill without
 * focus and typed with focus.
 *  1. at 250 ms: en_US and fa_IR × 1280 and 375 × a 3- and a 10-field text form × both modes, RUNS (10) runs each with
 *     a random delay before each view: click → confirmation p95 < 3,300 ms in every cell (see round 16 below);
 *  2. at 0 and 100 ms (en_US 1280, fa_IR 375; RUNS_OTHER runs): p95 < 3,000 ms;
 *     at 400 ms: each trip is counted once (p95 < 2,800 ms + 2 × LAT), printed for the report;
 *  3. every entry is a normal one (not too_fast): the server's minimum was met, at every latency;
 *  4. a normal send (4.5 s after the form is shown) takes about 0.1 s + the latency (median < LAT + 500 ms);
 *  5. the prepare answer carries elapsed_ms; no page errors; no sideways scroll.
 * The server side (a bot posting at once or without the page is still held) is tests/test-spam-ms-r13.php.
 *
 * QA r15 T1: the whole matrix takes about 1,530 s, longer than the suite gives a site test (1,200 s), so the suite
 * could never pass it. The default run (the suite's) keeps every 0, 100 and 250 ms cell (at 250 ms all four views,
 * both forms, both modes) with RUNS=5 at 250 ms; the 400 ms check and 10 runs per 250 ms cell are the full matrix:
 * EFB_INSTANT_FULL=1. The file also asks the suite for more time (below), so even the full matrix fits.
 * @suite-timeout 2400
 *
 * QA r16 (owner default of round 16: a real visitor is never held because of the timing math; about 3.0-3.2 s is
 * accepted as the floor for a real 250 ms round trip): the page now counts the wait from the prepare answer's first
 * byte, with no trip correction (tests/test-spam-issue-from-r16.js). The route here delays every request by LAT, so
 * an instant send takes about 2,600 ms (the server's minimum from the prepare) + 2 × LAT: measured 2,620 / 2,880 /
 * 3,190 / 3,480 ms at 0 / 100 / 250 / 400 ms. Above 100 ms the check is p95 < 2,800 + 2 × LAT (3,300 ms at 250 ms).
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-spam-instant-send-r14.js
 *      default: LATS=0,100,250 RUNS=5 RUNS_OTHER=3; EFB_INSTANT_FULL=1: LATS=0,100,250,400 RUNS=10 (each can be set)
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('spam minimum time: instant send with network latency')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const SHOT = process.env.EFB_SHOT_DIR || '';
const FULL = process.env.EFB_INSTANT_FULL === '1';
const RUNS = Number(process.env.RUNS || (FULL ? 10 : 5));
const RUNS_OTHER = Number(process.env.RUNS_OTHER || 3);
const LATS = String(process.env.LATS || (FULL ? '0,100,250,400' : '0,100,250')).split(',').map(Number);
console.log(`matrix: ${FULL ? 'full (EFB_INSTANT_FULL=1)' : 'default'}; latencies ${LATS.join(', ')} ms; ${RUNS} runs per 250 ms cell, ${RUNS_OTHER} per other cell`);
const ORIGIN = new URL(W.url()).origin;

// QA r15 T3: the owner's settings and the site language are put back exactly, also when the suite stops the run.
W.keepSite(['WPLANG']);
const was = ctl('f12-setting', '');
ctl('f12-setting', 'spam_honeypot=1&spam_min_time=3&spam_action=spam');
const mk = (n) => {
  const fields = []; for (let i = 1; i <= n; i++) fields.push({ key: 'f' + i, type: 'text', name: 'Field ' + i });
  const F = ctl('f03-form', 'R14 V1 latency ' + n, JSON.stringify(fields), 'sendEmail=0&email=');
  return { n, fid: F.form_id, ids: F.ids, url: ctl('page', F.form_id).url };
};
const FORMS = [mk(3), mk(10)];
const reasons = (id) => ((ctl('f14-log', id) || []).filter((r) => r.action === 'spam').pop() || {}).meta || '';
const med = (a) => { const x = [...a].sort((m, n) => m - n); return x.length % 2 ? x[(x.length - 1) / 2] : (x[x.length / 2 - 1] + x[x.length / 2]) / 2; };
const p95 = (a) => { const s = [...a].sort((m, n) => m - n); return s[Math.min(s.length - 1, Math.ceil(0.95 * s.length) - 1)]; };

async function one(browser, f, loc, w, mode, lat, shot) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w < 500 ? 812 : 900 } });
  // The latency: each request to the site waits LAT ms before it leaves the browser (a slow or far host).
  if (lat > 0) await ctx.route((u) => u.origin === ORIGIN, async (route) => { await new Promise((r) => setTimeout(r, lat)); await route.continue().catch(() => {}); });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  // The test site has no site icon: the browser's own /favicon.ico request is a 404 on a first view (not the plugin).
  p.on('console', (m) => { if (m.type() === 'error' && !/\/favicon\.ico$/.test((m.location() && m.location().url) || '')) errs.push('console: ' + m.text().slice(0, 160) + ' @' + ((m.location() && m.location().url) || '').replace(/^https?:\/\/[^/]+/, '')); });
  p.on('response', (r) => { if (r.status() >= 400) errs.push(r.status() + ' ' + r.url().replace(/^https?:\/\/[^/]+/, '').slice(0, 120)); });
  const preps = []; p.on('response', async (r) => { if (/session(\/|%2F)prepare/.test(r.url())) { try { preps.push(await r.json()); } catch (e) {} } });
  await p.addInitScript(() => {
    window.__t = {};
    // A visitor sees the form: the page is opened at the form (scrolled to it as soon as it is there, then to its
    // Send button on a tall form), and "shown" is the Send button visible on the screen.
    const tick = () => {
      const body = document.querySelector('[id^="body_efb_"]');
      if (body && !window.__t.scrolled) { window.__t.scrolled = 1; body.scrollIntoView({ block: 'start' }); }
      const el = document.querySelector('#btn_send_efb');
      if (el && el.offsetParent !== null) { const r = el.getBoundingClientRect(); if (r.top >= -1 && r.bottom <= innerHeight + 1) { window.__t.shown = performance.now(); return; } el.scrollIntoView({ block: 'end' }); }
      requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
    new MutationObserver(() => { const el = document.querySelector('#doneTitleEfb'); if (el && el.offsetParent !== null && !window.__t.done) { window.__t.done = performance.now(); requestAnimationFrame(() => requestAnimationFrame(() => { window.__t.paint = performance.now(); })); } }).observe(document, { childList: true, subtree: true, attributes: true });
  });
  const before = ctl('f14-entries', f.fid).length;
  await new Promise((r) => setTimeout(r, Math.floor(Math.random() * 1000)));
  await p.goto(f.url, { waitUntil: 'commit', timeout: 60000 });
  await p.waitForFunction(() => window.__t.shown, null, { timeout: 30000, polling: 'raf' });
  const word = loc === 'en_US' ? 'Answer ' : 'پاسخ ';
  if (mode === 'focus') { let k = 0; for (const id of Object.values(f.ids)) await p.fill(`[id="${id}_"]`, word + (++k)); }
  else if (mode === 'auto') {
    await p.evaluate(([ids, word]) => { let k = 0; const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set; for (const id of ids) { const el = document.getElementById(id + '_'); if (!el) continue; set.call(el, word + (++k)); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); } }, [Object.values(f.ids), word]);
  } else {
    let k = 0; for (const id of Object.values(f.ids)) await p.fill(`[id="${id}_"]`, word + (++k));
    const left = 4500 - (await p.evaluate(() => performance.now() - window.__t.shown)); if (left > 0) await p.waitForTimeout(left);
  }
  const c = await p.evaluate(() => { const c = performance.now(); document.querySelector('#btn_send_efb').click(); return { c, since: c - window.__t.shown }; });
  await p.waitForFunction(() => window.__t.paint, null, { timeout: 30000 }).catch(() => {});
  const tt = await p.evaluate(() => window.__t);
  const net = await p.evaluate((c) => performance.getEntriesByType('resource').filter((e) => /wp-json|admin-ajax/.test(e.name)).map((e) => [e.name.replace(/^.*?(wp-json\/|admin-ajax)/, '').slice(0, 40), Math.round(e.startTime - c), Math.round(e.requestStart - c), Math.round(e.responseStart - c), Math.round(e.responseEnd - c)]), c.c);
  let entry = null;
  for (let i = 0; i < 40; i++) { const es = ctl('f14-entries', f.fid); if (es.length > before) { entry = es[es.length - 1]; break; } await p.waitForTimeout(100); }
  if (shot) await p.screenshot({ path: shot });
  const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  await ctx.close();
  return { ms: tt.paint ? Math.round(tt.paint - c.c) : 99999, since: Math.round(c.since), ok: !!entry && Number(entry.entry_status) === 0 && reasons(entry.msg_id) === '', entry: entry && { st: entry.entry_status, why: reasons(entry.msg_id) }, errs, ov, prep: preps[0] || null, net };
}

(async () => {
  const browser = await W.launch();
  const table = [];
  try {
    let first = true;
    for (const lat of LATS) {
      const full = lat === 250;
      const locs = full ? [['en_US', 1280], ['en_US', 375], ['fa_IR', 1280], ['fa_IR', 375]] : [['en_US', 1280], ['fa_IR', 375]];
      const runs = full ? RUNS : RUNS_OTHER;
      for (const [loc, w] of locs) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        for (const f of FORMS) for (const mode of ['auto', 'focus']) {
          if (process.env.ONLY && process.env.ONLY !== `${lat}:${loc}:${w}:${f.n}:${mode}`) continue; // e.g. ONLY=250:fa_IR:375:10:auto
          const rs = [];
          for (let i = 0; i < runs; i++) rs.push(await one(browser, f, loc, w, mode, lat, SHOT && i === 0 ? path.join(SHOT, `v1-lat${lat}-${mode}-${f.n}-${loc}-${w}.png`) : ''));
          const ms = rs.map((r) => r.ms);
          const sum = { median: med(ms), p95: p95(ms), max: Math.max(...ms) };
          const cell = `${lat} ms: ${loc} ${w} ${f.n} fields ${mode === 'auto' ? 'autofill, no focus' : 'typed, with focus'}`;
          table.push([lat, loc, w, f.n, mode, sum.median, sum.p95, sum.max]);
          console.log(`  ${cell}: click → confirmation ${JSON.stringify(sum)} runs ${JSON.stringify(ms)} since shown ${JSON.stringify(rs.map((r) => r.since))}`);
          for (const r of rs) if (r.ms >= 2900) console.log(`    slow run ${r.ms} ms, requests from the click [path, start, requestStart, responseStart, end]: ${JSON.stringify(r.net)}`);
          if (lat <= 100) t(`${cell}: instant send p95 < 3,000 ms (${runs} runs)`, sum.p95 < 3000, sum);
          else t(`${cell}: instant send p95 < ${(2800 + 2 * lat).toLocaleString('en-US')} ms, each trip counted once (${runs} runs)`, sum.p95 < 2800 + 2 * lat, sum);
          t(`${cell}: every entry normal (not too_fast)`, rs.every((r) => r.ok), rs.filter((r) => !r.ok).map((r) => ({ entry: r.entry, ms: r.ms, prep: r.prep && { wait_ms: r.prep.wait_ms, elapsed_ms: r.prep.elapsed_ms }, net: r.net })));
          t(`${cell}: no page errors, no sideways scroll`, rs.every((r) => !r.errs.length && r.ov <= 0), rs.map((r) => [r.errs, r.ov]));
          if (first) { first = false; const pr = rs[0].prep || {}; t('the prepare answer says how long the server worked (elapsed_ms)', typeof pr.elapsed_ms === 'number' && pr.elapsed_ms >= 0 && pr.elapsed_ms < 5000 && typeof pr.wait_ms === 'number', pr && { wait_ms: pr.wait_ms, elapsed_ms: pr.elapsed_ms }); }
        }
        if (process.env.ONLY) continue;
        const f = FORMS[0]; const rs = [];
        for (let i = 0; i < 3; i++) rs.push(await one(browser, f, loc, w, 'normal', lat, SHOT && i === 0 ? path.join(SHOT, `v1-lat${lat}-normal-${loc}-${w}.png`) : ''));
        const ms = rs.map((r) => r.ms);
        console.log(`  ${lat} ms: ${loc} ${w} normal send (4.5 s after shown): ${JSON.stringify(ms)}`);
        table.push([lat, loc, w, 3, 'normal', med(ms), p95(ms), Math.max(...ms)]);
        t(`${lat} ms: ${loc} ${w}: a normal send takes about 0.1 s + the latency (median < ${lat + 500} ms) and is stored normally`, med(ms) < lat + 500 && rs.every((r) => r.ok), { ms, e: rs.map((r) => r.entry) });
      }
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 600));
  } finally {
    await browser.close();
    ctl('locale', '');
    ctl('f12-setting', ['spam_honeypot', 'spam_min_time', 'spam_action'].map((k) => k + '=' + (was[k] === null || was[k] === undefined ? 'del' : encodeURIComponent(was[k]))).join('&'));
    for (const f of FORMS) ctl('f14-purge-form', f.fid);
  }
  console.log('\nlatency | locale | width | fields | mode | median | p95 | max');
  for (const r of table) console.log(r.join(' | '));
  done();
})();
