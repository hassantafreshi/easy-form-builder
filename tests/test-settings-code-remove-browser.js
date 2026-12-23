/**
 * QA round 8, A2 (decision 23), on the real Settings screen:
 *  1. A Settings tab opened while the site had no activation code, saved after Pro was activated elsewhere (another
 *     tab, another admin): the code and the plan are kept, the other edit is saved, and the reloaded page says so
 *     and shows the current code. Before, that save deleted the code and set the plan to Free, silently.
 *  2. Emptying the code the page was loaded with and pressing Save asks first (focus on Cancel). Esc / Cancel put the
 *     code back in the field, give it focus and save nothing; "Remove the code" removes it as before (plan Free).
 *  3. QA round 9, B1: turning on automatic entry deletion (Privacy) and emptying the code in the same save asks each
 *     question once, in order (deletion, then the code), and saves once. Before, the two questions cleared each
 *     other's answer and "Remove the activation code?" came back forever. Cancel on either question saves nothing
 *     and puts that field back as it is stored.
 *  4. QA round 9, B2: a tab loaded with code X, X removed in another tab, the old tab saves another edit: X is not
 *     brought back (Pro stays Free), the other edit is saved, and the reloaded page says the code was removed
 *     elsewhere. Before, X came back silently.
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
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOT = process.env.EFB_SHOT_DIR || '';
const shot = (p, n) => (SHOT ? p.screenshot({ path: path.join(SHOT, n) }) : Promise.resolve());
const CODE = php("echo md5((string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST)) . '@E2EA2PLACEHOLDER';");
const was = JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => get_option('emsfb_pro', null), 'code' => get_option('emsfb_pro_activeCode', null), 'lang' => get_option('WPLANG', ''), 'row' => is_object($s) && isset($s->activeCode) ? $s->activeCode : '', 'pkg' => is_object($s) && isset($s->package_type) ? $s->package_type : null, 'email' => is_object($s) && isset($s->emailSupporter) ? $s->emailSupporter : ''));"));
/** The plan, as an activation (or a removal) would leave it: the row first, then the options. */
const put = (pro, code) => php(`$s = get_setting_Emsfb('decoded'); $s->activeCode = ${JSON.stringify(code)}; $s->package_type = ${pro}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ''); update_option('emsfb_pro', ${pro}); `
  + (code ? `update_option('emsfb_pro_activeCode', ${JSON.stringify(code)}); update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s')); if (class_exists('\\\\Emsfb\\\\Licence_Check')) \\Emsfb\\Licence_Check::set('legacy', ${JSON.stringify(code)});` : "delete_option('emsfb_pro_activeCode'); delete_option('emsfb_pro_ac_date');")
  + " echo 1;");
const state = () => JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => (int) get_option('emsfb_pro', 2), 'opt' => (string) get_option('emsfb_pro_activeCode', ''), 'row' => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : '', 'email' => is_object($s) && isset($s->emailSupporter) ? $s->emailSupporter : '', 'prv' => is_object($s) && isset($s->prv_days) ? (string) $s->prv_days : '0'));"));
const prvWas = JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(is_object($s) && isset($s->prv_days) ? (string) $s->prv_days : null);"));
const setPrv = (d) => php(`$s = get_setting_Emsfb('decoded'); ${d === null ? 'unset($s->prv_days);' : `$s->prv_days = ${JSON.stringify(d)};`} get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ''); echo 1;`);
/* One entry 60 days old, so turning on deletion after 30 days has something to ask about (removed afterwards). The
   retention run is held (its own lock) while the test saves 30 days, so no entry of the site is deleted by it. */
/* emsfb_msg_.track is varchar(12): a longer track makes the insert fail silently (a 5-digit pid did), so keep it short. */
const OLD = ('E2EB1P' + process.pid.toString(36).toUpperCase()).slice(0, 12);
const holdRetention = () => php("set_transient('emsfb_prv_retention_lock', time(), 900); echo 1;");
holdRetention();
const oldIn = php(`global $wpdb; $ok = $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => 987654, 'track' => '${OLD}', 'ip' => '', 'content' => '[]', 'date' => gmdate('Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS), 'read_' => 0)); echo $ok ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_msg_ WHERE track = %s", '${OLD}')) : 'insert failed: ' . $wpdb->last_error;`);
/* Part 3 needs this old entry (the deletion question is only asked when there is something to delete). */
t(`the 60-day-old test entry ${OLD} (${OLD.length} characters) is stored`, oldIn === '1', oldIn);
if (oldIn !== '1') done();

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
      await W.questionShown(p); // r12 T3: the question on screen and past its 450 ms pause, not a fixed 800 ms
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
      await W.questionShown(p);
      await p.click('#modalConfirmBtnEfb');
      await p.waitForURL(/save=ok/, { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(1500);
      s = state();
      t(`${loc}: "Remove the code" removes it everywhere and the plan is Free`, s.opt === '' && s.row === '' && s.pro === 2, s);

      /* 3. B1: deletion on and the code emptied in one save. */
      const msgOf = async () => p.evaluate(() => { const m = document.getElementById('settingModalEfb'); return m && getComputedStyle(m).display !== 'none' && m.getBoundingClientRect().height > 0 ? m.innerText.replace(/\s+/g, ' ').slice(0, 200) : ''; });
      const both = async () => {
        put(1, CODE); setPrv('0'); holdRetention();
        await open();
        await p.focus('#activeCode_emsFormBuilder'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete');
        await p.click('#nav-privacy-tab'); await p.waitForSelector('#prvDays_efb', { state: 'visible', timeout: 10000 });
        await p.focus('#prvDays_efb'); await p.keyboard.press('Control+A'); await p.keyboard.type('30'); await p.keyboard.press('Tab');
        await p.waitForTimeout(1500);
        await save();
        await W.questionShown(p);
      };
      await both();
      const asked = [];
      for (let i = 0; i < 4; i++) {
        const m = await msgOf();
        if (!m) break;
        asked.push(m);
        if (i === 0) await shot(p, `b1-prv-ask-${loc.split('_')[0]}-${w}.png`);
        if (i === 1) await shot(p, `b1-code-ask-${loc.split('_')[0]}-${w}.png`);
        await p.click('#modalConfirmBtnEfb');
        if (!(await W.questionShown(p, { not: m, timeout: 6000 }))) break; // the next question, past its pause, or none
      }
      await p.waitForURL(/save=ok/, { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(1200);
      s = state();
      t(`${loc}: deletion on + code emptied: two questions, each once (deletion first, then the code)`, asked.length === 2 && asked[1].indexOf(q) !== -1 && asked[0].indexOf(q) === -1, asked);
      t(`${loc}: … one save: the code is removed and deletion after 30 days is on`, s.opt === '' && s.row === '' && s.pro === 2 && s.prv === '30', s);
      await shot(p, `b1-saved-${loc.split('_')[0]}-${w}.png`);
      // Cancel on the first question (deletion): nothing saved, the day field shows the stored value again.
      await both();
      await p.keyboard.press('Escape'); await p.waitForTimeout(800);
      let pf = await p.evaluate(() => { const e = document.getElementById('prvDays_efb'); return { v: e.value, focus: document.activeElement === e }; });
      s = state();
      t(`${loc}: … Cancel on the deletion question: nothing saved, the day field is put back (0) with focus`, (await msgOf()) === '' && s.prv === '0' && s.opt === CODE && s.pro === 1 && /^[0۰٠]$/.test(pf.v) && pf.focus, { pf, s });
      // Cancel on the second question (the code): nothing saved, the code is put back in its field.
      await both();
      const m1 = await msgOf();
      await p.click('#modalConfirmBtnEfb');
      const m2 = await W.questionShown(p, { not: m1, timeout: 6000 });
      await p.keyboard.press('Escape'); await p.waitForTimeout(800);
      f = await field();
      s = state();
      t(`${loc}: … Cancel on the code question: nothing saved, the code is back in its field with focus`, m2.indexOf(q) !== -1 && (await msgOf()) === '' && f.v === CODE && f.focus && s.prv === '0' && s.opt === CODE && s.pro === 1, { m2, f, s });
      setPrv('0');

      /* 4. B2: X removed in another tab, the old tab (loaded with X) saves another edit. */
      put(1, CODE);
      await open();
      put(3, ''); // removed in another tab
      const mail2 = `gone-${loc.toLowerCase()}@example.test`;
      await p.evaluate((m) => { document.getElementById('email_emsFormBuilder').value = m; }, mail2);
      await save();
      await p.waitForURL(/save=/, { timeout: 20000 }).catch(() => {});
      await p.waitForSelector('#activeCode_emsFormBuilder', { timeout: 20000 }).catch(() => {});
      await p.waitForTimeout(1500);
      s = state();
      t(`${loc}: a tab loaded with the code, saved after the code was removed elsewhere: the code is not brought back`, s.opt === '' && s.row === '' && s.pro === 3, s);
      t(`${loc}: … the other edit is saved`, s.email === mail2, s.email);
      const gone = php("echo get_efbFunction()->text_efb(array('licGoneOther'))['licGoneOther'] ?? '';");
      const body2 = await p.evaluate(() => document.body.innerText);
      t(`${loc}: … the reloaded page says the code was removed in another window and shows the empty field`, gone !== '' && body2.indexOf(gone.replace(/&#039;/g, "'")) !== -1 && (await field()).v === '', { url: p.url(), gone });
      await shot(p, `b2-gone-${loc.split('_')[0]}-${w}.png`);
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    php(`global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('track' => '${OLD}')); echo 1;`);
    setPrv(prvWas);
    php("delete_transient('emsfb_prv_retention_lock'); echo 1;");
    put(was.pkg === null ? 3 : Number(was.pkg), was.row || '');
    php(`$s = get_setting_Emsfb('decoded'); $s->emailSupporter = ${JSON.stringify(was.email)}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), ${JSON.stringify(was.email)}); echo 1;`);
    php(`update_option('WPLANG', ${JSON.stringify(was.lang || '')}); ${was.pro === null ? "delete_option('emsfb_pro');" : `update_option('emsfb_pro', ${JSON.stringify(was.pro)});`} ${was.code === null ? "delete_option('emsfb_pro_activeCode');" : `update_option('emsfb_pro_activeCode', ${JSON.stringify(was.code)});`} delete_option('emsfb_pro_confirmed'); delete_option('emsfb_pro_confirm'); echo 1;`);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
