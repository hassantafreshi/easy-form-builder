/**
 * QA round 8 C2 (G4-11, decisions 22 and 23). The Add-ons page shows the add-on server's catalogue (addons.js) when it
 * arrives, and that catalogue can leave out an add-on this site has installed (Access List was not in it). The owner
 * then had no card, so no Remove button and never saw the Remove dialog's note ("Your access lists stay saved…").
 * An installed add-on now always has its card, from core's own catalogue, whether the server's catalogue arrives
 * without it or does not arrive at all; an add-on that is not installed is still offered only when the server lists
 * it. The Remove button works with the keyboard (Enter and Space), and its dialog carries the note.
 * Only the dialog is opened: nothing is removed. The add-on's flag is turned on for the test and set back after.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> [EFB_SHOT_DIR=<dir> EFB_TAG=after] node tests/test-addon-remove-card-installed-browser.js
 */
'use strict';
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('add-on card of an installed add-on')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the owner's settings row, plan and language are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const php = (code) => W.wpEval(code);
const flag = (code, v) => php(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`).trim().split('\n').pop();
const setLocale = (l) => php(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const shot = (p, name) => (process.env.EFB_SHOT_DIR ? p.screenshot({ path: `${process.env.EFB_SHOT_DIR}/c2-${process.env.EFB_TAG || 'after'}-${name}.png` }) : null);
/* The add-on server's catalogue as it was: Calculations listed, Access List and Fill in the Blanks not. */
const REMOTE = 'var addons_efb = ' + JSON.stringify([{ id: 1, name: 'AdnCLC', title: 'TAdnCLC', desc: 'DAdnCLC', icon: 'bi-calculator', link: '', download: true, pro: true, state: true, tag: 'number calculation', version: 1, v_required: 0, package: 1 }]) + ';';

(async () => {
  const had = { AdnACL: flagOf('AdnACL'), AdnFIB: flagOf('AdnFIB') };
  const lists = php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'emsfb_acl_form_%'");`).trim().split('\n').pop();
  flag('AdnACL', '1'); flag('AdnFIB', '0');
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      setLocale(loc);
      for (const net of ['catalogue', 'offline']) {
        const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
        const p = await ctx.newPage();
        const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
        await p.route('**/wp-json/wl/v1/addons.js**', (r) => (net === 'offline' ? r.abort() : r.fulfill({ status: 200, contentType: 'application/javascript', body: REMOTE })));
        await p.goto(W.url() + '/wp-login.php');
        await W.submitLogin(p, A.user, A.pass);
        await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon');
        await p.waitForSelector('#listFormCardsEFB a.addons', { timeout: 15000 }).catch(() => {});
        await p.waitForTimeout(1500);
        const s = await p.evaluate(() => { const a = document.getElementById('AdnACL'); const r = a && a.getBoundingClientRect();
          return { remote: typeof addons_efb !== 'undefined' && Array.isArray(addons_efb) && addons_efb.length === 1, acl: !!a, label: a ? a.innerText.trim() : '', tab: a ? a.tabIndex : null, role: a && a.getAttribute('role'),
            fib: !!document.getElementById('AdnFIB'), clc: !!document.getElementById('AdnCLC'), h: r ? Math.round(r.height) : 0, over: document.documentElement.scrollWidth - innerWidth }; });
        const tag = `${loc} ${net === 'offline' ? 'offline' : 'with the server catalogue'}`;
        if (net === 'catalogue') t(`${tag}: the server's catalogue arrived (without Access List)`, s.remote, s);
        t(`${tag}: installed Access List has its card with Remove`, s.acl && s.label === String(php(`echo wp_strip_all_tags(get_efbFunction()->text_efb(array('remove'))['remove']);`).trim().split('\n').pop()).trim(), s);
        t(`${tag}: its Remove button is a keyboard button (role=button, in the Tab order, 44 px)`, s.role === 'button' && s.tab === 0 && s.h >= 44, s);
        if (net === 'catalogue') t(`${tag}: an add-on that is not installed and not in the catalogue is not offered (Fill in the Blanks)`, !s.fib && s.clc, s);
        t(`${tag}: no horizontal scroll`, s.over <= 0, s);
        await p.evaluate(() => { const a = document.getElementById('AdnACL'); if (a) a.scrollIntoView({ block: 'center' }); });
        if (net === 'catalogue') await shot(p, `card-${loc}-${w}`);
        await p.focus('#AdnACL').catch(() => {});
        await p.keyboard.press(net === 'offline' ? 'Space' : 'Enter');
        await p.waitForSelector('#modalConfirmBtnEfb', { timeout: 8000 }).catch(() => {});
        await p.waitForTimeout(500);
        const d = await p.evaluate(() => { const m = document.querySelector('#settingModalEfb'); const n = m && m.querySelector('.efb-confirm-note');
          return { open: !!document.getElementById('modalConfirmBtnEfb') && !!(m && m.getBoundingClientRect().height > 0 && getComputedStyle(m).display !== 'none'), note: n ? n.innerText.trim() : '' }; });
        t(`${tag}: ${net === 'offline' ? 'Space' : 'Enter'} on Remove opens the dialog with the note that the lists are kept`, d.open && d.note.length > 20 && (loc !== 'en_US' || /stay saved/.test(d.note)), d);
        if (net === 'catalogue') await shot(p, `dialog-${loc}-${w}`);
        await p.evaluate(() => { if (typeof state_modal_show_efb === 'function') state_modal_show_efb(0); });
        t(`${tag}: no page errors`, errs.length === 0, errs);
        await ctx.close();
      }
    }
    /* The wizard (Form settings › Who can open this form › Access list) shows the same note, in its own direction.
       Access List is Pro: on Free Plus (the e2e site's plan) choosing it opens "Unlock Access List" and its admin-ajax
       is not loaded. So this part runs on Pro through ctl.php (a stand-in code only when the site has none) and puts
       the site's own plan back after. */
    const ctl = (...a) => { const o = php(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(require('path').join(__dirname, 'e2e-wp', 'ctl.php'))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
    const plan0 = String(ctl('state').emsfb_pro);
    ctl('plan', 1);
    const fid = php(`global $wpdb; $r = array(array('type' => 'form', 'steps' => 1, 'formName' => 'C2 wizard', 'EfbVersion' => 2, 'email' => '', 'trackingCode' => '1', 'button_single_text' => 'Send', 'button_state' => 'single', 'thank_you' => 'msg'), array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'id' => '1', 'name' => 'Step 1', 'step' => 1, 'amount' => 1), array('id_' => 'c2name', 'dataId' => 'c2name-id', 'type' => 'text', 'name' => 'Name', 'step' => 1, 'amount' => 2));
      $wpdb->insert($wpdb->prefix . 'emsfb_form', array('form_name' => 'C2 wizard', 'form_structer' => str_replace('"', '\\\\"', wp_json_encode($r)), 'form_email' => '', 'form_type' => 'form', 'form_created_by' => '1', 'form_access_by' => '', 'form_create_date' => current_time('mysql'))); echo (int) $wpdb->insert_id;`).trim().split('\n').pop();
    try {
      for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
        setLocale(loc);
        const ctx = await browser.newContext({ viewport: { width: w, height: 1000 } });
        const p = await ctx.newPage();
        const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
        await p.goto(W.url() + '/wp-login.php');
        await W.submitLogin(p, A.user, A.pass);
        await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb&state=edit-form&id=' + fid, { waitUntil: 'networkidle' });
        await p.waitForTimeout(3000);
        await p.locator('[onclick*="show_setting_window_efb"]').first().click().catch(() => {});
        await p.waitForSelector('#accLockSel', { state: 'attached', timeout: 10000 }).catch(() => {});
        const cid = await p.evaluate(() => { const s = document.getElementById('accLockSel'); const c = s && s.closest('.collapse'); return c ? c.id : ''; });
        if (cid) { await p.locator(`[data-bs-target="#${cid}"]`).first().click().catch(() => {}); await p.waitForTimeout(800); }
        await p.selectOption('#accLockSel', 'acl', { timeout: 10000 }).catch(() => {});
        await p.waitForSelector('.efb-acl-kept', { timeout: 10000 }).catch(() => {});
        const k = await p.evaluate(() => { const e = document.querySelector('.efb-acl-kept'); if (e) e.scrollIntoView({ block: 'center' }); const r = e && e.getBoundingClientRect();
          return { text: e ? e.innerText.trim() : '', shown: !!(r && r.height > 0 && r.left >= 0 && r.right <= innerWidth + 1), dir: e && e.getAttribute('dir'), cdir: e && getComputedStyle(e).direction, over: document.documentElement.scrollWidth - innerWidth }; });
        t(`${loc} wizard: the note that the lists are kept is shown under the introduction`, k.shown && k.text.length > 20 && (loc !== 'en_US' || /stay saved/.test(k.text)), k);
        t(`${loc} wizard: it reads in its own direction (an English phrase left to right on fa / ar)`, k.dir === 'auto' && (/[\u0590-\u08FF]/.test(k.text) ? k.cdir === 'rtl' : k.cdir === 'ltr') && k.over <= 0, k);
        await shot(p, `wizard-${loc}-${w}`);
        t(`${loc} wizard: no page errors`, errs.length === 0, errs);
        await ctx.close();
      }
    } finally {
      php(`global $wpdb; $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => ${Number(fid) || 0}, 'form_name' => 'C2 wizard'));`);
      ctl('plan', plan0);
    }
  } finally {
    await browser.close();
    setLocale('en_US');
    flag('AdnACL', had.AdnACL === '' ? '0' : had.AdnACL); flag('AdnFIB', had.AdnFIB === '' ? '0' : had.AdnFIB);
  }
  t('nothing was removed: the flags are back and the access lists are all there', flagOf('AdnACL') === (had.AdnACL === '' ? '0' : had.AdnACL)
    && php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'emsfb_acl_form_%'");`).trim().split('\n').pop() === lists);
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
