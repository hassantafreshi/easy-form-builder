/**
 * QA r10 A3 (critic r9, low; decision 22): keyboard and screen-reader use of the owner's lists.
 *  - Entries: after a row action ("Not spam" from the row's menu, Move to trash, Delete permanently) the list was drawn
 *    again and the keyboard focus fell to the page body, so a keyboard user started again from the top. Now the focus
 *    goes to the same action of the row that took its place, else to that row's "More actions", else (an empty list) to
 *    the open tab; the result is said in the list's live region.
 *  - Settings › Payments, the forms moved to the new payment fields: after Move back / Move now the focus fell to the
 *    body. Now it goes to that form's next button (Move now / Move back), and the row's new status is said
 *    (a live region).
 *  - Add-ons page: the Search button (an <a> without href) could not be reached with Tab and had no focus ring. It is a
 *    real button now, with the ring of the add-on cards (3px), and the clear button has a name.
 * en 1280, fa_IR 375, ar 375, keyboard only (focus + Enter / Tab).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-row-action-focus-r10.js   (vendor/persiapay for the Payments part)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('focus after row actions')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the add-on switches, the language and the onboarding flag it sets are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php'), po = ctlOf('ctl-payout.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const hasPersia = fs.existsSync(path.join(__dirname, '..', 'vendor', 'persiapay', 'persia_pay-efb.js'));
const flagOf = (code) => php(`$s=get_setting_Emsfb('decoded'); echo is_object($s) && isset($s->${code}) ? $s->${code} : '';`);
const flag = (code, v) => W.wpEval(`$f=get_efbFunction(); $f->set_setting_Emsfb((object) array('${code}' => '${v}'), '');`);

// Where the keyboard is: the element, its row (data-msgid / data-form), its action.
const where = () => {
  const a = document.activeElement;
  if (!a || a === document.body || a === document.documentElement) return { body: true };
  const r = a.closest && (a.closest('[data-msgid]') || a.closest('[data-form]'));
  return { body: false, tag: a.tagName, id: a.id, op: a.getAttribute('data-op') || a.getAttribute('data-pmv') || a.getAttribute('data-ent') || '', row: r ? (r.getAttribute('data-msgid') || r.getAttribute('data-form')) : '', text: (a.innerText || a.getAttribute('aria-label') || '').trim().slice(0, 60) };
};

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`); // the e-mail check panel is item A4, not this test
  const ppf0 = flagOf('AdnPPF');
  const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
  const made = [], pay = [];
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      // A form with 1 answer held as spam and 3 entries.
      const fid = ctl('f03-form', 'R10 A3 ' + v.loc, fields, 'sendEmail=0').form_id;
      made.push(fid);
      const ids = JSON.parse(php(`global $wpdb; $o = array(); foreach (array(1, 0, 0, 0) as $i => $sp) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R10A3' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.30', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode(array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'Row ' . $i, 'amount' => 2)))), 'date' => wp_date('Y-m-d H:i:s', time() - 60 * $i), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $sp)); $o[] = (int) $wpdb->insert_id; if ($sp) \\Emsfb\\Spam::record((int) $wpdb->insert_id, array('too_fast')); } echo wp_json_encode($o);`));
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector('[data-tab="spam"]');
      const live = () => p.evaluate(() => { const l = document.getElementById('efbEntLive'); return l ? l.textContent : null; });

      // 1) Spam tab, the held answer's "More actions" → "Not spam" (keyboard).
      await p.focus('#efbEntTab-spam'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
      await p.focus(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu [data-op="unspam"]'); await p.focus('#efbEntMenu [data-op="unspam"]'); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      let w = await p.evaluate(where);
      t(`${tag}, Entries: after "Not spam" (the spam list is now empty) the keyboard is on the open tab, not the page`, !w.body && w.id === 'efbEntTab-spam', w);
      t(`${tag}, Entries: the result is said in the live region`, /\S/.test(await live() || ''), await live());

      // 2) All tab: Move to trash with the row's own button; the next row's same button takes the focus.
      await p.focus('#efbEntTab-all'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
      const order = await p.evaluate(() => Array.from(document.querySelectorAll('#emsFormBuilder-list .efb-ent-row')).map((r) => r.getAttribute('data-msgid')));
      await p.focus(`tr[data-msgid="${order[0]}"] [data-op="trash"]`); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      w = await p.evaluate(where);
      t(`${tag}, Entries: after Move to trash the keyboard is on the next row's Move to trash`, !w.body && w.op === 'trash' && w.row === order[1], { w, order });
      t(`${tag}, Entries: "moved to trash" is said`, /\S/.test(await live() || ''), await live());
      const ring = await p.evaluate(() => { const a = document.activeElement, c = a ? getComputedStyle(a) : null; return c ? { style: c.outlineStyle, width: parseFloat(c.outlineWidth) || 0, fv: a.matches(':focus-visible') } : null; });
      t(`${tag}, Entries: the row button that took the focus shows the focus ring (3px, as the add-on cards)`, !!ring && ring.fv && ring.style !== 'none' && ring.width >= 3, ring);

      // 3) The last row of the list, trashed from its menu: the row before it takes the focus (its menu button).
      const order2 = await p.evaluate(() => Array.from(document.querySelectorAll('#emsFormBuilder-list .efb-ent-row')).map((r) => r.getAttribute('data-msgid')));
      const last = order2[order2.length - 1];
      await p.focus(`tr[data-msgid="${last}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu [data-op="trash"]'); await p.focus('#efbEntMenu [data-op="trash"]'); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      w = await p.evaluate(where);
      t(`${tag}, Entries: after trashing the last row from its menu, the keyboard is on the row above (its More actions)`, !w.body && w.row === order2[order2.length - 2] && w.op === 'menu', { w, order2 });

      // 4) Trash tab: Delete permanently (the question's own button, Enter): the next row's Delete takes the focus.
      await p.focus('#efbEntTab-trash'); await p.keyboard.press('Enter'); await p.waitForTimeout(1500);
      const tr = await p.evaluate(() => Array.from(document.querySelectorAll('#emsFormBuilder-list .efb-ent-row')).map((r) => r.getAttribute('data-msgid')));
      await p.focus(`tr[data-msgid="${tr[0]}"] [data-op="delete"]`); await p.keyboard.press('Enter');
      // QA r12 V4: the question opens on Cancel; the delete button is chosen with the keyboard (Shift+Tab).
      await p.waitForSelector('#efbEntDelYes'); await p.keyboard.press('Shift+Tab'); await p.keyboard.press('Enter');
      await p.waitForTimeout(2500);
      w = await p.evaluate(where);
      t(`${tag}, Entries: after Delete permanently the keyboard is on the next row's Delete permanently`, !w.body && w.op === 'delete' && w.row === tr[1], { w, tr });
      t(`${tag}, Entries: "deleted permanently" is said`, /\S/.test(await live() || ''), await live());

      // 5) Settings › Payments: Move back, then Move now, from the keyboard (the confirmation accepted).
      if (hasPersia) {
        flag('AdnPPF', '1');
        if (!pay.length) po('keys', 'old'); // QA r20: the move needs a ZarinPal key (a placeholder); it counted on those another test left
        const f = po('legacy-form', 'persiaPay', 'PAY-OUT r10 A3 ' + v.loc).form_id;
        pay.push(f);
        const m = JSON.parse(php(`echo wp_json_encode(\\Emsfb\\Payments\\Legacy_Migration::migrate_form(${f},'admin',true));`));
        await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=payments', { waitUntil: 'networkidle' });
        await p.waitForSelector(`#efbPayMovesList [data-form="${f}"] button`, { timeout: 15000 }).catch(() => {});
        p.on('dialog', (d) => d.accept());
        const before = await p.evaluate((f) => { const b = document.querySelector(`#efbPayMovesList [data-form="${f}"] button`); return b ? b.getAttribute('data-pmv') : null; }, f);
        t(`${tag}, Payments: set-up: the moved form has Move back`, m.status === 'migrated' && before === 'rollback', { m, before });
        for (const [act, next] of [['rollback', 'migrate'], ['migrate', 'rollback']]) {
          await p.focus(`#efbPayMovesList [data-form="${f}"] button[data-pmv="${act}"]`).catch(() => {});
          await p.keyboard.press('Enter');
          await p.waitForTimeout(2500);
          w = await p.evaluate(where);
          const said = await p.evaluate(() => Array.from(document.querySelectorAll('#efbPayMoves [aria-live], #efbPayMoves [role="status"]')).map((e) => e.textContent.trim()).filter(Boolean).join(' | '));
          t(`${tag}, Payments: after ${act === 'rollback' ? 'Move back' : 'Move now'} the keyboard is on the same form's ${next === 'migrate' ? 'Move now' : 'Move back'}`, !w.body && w.row === String(f) && w.op === next, w);
          t(`${tag}, Payments: the form's new status is said`, /\S/.test(said), said);
        }
      }

      // 6) Add-ons page: Tab from the search box reaches the Search button, which shows a ring.
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'networkidle' });
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      await p.focus('#findCardAddonEFB'); await p.keyboard.press('Tab'); await p.waitForTimeout(400);
      const s = await p.evaluate(() => { const a = document.activeElement, cs = getComputedStyle(a); return { tag: a.tagName, text: (a.innerText || '').trim(), style: cs.outlineStyle, w: parseFloat(cs.outlineWidth), color: cs.outlineColor, fv: a.matches(':focus-visible') }; });
      t(`${tag}, Add-ons: Tab from the search box reaches the Search button`, s.tag === 'BUTTON' && s.text.length > 0, s);
      t(`${tag}, Add-ons: the Search button shows a focus ring (2px or more)`, s.tag === 'BUTTON' && s.style !== 'none' && s.w >= 2 && !/rgba\(.*, 0\)$/.test(s.color), s);
      await p.fill('#findCardAddonEFB', 'zzzz'); await p.waitForTimeout(400);
      const clr = await p.evaluate(() => { const c = document.getElementById('addonSearchClearEFB'); return c ? { tag: c.tagName, name: c.getAttribute('aria-label') || c.innerText.trim(), shown: c.offsetParent !== null } : null; });
      t(`${tag}, Add-ons: the clear button is a named button`, clr && clr.tag === 'BUTTON' && !!clr.name, clr);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      if (process.env.EFB_SHOTS) {
        await p.focus('#findCardAddonEFB'); await p.keyboard.press('Tab'); await p.waitForTimeout(400);
        await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `a3-addon-search-focus-${v.loc}-${v.w}.png`) });
      }
      await ctx.close();
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    W.wpEval(`global $wpdb; foreach (${JSON.stringify(made)} as $f) { $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('form_id' => $f)); $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => $f)); }`);
    if (pay.length) po('form-delete', ...pay);
    flag('AdnPPF', ppf0 === '' ? '0' : ppf0);
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', json_decode(${JSON.stringify(onb0)}), false);`);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
