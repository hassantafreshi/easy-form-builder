/**
 * QA r14 V4 (r13 verifier and critic, low; decision 22): on the owner's Entries screen in Persian, the "Not spam"
 * toast read "١ entry moved back from spam." with its full stop at the start of the line: the toast's text took the
 * page's right-to-left direction, so the English sentence's final stop went to the far (left) end. The Entries toast
 * now gets the same direction handling as the shared admin toast (efb_text_dir_efb, tests/test-admin-toast-direction.js):
 * an untranslated English sentence reads left to right with its number isolated; a right-to-left sentence keeps the
 * page's direction.
 *
 * Real WordPress admin. en_US 1280, fa_IR 375, ar 375: one held (spam) entry, "Not spam" from the row menu by
 * keyboard; the toast's stop is drawn after "spam" (right of it), its number before "entry", on one line or wrapped
 * (each line checked), the toast inside the screen; the same for "Move to trash" (with Undo) on the inbox row.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-entries-toast-direction-r14.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('entries: toast direction')) process.exit(0);
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const SHOT = process.env.EFB_SHOT_DIR || '';

/** Where the toast's words are drawn: the stop after the last word, the number before the first. */
const measure = (p) => p.evaluate(() => {
  const el = document.getElementById('efbEntToast');
  const span = el && el.querySelector('span');
  if (!span || el.hidden) return null;
  const text = span.textContent;
  const walker = document.createTreeWalker(span, 4), nodes = [];
  while (walker.nextNode()) nodes.push(walker.currentNode);
  const rectOf = (re, last) => {
    const hits = [];
    for (const n of nodes) { let m; const r = new RegExp(re.source, 'g'); while ((m = r.exec(n.nodeValue))) hits.push([n, m.index, m[0].length]); }
    const h = last ? hits[hits.length - 1] : hits[0];
    if (!h) return null;
    const rg = document.createRange(); rg.setStart(h[0], h[1]); rg.setEnd(h[0], h[1] + h[2]);
    const b = rg.getBoundingClientRect(); return { l: Math.round(b.left), r: Math.round(b.right), top: Math.round(b.top) };
  };
  const box = el.getBoundingClientRect();
  return {
    text, dir: getComputedStyle(span).direction, pageRtl: document.documentElement.dir === 'rtl',
    stop: rectOf(/\.$/, true), lastWord: rectOf(/[A-Za-z]+(?=\.$)/, true), num: rectOf(/[0-9\u0660-\u0669\u06f0-\u06f9]+/, false), firstWord: rectOf(/[A-Za-z]+/, false), before: rectOf(/^[\u0590-\u06ff\u200c ]+(?=:)/, false),
    box: [Math.round(box.left), Math.round(box.right), innerWidth],
  };
});

(async () => {
  // QA r17 T4 (decision 23 on test sites): the plan, the settings row, the onboarding flag and the site language it sets
  // are put back as they were when it ends, also after Ctrl-C, SIGTERM or (by the next start) a kill -9.
  W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']);
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
  const made = [];
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const v of [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }]) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const fid = ctl('f03-form', 'R14 V4 toast ' + v.loc, fields, 'sendEmail=0').form_id;
      made.push(fid);
      // [0] held as spam, [1] in the inbox.
      const ids = JSON.parse(php(`global $wpdb; $o = array(); foreach (array(1, 0) as $i => $sp) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R14V4' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.34', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode(array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'Row ' . $i, 'amount' => 2)))), 'date' => wp_date('Y-m-d H:i:s', time() - 60 * $i), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $sp)); $o[] = (int) $wpdb->insert_id; } echo wp_json_encode($o);`));
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      // "Not spam" on the held entry, from the row menu, by keyboard.
      await p.waitForSelector('#efbEntTab-spam', { timeout: 15000 });
      await p.focus('#efbEntTab-spam'); await p.keyboard.press('Enter');
      await p.waitForSelector(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`, { timeout: 15000 });
      await p.focus(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu');
      const n = await p.evaluate(() => document.querySelectorAll('#efbEntMenu [role="menuitem"]').length);
      for (let i = 0; i < n; i++) { const op = await p.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-op')); if (op === 'unspam') break; await p.keyboard.press('ArrowDown'); }
      await p.keyboard.press('Enter');
      await p.waitForFunction(() => { const e = document.getElementById('efbEntToast'); return e && !e.hidden && e.textContent.trim(); }, null, { timeout: 15000 });
      const a = await measure(p);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `v4-toast-notspam-${v.loc}-${v.w}.png`) });
      const stopOk = (m) => m && m.stop && m.lastWord && (m.stop.top > m.lastWord.top + 2 ? true : m.stop.l >= m.lastWord.r - 1);
      const numOk = (m) => m && m.num && m.firstWord && (m.num.top < m.firstWord.top - 2 ? true : m.num.r <= m.firstWord.l + 1);
      // QA r19 U2 / r20 U3: with existing phrases the toast reads in the page's language ("پاسخ‌ها: ۱ — منتقل شد («Spam» ›
      // «همه»)"), right to left: the number is drawn after its words, on their left.
      // QA r21 T5: a digit is no language: "١ entry moved back" on an Arabic site without the plugin's Arabic pack is English.
      const local = !!a && /^(?![\u0660-\u0669\u06f0-\u06f9])[\u0590-\u06ff]/.test(a.text);
      const localOk = (m) => !!m && !!m.num && !!m.before && m.dir === 'rtl' && m.num.r <= m.before.r && m.num.l <= m.before.l + 1;
      if (local) t(`${tag}: "Not spam" toast in the page's language ("${a.text}"), the number after its words`, localOk(a), a);
      else {
        t(`${tag}: "Not spam" toast: the full stop is drawn after "spam", not at the line's start`, stopOk(a), a);
        t(`${tag}: "Not spam" toast: the number is drawn before "entry"`, numOk(a), a);
      }
      t(`${tag}: "Not spam" toast: inside the screen`, a && a.box[0] >= 0 && a.box[1] <= a.box[2], a && a.box);
      // "Move to trash" (with Undo) on the inbox row: the same.
      await p.focus('#efbEntTab-all').catch(() => {});
      await p.evaluate(() => { const t = document.getElementById('efbEntTab-all') || document.querySelector('[id^="efbEntTab-"]'); if (t) t.click(); });
      await p.waitForSelector(`tr[data-msgid="${ids[1]}"] [data-op="trash"]`, { timeout: 15000 });
      await p.focus(`tr[data-msgid="${ids[1]}"] [data-op="trash"]`); await p.keyboard.press('Enter');
      await p.waitForFunction(() => { const e = document.getElementById('efbEntToast'); return e && !e.hidden && /trash/i.test(e.textContent); }, null, { timeout: 15000 });
      const b = await measure(p);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `v4-toast-trash-${v.loc}-${v.w}.png`) });
      t(`${tag}: "Move to trash" toast: the full stop after "trash", the number before "entry"`, stopOk(b) && numOk(b), b);
      t(`${tag}: the Undo button is still in the toast`, await p.evaluate(() => !!document.querySelector('#efbEntToast #efbEntUndo')));
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 600));
  } finally {
    setLocale('en_US');
    await browser.close();
    for (const f of made) ctl('f14-purge-form', f);
    ctl('plan', plan0);
    W.wpEval(`update_option('emsfb_onboarding_pending', ${onb0 === 'null' ? 0 : onb0}, false);`);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
