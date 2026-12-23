/**
 * QA r12 V4 (critic r10/r11, low; decision 22), the owner's Entries screen:
 *  - "Delete permanently?" opened with the focus on the destructive button, so Enter (or a second Enter) deleted at
 *    once. Now the focus starts on Cancel; the delete button is one Tab away, and Escape still closes.
 *  - The notice "N answers were held as possible spam … Review" stayed after "Not spam" until the page was loaded
 *    again. Now it follows at once: the count goes down, and the notice goes when nothing is held any more.
 * en 1280, fa_IR 375, ar 375, keyboard only.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-entries-polish-r12.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('entries: delete question, held notice')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings row (its own restore re-encoded it), the language and the onboarding flag are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const digits = (s) => String(s).replace(/[\u06f0-\u06f9]/g, (d) => String(d.charCodeAt(0) - 0x6f0)).replace(/[\u0660-\u0669]/g, (d) => String(d.charCodeAt(0) - 0x660));

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const seen0 = php(`$u = get_user_by('login', 'admin'); echo wp_json_encode(get_user_meta($u->ID, 'emsfb_spam_held_seen', true));`);
  const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
  const made = [];
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const fid = ctl('f03-form', 'R12 V4 ' + v.loc, fields, 'sendEmail=0').form_id;
      made.push(fid);
      // 2 answers held as spam (too fast), 2 normal, 1 in the trash.
      const ids = JSON.parse(php(`global $wpdb; $o = array(); foreach (array(1, 1, 0, 0, 2) as $i => $sp) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R12V4' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.31', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode(array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'Row ' . $i, 'amount' => 2)))), 'date' => wp_date('Y-m-d H:i:s', time() - 60 * $i), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $sp)); $o[] = (int) $wpdb->insert_id; if ($sp === 1) \\Emsfb\\Spam::record((int) $wpdb->insert_id, array('too_fast')); } echo wp_json_encode($o);`));
      // Only these answers count (the notice counts answers newer than the ones this user has seen).
      php(`$u = get_user_by('login', 'admin'); update_user_meta($u->ID, 'emsfb_spam_held_seen', ${ids[0] - 1}); echo 1;`);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      const notice = () => p.evaluate(() => { const n = document.querySelector('[data-efb-notice="spam_held"]'); return n ? n.querySelector('p').textContent : null; });
      const n0 = await notice();
      const c0 = n0 ? Number((digits(n0).match(/\d+/) || [])[0]) : null;
      t(`${tag}: set-up: the held notice is on the page with the count (2)`, !!n0 && c0 === 2, n0);
      const snooze = () => p.evaluate(() => { const n = document.querySelector('[data-efb-notice="spam_held"]'); if (!n) return { n: -1 }; const r = n.querySelectorAll('.efb-nm-snooze-row'); const b = n.querySelector('.efb-nm-snooze'); return { n: r.length, text: b ? b.textContent : '', last: r.length ? n.lastElementChild === r[r.length - 1] || !r[r.length - 1].nextElementSibling : false }; });
      await p.waitForTimeout(300);
      const sn0 = await snooze();
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector('[data-tab="spam"]');

      // 1) "Not spam" on one held answer: the count goes down at once.
      await p.focus('#efbEntTab-spam'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
      await p.focus(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu [data-op="unspam"]'); await p.focus('#efbEntMenu [data-op="unspam"]'); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      const n1 = await notice();
      t(`${tag}: after "Not spam" the notice says one answer fewer, without a reload`, n1 !== null && Number((digits(n1).match(/\d+/) || [])[0]) === c0 - 1, { n0, n1 });
      // QA r13 V4: the live update kept the notice manager's "Remind me in 7 days" (it removed every <p> before).
      const sn1 = await snooze();
      t(`${tag}: … and "Remind me in 7 days" is still there, once, in the same place (r13 V4)`, sn0.n === 1 && sn1.n === 1 && sn1.last === sn0.last && sn1.text === sn0.text, { sn0, sn1 });
      if (process.env.EFB_SHOTS && v.loc === 'en_US') await p.screenshot({ path: path.join(process.env.EFB_SHOTS, 'v4-held-after-unspam-en-1280.png') });
      // 2) "Not spam" on the last held answer: the notice goes.
      await p.focus(`tr[data-msgid="${ids[1]}"] [data-ent="menu"]`).catch(() => {}); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu [data-op="unspam"]', { timeout: 5000 }).catch(() => {}); await p.focus('#efbEntMenu [data-op="unspam"]').catch(() => {}); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      t(`${tag}: when nothing is held any more the notice goes at once`, (await notice()) === null, await notice());

      // 3) Trash tab, Delete permanently: the question opens on Cancel; Enter there deletes nothing.
      await p.focus('#efbEntTab-trash'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
      await p.focus(`tr[data-msgid="${ids[4]}"] [data-op="delete"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntDelYes');
      const f = await p.evaluate(() => { const a = document.activeElement; return { ent: a.getAttribute('data-ent'), id: a.id, text: (a.innerText || '').trim() }; });
      t(`${tag}: "Delete permanently?" opens with the focus on Cancel, not on the delete button`, f.ent === 'dlg-close' && f.id !== 'efbEntDelYes' && f.text.length > 0, f);
      await p.keyboard.press('Enter');
      await p.waitForTimeout(1200);
      const still = php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = ${ids[4]}");`);
      t(`${tag}: Enter on that first focus keeps the entry (nothing deleted), the question is closed`, still === '1' && !(await p.$('#efbEntDelYes')), still);
      // The delete button is one Tab away (Shift+Tab in the dialog's order) and still works.
      if (still === '1') {
      await p.focus(`tr[data-msgid="${ids[4]}"] [data-op="delete"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntDelYes');
      await p.keyboard.press('Shift+Tab');
      const g = await p.evaluate(() => document.activeElement.id);
      t(`${tag}: Shift+Tab from Cancel reaches Delete permanently`, g === 'efbEntDelYes', g);
      await p.keyboard.press('Enter');
      await p.waitForTimeout(2000);
      const gone = php(`global $wpdb; echo (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = ${ids[4]}");`);
      t(`${tag}: … and deletes when chosen`, gone === '0', gone);
      }
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS) {
        await p.focus(`#efbEntTab-all`); await p.keyboard.press('Enter'); await p.waitForTimeout(1200);
        await p.focus(`tr[data-msgid="${ids[2]}"] [data-op="trash"]`); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
        await p.focus('#efbEntTab-trash'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
        await p.focus(`tr[data-msgid="${ids[2]}"] [data-op="delete"]`); await p.keyboard.press('Enter');
        await p.waitForSelector('#efbEntDelYes');
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v4-delete-question-focus-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    W.wpEval(`global $wpdb; foreach (${JSON.stringify(made)} as $f) { $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('form_id' => $f)); $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => $f)); }`);
    W.wpEval(`$u = get_user_by('login', 'admin'); ${seen0 === '""' || seen0 === 'false' ? "delete_user_meta($u->ID, 'emsfb_spam_held_seen');" : `update_user_meta($u->ID, 'emsfb_spam_held_seen', json_decode(${JSON.stringify(seen0)}));`}`);
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', json_decode(${JSON.stringify(onb0)}), false);`);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
