/**
 * QA r14 V3 (regression from QA r13 V5): on a rial (IRR) form with the older Persia Pay field, choosing option A and
 * then option B within 0.8 s showed B, then A's total again (the 800 ms timer of the first choice still wrote A's
 * total), then B. Each choice now cancels the previous timer, so once B is shown A's total never comes back.
 * en 1280, fa_IR 375, ar 375; A then B 300 ms apart, both orders, the pay box sampled every frame for 1.6 s; the Pay
 * button reached by Tab still says B; no page errors.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-irr-flick-r14.js   (needs vendor/persiapay)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field on a rial form, digits')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the add-on switches and currency settings it sets and the language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
// Persian and Arabic digits read as 0-9, separators dropped: "۱۲۵٬۰۰۰" and "125,000" are both 125000.
const digits = (s) => String(s).replace(/[\u06f0-\u06f9]/g, (d) => String(d.charCodeAt(0) - 0x6f0)).replace(/[\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) - 0x660)).replace(/[,\u066c\u060c\u00a0\u202f\u200e\u200f\u2066-\u2069.\u066b]/g, '');

(async () => {
  const had = flagOf('AdnPPF');
  flag('AdnPPF', '1');
  const made = [];
  const irr = po('legacy-form', 'persiaPay', 'PAY-OUT r14 IRR no flick', ''); made.push(irr.form_id);
  const pg = ctl('page', irr.form_id);
  const browser = await W.launch();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const tag = `${v.loc} ${v.w}`;
      await p.goto(pg.url, { waitUntil: 'networkidle' });
      await p.waitForTimeout(1500);
      for (const [a, b] of [[irr.o1, irr.o2], [irr.o2, irr.o1]]) {
        const r = await p.evaluate(async ([fid, a, b]) => {
          const box = () => { const x = document.querySelector(`#payPriceEfb[data-formid="${fid}"]`); return x ? x.innerText.replace(/\s+/g, ' ').trim() : ''; };
          const price = (id) => ((document.getElementById(id + '-price') || {}).innerText || '').trim();
          const seen = []; const t0 = performance.now();
          const tick = () => { const s = box(); if (!seen.length || seen[seen.length - 1][1] !== s) seen.push([Math.round(performance.now() - t0), s]); if (performance.now() - t0 < 1700) requestAnimationFrame(tick); };
          tick();
          document.getElementById(a).click();
          await new Promise((r) => setTimeout(r, 300));
          const bAt = Math.round(performance.now() - t0);
          document.getElementById(b).click();
          await new Promise((r) => setTimeout(r, 1500));
          return { seen, bAt, wantA: price(a), wantB: price(b), final: box() };
        }, [irr.form_id, a, b]);
        const dA = digits(r.wantA).replace(/\D/g, ''), dB = digits(r.wantB).replace(/\D/g, '');
        const num = (s) => digits(s).replace(/\D/g, '');
        // From when B's total is first shown, every later value is B's.
        const firstB = r.seen.findIndex(([ms, s]) => ms >= r.bAt && num(s).indexOf(dB) === 0);
        const later = firstB < 0 ? [] : r.seen.slice(firstB);
        t(`${tag}: A (${dA}) then B (${dB}) 0.3 s apart: B is shown and A's total never comes back`, dA !== dB && firstB >= 0 && later.every(([, s]) => num(s).indexOf(dB) === 0), r.seen);
        t(`${tag}: after the old pause the box still shows B`, num(r.final).indexOf(dB) === 0, r.final);
      }
      // Keyboard: Tab from the last choice to Pay, the total is the chosen one.
      await p.focus(`[id="${irr.o1}"]`); await p.keyboard.press('Space'); await p.waitForTimeout(200);
      await p.focus(`[id="${irr.o2}"]`); await p.keyboard.press('Space'); await p.waitForTimeout(1200);
      const kb = await p.evaluate(([fid, b]) => ({ box: (document.querySelector(`#payPriceEfb[data-formid="${fid}"]`) || {}).innerText || '', want: ((document.getElementById(b + '-price') || {}).innerText || '').trim() }), [irr.form_id, irr.o2]);
      t(`${tag}: by keyboard (Space on A, then B) the box ends on B`, digits(kb.box).replace(/\D/g, '').indexOf(digits(kb.want).replace(/\D/g, '')) === 0, kb);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS) {
        await p.evaluate(() => { const e = document.querySelector('.payRadio') || document.querySelector('#payPriceEfb'); if (e) e.scrollIntoView({ block: 'start' }); });
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v3-irr-flick-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    W.wpEval(`wp_delete_post(${pg ? pg.id : 0}, true);`);
    po('form-delete', ...made);
    flag('AdnPPF', had === '' ? '0' : had);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
