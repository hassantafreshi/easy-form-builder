/**
 * QA round 10, B3 (decisions 22, 23), on the real Settings screen:
 *  1. Save pressed twice (a mouse double-click, or Enter twice) while automatic entry deletion is turned on and the
 *     activation code is emptied: each question is asked once, in order (deletion, then the code), and there is one
 *     save. Before, the second press asked again, which cancelled the open deletion question (the day field went back
 *     to 0) and only the code question followed.
 *  2. Two tabs loaded with code X: X removed in one, then removed in the other (confirmed). The result is the same as
 *     one removal (no code, plan Free), whatever plan the old tab still held. Before, the old tab's plan was stored
 *     (Free Plus, or Pro without a code, which the row then turned into Free Plus).
 * en 1280, fa_IR 375, ar 375. The plan, code, deletion days, entry, e-mail and locale are put back afterwards.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-settings-save-twice-browser.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('Settings Save pressed twice')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings it saves twice through the Settings screen are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.

const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOT = process.env.EFB_SHOT_DIR || '';
const shot = (p, n) => (SHOT ? p.screenshot({ path: path.join(SHOT, n) }) : Promise.resolve());
const CODE = php("echo md5((string) wp_parse_url(get_option('siteurl'), PHP_URL_HOST)) . '@E2EB3PLACEHOLDER';");
const was = JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => get_option('emsfb_pro', null), 'code' => get_option('emsfb_pro_activeCode', null), 'lang' => get_option('WPLANG', ''), 'row' => is_object($s) && isset($s->activeCode) ? $s->activeCode : '', 'pkg' => is_object($s) && isset($s->package_type) ? $s->package_type : null, 'email' => is_object($s) && isset($s->emailSupporter) ? $s->emailSupporter : '', 'prv' => is_object($s) && isset($s->prv_days) ? (string) $s->prv_days : null));"));
const put = (pro, code) => php(`$s = get_setting_Emsfb('decoded'); $s->activeCode = ${JSON.stringify(code)}; $s->package_type = ${pro}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ''); update_option('emsfb_pro', ${pro}); `
  + (code ? `update_option('emsfb_pro_activeCode', ${JSON.stringify(code)}); update_option('emsfb_pro_ac_date', gmdate('Y-m-d H:i:s')); if (class_exists('\\\\Emsfb\\\\Licence_Check')) \\Emsfb\\Licence_Check::set('legacy', ${JSON.stringify(code)});` : "delete_option('emsfb_pro_activeCode'); delete_option('emsfb_pro_ac_date');")
  + " echo 1;");
const state = () => JSON.parse(php("$s = get_setting_Emsfb('decoded'); echo wp_json_encode(array('pro' => (int) get_option('emsfb_pro', 2), 'pkg' => is_object($s) && isset($s->package_type) ? (int) $s->package_type : null, 'opt' => (string) get_option('emsfb_pro_activeCode', ''), 'row' => is_object($s) && isset($s->activeCode) ? (string) $s->activeCode : '', 'prv' => is_object($s) && isset($s->prv_days) ? (string) $s->prv_days : '0'));"));
const setPrv = (d) => php(`$s = get_setting_Emsfb('decoded'); ${d === null ? 'unset($s->prv_days);' : `$s->prv_days = ${JSON.stringify(d)};`} get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), isset($s->emailSupporter) ? $s->emailSupporter : ''); echo 1;`);
/* One entry 60 days old, so turning on deletion after 30 days has something to ask about (removed afterwards). The
   retention run is held (its own lock), so no entry of the site is deleted. emsfb_msg_.track is varchar(12). */
const OLD = ('E2EB3S' + process.pid.toString(36).toUpperCase()).slice(0, 12);
const holdRetention = () => php("set_transient('emsfb_prv_retention_lock', time(), 900); echo 1;");
holdRetention();
const oldIn = php(`global $wpdb; $ok = $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => 987653, 'track' => '${OLD}', 'ip' => '', 'content' => '[]', 'date' => gmdate('Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS), 'read_' => 0)); echo $ok ? 1 : 'insert failed: ' . $wpdb->last_error;`);
t(`the 60-day-old test entry ${OLD} is stored`, oldIn === '1', oldIn);
if (oldIn !== '1') done();

(async () => {
  const browser = await W.launch();
  try {
    const q = php("echo get_efbFunction()->text_efb(array('licRemoveQ'))['licRemoveQ'];");
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      const L = loc.split('_')[0];
      php(`update_option('WPLANG', '${loc === 'en_US' ? '' : loc}'); echo 1;`);
      const ctx = await browser.newContext({ viewport: { width: w, height: w < 600 ? 812 : 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      let posts = 0;
      p.on('request', (r) => { if (/admin-ajax/.test(r.url()) && /set_settings_Emsfb/.test(r.postData() || '')) posts++; });
      const A = W.admin();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      const S = W.url() + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=general';
      const open = async (pg) => { await pg.goto(S); await pg.waitForSelector('#activeCode_emsFormBuilder', { timeout: 20000 }); await pg.waitForTimeout(1200); };
      const msgOf = (pg) => pg.evaluate(() => { const m = document.getElementById('settingModalEfb'); return m && getComputedStyle(m).display !== 'none' && m.getBoundingClientRect().height > 0 ? m.innerText.replace(/\s+/g, ' ').slice(0, 200) : ''; });
      const prep = async () => {
        put(1, CODE); setPrv('0'); holdRetention(); posts = 0;
        await open(p);
        await p.focus('#activeCode_emsFormBuilder'); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete');
        await p.click('#nav-privacy-tab'); await p.waitForSelector('#prvDays_efb', { state: 'visible', timeout: 10000 });
        await p.focus('#prvDays_efb'); await p.keyboard.press('Control+A'); await p.keyboard.type('30'); await p.keyboard.press('Tab');
        await p.waitForTimeout(1500);
      };
      /* Answers "yes" to each question that comes, up to 4; returns what was asked. */
      const answerAll = async (tag) => {
        const asked = [];
        for (let i = 0; i < 4; i++) {
          const m = await msgOf(p);
          if (!m) break;
          asked.push(m);
          if (tag) await shot(p, `${tag}-ask${i}-${L}-${w}.png`);
          await p.focus('#modalConfirmBtnEfb'); await p.keyboard.press('Enter');
          if (!(await W.questionShown(p, { not: m, timeout: 6000 }))) break; // r12 T3: the next question past its pause, or none
        }
        await p.waitForURL(/save=/, { timeout: 20000 }).catch(() => {});
        await p.waitForTimeout(1200);
        return asked;
      };
      const inOrder = (asked) => asked.length === 2 && asked[0].indexOf(q) === -1 && asked[1].indexOf(q) !== -1;

      /* 1a. A mouse double-click on Save. */
      await prep();
      await p.dblclick('#save-stng-efb');
      await W.questionShown(p); // r12 T3: the question on screen and past its 450 ms pause, not a fixed wait
      let asked = await answerAll('b3-dbl');
      let s = state();
      t(`${loc}: Save double-clicked: two questions, each once (deletion first, then the code)`, inOrder(asked), asked);
      t(`${loc}: … one save: the code is removed (Free) and deletion after 30 days is on`, posts === 1 && s.opt === '' && s.row === '' && s.pro === 2 && s.prv === '30', { posts, s });
      await shot(p, `b3-dbl-saved-${L}-${w}.png`);

      /* 1b. Enter pressed twice on Save. */
      await prep();
      await p.focus('#save-stng-efb'); await p.keyboard.press('Enter'); await p.waitForTimeout(120); await p.keyboard.press('Enter');
      await W.questionShown(p);
      asked = await answerAll('');
      s = state();
      t(`${loc}: Enter pressed twice on Save: the same two questions and one save`, inOrder(asked) && posts === 1 && s.opt === '' && s.pro === 2 && s.prv === '30', { asked, posts, s });

      /* 1b'. A slow double-click: the second click comes once the question is open (it lands on the dialog's backdrop). */
      await prep();
      await p.locator('#save-stng-efb').scrollIntoViewIfNeeded();
      const bb = await p.locator('#save-stng-efb').boundingBox();
      await p.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2);
      await p.waitForFunction(() => { const m = document.getElementById('settingModalEfb'); return m && getComputedStyle(m).display !== 'none' && m.getBoundingClientRect().height > 0; }, null, { timeout: 10000 }).catch(() => {});
      await p.mouse.click(bb.x + bb.width / 2, bb.y + bb.height / 2);
      await W.questionShown(p);
      asked = await answerAll('');
      s = state();
      t(`${loc}: a second click once the question is open does not cancel it: the same two questions and one save`, inOrder(asked) && posts === 1 && s.opt === '' && s.pro === 2 && s.prv === '30', { asked, posts, s });

      /* 1c. After a Cancel, Save works again (the second press is not blocked for good). */
      await prep();
      await p.dblclick('#save-stng-efb');
      await W.questionShown(p); // r12 T3: the question on screen and past its 450 ms pause, not a fixed wait
      const first = await msgOf(p);
      await p.keyboard.press('Escape'); await p.waitForTimeout(800);
      s = state();
      t(`${loc}: … Cancel on the deletion question still saves nothing and puts the day field back`, first !== '' && first.indexOf(q) === -1 && posts === 0 && s.prv === '0' && s.opt === CODE, { first, posts, s });
      await p.focus('#prvDays_efb'); await p.keyboard.press('Control+A'); await p.keyboard.type('30'); await p.keyboard.press('Tab'); await p.waitForTimeout(1500);
      await p.focus('#save-stng-efb'); await p.keyboard.press('Enter');
      await W.questionShown(p);
      asked = await answerAll('');
      s = state();
      t(`${loc}: … Save pressed again afterwards asks again and saves once`, inOrder(asked) && posts === 1 && s.pro === 2 && s.prv === '30', { asked, posts, s });
      setPrv('0');

      /* 2. Both tabs remove the code. Tab A still holds a Free Plus choice from the plan picker (sessionStorage). */
      put(1, CODE);
      const pB = await ctx.newPage();
      await open(p); await open(pB);
      await p.evaluate(() => sessionStorage.setItem('efb_license_selected', '3'));
      for (const pg of [pB, p]) {
        await pg.bringToFront();
        await pg.focus('#activeCode_emsFormBuilder'); await pg.keyboard.press('Control+A'); await pg.keyboard.press('Delete');
        await pg.focus('#save-stng-efb'); await pg.keyboard.press('Enter');
        await W.questionShown(pg);
        await pg.focus('#modalConfirmBtnEfb'); await pg.keyboard.press('Enter');
        await pg.waitForURL(/save=/, { timeout: 20000 }).catch(() => {});
        await pg.waitForSelector('#activeCode_emsFormBuilder', { timeout: 20000 }).catch(() => {});
        await pg.waitForTimeout(1500);
        if (pg === pB) { s = state(); t(`${loc}: tab B removes the code: Free`, s.opt === '' && s.pro === 2 && s.pkg === 2, s); }
      }
      s = state();
      t(`${loc}: tab A removes it too: the same result as one removal (no code, Free: emsfb_pro 2, row 2)`, s.opt === '' && s.row === '' && s.pro === 2 && s.pkg === 2, s);
      const other = ['licGoneOther', 'licKeptOther'].map((k) => php(`echo get_efbFunction()->text_efb(array('${k}'))['${k}'] ?? '';`).replace(/&#039;/g, "'"));
      const bodyA = await p.evaluate(() => document.body.innerText);
      t(`${loc}: … tab A reloads with an empty field and no "another window" notice (as after one removal)`, other.every((x) => x !== '' && bodyA.indexOf(x) === -1) && (await p.evaluate(() => document.getElementById('activeCode_emsFormBuilder').value)) === '', p.url());
      await shot(p, `b3-both-removed-${L}-${w}.png`);
      await p.evaluate(() => sessionStorage.removeItem('efb_license_selected'));
      const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      t(`${loc}: no horizontal scroll`, ov <= 1, ov);
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    php(`global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('track' => '${OLD}')); echo 1;`);
    setPrv(was.prv);
    php("delete_transient('emsfb_prv_retention_lock'); echo 1;");
    put(was.pkg === null ? 3 : Number(was.pkg), was.row || '');
    php(`$s = get_setting_Emsfb('decoded'); $s->emailSupporter = ${JSON.stringify(was.email)}; get_efbFunction()->set_setting_Emsfb(wp_json_encode($s, JSON_UNESCAPED_UNICODE), ${JSON.stringify(was.email)}); echo 1;`);
    php(`update_option('WPLANG', ${JSON.stringify(was.lang || '')}); ${was.pro === null ? "delete_option('emsfb_pro');" : `update_option('emsfb_pro', ${JSON.stringify(was.pro)});`} ${was.code === null ? "delete_option('emsfb_pro_activeCode');" : `update_option('emsfb_pro_activeCode', ${JSON.stringify(was.code)});`} delete_option('emsfb_pro_confirmed'); delete_option('emsfb_pro_confirm'); echo 1;`);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
