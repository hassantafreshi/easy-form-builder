/**
 * QA r12 V4 (critic r10, decision 22): on a rial (IRR) form with the older Persia Pay field, the pay box showed Latin
 * digits in Arabic ("125,000 ر.إ.") while the choices above it showed Arabic-Indic digits ("١٢٥٬٠٠٠"): one amount,
 * two ways of writing it. Now the pay box uses the digits of the choices: Arabic-Indic in ar, Persian in fa, 0-9 in
 * en, before a choice (its 0) and after; the amount and the stored form do not change.
 * en 1280, fa_IR 375, ar 375; no sideways scroll on phones.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-irr-digits-r12.js   (needs vendor/persiapay)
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
  const irr = po('legacy-form', 'persiaPay', 'PAY-OUT r12 IRR digits', ''); made.push(irr.form_id);
  const pg = ctl('page', irr.form_id);
  const sha0 = po('form-json', irr.form_id).sha;
  const browser = await W.launch();
  const views = [{ loc: 'en_US', w: 1280, h: 900, sys: 'latn' }, { loc: 'fa_IR', w: 375, h: 800, sys: 'arabext' }, { loc: 'ar', w: 375, h: 800, sys: 'arab' }];
  const sys = (x) => (/[\u0660-\u0669]/.test(x) ? 'arab' : /[\u06f0-\u06f9]/.test(x) ? 'arabext' : /[0-9]/.test(x) ? 'latn' : 'none');
  const box = (p) => p.evaluate((fid) => { const b = document.querySelector(`#payPriceEfb[data-formid="${fid}"]`); return b ? b.innerText.replace(/\s+/g, ' ').trim() : null; }, irr.form_id);
  try {
    for (const v of views) {
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const tag = `${v.loc} ${v.w}`;
      await p.goto(pg.url, { waitUntil: 'networkidle' });
      await p.waitForTimeout(1500);
      const zero = await box(p);
      t(`${tag}, IRR form: before a choice, the pay box's 0 is in the page's digits (${v.sys})`, sys(zero) === v.sys, zero);
      await p.evaluate((id) => { const i = document.getElementById(id); if (i) i.click(); }, irr.o2);
      await p.waitForTimeout(1500);
      const r = await p.evaluate((o) => { const txt = (e) => (e ? e.innerText.replace(/\s+/g, ' ').trim() : null); return { o2: txt(document.getElementById(o + '-price')), over: document.documentElement.scrollWidth - innerWidth }; }, irr.o2);
      r.box = await box(p);
      t(`${tag}, IRR form: the pay box charges the amount the choice shows (125,000)`, !!r.box && /125000/.test(digits(r.box)) && /125000/.test(digits(r.o2)), r);
      t(`${tag}, IRR form: the pay box and the choice use the same digits (${v.sys})`, sys(r.box) === v.sys && sys(r.o2) === v.sys, r);
      t(`${tag}: no sideways scroll`, r.over <= 0, r);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS && v.loc !== 'en_US') {
        await p.evaluate(() => { const e = document.querySelector('.payRadio'); if (e) e.scrollIntoView({ block: 'start' }); });
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v4-irr-pay-digits-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
    t('the stored IRR form is byte for byte the same', po('form-json', irr.form_id).sha === sha0);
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
