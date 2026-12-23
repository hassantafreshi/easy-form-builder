/**
 * QA r13 V5 (r12 verifier and critic, low; decision 22): on a rial (IRR) form with the older Persia Pay field, the pay
 * box went on saying 0 for about 0.8 s after a choice (the total was written after a fixed 800 ms pause), while the
 * Pay button was already on: a fast keyboard user reached Pay with "IRR 0" on screen. Now the total is written at
 * once (within 150 ms of the choice), in the page's digits, and it is still right after the old pause.
 * en 1280, fa_IR 375, ar 375; 3 choices each; no page errors.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-irr-instant-r13.js   (needs vendor/persiapay)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field on a rial form, digits')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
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
  const irr = po('legacy-form', 'persiaPay', 'PAY-OUT r13 IRR at once', ''); made.push(irr.form_id);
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
      const ms = [];
      for (const o of [irr.o2, irr.o1, irr.o2]) {
        const r = await p.evaluate(async ([fid, id]) => {
          const box = () => { const b = document.querySelector(`#payPriceEfb[data-formid="${fid}"]`); return b ? b.innerText.replace(/\s+/g, ' ').trim() : ''; };
          const before = box(); const t0 = performance.now();
          document.getElementById(id).click();
          const want = (document.getElementById(id + '-price') || {}).innerText || '';
          return await new Promise((res) => { const k = () => { const b = box(); if (b !== before || performance.now() - t0 > 3000) res({ ms: Math.round(performance.now() - t0), before, after: b, want: want.trim() }); else requestAnimationFrame(k); }; k(); });
        }, [irr.form_id, o]);
        ms.push(r);
        await p.waitForTimeout(1000);
      }
      const first = ms[0];
      t(`${tag}: after the first choice the pay box shows the amount within 150 ms (not 0 for 0.8 s)`, first.ms <= 150 && /125000/.test(digits(first.after)), first);
      t(`${tag}: every later choice shows its amount within 150 ms`, ms.every((r) => r.ms <= 150), ms.map((r) => [r.ms, r.after]));
      const settled = await p.evaluate((fid) => { const b = document.querySelector(`#payPriceEfb[data-formid="${fid}"]`); return b ? b.innerText.replace(/\s+/g, ' ').trim() : ''; }, irr.form_id);
      t(`${tag}: after the old pause the total is still the chosen one (125,000)`, /125000/.test(digits(settled)), settled);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS && v.loc !== 'en_US') {
        await p.evaluate(() => { const e = document.querySelector('.payRadio'); if (e) e.scrollIntoView({ block: 'start' }); });
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v5-irr-instant-${v.loc}-${v.w}.png`) });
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
