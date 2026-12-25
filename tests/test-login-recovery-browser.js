/**
 * Two visitor flows in the browser, on the test site:
 *  R "Password recovery" after a wrong password on a login form with a CAPTCHA: an address that is pasted or filled in
 *    (no key pressed) opens the Send button, the request leaves and is answered; an invisible service (reCAPTCHA v3)
 *    sends its token with it, a visible one is not on that view and is not asked;
 *  P Auto-Populate from a data set with two search fields (a text and a list): nothing is looked up before both have a
 *    value, then once, and the matching row fills the form.
 * R in English at 1280 px and in Persian at 375 px. Google's script is a stand-in in the page; no outside request.
 *
 * Run (under the e2e lock): source the e2e env; node tests/test-login-recovery-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, a, e) => { if (JSON.stringify(a) === JSON.stringify(e)) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + ': expected ' + JSON.stringify(e) + ', got ' + JSON.stringify(a)); } };
if (W.skipWithoutWp('password recovery with a CAPTCHA, two search fields')) process.exit(0);
const run = (file) => (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(path.join(__dirname, 'e2e-wp', file))};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const ctl = run('ctl.php'), ctlb = run('ctl-f12b.php');
const SHOT = process.env.EFB_SHOT_DIR || '';
W.keepSite(['WPLANG', 'emsfb_addon_AdnATF']);
ctl('plan', '3');
ctlb('mu');
ctlb('mock', '1');
ctlb('rl-reset');
ctl('mails', 'clear'); // the recovery e-mail stays in the site's own list
ctl('f12-setting', 'siteKey=e2e-v2-site-placeholder&secretKey=e2e-v2-secret-placeholder&rc3SiteKey=e2e-v3-site-placeholder&rc3SecretKey=e2e-v3-secret-placeholder&rc3Threshold=0.5&spam_honeypot=1&spam_min_time=0&captcha_provider=del&captcha_login=del&smtp=true');

const google = () => {
  const tok = (x) => 'f12b.' + btoa(JSON.stringify(Object.assign({ success: true, hostname: '@home', challenge_ts: '@now' }, x))).replace(/=+$/, '').replace(/\+/g, '-').replace(/\//g, '_') + '.' + Math.random().toString(16).slice(2) + Date.now();
  let n = 0;
  window.grecaptcha = { ready: (f) => f(), execute: (k, o) => Promise.resolve(tok({ score: 0.9, action: o && o.action })), reset() {}, render: (el, o) => { setTimeout(() => o.callback(tok({})), 50); return n++; } };
};

(async () => {
  const browser = await W.launch();
  const open = async (url, w) => {
    const ctx = await browser.newContext({ viewport: { width: w, height: 850 } });
    const p = await ctx.newPage();
    p.errs = []; p.sent = [];
    p.on('pageerror', (e) => p.errs.push(String(e)));
    p.on('request', (r) => { if (r.method() === 'POST' && /forms\/message\/add|autofill\/get/.test(r.url())) p.sent.push(JSON.parse(r.postData())); });
    await p.route((u) => u.origin !== new URL(url).origin && /^http/.test(u.protocol), (r) => r.abort());
    await p.addInitScript(google);
    await p.goto(url, { waitUntil: 'load' });
    p.done = () => ctx.close();
    return p;
  };
  try {
    const U = ctlb('user', 'efb_recovery_ui');
    const L3 = ctlb('auth-form', 'login', 'sendEmail=1&captcha_provider=recaptcha_v3&rc3_action=efb_login').form_id;
    const L2 = ctlb('auth-form', 'login', 'sendEmail=1').form_id;
    for (const [loc, w, fid, kind] of [['en_US', 1280, L3, 'invisible'], ['fa_IR', 375, L2, 'visible']]) {
      ctl('locale', loc);
      const p = await open(ctl('page', fid).url, w);
      await p.waitForSelector('input[id^=emaillogin]', { timeout: 60000 });
      await p.fill('input[id^=emaillogin]', U.login);
      await p.fill('input[id^=passwordlogin]', 'wrong-one');
      await p.keyboard.press('Tab');
      await p.waitForTimeout(700);
      await p.locator('[id^=btn_send_efb]').first().click();
      const toggle = p.locator('[onclick*=Show_recovery_pass_efb]').first();
      await toggle.waitFor({ timeout: 60000 });
      await toggle.click();
      const send = p.locator('#btn_recovery_pass_efb'), box = p.locator('#username_recovery_pass_efb');
      const off = await send.isDisabled();
      await box.fill('not-an-address');
      const bad = await send.isDisabled();
      await box.fill(U.login + '@example.test');
      t(`R ${loc}: a pasted address opens the Send button, half of one does not`, [off, bad, await send.isDisabled()], [true, true, false]);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `recovery-${loc}-${w}-ask.png`) });
      if (await send.isDisabled()) await box.press('End'); // go on with the rest
      const answer = p.waitForResponse((r) => /forms\/message\/add/.test(r.url()), { timeout: 30000 }).then((r) => r.json(), () => null);
      await send.click({ timeout: 5000 }).catch(() => 0);
      const a = await answer;
      const r = p.sent.find((x) => x.type === 'recovery') || {};
      t(`R ${loc}: the request is sent and accepted, ${kind === 'invisible' ? 'with the token of the invisible CAPTCHA' : 'without a token of the visible CAPTCHA'}`, [!!(a && a.data && a.data.success), /^f12b\./.test(r.valid || ''), JSON.parse(r.value || '{}').email || ''], [true, kind === 'invisible', U.login + '@example.test']);
      await p.waitForSelector('.efb-recovery-success-card', { timeout: 15000 }).catch(() => 0);
      const text = await p.locator('.efb-recovery-success-card').first().innerText().catch(() => '');
      t(`R ${loc}: the page says what was done, no script error`, [!!(a && a.data) && text.includes(String(a.data.m).trim()), p.errs], [true, []]);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, `recovery-${loc}-${w}-done.png`) });
      await p.done();
    }
    ctl('locale', 'en_US');

    if (!fs.existsSync(path.join(__dirname, '..', 'vendor', 'autofill', 'autofillefb.php'))) console.log('[SKIP] the Auto-Populate add-on is not in vendor/autofill: P');
    else {
      ctl('addon-flag', 'AdnATF', '1');
      const F = ctl('f03-form', 'Autofill: two fields, browser', JSON.stringify([{ key: 'no', type: 'text', name: 'Customer no.' }, { key: 'city', type: 'select', name: 'City' }, { key: 'o1', parent_key: 'city', type: 'option', value: 'Bern' }, { key: 'o2', parent_key: 'city', type: 'option', value: 'Basel' },
        { key: 'ph', type: 'text', name: 'Phone', auto_fill: 1, autofill_condition_source: 'phone' }]));
      const set = Number(W.wpEval(`global $wpdb; require_once EMSFB_PLUGIN_DIRECTORY . "vendor/autofill/autofillefb.php"; $a = new \\Emsfb\\autofillefb(); $id = (int) $a->add_autofill_efb("two fields, browser", array(array("no" => "C100", "phone" => "555-0101", "city" => "Bern"), array("no" => "C100", "phone" => "555-0202", "city" => "Basel")));
        $t = $wpdb->prefix . "emsfb_form"; $r = emsfb_json_decode_efb($wpdb->get_var("SELECT form_structer FROM {$t} WHERE form_id = ${F.form_id}"), true); $r[0]["auto_fill"] = 1; $r[0]["autofill_id"] = $id; $r[0]["autofill_conditions"] = array(array("id_" => "${F.ids.no}", "source" => "no"), array("id_" => "${F.ids.city}", "source" => "city"));
        $wpdb->update($t, array("form_structer" => wp_json_encode($r, JSON_UNESCAPED_UNICODE)), array("form_id" => ${F.form_id})); wp_cache_flush(); echo "\\n", $id;`).trim().split('\n').pop());
      const p = await open(ctl('page', F.form_id).url, 1280);
      const no = `[id="${F.ids.no}_"]`, ph = `[id="${F.ids.ph}_"]`;
      const looks = () => p.sent.filter((x) => x.action === 'get_autofilled_list');
      await p.waitForSelector(no);
      await p.waitForTimeout(1500);
      await p.fill(no, 'C100');
      await p.keyboard.press('Tab');
      await p.waitForTimeout(1500);
      t('P one of two search fields: nothing is looked up yet', looks().length, 0);
      const city = p.locator('select').first();
      await city.selectOption({ label: 'Basel' });
      await p.locator(ph).focus();
      await p.waitForFunction((s) => document.querySelector(s).value !== '', ph, { timeout: 25000 }).catch(() => 0);
      t('P both: one lookup with both values, the matching row fills the form', [looks().length, looks().map((x) => JSON.parse(x.data).map((v) => v.value)), await p.inputValue(ph), await p.inputValue(no), p.errs], [1, [['C100', 'Basel']], '555-0202', 'C100', []]);
      if (SHOT) await p.screenshot({ path: path.join(SHOT, 'autofill-two-fields.png') });
      await p.done();
      W.wpEval(`$GLOBALS["wpdb"]->delete($GLOBALS["wpdb"]->prefix . "emsfb_options_list", array("id" => ${set})); echo 1;`);
    }
  } catch (e) { failed++; console.log('[FAIL] the run stopped: ' + String(e && e.message).slice(0, 400)); }
  await browser.close();
  ctlb('mock', '0');
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
