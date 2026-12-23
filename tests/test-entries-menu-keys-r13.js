/**
 * QA r13 V5 (r12 verifier S, critic r12; decision 22), the owner's Entries screen: the row menu ("More actions")
 * opened with its first item focused, but ArrowDown / ArrowUp did not move: Bootstrap's own dropdown keyboard handler
 * (the menu has the .dropdown-menu look) threw "Cannot read properties of null (reading '_selectMenuItem')", so a
 * keyboard user reached only the first item ("Not spam" only through the selection bar).
 * Now: ArrowDown / ArrowUp move through the items (wrapping), Home / End go to the first / last, Escape closes and
 * focus goes back to the row's button, Enter runs the focused item; no page error. en 1280, fa_IR 375 (RTL).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-entries-menu-keys-r13.js
 */
'use strict';
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('entries: row menu keys')) process.exit(0);
W.keepSite(['WPLANG', 'usermeta:locale', 'emsfb_onboarding_pending']); // QA r18 T2 (decision 23 on test sites): the settings row (its own restore re-encoded it), the language and the onboarding flag are put back exactly when it ends, also after Ctrl-C, SIGTERM or a kill.
const ctlOf = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = ctlOf('ctl.php');
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);

(async () => {
  const plan0 = String(ctl('state').emsfb_pro);
  ctl('plan', '1');
  const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
  W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
  const fields = JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]);
  const made = [];
  const browser = await W.launch();
  const A = W.admin();
  try {
    for (const v of [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }]) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const fid = ctl('f03-form', 'R13 V5 menu ' + v.loc, fields, 'sendEmail=0').form_id;
      made.push(fid);
      const ids = JSON.parse(php(`global $wpdb; $o = array(); foreach (array(1, 0) as $i => $sp) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R13V5' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.32', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode(array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'Row ' . $i, 'amount' => 2)))), 'date' => wp_date('Y-m-d H:i:s', time() - 60 * $i), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $sp)); $o[] = (int) $wpdb->insert_id; } echo wp_json_encode($o);`));
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector(`tr[data-msgid="${ids[1]}"] [data-ent="menu"]`, { timeout: 15000 });
      const at = () => p.evaluate(() => { const a = document.activeElement; const items = Array.from(document.querySelectorAll('#efbEntMenu [role="menuitem"]')); return { i: items.indexOf(a), n: items.length, op: a && a.getAttribute('data-op'), open: !!document.getElementById('efbEntMenu'), id: a && (a.getAttribute('data-ent') || a.id) }; });
      await p.focus(`tr[data-msgid="${ids[1]}"] [data-ent="menu"]`);
      await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu');
      const a0 = await at();
      t(`${tag}: the menu opens on its first item`, a0.open && a0.i === 0 && a0.n >= 3, a0);
      const box = await p.evaluate(() => { const r = document.getElementById('efbEntMenu').getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), vw: innerWidth }; });
      t(`${tag}: the whole menu is on the screen (no item cut at the edge)`, box.l >= 0 && box.r <= box.vw, box);
      await p.keyboard.press('ArrowDown');
      const a1 = await at();
      t(`${tag}: ArrowDown moves to the second item`, a1.i === 1, a1);
      await p.keyboard.press('ArrowDown');
      await p.keyboard.press('ArrowDown');
      const a2 = await at();
      t(`${tag}: … and wraps from the last to the first`, a2.i === (3 % a0.n), { a2, n: a0.n });
      await p.keyboard.press('ArrowUp');
      const a3 = await at();
      t(`${tag}: ArrowUp moves back (wrapping to the last)`, a3.i === (a2.i - 1 + a0.n) % a0.n, a3);
      await p.keyboard.press('Home');
      const h = await at();
      await p.keyboard.press('End');
      const e = await at();
      t(`${tag}: Home / End go to the first / last item`, h.i === 0 && e.i === a0.n - 1, { h, e });
      if (process.env.EFB_SHOTS) await p.screenshot({ path: path.join(process.env.EFB_SHOTS, `v5-entries-menu-keys-${v.loc}-${v.w}.png`) });
      await p.keyboard.press('Escape');
      const x = await at();
      t(`${tag}: Escape closes the menu and focus goes back to the row's button`, !x.open && x.id === 'menu', x);
      // Enter on an item reached with the arrows runs it: "Mark as spam" (the second item of a normal entry).
      await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu');
      let k = await at();
      for (let i = 0; i < k.n && k.op !== 'spam'; i++) { await p.keyboard.press('ArrowDown'); k = await at(); }
      t(`${tag}: "Mark as spam" is reached with the arrow keys`, k.op === 'spam', k);
      await p.keyboard.press('Enter');
      await p.waitForTimeout(2000);
      const st = php(`global $wpdb; echo (int) $wpdb->get_var("SELECT entry_status FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = ${ids[1]}");`);
      t(`${tag}: … and Enter runs it (the entry is marked as spam)`, st === '1', st);
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } finally {
    setLocale('en_US');
    await browser.close();
    W.wpEval(`global $wpdb; foreach (${JSON.stringify(made)} as $f) { $wpdb->delete($wpdb->prefix . 'emsfb_msg_', array('form_id' => $f)); $wpdb->delete($wpdb->prefix . 'emsfb_form', array('form_id' => $f)); }`);
    W.wpEval(onb0 === 'null' ? `delete_option('emsfb_onboarding_pending');` : `update_option('emsfb_onboarding_pending', json_decode(${JSON.stringify(onb0)}), false);`);
    ctl('plan', plan0);
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
