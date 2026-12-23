/**
 * QA r12 V4 (critic r10, low; decision 22): r10 A4 put the unanswered first-run e-mail question in one line above the
 * Entries list when the panel opens on a link to it. A link to Settings (Settings › Payments: a notice, a bookmark, a
 * reload) still opened the question full screen over the settings, and on a phone the keyboard could go behind it.
 * Now a Settings link opens the settings, with the same line above them ("Check now" / "Not now"); "Not now" leaves the
 * focus on the open settings tab (still in the Tab order). The panel's home still opens the step by itself.
 * en 1280, fa_IR 375, ar 375.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-onboarding-settings-inflow-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('the e-mail check question over Settings')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings row (its own restore re-encoded it), the language and the onboarding flag are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', 'ctl.php'))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const pending = () => php(`echo (int) get_option('emsfb_onboarding_pending', 0);`);
const SHOTS = process.env.EFB_SHOTS || '';

const look = () => {
  const vis = (el) => !!el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
  const ov = document.getElementById('efb-setup-overlay');
  const overlay = !!ov && vis(ov) && getComputedStyle(ov).display !== 'none' && Number(getComputedStyle(ov).opacity) > 0.1;
  const tabs = document.getElementById('nav-tab');
  let covered = null;
  if (tabs) {
    const r = tabs.getBoundingClientRect();
    const x = Math.min(window.innerWidth - 2, Math.max(2, r.left + 10)), y = Math.min(window.innerHeight - 2, Math.max(2, r.top + r.height / 2));
    const at = document.elementFromPoint(x, y);
    covered = !(at && tabs.contains(at));
  }
  const bar = document.getElementById('efbOnbBar');
  const b = bar && vis(bar) ? bar.getBoundingClientRect() : null;
  const cont = document.getElementById('content-efb');
  const a = document.activeElement;
  return {
    overlay, tabs: !!tabs, covered, bar: !!b, barPos: bar ? getComputedStyle(bar).position : '', barAbove: !!(b && cont && b.bottom <= cont.getBoundingClientRect().top + 1),
    btns: bar ? [...bar.querySelectorAll('button')].map((x) => ({ text: x.innerText.trim(), h: Math.round(x.getBoundingClientRect().height) })) : [],
    hscroll: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1, card: !!document.getElementById('efb-onboarding-test-email'),
    active: a ? { id: a.id, role: a.getAttribute('role'), tabindex: a.getAttribute('tabindex'), inTabs: !!(tabs && tabs.contains(a)) } : null,
  };
};

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      W.wpEval(`update_option('emsfb_onboarding_pending', 1, false);`);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      const url = W.url() + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=payments';
      await p.goto(url, { waitUntil: 'networkidle' });
      await p.waitForSelector('#nav-tab', { timeout: 15000 }).catch(() => {});
      await p.waitForTimeout(2500);
      let s = await p.evaluate(look);
      if (SHOTS) await p.screenshot({ path: path.join(SHOTS, `v4-onb-settings-payments-${v.loc}-${v.w}.png`) });
      t(`${tag}: a link to Settings › Payments shows the settings, no full-screen panel over them`, s.tabs && !s.overlay && s.covered === false, s);
      t(`${tag}: the e-mail question waits above the settings, in the page flow, with two buttons`, s.bar && s.barPos !== 'fixed' && s.barPos !== 'absolute' && s.barAbove && s.btns.length === 2, s);
      t(`${tag}: buttons 44px on a phone, nothing scrolls sideways`, (v.w > 500 || s.btns.every((b) => b.h >= 44)) && !s.hscroll, s);
      if (s.bar) {
        await p.focus('#efbOnbBarLater'); await p.keyboard.press('Enter'); await p.waitForTimeout(600);
        s = await p.evaluate(look);
        t(`${tag}: "Not now" hides the line and the focus is on the open settings tab (still reachable with Tab)`, !s.bar && s.active && s.active.inTabs && s.active.tabindex !== '-1', s);
        t(`${tag}: "Not now" does not answer the question`, pending() === '1', pending());
      }
      // The panel's home still opens the step.
      const ctx3 = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p3 = await ctx3.newPage(); p3.on('pageerror', (e) => errs.push(String(e)));
      await p3.goto(W.url() + '/wp-login.php'); await W.submitLogin(p3, A.user, A.pass);
      await p3.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' }); await p3.waitForTimeout(2500);
      s = await p3.evaluate(look);
      t(`${tag}: the panel's home still opens the e-mail check step`, s.overlay && s.card && !s.bar, s);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close(); await ctx3.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', ${JSON.stringify(JSON.parse(onb0))}, false);`);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
