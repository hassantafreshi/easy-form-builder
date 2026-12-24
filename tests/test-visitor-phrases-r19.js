/**
 * QA r19 U (r18 critic; decision 22): what a Persian visitor and owner still read in English, or read without the
 * why and the what-to-do, now in a real browser. English pages unchanged; Arabic (no plugin translation) keeps whole
 * English sentences unless an Arabic pack is installed. en 1280, fa_IR 375, ar 375.
 *  A. Verification box (verify-efb.js with the site's own phrases): "Send code", "Verify", the resend timer, "We
 *     emailed a N-digit code…" and the wrong-code line ("… (حداکثر ۲)": the number is the attempts left). After a
 *     wrong code the focus is in the code box (it was on the page body): every language.
 *  B. Dashboard: the held-spam notice and the late e-mail notice say why (sent too fast / WP-Cron late) and what to do
 *     («نمایش» › «Not spam», «تلاش دوباره»); "Remind me in 7 days" reads "بعداً یادآوری کن (۷ روز)". No sideways scroll.
 *  C. Entries: "1 entry moved back from spam." and "Showing 1–2 of 2" in Persian.
 *  D. Add-ons page: screen readers hear the waiting line (it is filled after the page is there) and that the list came
 *     in ("Add-ons: 34" in a live region that the cards do not replace).
 * Screenshots with EFB_SHOTS=<dir>. The verification answers come after 300 ms, as from a server (the focus was lost
 * only when the answer took a moment).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-visitor-phrases-r19.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('visitor and owner phrases (r19)')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOTS = process.env.EFB_SHOTS || '';
const SUFFIX = process.env.EFB_SHOTS_SUFFIX || '';
const shot = async (p, name) => { if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); await p.screenshot({ path: path.join(SHOTS, name + SUFFIX + '.png') }); } };
const VIEWS = (process.env.EFB_VIEWS || 'en_US:1280,fa_IR:375,ar:375').split(',').map((v) => [v.split(':')[0], Number(v.split(':')[1])]);
const AR_PACK = fs.existsSync(path.join(W.root ? W.root() : (process.env.EFB_WP_ROOT || ''), 'wp-content', 'languages', 'plugins', 'easy-form-builder-ar.mo'));
const LATIN = /[A-Za-z]{3,}/;

W.keepSite(['WPLANG', 'usermeta:emsfb_spam_held_seen', 'usermeta:locale', 'emsfb_onboarding_pending']);
ctl('nq-park');
const plan0 = String(ctl('state').emsfb_pro);
ctl('plan', '1');
const onb0 = php(`echo wp_json_encode(get_option('emsfb_onboarding_pending', null));`);
W.wpEval(`update_option('emsfb_onboarding_pending', 0, false);`);
const made = { forms: [] };
process.on('exit', () => {
  try {
    for (const f of made.forms) ctl('f12-delete-form', f);
    W.wpEval(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_notify_q WHERE track LIKE 'R19U%'"); delete_transient('doing_cron');`);
    ctl('nq-unpark');
    ctl('plan', plan0);
    W.wpEval(`update_option('emsfb_onboarding_pending', ${onb0 === 'null' ? 0 : onb0}, false);`);
  } catch (e) { /* the site is gone */ }
});

const F1 = ctl('f03-form', 'R19 U notices', JSON.stringify([{ key: 'nm', type: 'text', name: 'Your name' }]), 'sendEmail=0');
made.forms.push(F1.form_id);

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  try {
    /* A. The verification box. */
    const verifyJs = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'verify-efb.js'), 'utf8');
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const tx = JSON.parse(php(`$k = \\Emsfb\\Verification::public_keys(); $o = array(); foreach ($k as $x) $o[$x] = wp_specialchars_decode(\\Emsfb\\Verification::t($x), ENT_QUOTES); echo wp_json_encode($o);`));
      const lang = loc.slice(0, 2);
      const rtl = loc !== 'en_US';
      const html = `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:16px sans-serif;margin:16px}.efb-vrf-error{color:#b00020}button{font:inherit;margin:4px}</style></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>${tx.vrfSend}</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div>
<div class="efb efb-vrf-box" id="e1_vrf-box" hidden><label for="e1_vrf-code">${tx.vrfCodeLabel}</label>
<div class="efb efb-vrf-coderow"><input type="text" id="e1_vrf-code" inputmode="numeric" maxlength="6"><button type="button" id="e1_vrf-check">${tx.vrfVerify}</button></div>
<div class="efb efb-vrf-actions fs-7"><button type="button" id="e1_vrf-resend" disabled>${tx.vrfResend}</button> <span id="e1_vrf-timer" aria-hidden="true"></span> <button type="button" id="e1_vrf-edit">${tx.vrfEdit}</button></div></div></div></div>
<script>window.T_={q:[]};window.efb_vrf_text=${JSON.stringify(tx)};
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.efb_var={rest_url:'/wp-json/',text:{},wp_lan:${JSON.stringify(loc)}};
window.fetch=async function(){var a=T_.q.shift();await new Promise(function(r){setTimeout(r,300);});return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${verifyJs}</script></body></html>`;
      const ctx = await browser.newContext({ viewport: { width: w, height: 600 }, isMobile: w < 500, hasTouch: w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.setContent(html);
      await p.waitForTimeout(200);
      const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 60, expires_in: 600 };
      const WRONG = { success: false, code: 'efb_verify_wrong', status: 422, message: tx.vrfWrong, attempts_left: 2 };
      await p.evaluate((a) => { T_.q.push(a.s, a.w); }, { s: SENT, w: WRONG });
      await p.fill('#e1_', 'a@example.com');
      const send = await p.$eval('#e1_vrf-send', (e) => e.textContent.trim());
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(900);
      const after = await p.evaluate(() => ({ status: document.getElementById('e1_vrf-status').textContent.replace(/\s+/g, ' ').trim(), timer: document.getElementById('e1_vrf-timer').textContent.trim(), verify: document.getElementById('e1_vrf-check').textContent.trim() }));
      await shot(p, `r19-verify-sent-${loc}-${w}`);
      // typed as a visitor does: the sixth digit sends it (the server takes a moment to answer)
      await p.focus('#e1_vrf-code');
      await p.keyboard.type('000000', { delay: 20 });
      await p.waitForTimeout(900);
      const wrong = await p.evaluate(() => ({ text: document.getElementById('e1_vrf-error').textContent, focus: document.activeElement ? (document.activeElement.id || document.activeElement.tagName) : null }));
      await shot(p, `r19-verify-wrong-${loc}-${w}`);
      t(`A ${loc}: after a wrong code the focus is in the code box (was: ${wrong.focus})`, wrong.focus === 'e1_vrf-code', wrong);
      if (loc === 'fa_IR') {
        t(`A ${loc}: "Send code" reads "${send}"`, send === 'ارسال کد', send);
        t(`A ${loc}: "Verify" reads "${after.verify}"`, after.verify === 'تأیید', after.verify);
        t(`A ${loc}: the resend timer is Persian ("${after.timer}")`, /^ارسال کد \(/.test(after.timer) && /صبر کنید: \S+$/.test(after.timer) && !LATIN.test(after.timer), after.timer); // QA r20 U3: it reads as a wait
        t(`A ${loc}: "We emailed a code…" is Persian, with the address ("${after.status}")`, !/emailed/i.test(after.status) && /ایمیل/.test(after.status) && after.status.indexOf('a***@example.com') !== -1, after.status);
        t(`A ${loc}: the wrong-code line says the number is the most tries left ("${wrong.text}")`, /^کد تأیید نامعتبر است\. تلاش دوباره \(حداکثر ۲\)$/.test(wrong.text), wrong.text);
      } else if (loc === 'en_US' || !AR_PACK) {
        t(`A ${loc}: English as before ("Send code", "Verify", "Resend in", "We emailed a 6-digit code")`, send === 'Send code' && after.verify === 'Verify' && /^Resend in /.test(after.timer) && /^We emailed a \S+-digit code to a\*\*\*@example\.com\./.test(after.status), { send, after });
        t(`A ${loc}: the wrong code line as before (English)`, wrong.text === 'That code is not correct. ' + (loc === 'ar' ? '٢' : '2') + ' attempts left.', wrong.text);
      } else {
        t(`A ${loc} (Arabic pack): the pack's own words are used ("${send}", "${after.verify}")`, !LATIN.test(send) && !LATIN.test(after.verify), { send, after });
      }
      t(`A ${loc}: no sideways scroll, no page errors`, (await p.evaluate(() => document.documentElement.scrollWidth - innerWidth)) <= 0 && errs.length === 0, errs);
      await ctx.close();
    }

    /* B. The dashboard notices. */
    const msg = ctl('f14-seed', F1.form_id, JSON.stringify([{ id_: F1.ids.nm, name: 'Your name', type: 'text', value: 'Held', amount: 2 }]), 'entry_status=1').msg_id;
    php(`\\Emsfb\\Spam::record(${msg}, array('too_fast')); global $wpdb; $top = (int) $wpdb->get_var("SELECT MAX(msg_id) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id < ${msg}"); foreach (get_users(array('role'=>'administrator','fields'=>'ID')) as $u) { update_user_meta($u, 'emsfb_spam_held_seen', $top); } echo 1;`);
    W.wpEval(`set_transient('doing_cron', sprintf('%.22F', time() + 540));`);
    php(`global $wpdb; \\Emsfb\\Notify_Queue::ready(true); $now = time(); $wpdb->insert($wpdb->prefix . 'emsfb_notify_q', array('form_id' => ${F1.form_id}, 'track' => 'R19UE', 'channel' => 'email', 'dest' => 'owner@example.test', 'idem' => 'r19ue', 'payload' => wp_json_encode(array('to' => 'owner@example.test', 'subject' => 'r19', 'message' => 'r19')), 'state' => 'queued', 'attempts' => 1, 'next_at' => $now - 7300, 'created' => $now - 7600, 'updated' => $now - 7300)); echo 1;`);
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, isMobile: w < 500, hasTouch: w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/index.php');
      const n = await p.evaluate(() => {
        const g = (s) => { const e = document.querySelector(s); return e ? e.innerText.replace(/\s+/g, ' ').trim() : null; };
        const box = (s) => { const e = document.querySelector(s); if (!e) return null; const r = e.getBoundingClientRect(); return { l: Math.round(r.left), r: Math.round(r.right), w: innerWidth }; };
        return { held: g('[data-efb-notice="spam_held"]'), late: g('[data-efb-nq-late]'), snooze: g('[data-efb-notice="spam_held"] .efb-nm-snooze') || g('.efb-nm-snooze'), heldBox: box('[data-efb-notice="spam_held"]'), lateBox: box('.efb-nq-notice'), over: document.documentElement.scrollWidth - innerWidth };
      });
      const el = await p.$('[data-efb-notice="spam_held"]');
      if (el) await el.scrollIntoViewIfNeeded();
      await shot(p, `r19-held-${loc}-${w}`);
      const el2 = await p.$('.efb-nq-notice');
      if (el2) await el2.scrollIntoViewIfNeeded();
      await shot(p, `r19-queue-late-email-${loc}-${w}`);
      if (loc === 'fa_IR') {
        t(`B ${loc}: the held notice says why ("دلیل: «…»") ("${n.held}")`, !!n.held && /خطر هرزنامه/.test(n.held) && /دلیل: «[^»]+»/.test(n.held), n.held);
        t(`B ${loc}: ... and what to do («نمایش» › «Not spam»)`, !!n.held && /آنچه اکنون می‌توانید انجام دهید: «نمایش» › «[^»]+»/.test(n.held), n.held);
        t(`B ${loc}: the late e-mail line says why (WP-Cron late) and what to do («تلاش دوباره») ("${n.late}")`, !!n.late && /دلیل: .*WP-Cron/.test(n.late) && /آنچه اکنون می‌توانید انجام دهید: «تلاش دوباره»/.test(n.late) && /همه‌چیز ذخیره شده است/.test(n.late), n.late);
        t(`B ${loc}: "Remind me in 7 days" reads "${n.snooze}"`, n.snooze === 'بعداً یادآوری کن (۷ روز)', n.snooze);
      } else if (loc === 'en_US' || !AR_PACK) {
        t(`B ${loc}: the held notice as before (English)`, !!n.held && /answers? (was|were) held as possible spam/.test(n.held), n.held);
        t(`B ${loc}: the late line as before (English)`, !!n.late && /has been waiting for more than an hour/.test(n.late), n.late);
        t(`B ${loc}: "Remind me in 7 days" as before`, n.snooze === 'Remind me in 7 days', n.snooze);
      }
      t(`B ${loc}: the notices stay inside the screen (wrapped, no sideways scroll), no page errors`, n.over <= 0 && (!n.heldBox || (n.heldBox.l >= 0 && n.heldBox.r <= n.heldBox.w)) && (!n.lateBox || (n.lateBox.l >= 0 && n.lateBox.r <= n.lateBox.w)) && errs.length === 0, { n, errs });
      await ctx.close();
    }

    /* C. Entries: "moved back from spam" and the range line. */
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const fid = ctl('f03-form', 'R19 U entries ' + loc, JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]), 'sendEmail=0').form_id;
      made.forms.push(fid);
      const ids = JSON.parse(php(`global $wpdb; $o = array(); foreach (array(1, 0) as $i => $sp) { $wpdb->insert($wpdb->prefix . 'emsfb_msg_', array('form_id' => ${fid}, 'track' => 'R19U' . $i . strtoupper(wp_generate_password(4, false, false)), 'ip' => '203.0.113.35', 'form_title_x' => 'e2e', 'content' => str_replace('"', '\\\\"', wp_json_encode(array(array('id_' => 'x', 'name' => 'Name', 'type' => 'text', 'value' => 'Row ' . $i, 'amount' => 2)))), 'date' => wp_date('Y-m-d H:i:s', time() - 60 * $i), 'read_date' => wp_date('Y-m-d H:i:s'), 'read_' => 0, 'read_by' => '', 'entry_status' => $sp)); $o[] = (int) $wpdb->insert_id; } echo wp_json_encode($o);`));
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, isMobile: w < 500, hasTouch: w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector('#efbEntTab-spam', { timeout: 15000 });
      await p.focus('#efbEntTab-spam'); await p.keyboard.press('Enter');
      await p.waitForSelector(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`, { timeout: 15000 });
      await p.focus(`tr[data-msgid="${ids[0]}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu');
      const k = await p.evaluate(() => document.querySelectorAll('#efbEntMenu [role="menuitem"]').length);
      for (let i = 0; i < k; i++) { const op = await p.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-op')); if (op === 'unspam') break; await p.keyboard.press('ArrowDown'); }
      await p.keyboard.press('Enter');
      await p.waitForFunction(() => { const e = document.getElementById('efbEntToast'); return e && !e.hidden && e.textContent.trim(); }, null, { timeout: 15000 });
      const toast = await p.evaluate(() => document.querySelector('#efbEntToast span').textContent.replace(/\s+/g, ' ').trim());
      await shot(p, `r19-entries-notspam-${loc}-${w}`);
      await p.evaluate(() => { const x = document.getElementById('efbEntTab-all') || document.querySelector('[id^="efbEntTab-"]'); if (x) x.click(); });
      await p.waitForSelector(`tr[data-msgid="${ids[1]}"]`, { timeout: 15000 });
      await p.waitForTimeout(300);
      const showing = await p.evaluate(() => { const e = document.querySelector('.efb-ent-showing'); return e ? e.textContent.replace(/\s+/g, ' ').trim() : null; });
      const se = await p.$('.efb-ent-showing');
      if (se) await se.scrollIntoViewIfNeeded();
      await shot(p, `r19-entries-showing-${loc}-${w}`);
      if (loc === 'fa_IR') {
        t(`C ${loc}: "1 entry moved back from spam." is Persian ("${toast}")`, toast === 'پاسخ‌ها: ۱ — منتقل شد («Spam» › «همه»)', toast); // QA r20 U3: moved, and from Spam
        t(`C ${loc}: "Showing 1–2 of 2" is Persian ("${showing}")`, showing === 'نمایش ۱–۲ (جمع: ۲)', showing);
      } else if (loc === 'en_US' || !AR_PACK) {
        t(`C ${loc}: the toast as before (English)`, /^\S+ entry moved back from spam\.$/.test(toast), toast);
        t(`C ${loc}: the range line as before (English)`, !!showing && /^Showing \S+–\S+ of \S+$/.test(showing), showing);
      }
      t(`C ${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }

    /* D. Add-ons page: heard by screen readers. */
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, isMobile: w < 500, hasTouch: w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      // the add-on servers answer late and then fail: the page waits a moment for them (the built-in cards follow)
      await p.route(/whitestudio\.team|easyformbuilder\.ir/, (r) => setTimeout(() => r.abort().catch(() => {}), 1200));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.addInitScript(() => {
        // what a screen reader announces: a change inside a live region that is already on the page (not the region's
        // first content, which the page brings with it)
        window.__efbLive = [];
        document.addEventListener('DOMContentLoaded', () => {
          new MutationObserver((ms) => ms.forEach((m) => { const e = m.target.nodeType === 1 ? m.target : m.target.parentElement; const live = e && e.closest && e.closest('[aria-live]'); if (live && live.textContent.trim()) window.__efbLive.push([live.id, live.textContent.trim()]); })).observe(document, { subtree: true, childList: true, characterData: true });
        });
      });
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb_addon', { waitUntil: 'domcontentloaded' });
      await p.waitForSelector('#findCardAddonEFB', { timeout: 15000 });
      await p.waitForTimeout(600);
      const r = await p.evaluate(() => ({ live: window.__efbLive, now: (document.getElementById('efb-addons-live') || {}).textContent || null, cards: document.querySelectorAll('#listFormCardsEFB .card-title').length, addons: (window.efb_var && efb_var.text && efb_var.text.addons) || '' }));
      await shot(p, `r19-addons-${loc}-${w}`);
      const heardWait = r.live.some((x) => x[0] === 'efb-addons-wait-status');
      const heardDone = r.live.some((x) => x[0] === 'efb-addons-live' && /: \S+$/.test(x[1]));
      t(`D ${loc}: the waiting line is put in after the page is there, so it is heard`, heardWait, r.live);
      t(`D ${loc}: screen readers hear the list came in ("${r.now}")`, heardDone && !!r.now && r.now.indexOf(r.addons.replace(/&amp;/g, '&')) === 0 && r.cards > 0, r);
      t(`D ${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }
  } catch (e) {
    t('the run finished', false, String(e && e.stack || e).slice(0, 700));
  } finally {
    ctl('locale', 'en_US');
    await browser.close();
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
