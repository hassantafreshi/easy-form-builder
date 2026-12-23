/**
 * QA round 6 G4-11: removing (or turning off) the Access List add-on keeps the access lists; they go only when
 * Easy Form Builder itself is deleted with "Delete all data" on. The Add-ons page's Remove dialog of Access List
 * says so (the add-on's own phrase aclDataKept, handed over as efb_var.addon_catalog.AdnACL.data_note); the other
 * add-ons' Remove dialogs are unchanged. Only the dialog is opened: nothing is removed.
 * The add-on's flag is turned on for the test and set back after.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-addon-remove-data-note-browser.js
 */
'use strict';
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
/* The add-on's side (when vendor/access-list is here): the phrase, listed for the .pot, and shown in the wizard. */
{
  const fs = require('fs'); const path = require('path'); const dir = path.join(__dirname, '..', 'vendor', 'access-list');
  if (fs.existsSync(path.join(dir, 'access-list-phrases-efb.php'))) {
    const ph = fs.readFileSync(path.join(dir, 'access-list-phrases-efb.php'), 'utf8');
    const js = fs.readFileSync(path.join(dir, 'assets', 'js', 'access-list-builder-efb.js'), 'utf8');
    const pot = fs.readFileSync(path.join(dir, 'languages', 'efb-access-list.pot'), 'utf8');
    t('add-on: the phrase aclDataKept, with a translators comment, and its msgid for the .pot', /translators:[^\n]*\n\s*'aclDataKept' => \$o\('aclDataKept', self::t\('Your access lists stay saved/.test(ph) && /__\( 'Your access lists stay saved/.test(ph));
    t('add-on: in the phrase list efb-access-list.pot', /msgid ""\n"Your access lists stay saved when you remove or turn off this add-on/.test(pot.replace(/\r/g, '')));
    t('add-on: the wizard shows it under its introduction', /aclWizIntro[^\n]*\n[^\n]*T\('aclDataKept'/.test(js));
  } else console.log('[SKIP] vendor/access-list is not here: the add-on side is not checked');
}
if (W.skipWithoutWp('add-on remove dialog data note')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const php = (code) => W.wpEval(code);
const flag = (code, v) => php(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`).trim().split('\n').pop();
const setLocale = (l) => php(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const KEPT = /Your access lists stay saved when you remove or turn off this add-on/;

(async () => {
  const had = flagOf('AdnACL');
  const lists = php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'emsfb_acl_form_%'");`).trim().split('\n').pop();
  flag('AdnACL', '1');
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      setLocale(loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon'); await p.waitForTimeout(2000);
      const cat = await p.evaluate(() => (window.efb_var && efb_var.addon_catalog) || {});
      t(`${loc}: the catalog hands Access List's data note to the page`, !!(cat.AdnACL && cat.AdnACL.data_note), cat.AdnACL);
      const other = Object.keys(cat).find((k) => k !== 'AdnACL' && cat[k].state === 'ok');
      t(`${loc}: no other add-on has a data note`, Object.keys(cat).every((k) => k === 'AdnACL' || !cat[k].data_note));
      const dialog = async (code) => {
        await p.evaluate((c) => { funBTNAddOnsUnEFB(c); }, code);
        await p.waitForSelector('#modalConfirmBtnEfb', { timeout: 10000 }).catch(() => {});
        await p.waitForTimeout(400);
        const r = await p.evaluate(() => { const m = document.querySelector('#settingModalEfb'); const n = m && m.querySelector('.efb-confirm-note'); const b = n && n.getBoundingClientRect();
          return { text: m ? m.innerText.replace(/\s+/g, ' ') : '', note: !!n, inView: !b || (b.left >= 0 && b.right <= innerWidth + 1), over: document.documentElement.scrollWidth - innerWidth }; });
        return r;
      };
      let r = await dialog('AdnACL');
      t(`${loc}: Access List's Remove dialog says the lists are kept`, r.note && (loc !== 'en_US' || KEPT.test(r.text)), r.text.slice(0, 300));
      if (loc === 'en_US') t(`${loc}: … and when they are deleted (Delete all data, Settings › Privacy)`, /Delete all data/.test(r.text) && /Privacy/.test(r.text), r.text.slice(0, 300));
      t(`${loc}: the note fits the screen`, r.inView && r.over <= 0, r);
      if (process.env.EFB_SHOT_DIR) await p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/g4-11-${process.env.EFB_TAG||"after"}-${loc}-${w}-remove.png` });
      await p.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
      await p.waitForTimeout(500);
      if (other) {
        r = await dialog(other);
        t(`${loc}: another add-on's Remove dialog (${other}) is unchanged (no note)`, !r.note && !KEPT.test(r.text), r.text.slice(0, 200));
        await p.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
      }
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    await browser.close();
    setLocale('en_US');
    flag('AdnACL', had === '' ? '0' : had);
  }
  t('nothing was removed: the flag is back and the access lists are all there', flagOf('AdnACL') === (had === '' ? '0' : had)
    && php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'emsfb_acl_form_%'");`).trim().split('\n').pop() === lists);
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
