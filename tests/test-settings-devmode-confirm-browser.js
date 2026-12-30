/**
 * QA r7 B3 (G4-8 follow-up), on the real admin screens:
 *  1. Settings › General "Development Mode" asks before it turns Sandbox on, with the same dialog as the toolbar's
 *     Sandbox item (focus on Cancel, Esc / Cancel keep it off and give focus back to the switch, "Turn on Sandbox"
 *     turns the switch on); turning it off asks nothing. Saving after "Turn on" stores emsfb_dev_mode 1.
 *  2. Each screen has its own level-one heading: Settings reads "Settings" (not "Panel"), the forms list "Forms",
 *     Create names Create; the open header tab is the one marked aria-current="page".
 * en 1280, fa_IR 375, ar 375. The stored Development Mode is put back afterwards.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-settings-devmode-confirm-browser.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('Settings Development Mode confirmation')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings it saves through the Settings screen (about 40 keys) and the plan are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOT = process.env.EFB_SHOT_DIR || '';
const shot = (p, n) => (SHOT ? p.screenshot({ path: path.join(SHOT, n) }) : Promise.resolve());
const devWas = php("echo wp_json_encode(get_option('emsfb_dev_mode', null));");
const setDev = (v) => php(`update_option('emsfb_dev_mode', '${v}'); echo 1;`);
const h1s = (p) => p.evaluate(() => [...document.querySelectorAll('#wpbody-content h1')].map((h) => h.textContent.replace(/\s+/g, ' ').trim()));

(async () => {
  const browser = await W.launch();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      setDev('0');
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: w < 600 ? 812 : 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const A = W.admin();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);

      /* Headings. */
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb');
      await p.waitForSelector('#efb-nav-panel', { state: 'attached', timeout: 20000 });
      await p.waitForTimeout(1500);
      let h = await h1s(p);
      const forms = await p.evaluate(() => document.getElementById('efb-nav-panel').textContent.trim());
      t(`${loc}: the forms list has one h1, named after its tab ("${forms}")`, h.length === 1 && (h[0] === forms || h[0].endsWith(' — ' + forms)), h); // alone, or after the plugin's name in the header
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb&state=setting');
      await p.waitForSelector('#devMode_emsFormBuilder', { timeout: 20000 });
      await p.waitForTimeout(1500);
      h = await h1s(p);
      const nav = await p.evaluate(() => { const s = document.getElementById('efb-nav-setting'), f = document.getElementById('efb-nav-panel'); return { name: s.textContent.trim(), cur: s.getAttribute('aria-current'), formsCur: f.getAttribute('aria-current') }; });
      t(`${loc}: Settings has one h1 and it says "${nav.name}", not "Panel"`, h.length === 1 && h[0] === nav.name && !/Panel/.test(h[0]), h);
      t(`${loc}: the Settings tab is the current page for screen readers, Forms is not`, nav.cur === 'page' && !nav.formsCur, nav);

      /* The switch asks before Sandbox goes on. */
      const sw = '#devMode_emsFormBuilder';
      const state = () => p.evaluate((s) => { const b = document.querySelector(s); const d = document.getElementById('efb-dev-mode-confirm'); const r = d && d.getBoundingClientRect(); return { on: b.classList.contains('active'), pressed: b.getAttribute('aria-pressed'), dlg: !!d, role: d && d.getAttribute('role'), inView: !!r && r.top >= 0 && r.left >= 0 && r.right <= innerWidth + 1 && r.bottom <= innerHeight + 1, focus: document.activeElement && (document.activeElement.id || document.activeElement.className) }; }, sw);
      await p.evaluate((s) => document.querySelector(s).scrollIntoView({ block: 'center' }), sw);
      await p.click(sw);
      await p.waitForTimeout(400);
      let s = await state();
      t(`${loc}: turning it on opens the question first; the switch stays off`, s.dlg && s.role === 'dialog' && !s.on, s);
      t(`${loc}: the question is fully on screen, Cancel has focus`, s.inView && /confirm__no/.test(s.focus), s);
      await shot(p, `b3-devmode-confirm-${loc}-${w}.png`);
      await p.keyboard.press('Escape');
      await p.waitForTimeout(300);
      s = await state();
      t(`${loc}: Esc closes it, the switch is still off and has focus back`, !s.dlg && !s.on && s.focus === 'devMode_emsFormBuilder', s);
      await p.click(sw);
      await p.waitForTimeout(400);
      await p.click('#efb-dev-mode-confirm .efb-dev-mode-confirm__yes');
      await p.waitForTimeout(400);
      s = await state();
      t(`${loc}: "Turn on Sandbox" turns the switch on (aria-pressed true)`, !s.dlg && s.on && s.pressed === 'true', s);
      await shot(p, `b3-devmode-on-${loc}-${w}.png`);
      if (loc === 'en_US') {
        await p.click('#save-stng-efb');
        let v = '';
        for (let i = 0; i < 40 && v !== '1'; i++) { await p.waitForTimeout(250); v = php("echo get_option('emsfb_dev_mode');"); }
        t(`${loc}: Save stores Development Mode on`, v === '1', v);
      }
      await p.click(sw);
      await p.waitForTimeout(400);
      s = await state();
      t(`${loc}: turning it off asks nothing`, !s.dlg && !s.on && s.pressed === 'false', s);

      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_create');
      await p.waitForTimeout(3000);
      h = await h1s(p);
      const cur = await p.evaluate(() => (document.querySelector('#adminmenu .wp-submenu li.current a') || {}).textContent || '');
      t(`${loc}: Create's h1 names the screen too ("${cur.trim()}")`, h.length === 1 && h[0].indexOf(cur.trim()) !== -1, h);
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    ctl('locale', 'en_US');
    php(devWas === 'null' ? "delete_option('emsfb_dev_mode'); echo 1;" : `update_option('emsfb_dev_mode', ${devWas}); echo 1;`);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
