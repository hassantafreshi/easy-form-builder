/**
 * QA r12 S3 (owner: Send → confirmation in under 3 s, also for an instant send; count the anti-spam minimum from when
 * the form is shown, keep the owner's value, bots must still be caught).
 *
 * The anti-spam minimum (spam_min_time, 3 s here) counted from the visitor's first focus in the form (the page asked
 * forms/session/prepare then). A visitor whose browser filled the form (autofill: no focus) and who pressed Send 1 s
 * after the page showed waited the whole 3 s + 150 ms from the click: about 3.15 s to the confirmation.
 *
 * Now the page asks forms/session/prepare when the form is shown on screen, so the minimum runs while the visitor
 * reads the form:
 *  1. the session is prepared before any interaction (the form is shown, nothing focused);
 *  2. Send 1 s after the form is shown (fields filled without focus, as autofill does): click → confirmation < 3 s in
 *     every one of 5 runs (median / p95 printed), the entry is a normal one (not "too fast"), en_US 1280 and fa_IR 375;
 *  3. the request is still never sent before the server's minimum (the server check is unchanged: the answer is
 *     stored as a normal entry, never as too_fast);
 *  4. a form further down the page is prepared only when it is scrolled into view (not on every page view);
 *  5. no page errors, no sideways scroll.
 * Bots: the server's check (time() - t0 >= min, t0 = the session's start) is unchanged; tests/test-spam-runtime-http.php
 * still sends without the page and is still held as too_fast.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-spam-instant-send-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('spam minimum time: instant send')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const SHOT = process.env.EFB_SHOT_DIR || '';

const was = ctl('f12-setting', '');
ctl('f12-setting', 'spam_honeypot=1&spam_min_time=3&spam_action=spam');
const F = ctl('f03-form', 'R12 S3 instant', JSON.stringify([
  { key: 'a', type: 'text', name: 'First' }, { key: 'b', type: 'text', name: 'Second' }, { key: 'c', type: 'text', name: 'Third' },
]), 'sendEmail=0&email=');
const FID = F.form_id;
const P = ctl('page', FID);
const reasons = (id) => ((ctl('f14-log', id) || []).filter((r) => r.action === 'spam').pop() || {}).meta || '';

(async () => {
  const browser = await W.launch();
  try {
    const RUNS = Number(process.env.RUNS || 5);
    const med = (a) => { const x = [...a].sort((m, n) => m - n); return x.length % 2 ? x[(x.length - 1) / 2] : (x[x.length / 2 - 1] + x[x.length / 2]) / 2; };
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375]]) {
      ctl('locale', loc === 'en_US' ? '' : loc);
      const times = [], preps = [], bad = [], errs = [], ovs = [];
      for (let run = 0; run < RUNS; run++) {
        const ctx = await browser.newContext({ viewport: { width: w, height: w < 500 ? 812 : 900 } });
        const p = await ctx.newPage();
        p.on('pageerror', (e) => errs.push(String(e)));
        const prep = []; p.on('request', (r) => { if (/session(\/|%2F)prepare/.test(r.url())) prep.push(Date.now()); });
        await p.goto(P.url, { waitUntil: 'load' });
        await p.waitForSelector('#btn_send_efb', { state: 'visible', timeout: 20000 });
        const shown = Date.now();
        await p.evaluate(() => { window.__t = {}; new MutationObserver(() => { const el = document.querySelector('#doneTitleEfb'); if (el && el.offsetParent !== null && !window.__t.done) { window.__t.done = performance.now(); requestAnimationFrame(() => requestAnimationFrame(() => { window.__t.paint = performance.now(); })); } }).observe(document.body, { childList: true, subtree: true, attributes: true }); });
        await p.waitForTimeout(1000);
        preps.push(prep.length ? prep[0] - shown : null);
        // Autofill: the values arrive without focus, as the browser fills them.
        await p.evaluate((ids) => { for (const id of ids) { const el = document.getElementById(id + '_'); if (!el) continue; const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set; set.call(el, 'Auto ' + id.slice(0, 3)); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); } }, [F.ids.a, F.ids.b, F.ids.c]);
        const before = ctl('f14-entries', FID).length;
        const c0 = await p.evaluate(() => performance.now());
        await p.click('#btn_send_efb');
        await p.waitForFunction(() => window.__t.paint, null, { timeout: 20000 }).catch(() => {});
        const tt = await p.evaluate(() => window.__t);
        times.push(tt.paint ? Math.round(tt.paint - c0) : 99999);
        for (let i = 0; i < 40 && ctl('f14-entries', FID).length === before; i++) await p.waitForTimeout(100);
        const es = ctl('f14-entries', FID); const e = es.length > before ? es[es.length - 1] : null;
        if (!e || Number(e.entry_status) !== 0 || reasons(e.msg_id) !== '') bad.push(e && { st: e.entry_status, why: reasons(e.msg_id) });
        if (SHOT && run === 0) await p.screenshot({ path: path.join(SHOT, `s3-instant-${loc}-${w}.png`) });
        ovs.push(await p.evaluate(() => document.documentElement.scrollWidth - innerWidth));
        await ctx.close();
      }
      const s = [...times].sort((m, n) => m - n);
      const sum = { runs: times, median: med(times), p95: s[Math.min(s.length - 1, Math.ceil(0.95 * s.length) - 1)], max: s[s.length - 1] };
      console.log(`  ${loc} ${w}: click → confirmation ${JSON.stringify(sum)}; prepare after shown (ms) ${JSON.stringify(preps)}`);
      t(`${loc} ${w}: the session is prepared when the form is shown, before any focus (every run)`, preps.every((x) => x !== null && x <= 1000), preps);
      t(`${loc} ${w}: Send 1 s after the form is shown → confirmation in under 3 s (every run of ${RUNS})`, sum.max < 3000, sum);
      t(`${loc} ${w}: every entry is a normal one (the server's minimum was met: not too_fast)`, bad.length === 0, bad);
      t(`${loc} ${w}: no sideways scroll`, ovs.every((x) => x <= 0), ovs);
      t(`${loc} ${w}: no page errors`, errs.length === 0, errs);
    }

    /* 4. A form far below the fold: prepared only once it is scrolled into view. */
    {
      ctl('locale', '');
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 700 } });
      const p = await ctx.newPage();
      const prep = []; p.on('request', (r) => { if (/session(\/|%2F)prepare/.test(r.url())) prep.push(Date.now()); });
      await p.route(P.url, async (route) => { const r = await route.fetch(); let b = await r.text(); b = b.replace(/<body([^>]*)>/i, '<body$1><div style="height:4000px" id="r12spacer">spacer</div>'); route.fulfill({ response: r, body: b }); });
      await p.goto(P.url, { waitUntil: 'load' });
      await p.waitForTimeout(1500);
      const n0 = prep.length;
      await p.evaluate(() => { const b = document.getElementById('btn_send_efb'); if (b) b.scrollIntoView(); });
      for (let i = 0; i < 30 && prep.length === n0; i++) await p.waitForTimeout(100);
      t('a form below the fold is not prepared on page view', n0 === 0, n0);
      t('…and is prepared once it is scrolled into view', prep.length >= 1, prep.length);
      await ctx.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 600));
  } finally {
    await browser.close();
    ctl('locale', '');
    ctl('f12-setting', ['spam_honeypot', 'spam_min_time', 'spam_action'].map((k) => k + '=' + (was[k] === null || was[k] === undefined ? 'del' : encodeURIComponent(was[k]))).join('&'));
    ctl('f14-purge-form', FID);
  }
  done();
})();
