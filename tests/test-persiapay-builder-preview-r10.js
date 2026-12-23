/**
 * QA r10 A4 (verifier r8/r9, low; decision 22): in the form builder, a form with the older Persia Pay (ZarinPal) field
 * showed "This field is currently unavailable. Please contact the site administrator." in place of the field, in
 * every language but Persian: the field's preview (add_ui_persiaPay_efb, the add-on's persia_pay-efb.js) was loaded
 * only on a fa_IR admin. Now the add-on loads it with the builder, so the owner sees the pay box the visitor sees
 * (amount, pay button) in en, fa_IR and ar, Toman and rial forms alike.
 * en 1280, fa_IR 375, ar 375. Needs vendor/persiapay; [SKIP] otherwise.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-persiapay-builder-preview-r10.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('the older Persia Pay field in the builder')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'))) { console.log('[SKIP] vendor/persiapay is not installed\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const SHOTS = process.env.EFB_SHOTS || '';

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const had = flagOf('AdnPPF');
  flag('AdnPPF', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const made = [];
  const form = (name, extra) => { const f = po('legacy-form', 'persiaPay', 'PAY-OUT r10 A4 ' + name, extra || ''); made.push(f.form_id); return f; };
  const irt = form('IRT', 'currency=irt'), irr = form('IRR');
  const sha0 = [po('form-json', irt.form_id).sha, po('form-json', irr.form_id).sha];
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      for (const [cur, f] of [['IRT', irt], ['IRR', irr]]) {
        const tag = `${v.loc} ${v.w}, ${cur} form`;
        await p.goto(W.url() + `/wp-admin/admin.php?page=Emsfb&state=edit-form&id=${f.form_id}`, { waitUntil: 'networkidle' });
        await p.waitForTimeout(3500);
        const s = await p.evaluate(() => {
          const box = document.querySelector('#beforePay');
          const card = box && box.closest('[id$="-f"]');
          if (card) card.scrollIntoView({ block: 'center' });
          const vis = (el) => !!el && el.getClientRects().length > 0;
          const r = card ? card.getBoundingClientRect() : null;
          return {
            unavailable: /currently unavailable|contact the site administrator/i.test(document.body.innerText) || !!document.querySelector('.alert-danger .bi-exclamation-triangle-fill'),
            box: vis(box), pay: vis(document.getElementById('persiaPayEfb')), amount: vis(document.querySelector('#payPriceEfb .totalpayEfb, #payPriceEfb .efb-pp-charged')),
            fits: !!r && r.width <= window.innerWidth + 1, hscroll: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
            preview: typeof window.add_ui_persiaPay_efb
          };
        });
        if (SHOTS) await p.screenshot({ path: path.join(SHOTS, `a4-pp-builder-${cur.toLowerCase()}-${v.loc}-${v.w}.png`) });
        t(`${tag}: the field is drawn as its pay box, not "This field is currently unavailable"`, !s.unavailable && s.box && s.preview === 'function', s);
        t(`${tag}: the box shows the amount line and the pay button, inside the screen`, s.pay && s.amount && s.fits && !s.hscroll, s);
      }
      t(`${v.loc} ${v.w}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
    t('opening the builder changed neither stored form', po('form-json', irt.form_id).sha === sha0[0] && po('form-json', irr.form_id).sha === sha0[1]);
  } finally {
    await browser.close();
    setLocale('en_US');
    po('form-delete', ...made);
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', ${JSON.stringify(JSON.parse(onb0))}, false);`);
    flag('AdnPPF', had);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
