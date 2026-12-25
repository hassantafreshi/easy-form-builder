/**
 * QA r10 A1 (critic r9, decisions 22 and 23): a Toman (IRT) form still on the older Persia Pay field charges rials, a
 * tenth of its Toman prices (r9 A4: the owner is told and switches; nothing moves by itself). Until the owner switches,
 * the visitor read "Child 125,000 Toman" right above the pay box "IRR 125,000 (12,500 Toman)": one amount shown, another
 * charged. Now, on such a form only:
 *  - every choice price shows what is charged (IRR 125,000, and (12,500 Toman) under it), as the pay box does;
 *  - the pay box says in plain words that ZarinPal charges this form in rials (10 rials = 1 Toman);
 *  - what is charged and the stored form do not change (the form's text is byte for byte the same).
 * A form already switched to the new ZarinPal field (Toman prices charged) and an IRR form look as before.
 * en 1280, fa_IR 375, ar 375; no sideways scroll on phones.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-irt-visitor-r10.js   (needs vendor/persiapay)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not here'); process.exit(0); }
if (W.skipWithoutWp('older Persia Pay field on a Toman form, visitor')) process.exit(0);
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
  po('keys', 'old'); // QA r20: the switched form needs a ZarinPal key (a placeholder); it counted on those another test left
  const made = [];
  const form = (name, extra) => { const f = po('legacy-form', 'persiaPay', 'PAY-OUT r10 ' + name, extra || ''); made.push(f.form_id); return f; };
  const irt = form('IRT', 'currency=irt'), irr = form('IRR'), sw = form('switched', 'currency=irt');
  const moved = JSON.parse(php(`echo wp_json_encode(\\Emsfb\\Payments\\Legacy_Migration::migrate_form(${sw.form_id},'admin',true,true));`));
  t('set-up: the third form is switched by the owner (new ZarinPal field, Toman kept)', moved.status === 'migrated' && moved.reason === 'toman_kept', moved);
  const pages = {};
  for (const f of [irt, irr, sw]) pages[f.form_id] = ctl('page', f.form_id);
  const sha0 = po('form-json', irt.form_id).sha;
  const browser = await W.launch();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  const read = async (p, fid, child) => {
    await p.goto(pages[fid].url, { waitUntil: 'networkidle' });
    await p.waitForTimeout(1500);
    await p.evaluate((id) => { const i = document.getElementById(id); if (i) i.click(); }, child);
    await p.waitForTimeout(1500);
    return p.evaluate((o) => {
      const txt = (e) => (e ? e.innerText.replace(/\s+/g, ' ').trim() : null);
      const box = document.querySelector(`#payPriceEfb[data-formid="${o.fid}"]`);
      const card = box && box.closest('.card');
      const note = card && card.querySelector('.efb-pp-note');
      return { o1: txt(document.getElementById(o.o1 + '-price')), o2: txt(document.getElementById(o.o2 + '-price')), box: txt(box),
        note: txt(note), noteDir: note ? getComputedStyle(note).direction : null, over: document.documentElement.scrollWidth - innerWidth };
    }, { fid, o1: child === irt.o2 ? irt.o1 : (child === irr.o2 ? irr.o1 : sw.o1), o2: child });
  };
  // QA r19 U2: on a Persian page the Toman amount reads "مبلغ (تومان): ۱۲٬۵۰۰" (core's existing "Amount in Toman", until the
  // pack has "%s Toman"); elsewhere "(12,500 Toman)". Either way the Toman amount is said apart from the rials.
  const tomanPart = (s, n) => new RegExp('\\(.*' + n + '.*\\)').test(digits(s)) || new RegExp('\\(تومان\\): *' + n + '$').test(digits(s));
  const amountInBrackets = (s) => /\([^)]*\d/.test(digits(s));
  try {
    for (const v of views) {
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const tag = `${v.loc} ${v.w}`;
      const a = await read(p, irt.form_id, irt.o2);
      // The amounts, digits only: 125000 (rials) / 12500 (Toman) for Child, 250000 / 25000 for Adult.
      t(`${tag}, IRT older field: Child shows what is charged: IRR 125,000 and (12,500 Toman), not "125,000 Toman"`, a.o2 && tomanPart(a.o2, 12500) && /125000/.test(digits(a.o2)) && !/^[^(]*125000[^(]*(Toman|تومان)/.test(digits(a.o2)), a);
      t(`${tag}, IRT older field: Adult shows IRR 250,000 and (25,000 Toman)`, a.o1 && /250000/.test(digits(a.o1)) && tomanPart(a.o1, 25000), a);
      t(`${tag}, IRT older field: the pay box charges the same amount the chosen choice shows`, a.box && a.o2 && String(digits(a.box).match(/\d+/g)) === String(digits(a.o2).match(/\d+/g)), a);
      const sys = (x) => (/[\u0660-\u0669]/.test(x) ? 'arab' : /[\u06f0-\u06f9]/.test(x) ? 'arabext' : 'latn');
      t(`${tag}, IRT older field: the pay box and the choices use the same digits`, a.box && a.o2 && sys(a.box) === sys(a.o2), a);
      t(`${tag}, IRT older field: the pay box says plainly that it is charged in rials (10 rials = 1 Toman)`, !!a.note && /10/.test(digits(a.note)), a);
      t(`${tag}: no sideways scroll`, a.over <= 0, a);
      const b = await read(p, irr.form_id, irr.o2);
      t(`${tag}, IRR form: its prices as before (rials, no Toman in brackets), no note`, b.o2 && /125000/.test(digits(b.o2)) && !amountInBrackets(b.o2) && b.note === null, b);
      const c = await read(p, sw.form_id, sw.o2);
      t(`${tag}, switched form: the Toman prices charged are shown as before (125,000 Toman), no note`, c.o2 && /125000/.test(digits(c.o2)) && !amountInBrackets(c.o2) && c.note === null, c);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS) {
        await read(p, irt.form_id, irt.o2);
        await p.evaluate(() => { const e = document.querySelector('.payRadio'); if (e) e.scrollIntoView({ block: 'start' }); });
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `a1-irt-visitor-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
    t('the stored IRT form is byte for byte the same (nothing moved, nothing charged differently)', po('form-json', irt.form_id).sha === sha0);
  } finally {
    setLocale('en_US');
    await browser.close();
    for (const id of made) W.wpEval(`wp_delete_post(${pages[id] ? pages[id].id : 0}, true);`);
    po('form-delete', ...made);
    flag('AdnPPF', had === '' ? '0' : had);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
