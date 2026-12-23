/**
 * QA r12 V2 (critic r10, decision 22): the Pay control of the older payment fields (Persia Pay / ZarinPal, PayPal,
 * Stripe) was an <a> with no href, so Tab went from the last choice straight to Send: a keyboard user could not pay
 * and never reached the note linked by aria-describedby (the Toman form's "charged in rials" line).
 * Now the control is a real button:
 *  - Tab reaches it, with a visible focus ring;
 *  - while there is nothing to pay it says so to a screen reader (aria-disabled) and Enter does nothing;
 *  - with an amount, Enter and Space start the payment (one request, as a click does);
 *  - the IRT form's note stays linked (aria-describedby) and readable.
 * en 1280, fa_IR 375, ar 375; no sideways scroll on phones. The newer payment field's buttons are checked too.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-legacy-pay-keyboard-r12.js   (needs vendor/persiapay, vendor/paypal, vendor/stripe)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
const V = path.join(__dirname, '..', 'vendor');
for (const a of ['persiapay', 'paypal', 'stripe']) if (!fs.existsSync(path.join(V, a))) { console.log('[SKIP] vendor/' + a + ' is not here'); process.exit(0); }
if (W.skipWithoutWp('older payment fields, keyboard')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the payment keys and add-on switches it sets in the owner's settings are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);

(async () => {
  const codes = ['AdnPPF', 'AdnPAP', 'AdnSPF'];
  const had = {}; codes.forEach((c) => { had[c] = flagOf(c); flag(c, '1'); });
  const plan0 = php("echo (int) get_option('emsfb_pro');");
  if (plan0 !== '1') ctl('plan', 1);
  po('keys', 'old');
  const made = [];
  const form = (type, name, extra) => { const f = po('legacy-form', type, 'PAY-OUT r12 ' + name, extra || ''); made.push(f.form_id); f.page = ctl('page', f.form_id); return f; };
  const forms = [
    { f: form('persiaPay', 'IRT', 'currency=irt'), btn: 'persiaPayEfb', route: '/forms/payment/persia/add', note: true, tag: 'Persia Pay IRT' },
    { f: form('persiaPay', 'IRR'), btn: 'persiaPayEfb', route: '/forms/payment/persia/add', tag: 'Persia Pay IRR' },
    { f: form('paypal', 'PayPal'), btn: 'paypalEfb', spy: 'loadPayPalSDK_efb', tag: 'PayPal (older field)' },
    { f: form('stripe', 'Stripe'), btn: 'btnStripeEfb', only: 'reach', tag: 'Stripe (older field)' },
  ];
  const browser = await W.launch();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      setLocale(v.loc);
      for (const x of forms) {
        const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
        const p = await ctx.newPage();
        // No network here: Stripe's own script (js.stripe.com) cannot load, which says "Stripe is not defined".
        const errs = []; p.on('pageerror', (e) => { if (!/Stripe is not defined/.test(String(e))) errs.push(String(e)); });
        let calls = 0;
        await p.route('**/*', (r) => {
          const u = r.request().url();
          if (x.route && u.indexOf(x.route) !== -1) { calls++; return r.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { success: false, m: 'test: refused' } }) }); }
          if (!/^http:\/\/127\.0\.0\.1/.test(u)) return r.abort();
          return r.continue();
        });
        const tag = `${v.loc} ${v.w}, ${x.tag}`;
        await p.goto(x.f.page.url, { waitUntil: 'load', timeout: 60000 });
        await p.waitForTimeout(1500);
        if (x.spy) await p.evaluate((n) => { const o = window[n]; window.__efbSpy = 0; window[n] = function () { window.__efbSpy++; return o.apply(this, arguments); }; }, x.spy);
        const count = async () => (x.spy ? p.evaluate(() => window.__efbSpy) : calls);
        await p.fill('input[type=email]', 'a@example.test');
        const last = x.f.o2;
        // 1. Nothing to pay yet: reachable, says it is off, Enter does nothing.
        await p.evaluate((s) => { const e = document.getElementById(s); if (e) e.focus(); }, last);
        await p.keyboard.press('Tab');
        const off = await p.evaluate((id) => { const a = document.activeElement; const b = document.getElementById(id); return { focus: a ? a.id : '', tag: b ? b.tagName : '', aria: b ? b.getAttribute('aria-disabled') : null }; }, x.btn);
        t(`${tag}: nothing chosen, Tab from the last choice reaches the Pay control`, off.focus === x.btn, off);
        t(`${tag}: it is a button`, off.tag === 'BUTTON', off);
        t(`${tag}: nothing to pay, a screen reader hears it is off (aria-disabled)`, off.aria === 'true', off);
        if (x.only !== 'reach') {
          const c0 = await count();
          await p.keyboard.press('Enter');
          await p.waitForTimeout(700);
          t(`${tag}: nothing to pay, Enter starts no payment`, (await count()) === c0, { c0, c: await count() });
        }
        if (x.only === 'reach') {
          const ring = await p.evaluate(() => { const s = getComputedStyle(document.activeElement); return { o: s.outlineStyle + ' ' + s.outlineWidth, sh: s.boxShadow }; });
          t(`${tag}: the focus ring is visible`, (ring.o.indexOf('none') === -1 && !/ 0px$/.test(ring.o)) || (ring.sh && ring.sh !== 'none'), ring);
          t(`${tag}: no page errors`, errs.length === 0, errs);
          await ctx.close();
          continue;
        }
        // 2. A choice: Tab from it reaches Pay, ring visible, the note is linked; Enter / Space start one payment.
        await p.evaluate((s) => { const e = document.getElementById(s); if (e) { e.click(); e.focus(); } }, last);
        await p.waitForTimeout(800);
        await p.keyboard.press('Tab');
        const on = await p.evaluate((id) => {
          const a = document.activeElement, s = getComputedStyle(a); const d = a.getAttribute('aria-describedby'); const n = d ? document.getElementById(d.split(' ')[0]) : null;
          return { focus: a.id, aria: a.getAttribute('aria-disabled'), o: s.outlineStyle + ' ' + s.outlineWidth, sh: s.boxShadow, note: n ? n.textContent.trim() : null, over: document.documentElement.scrollWidth - innerWidth };
        }, x.btn);
        t(`${tag}: with an amount, Tab from the choice reaches Pay`, on.focus === x.btn, on);
        t(`${tag}: with an amount it is not marked off`, on.aria !== 'true', on);
        t(`${tag}: the focus ring is visible`, (on.o.indexOf('none') === -1 && !/ 0px$/.test(on.o)) || (on.sh && on.sh !== 'none'), on);
        if (x.note) t(`${tag}: the "charged in rials" note is linked to Pay and has text`, !!on.note && /10/.test(on.note.replace(/[\u06f0-\u06f9]/g, (d) => String(d.charCodeAt(0) - 0x6f0))), on);
        t(`${tag}: no sideways scroll`, on.over <= 0, on);
        const c1 = await count();
        await p.keyboard.press('Enter');
        await p.waitForTimeout(1500);
        t(`${tag}: Enter on Pay starts the payment once`, (await count()) === c1 + 1, { c1, c: await count() });
        if (x.route) {
          await p.evaluate((id) => document.getElementById(id).focus(), x.btn);
          await p.keyboard.press('Space');
          await p.waitForTimeout(1500);
          t(`${tag}: Space on Pay starts it too`, (await count()) === c1 + 2, { c1, c: await count() });
        }
        t(`${tag}: no page errors`, errs.length === 0, errs);
        if (process.env.EFB_SHOTS && x.note) {
          await p.evaluate((id) => document.getElementById(id).focus(), x.btn);
          await p.evaluate((id) => document.getElementById(id).scrollIntoView({ block: 'center' }), x.btn);
          await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v2-pay-focus-${v.loc}-${v.w}.png`) });
        }
        await ctx.close();
      }
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    if (made.length) po('form-delete', ...made);
    codes.forEach((c) => flag(c, had[c]));
    if (plan0 !== '1') ctl('plan', plan0 || 3);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
