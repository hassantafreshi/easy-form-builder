/**
 * QA r21 P1 (decision 22): the older pay boxes (PayPal, Stripe, Persia Pay) write their total like the choices' prices.
 * The choices come from the server (Payments\Money::format(), which isolates the currency sign right to left); the
 * total is written in the browser and did not: on an Arabic page it read "$US" beside choices that read "US$", on a
 * Persian page "ریال" stood on the other side of the number, and on a Toman form of the older Persia Pay field the
 * Toman line ran out of the total's box.
 * fa_IR 375, ar 375 and en 1280, after a choice is made:
 *  1. the total is the chosen price, character for character (the sign isolated as the server does);
 *  2. drawn, the sign is on the same side of the number in the total as in the choice;
 *  3. the first 0 has its sign on that side too;
 *  4. Toman form: both lines (rials, Toman) are inside the total's box; no sideways scroll.
 * The providers' scripts are stand-ins given to this page only. Needs vendor/paypal and vendor/persiapay.
 * Screenshots with EFB_SHOTS=<dir> (EFB_SHOTS_SUFFIX).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-legacy-paybox-total-r21.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
for (const a of ['paypal', 'persiapay']) if (!fs.existsSync(path.join(__dirname, '..', 'vendor', a))) { console.log(`[SKIP] vendor/${a} is not here\nRESULTS: 0 passed, 0 failed (skipped: vendor/${a} is not here)`); process.exit(0); }
if (W.skipWithoutWp('older pay boxes, the total as the choices')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const SHOTS = process.env.EFB_SHOTS || '', SUFFIX = process.env.EFB_SHOTS_SUFFIX || '';
const STUB = 'window.Stripe=function(){return{elements(){return{create(){return{mount(){},on(){},update(){}}}}}}};window.paypal_efb=window.paypal={Buttons(){return{render(){return Promise.resolve()}}}};';
const CASES = { 'paypal-usd': ['paypal', 'currency=usd'], 'persia-irr': ['persiaPay', 'currency=irr'], 'persia-irt': ['persiaPay', 'currency=irt'] };
if (fs.existsSync(path.join(__dirname, '..', 'vendor', 'stripe'))) CASES['stripe-eur'] = ['stripe', 'currency=eur'];

/** In the page: the text of an element, and whether its currency sign is drawn left of its number (null: no sign or no number). */
const READ = () => {
  const side = (el) => {
    if (!el) return null;
    const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT); let n, sign = null, num = null;
    while ((n = w.nextNode())) {
      const s = n.nodeValue;
      for (let i = 0; i < s.length; i++) {
        const c = s[i], digit = /[0-9\u0660-\u0669\u06f0-\u06f9]/.test(c), mark = /[\s\u00a0\u200e\u200f\u2066-\u2069.,\u066b\u066c()\-:]/.test(c);
        if (!digit && mark) continue;
        const r = document.createRange(); r.setStart(n, i); r.setEnd(n, i + 1); const b = r.getBoundingClientRect();
        if (!b.width) continue;
        if (digit) { if (num === null) num = b.left; } else if (sign === null) sign = b.left;
      }
      if (sign !== null && num !== null) break;
    }
    return sign === null || num === null ? null : sign < num;
  };
  const box = (e) => { const r = e.getBoundingClientRect(); return { top: Math.round(r.top), bottom: Math.round(r.bottom), left: Math.round(r.left), right: Math.round(r.right) }; };
  const tot = document.querySelector('.totalpayEfb, .efb-pp-charged'), pill = document.getElementById('payPriceEfb');
  const picked = document.querySelector('.form-check-input:checked');
  const price = picked ? picked.closest('.form-check').querySelector('.efb-crrncy') : document.querySelector('.efb-crrncy');
  const first = (e) => (e && e.querySelector('bdi')) || e;
  return { total: tot ? tot.textContent.trim() : null, price: price ? price.textContent.trim() : null, totalSide: side(first(tot)), priceSide: side(first(price)),
    lines: tot ? [...tot.querySelectorAll('bdi')].map(box) : [], pill: pill ? box(pill) : null, over: document.documentElement.scrollWidth - innerWidth };
};
const cp = (s) => [...String(s || '')].map((c) => (c.codePointAt(0) > 0x7e ? 'U+' + c.codePointAt(0).toString(16) : c)).join('');

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const had = {};
  for (const c of ['AdnPPF', 'AdnPAP', 'AdnSPF']) { had[c] = flagOf(c); flag(c, '1'); }
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const forms = {};
  for (const k of Object.keys(CASES)) { const f = po('legacy-form', CASES[k][0], 'PAY-OUT r21 total ' + k, CASES[k][1]); f.url = ctl('page', f.form_id).url; forms[k] = f; }
  const browser = await W.launch();
  try {
    for (const v of [{ loc: 'fa_IR', w: 375, h: 850 }, { loc: 'ar', w: 375, h: 850 }, { loc: 'en_US', w: 1280, h: 900 }]) {
      setLocale(v.loc);
      for (const k of Object.keys(CASES)) {
        const f = forms[k], tag = `${v.loc} ${v.w}, ${k}`;
        const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
        await ctx.route(/^https:\/\/(js\.stripe\.com|www\.paypal\.com)\//, (r) => r.fulfill({ contentType: 'application/javascript', body: STUB }));
        const p = await ctx.newPage();
        const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
        await p.goto(f.url, { waitUntil: 'networkidle' });
        await p.waitForSelector('.totalpayEfb, .efb-pp-charged', { timeout: 20000 });
        await p.waitForTimeout(1500);
        const zero = await p.evaluate(READ);
        await p.focus(`[id="${f.o1}"]`);
        await p.keyboard.press('Space'); // chosen with the keyboard
        await p.waitForTimeout(1300);
        const r = await p.evaluate(READ);
        if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); await p.evaluate(() => { const e = document.querySelector('.totalpayEfb, .efb-pp-charged'); if (e) e.scrollIntoView({ block: 'center' }); }); await p.screenshot({ path: path.join(SHOTS, `paybox-${k}-${v.loc}-${v.w}${SUFFIX}.png`) }); }
        t(`1 ${tag}: the total is the chosen price, character for character ("${r.total}")`, r.total !== null && r.total !== '' && r.total === r.price, { total: cp(r.total), price: cp(r.price) });
        t(`2 ${tag}: drawn, the sign is on the same side of the number in the total and in the choice`, r.totalSide !== null && r.totalSide === r.priceSide, { total: r.totalSide, price: r.priceSide });
        t(`3 ${tag}: the first 0 has its sign on that side ("${zero.total}")`, zero.totalSide === r.priceSide, { zero: zero.totalSide, price: r.priceSide, cp: cp(zero.total) });
        if (k === 'persia-irt') t(`4 ${tag}: both lines are inside the total's box`, r.lines.length === 2 && r.pill && r.lines.every((l) => l.top >= r.pill.top - 1 && l.bottom <= r.pill.bottom + 1 && l.left >= r.pill.left - 1 && l.right <= r.pill.right + 1), { lines: r.lines, pill: r.pill });
        t(`${tag}: no sideways scroll, no page errors`, r.over <= 0 && errs.length === 0, { over: r.over, errs });
        await ctx.close();
      }
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 700));
  } finally {
    await browser.close();
    for (const k of Object.keys(forms)) { try { ctl('f12-delete-form', forms[k].form_id); } catch (e) { /* gone */ } }
    for (const c of Object.keys(had)) flag(c, had[c] === '' ? '0' : had[c]);
    ctl('plan', plan0);
    W.wpEval(`update_option('emsfb_onboarding_pending', ${onb0 === 'null' ? 0 : onb0}, false);`);
    setLocale('en_US');
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
