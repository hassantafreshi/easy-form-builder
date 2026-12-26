/**
 * QA r13 V1 (owner: Send → confirmation in under 3 s, also for an instant send, at p95; keep the configured minimum;
 * bots are still caught). Real WordPress and a real browser, anti-spam minimum 3 s, honeypot on.
 *
 * Instant send: Send is pressed as soon as the form is on screen (within about 0.2 s), in two ways:
 *  - autofill: the browser fills every field without focus, Send at once;
 *  - with focus: every field typed in (Playwright fill), Send at once.
 * Matrix: en_US and fa_IR × 1280 and 375 × a 3-field and a 10-field text form, RUNS runs each (default 10) with a
 * random delay before each page view (so prepare lands anywhere in a second).
 *  1. click → confirmation painted: p95 < 3,000 ms in every cell (median and max printed);
 *  2. every entry is a normal one (not too_fast): the server's minimum was met;
 *  3. a normal send (Send 4.5 s after the form is shown) stays fast: median < 600 ms;
 *  4. the runtime token carries t0ms (the session's start in milliseconds), kept on a token refresh;
 *  5. no page errors, no sideways scroll.
 * The server side (a bot that posts at once, or without the page) is tests/test-spam-ms-r13.php and
 * tests/test-spam-runtime-http.php.
 *
 * About 800 s on a quiet machine: @suite-timeout 2400
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-spam-instant-send-r13.js   (RUNS=10, CELLS=all|quick)
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('spam minimum time: instant send p95')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const SHOT = process.env.EFB_SHOT_DIR || '';
const RUNS = Number(process.env.RUNS || 10);
const QUICK = process.env.CELLS === 'quick';

const was = ctl('f12-setting', '');
ctl('f12-setting', 'spam_honeypot=1&spam_min_time=3&spam_action=spam');
const mk = (n) => {
  const fields = []; for (let i = 1; i <= n; i++) fields.push({ key: 'f' + i, type: 'text', name: 'Field ' + i });
  const F = ctl('f03-form', 'R13 V1 instant ' + n, JSON.stringify(fields), 'sendEmail=0&email=');
  return { n, fid: F.form_id, ids: F.ids, url: ctl('page', F.form_id).url };
};
const FORMS = [mk(3), mk(10)];
const reasons = (id) => ((ctl('f14-log', id) || []).filter((r) => r.action === 'spam').pop() || {}).meta || '';
const med = (a) => { const x = [...a].sort((m, n) => m - n); return x.length % 2 ? x[(x.length - 1) / 2] : (x[x.length / 2 - 1] + x[x.length / 2]) / 2; };
const p95 = (a) => { const s = [...a].sort((m, n) => m - n); return s[Math.min(s.length - 1, Math.ceil(0.95 * s.length) - 1)]; };
const tok = (s) => { try { return JSON.parse(Buffer.from(String(s).split('.')[0].replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString()); } catch (e) { return {}; } };

async function one(browser, f, loc, w, mode, shot) {
  const ctx = await browser.newContext({ viewport: { width: w, height: w < 500 ? 812 : 900 } });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  const toks = []; p.on('response', async (r) => { if (/session(\/|%2F)prepare/.test(r.url())) { try { toks.push((await r.json()).runtime_token); } catch (e) {} } });
  await p.addInitScript(() => {
    window.__t = {};
    const tick = () => { const el = document.querySelector('#btn_send_efb'); if (el && el.offsetParent !== null) { window.__t.shown = performance.now(); return; } requestAnimationFrame(tick); };
    requestAnimationFrame(tick);
    new MutationObserver(() => { const el = document.querySelector('#doneTitleEfb'); if (el && el.offsetParent !== null && !window.__t.done) { window.__t.done = performance.now(); requestAnimationFrame(() => requestAnimationFrame(() => { window.__t.paint = performance.now(); })); } }).observe(document, { childList: true, subtree: true, attributes: true });
  });
  const before = ctl('f14-entries', f.fid).length;
  await new Promise((r) => setTimeout(r, Math.floor(Math.random() * 1000)));
  await p.goto(f.url, { waitUntil: 'commit' });
  await p.waitForFunction(() => window.__t.shown, null, { timeout: 20000, polling: 'raf' });
  const word = loc === 'en_US' ? 'Answer ' : 'پاسخ ';
  if (mode === 'focus') { let k = 0; for (const id of Object.values(f.ids)) await p.fill(`[id="${id}_"]`, word + (++k)); }
  else if (mode === 'auto') {
    await p.evaluate(([ids, word]) => { let k = 0; const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set; for (const id of ids) { const el = document.getElementById(id + '_'); if (!el) continue; set.call(el, word + (++k)); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); } }, [Object.values(f.ids), word]);
  } else {
    let k = 0; for (const id of Object.values(f.ids)) await p.fill(`[id="${id}_"]`, word + (++k));
    const left = 4500 - (await p.evaluate(() => performance.now() - window.__t.shown)); if (left > 0) await p.waitForTimeout(left);
  }
  const c = await p.evaluate(() => { const c = performance.now(); document.querySelector('#btn_send_efb').click(); return { c, since: c - window.__t.shown }; });
  await p.waitForFunction(() => window.__t.paint, null, { timeout: 20000 }).catch(() => {});
  const tt = await p.evaluate(() => window.__t);
  // A slow run's timeline (request start → end, from the form shown): which wait made it slow.
  const net = await p.evaluate((c) => performance.getEntriesByType('resource').filter((e) => /wp-json|admin-ajax/.test(e.name)).map((e) => [e.name.replace(/^.*?(wp-json\/|admin-ajax)/, '').slice(0, 40), Math.round(e.startTime - c), Math.round(e.responseEnd - c)]), c.c);
  let entry = null;
  for (let i = 0; i < 40; i++) { const es = ctl('f14-entries', f.fid); if (es.length > before) { entry = es[es.length - 1]; break; } await p.waitForTimeout(100); }
  if (shot) await p.screenshot({ path: shot });
  const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  await ctx.close();
  return { ms: tt.paint ? Math.round(tt.paint - c.c) : 99999, since: Math.round(c.since), ok: !!entry && Number(entry.entry_status) === 0 && reasons(entry.msg_id) === '', entry: entry && { st: entry.entry_status, why: reasons(entry.msg_id) }, errs, ov, tok: tok(toks[0]), net };
}

(async () => {
  const browser = await W.launch();
  try {
    const locs = QUICK ? [['en_US', 1280], ['fa_IR', 375]] : [['en_US', 1280], ['en_US', 375], ['fa_IR', 1280], ['fa_IR', 375]];
    let first = true;
    for (const [loc, w] of locs) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      for (const f of FORMS) for (const mode of ['auto', 'focus']) {
        if (process.env.ONLY && process.env.ONLY !== `${loc}:${w}:${f.n}:${mode}`) continue; // e.g. ONLY=fa_IR:375:10:auto
        const rs = [];
        for (let i = 0; i < RUNS; i++) rs.push(await one(browser, f, loc, w, mode, SHOT && i === 0 ? path.join(SHOT, `v1-instant-${mode}-${f.n}-${loc}-${w}.png`) : ''));
        const ms = rs.map((r) => r.ms);
        const sum = { median: med(ms), p95: p95(ms), max: Math.max(...ms), since_shown: rs.map((r) => r.since) };
        const cell = `${loc} ${w} ${f.n} fields ${mode === 'auto' ? 'autofill, no focus' : 'typed, with focus'}`;
        console.log(`  ${cell}: click → confirmation ${JSON.stringify(sum)} runs ${JSON.stringify(ms)}`);
        for (const r of rs) if (r.ms >= 2950) console.log(`    slow run ${r.ms} ms, requests from the click [path, start, end]: ${JSON.stringify(r.net)}`);
        t(`${cell}: instant send p95 < 3,000 ms (${RUNS} runs)`, sum.p95 < 3000, sum);
        t(`${cell}: every entry normal (not too_fast)`, rs.every((r) => r.ok), rs.filter((r) => !r.ok).map((r) => r.entry));
        t(`${cell}: no page errors, no sideways scroll`, rs.every((r) => !r.errs.length && r.ov <= 0), rs.map((r) => [r.errs, r.ov]));
        if (first) { first = false; t('the runtime token carries t0ms (milliseconds) and t0', Number.isInteger(rs[0].tok.t0ms) && Math.floor(rs[0].tok.t0ms / 1000) === rs[0].tok.t0, rs[0].tok); }
      }
      // 3. normal send
      const f = FORMS[0]; const rs = [];
      for (let i = 0; i < 3; i++) rs.push(await one(browser, f, loc, w, 'normal', SHOT && i === 0 ? path.join(SHOT, `v1-normal-${loc}-${w}.png`) : ''));
      const ms = rs.map((r) => r.ms);
      console.log(`  ${loc} ${w} normal send (4.5 s after shown): ${JSON.stringify(ms)}`);
      t(`${loc} ${w}: a normal send stays fast (median < 600 ms) and is stored normally`, med(ms) < 600 && rs.every((r) => r.ok), { ms, e: rs.map((r) => r.entry) });
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 600));
  } finally {
    await browser.close();
    ctl('locale', '');
    ctl('f12-setting', ['spam_honeypot', 'spam_min_time', 'spam_action'].map((k) => k + '=' + (was[k] === null || was[k] === undefined ? 'del' : encodeURIComponent(was[k]))).join('&'));
    for (const f of FORMS) ctl('f14-purge-form', f.fid);
  }
  done();
})();
