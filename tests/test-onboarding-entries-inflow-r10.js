/**
 * QA r10 A4 (verifier r9, low; decision 22): the first-run "Shall we check that your form emails arrive?" step opened
 * as a full-screen panel on every load of the plugin's panel while the question was unanswered, also over a link
 * straight to a form's entries (the "held as spam — review" notice, a bookmark, a reload of the Entries list). On a
 * phone (fa_IR 375) the owner saw only the panel, not the entries they came for.
 *
 * Now a link to the Entries list opens the list, and the question waits above it, in the page flow, as one short line
 * with "Check now" (opens the same step) and "Not now" (hides it for this visit; the question stays unanswered and
 * the panel's home still asks it). The panel's home is unchanged: the step opens there as before.
 * en 1280, fa_IR 375, ar 375.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-onboarding-entries-inflow-r10.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('the e-mail check question over the Entries list')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings row (its own restore re-encoded it), the language and the onboarding flag are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', 'ctl.php'))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const pending = () => php(`echo (int) get_option('emsfb_onboarding_pending', 0);`);
const SHOTS = process.env.EFB_SHOTS || '';

// What the owner sees: the panel, the list, the line, and whether the list is under something.
const look = () => {
  const vis = (el) => !!el && el.getClientRects().length > 0 && getComputedStyle(el).visibility !== 'hidden';
  const ov = document.getElementById('efb-setup-overlay');
  const overlay = !!ov && vis(ov) && getComputedStyle(ov).display !== 'none' && Number(getComputedStyle(ov).opacity) > 0.1;
  const list = document.getElementById('efbEnt');
  let covered = null;
  if (list) {
    const r = list.getBoundingClientRect();
    const x = Math.min(window.innerWidth - 2, Math.max(2, r.left + r.width / 2)), y = Math.min(window.innerHeight - 2, Math.max(2, r.top + 20));
    const at = document.elementFromPoint(x, y);
    covered = !(at && list.contains(at));
  }
  const bar = document.getElementById('efbOnbBar');
  const b = bar && vis(bar) ? bar.getBoundingClientRect() : null;
  const btns = bar ? [...bar.querySelectorAll('button')].map((x) => ({ id: x.id, text: x.innerText.trim(), h: Math.round(x.getBoundingClientRect().height), w: Math.round(x.getBoundingClientRect().width) })) : [];
  const cont = document.getElementById('content-efb');
  return {
    overlay, list: !!list, covered,
    bar: !!b, barPos: bar ? getComputedStyle(bar).position : '', barAbove: !!(b && cont && b.bottom <= cont.getBoundingClientRect().top + 1),
    barText: bar ? bar.innerText.trim().replace(/\s+/g, ' ') : '', barDir: bar ? getComputedStyle(bar).direction : '', qAuto: !!(bar && bar.querySelector('#efbOnbBarT[dir="auto"]')), btns,
    named: bar ? !!(bar.getAttribute('aria-labelledby') && document.getElementById(bar.getAttribute('aria-labelledby'))) : false,
    hscroll: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
    card: !!document.getElementById('efb-onboarding-test-email'),
    active: document.activeElement ? (document.activeElement.id || document.activeElement.tagName) : ''
  };
};

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '3');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  const made = [];
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      W.wpEval(`update_option('emsfb_onboarding_pending', 1, false);`);
      const fid = ctl('f03-form', 'R10 A4 onb ' + v.loc, JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]), 'sendEmail=0').form_id;
      made.push(fid);
      php(`global $wpdb; for ($i = 0; $i < 2; $i++) $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R10A4O' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.31', 'form_title_x' => 'e2e', 'content' => '[]', 'date' => wp_date('Y-m-d H:i:s'), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => 0)); echo 1;`);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);

      // 1) The link to the form's entries (what the spam notice links to).
      const entUrl = W.url() + `/wp-admin/admin.php?page=Emsfb&state=show-messages&id=${fid}&form_type=form`;
      await p.goto(entUrl, { waitUntil: 'networkidle' });
      await p.waitForSelector('#efbEnt', { timeout: 15000 }).catch(() => {});
      await p.waitForTimeout(2500);
      let s = await p.evaluate(look);
      if (SHOTS) await p.screenshot({ path: path.join(SHOTS, `a4-onb-entries-${v.loc}-${v.w}.png`) });
      t(`${tag}: a link to the Entries list shows the list, no full-screen panel over it`, s.list && !s.overlay && s.covered === false, s);
      t(`${tag}: the e-mail question waits above the list, in the page flow`, s.bar && s.barPos !== 'fixed' && s.barPos !== 'absolute' && s.barAbove, s);
      t(`${tag}: the line is a named region with the question, "Check now" and "Not now"`, s.named && /\S/.test(s.barText) && s.btns.length === 2 && s.btns.every((b) => b.text !== ''), s);
      t(`${tag}: its buttons are at least 44px tall on a phone, nothing scrolls sideways`, (v.w > 500 || s.btns.every((b) => b.h >= 44)) && !s.hscroll, s);
      t(`${tag}: the line follows the page's direction, the question its own (an untranslated English line keeps its question mark at the end)`, s.barDir === (v.loc === 'en_US' ? 'ltr' : 'rtl') && s.qAuto, s);

      // 2) "Not now": the line goes, the question stays unanswered, the focus stays on the list.
      if (s.bar) {
        await p.focus('#efbOnbBarLater'); await p.keyboard.press('Enter'); await p.waitForTimeout(600);
        s = await p.evaluate(look);
        t(`${tag}: "Not now" hides the line and leaves the focus on the list (not the page)`, !s.bar && s.active !== 'BODY' && s.active !== '', s);
        t(`${tag}: "Not now" does not answer the question (it is still asked on the panel's home)`, pending() === '1', pending());
        await p.goto(entUrl, { waitUntil: 'networkidle' }); await p.waitForSelector('#efbEnt', { timeout: 15000 }).catch(() => {}); await p.waitForTimeout(2000);
        s = await p.evaluate(look);
        t(`${tag}: after "Not now" the line stays hidden for the rest of the visit`, !s.bar && !s.overlay, s);
      }

      // 3) "Check now" opens the same step (a new visit).
      const ctx2 = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p2 = await ctx2.newPage(); p2.on('pageerror', (e) => errs.push(String(e)));
      await p2.goto(W.url() + '/wp-login.php'); await W.submitLogin(p2, A.user, A.pass);
      await p2.goto(entUrl, { waitUntil: 'networkidle' }); await p2.waitForSelector('#efbEnt', { timeout: 15000 }).catch(() => {}); await p2.waitForTimeout(2000);
      if (await p2.$('#efbOnbBarGo')) {
        await p2.focus('#efbOnbBarGo'); await p2.keyboard.press('Enter'); await p2.waitForTimeout(1500);
        s = await p2.evaluate(look);
        t(`${tag}: "Check now" opens the e-mail check step`, s.overlay && s.card && !s.bar, s);
      } else t(`${tag}: "Check now" opens the e-mail check step`, false, 'no line');

      // 4) The panel's home still opens the step by itself (the first run is unchanged).
      const ctx3 = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p3 = await ctx3.newPage(); p3.on('pageerror', (e) => errs.push(String(e)));
      await p3.goto(W.url() + '/wp-login.php'); await W.submitLogin(p3, A.user, A.pass);
      await p3.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' }); await p3.waitForTimeout(2500);
      s = await p3.evaluate(look);
      t(`${tag}: the panel's home still opens the e-mail check step, with no line under it`, s.overlay && s.card && !s.bar, s);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close(); await ctx2.close(); await ctx3.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
    for (const f of made) php(`global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${f})); $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${f})); echo 1;`);
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', ${JSON.stringify(JSON.parse(onb0))}, false);`);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
