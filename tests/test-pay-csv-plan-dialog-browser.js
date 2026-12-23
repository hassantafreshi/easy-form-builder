/**
 * QA round 7 C8 (G1-5 follow-up): on the Free plan, "Download CSV" on Payments opens the plan dialog in place:
 *  - no reload, no navigation away (the address stays, the filters stay), a modal dialog with the Free Plus
 *    offer and the public-credit disclosure, focus inside it;
 *  - "Not now" (and Esc) closes it and the owner is where they were, focus back on the button;
 *  - "Activate Free Plus" turns Free Plus on in place (the plugin's own plan request, source upgrade_prompt,
 *    credit_ack) and the button becomes the real download, focused, with a status sentence;
 *  - without JavaScript the button still lands back on the Payments screen with the note (the round-6 fallback).
 * en 1280, fa_IR 375, ar 375. Needs a site with at least one payment row; the plan is put back afterwards.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-pay-csv-plan-dialog-browser.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 500) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('payments CSV plan dialog')) done();
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the plan it switches (its own restore re-encoded the settings row) and the admin language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const SHOT = process.env.EFB_SHOT_DIR || '';

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  const hasRows = W.wpEval('global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_pmt_");').trim();
  if (!(Number(hasRows) > 0)) { console.log('[SKIP] no payment rows on this site'); done(); }
  const browser = await W.launch();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      ctl('plan', 2);
      ctl('locale', loc);
      W.wpEval(`update_user_meta(1, 'locale', ${JSON.stringify(loc === 'en_US' ? '' : loc)});`);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const A = W.admin();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      const list = W.url() + '/wp-admin/admin.php?page=Emsfb_payments&status=paid';
      await p.goto(list, { waitUntil: 'load' });
      let navs = 0; p.on('framenavigated', (f) => { if (f === p.mainFrame()) navs++; });
      const btn = p.locator('a.efb-pay-csv').first();
      await btn.focus(); await p.keyboard.press('Enter');
      await p.waitForTimeout(600);
      let s = await p.evaluate(() => { const d = document.querySelector('dialog[open]'), a = document.activeElement; return { open: !!d, modal: !!d && d.matches(':modal'), label: d ? (d.getAttribute('aria-labelledby') && document.getElementById(d.getAttribute('aria-labelledby')) || {}).textContent : '', text: d ? d.innerText : '', disc: ((d && d.querySelector('#efb-pay-csv-dlg-c')) || {}).textContent || '', inside: !!(d && d.contains(a)), url: location.href, ovf: document.documentElement.scrollWidth - innerWidth }; });
      t(`${loc}: Download CSV on Free opens the plan dialog in place (modal, labelled)`, s.open && s.modal && !!s.label, s);
      t(`${loc}: no reload, no navigation away; the filters stay in the address`, navs === 0 && s.url === list, { navs, url: s.url });
      t(`${loc}: the dialog says Free Plus is free and shows the credit disclosure`, /Free Plus/.test(s.text) && s.disc.length > 40 && (loc !== 'en_US' || /Powered by Easy Form Builder/.test(s.disc)), s.text);
      t(`${loc}: focus is inside the dialog`, s.inside, s);
      t(`${loc}: no sideways scroll`, s.ovf <= 0, s.ovf);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `c8-after-dialog-${loc}-${w}.png`) });
      await p.locator('dialog[open] [data-efb-csv-act="notnow"]').click();
      await p.waitForTimeout(300);
      s = await p.evaluate(() => ({ open: !!document.querySelector('dialog[open]'), focus: document.activeElement && document.activeElement.classList.contains('efb-pay-csv'), url: location.href }));
      t(`${loc}: "Not now" closes it; the owner is where they were, focus back on the button`, !s.open && s.focus && s.url === list && navs === 0, s);
      await btn.focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(300); await p.keyboard.press('Escape'); await p.waitForTimeout(300);
      s = await p.evaluate(() => ({ open: !!document.querySelector('dialog[open]'), focus: document.activeElement && document.activeElement.classList.contains('efb-pay-csv') }));
      t(`${loc}: Esc closes it too, focus back on the button`, !s.open && s.focus, s);
      if (loc === 'en_US') {
        await btn.focus(); await p.keyboard.press('Enter'); await p.waitForTimeout(300);
        await p.locator('dialog[open] [data-efb-csv-act="activate"]').click();
        await p.waitForTimeout(2500);
        s = await p.evaluate(() => { const b = document.querySelector('a.efb-pay-csv'); return { open: !!document.querySelector('dialog[open]'), href: b && b.getAttribute('href'), focus: document.activeElement === b, lock: !!(b && b.querySelector('.dashicons-lock')), status: (document.getElementById('efb-pay-csv-status') || {}).textContent }; });
        t('Activate Free Plus: Free Plus is on (stored plan 3)', String(ctl('state').emsfb_pro) === '3', ctl('state').emsfb_pro);
        t('… the dialog closes and the button is now the download (no lock), focused, with a status sentence', !s.open && /admin-post\.php\?.*action=efb_pay_csv/.test(s.href || '') && s.focus && !s.lock && /Free Plus is on/.test(s.status || ''), s);
        t('… still no navigation', navs === 0, navs);
        if (SHOT) await p.screenshot({ path: path.join(SHOT, `c8-after-activated-${loc}-${w}.png`) });
      }
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
    // Without JavaScript: the button's address is still the Payments list with the note.
    ctl('plan', 2); ctl('locale', 'en_US');
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, javaScriptEnabled: false });
    const p = await ctx.newPage();
    const A = W.admin();
    await p.goto(W.url() + '/wp-login.php'); await W.submitLogin(p, A.user, A.pass);
    await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_payments', { waitUntil: 'load' });
    await p.locator('a.efb-pay-csv').first().click();
    await p.waitForLoadState('load');
    const s = await p.evaluate(() => ({ url: location.href, note: (document.getElementById('efb-pay-csv-plan') || {}).textContent || '' }));
    t('no JavaScript: lands back on Payments with the note', /page=Emsfb_payments/.test(s.url) && /part of Free Plus/.test(s.note), s);
    await ctx.close();
  } finally {
    await browser.close();
    ctl('plan', plan0); ctl('locale', 'en_US'); W.wpEval("update_user_meta(1, 'locale', '');");
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
