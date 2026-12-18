/**
 * QA round 8, A2 (decision 23), on the real Settings screen:
 *  1. A Settings tab opened while the site had no activation code, saved after Pro was activated elsewhere (another
 *     tab, another admin): the code and the plan are kept, the other edit is saved, and the reloaded page says so
 *     and shows the current code. Before, that save deleted the code and set the plan to Free, silently.
 *  2. Emptying the code the page was loaded with and pressing Save asks first (focus on Cancel). Esc / Cancel put the
 *     code back in the field, give it focus and save nothing; "Remove the code" removes it as before (plan Free).
 * en 1280, fa_IR 375, ar 375, keyboard only. The plan, code and locale are put back afterwards.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-settings-code-remove-browser.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('Settings activation code removal')) process.exit(0);

const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOT = process.env.EFB_SHOT_DIR || '';
const shot = (p, n) => (SHOT ? p.screenshot({ path: path.join(SHOT, n) }) : Promise.resolve());
const CODE = php("echo md5((string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST)) . '@E2EA2PLACEHOLDER';");
const was = JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => get_option('emsfb_pro', null), 'code' => get_option('emsfb_pro_activeCode', null), 'lang' => get_option('WPLANG', ''), 'row' => is_object($s) && isset($s->activeCode) ? $s->activeCode : '', 'pkg' => is_object($s) && isset($s->package_type) ? $s->package_type : null, 'email' => is_object($s) && isset($s->emailSupporter) ? $s->emailSupporter : ''));"));
/** The plan, as an activation (or a removal) would leave it: the row first, then the options. */
const put = (pro, code) => php(`$s = get_setting_Emsfb('decoded'); $s->activeCode = ${JSON.stringify(code)}; $s->package_type = ${pro}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ''); update_option('emsfb_pro', ${pro}); `
  + (code ? `update_option('emsfb_pro_activeCode', ${JSON.stringify(code)}); update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s')); if (class_exists('\\\\Emsfb\\\\Licence_Check')) \\Emsfb\\Licence_Check::set('legacy', ${JSON.stringify(code)});` : "delete_option('emsfb_pro_activeCode'); delete_option('emsfb_pro_ac_date');")
  + " echo 1;");
const state = () => JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => (int) get_option('emsfb_pro', 2), 'opt' => (string) get_option('emsfb_pro_activeCode', ''), 'row' => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : '', 'email' => is_object($s) && isset($s->emailSupporter) ? $s->emailSupporter : ''));"));

(async () => {
  const browser = await W.launch();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      php(`update_option('WPLANG', '${loc === 'en_US' ? '' : loc}'); echo 1;`);
      const ctx = await browser.newContext({ viewport: { width: w, height: w < 600 ? 812 : 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const A = W.admin();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      const S = W.url() + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=general';
      const open = async () => { await p.goto(S); await p.waitForSelector('#activeCode_emsFormBuilder', { timeout: 20000 }); await p.waitForTimeout(1200); };
      const save = async () => { await p.focus('#save-stng-efb'); await p.keyboard.press('Enter'); };
      const field = () => p.evaluate(() => { const e = document.getElementById('activeCode_emsFormBuilder'); return { v: e.value, focus: document.activeElement === e }; });

      /* 1. The stale tab. */
      put(3, '');
      await open();
      put(1, CODE); // Pro activated in another tab
      const mail = `stale-${loc.toLowerCase()}@example.test`;
      await p.evaluate((m) => { document.getElementById('email_emsFormBuilder').value = m; }, mail); // on the E-mail tab
      await save();
      await p.waitForURL(/save=kept/, { timeout: 20000 }).catch(() => {});
      await p.waitForSelector('#activeCode_emsFormBuilder', { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(1500);
      let s = state();
      t(`${loc}: a tab opened before Pro was activated keeps the code and the plan (option, row, Pro)`, s.opt === CODE && s.row === CODE && s.pro === 1, s);
      t(`${loc}: … and saves the other edit (the admin e-mail)`, s.email === mail, s.email);
      const note = await p.evaluate(() => document.body.innerText);
      const kept = php("echo get_efbFunction()->text_efb(array('licKeptOther'))['licKeptOther'];");
      t(`${loc}: … the reloaded page says the code was kept and shows it`, note.indexOf(kept.replace(/&#039;/g, "'")) !== -1 && (await field()).v === CODE, { url: p.url(), field: (await field()).v });
      const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      t(`${loc}: no horizontal scroll`, ov <= 1, ov);
      await shot(p, `a2-stale-kept-${loc.split('_')[0]}-${w}.png`);

      /* 2. A real removal asks first. */
      put(1, CODE);
      await open();
      await p.focus('#activeCode_emsFormBuilder'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete');
      await save();
      await p.waitForTimeout(800);
      const dlg = () => p.evaluate(() => { const m = document.getElementById('settingModalEfb'); const vis = !!m && getComputedStyle(m).display !== 'none' && m.getBoundingClientRect().height > 0; const f = document.activeElement; const r = m && m.querySelector('.modal-dialog, #settingModalEfb_'); const b = r && r.getBoundingClientRect(); return { vis, text: vis ? m.innerText.replace(/\s+/g, ' ').slice(0, 300) : '', cancelFocus: !!(f && f.classList && f.classList.contains('efb-btn-cancel')), inView: !!b && b.left >= -1 && b.right <= innerWidth + 1 }; });
      let d = await dlg();
      const q = php("echo get_efbFunction()->text_efb(array('licRemoveQ'))['licRemoveQ'];");
      t(`${loc}: emptying the code and pressing Save asks first ("${q}"), Cancel has focus`, d.vis && d.text.indexOf(q) !== -1 && d.cancelFocus, d);
      t(`${loc}: … the question fits the screen`, d.vis && d.inView, d);
      await shot(p, `a2-remove-ask-${loc.split('_')[0]}-${w}.png`);
      await p.keyboard.press('Escape');
      await p.waitForTimeout(600);
      let f = await field();
      s = state();
      t(`${loc}: Esc puts the code back in the field with focus, nothing removed`, f.v === CODE && f.focus && s.opt === CODE && s.row === CODE && s.pro === 1, { f, s });
      await p.keyboard.press('Control+A'); await p.keyboard.press('Delete');
      await save();
      await p.waitForTimeout(800);
      await p.click('#modalConfirmBtnEfb');
      await p.waitForURL(/save=ok/, { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(1500);
      s = state();
      t(`${loc}: "Remove the code" removes it everywhere and the plan is Free`, s.opt === '' && s.row === '' && s.pro === 2, s);
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    put(was.pkg === null ? 3 : Number(was.pkg), was.row || '');
    php(`$s = get_setting_Emsfb('decoded'); $s->emailSupporter = ${JSON.stringify(was.email)}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), ${JSON.stringify(was.email)}); echo 1;`);
    php(`update_option('WPLANG', ${JSON.stringify(was.lang || '')}); ${was.pro === null ? "delete_option('emsfb_pro');" : `update_option('emsfb_pro', ${JSON.stringify(was.pro)});`} ${was.code === null ? "delete_option('emsfb_pro_activeCode');" : `update_option('emsfb_pro_activeCode', ${JSON.stringify(was.code)});`} delete_option('emsfb_pro_confirmed'); delete_option('emsfb_pro_confirm'); echo 1;`);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
