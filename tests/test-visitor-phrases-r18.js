/**
 * QA r18 U2 (r17 critic, item 4; decision 22): on a Persian site a visitor and the owner still read some lines in
 * English, because those phrases are newer than the language pack (or a form was built on an English screen). They
 * now read with existing translated phrases (no translation files); English pages are unchanged, and a language the
 * plugin has no translation for (ar) keeps whole English sentences.
 * QA r19 T1: ar is read from the site. Where the WordPress.org ar pack of the plugin is installed
 * (languages/plugins/easy-form-builder-ar.mo or .l10n.php), the ar page uses its translations, so ar expects the pack's
 * words (read from the pack file itself, not through the plugin); without the pack, ar expects English as before.
 *  A. The confirmation of a form built with the builder's English defaults ("Done", "Thank you", "Confirmation
 *     Code"): Persian on a fa page; English on en and ar; a text the owner wrote is shown as written. The form is not
 *     changed. en 1280, fa_IR 375, ar 375.
 *  B. Verification, with the site's own phrases: a wrong code ("That code is not correct…") and no more codes today
 *     ("You have received the most codes…", the server's sentence with its wait), in verify-efb.js.
 *  C. The owner's dashboard: "N answers were held as possible spam" and the retry-queue notice of a late webhook
 *     (the Persian "e-mail delivery" phrase is no longer used for a webhook; the channel is named).
 * Screenshots with EFB_SHOTS=<dir>.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-visitor-phrases-r18.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('visitor and owner phrases (r18)')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOTS = process.env.EFB_SHOTS || '';
const shot = async (p, name) => { if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); await p.screenshot({ path: path.join(SHOTS, name + '.png') }); } };
const FA = { done: 'انجام شد', thanks: 'سپاس از شما', code: 'کد تأیید' };
/* QA r19 T1: the ar pack's own translations of the phrases these lines are built from (none without the pack). */
const AR_WORDS = ['Done', 'Thank you', 'Confirmation Code', 'That code is not correct. %s attempts left.', 'Invalid Confirmation Code.', 'Try again', 'Max', 'Rate limit exceeded. Please try again later.', 'Spam risk', 'Responses', 'Waiting for Delivery', 'Everything is saved'];
const AR_PACK = JSON.parse(php(`$b = WP_LANG_DIR . '/plugins/easy-form-builder-ar'; $f = is_readable($b . '.l10n.php') ? $b . '.l10n.php' : (is_readable($b . '.mo') ? $b . '.mo' : ''); $o = array('file' => $f ? basename($f) : '', 'tr' => new stdClass());`
  + ` $tf = $f && class_exists('WP_Translation_File') ? WP_Translation_File::create($f) : false; if (!$tf && $f && substr($f, -3) === '.mo') { require_once ABSPATH . WPINC . '/pomo/mo.php'; $mo = new MO(); if ($mo->import_from_file($f)) $tf = $mo; }`
  + ` foreach (json_decode(${JSON.stringify(JSON.stringify(AR_WORDS))}, true) as $w) { $t = $tf ? $tf->translate($w) : false; if (is_string($t) && '' !== $t && $t !== $w) $o['tr']->$w = $t; }`
  + ` echo wp_json_encode($o, JSON_UNESCAPED_UNICODE);`));
const arHas = (...w) => w.every((x) => typeof AR_PACK.tr[x] === 'string');
const ar = (w) => (arHas(w) ? AR_PACK.tr[w] : w);
console.log(`  ar language pack of the plugin: ${AR_PACK.file || 'not installed'} (${Object.keys(AR_PACK.tr).length} of ${AR_WORDS.length} phrases translated)`);
const VIEWS = [['en_US', 1280], ['fa_IR', 375], ['ar', 375]];

W.keepSite(['WPLANG', 'usermeta:emsfb_spam_held_seen']);
ctl('nq-park');
const made = { forms: [], tracks: [] };
process.on('exit', () => {
  try {
    for (const f of made.forms) { ctl('f14-clear', f); ctl('f12-delete-form', f); } // QA r19: the forms and their pages go too (they were left on the site)
    W.wpEval(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_notify_q WHERE track LIKE 'R18U2%'"); delete_transient('doing_cron');`);
    ctl('nq-unpark');
  } catch (e) { /* the site is gone */ }
});

const F1 = ctl('f03-form', 'R18 U2 defaults', JSON.stringify([{ key: 'nm', type: 'text', name: 'Your name' }]), 'sendEmail=0');
const F2 = ctl('f03-form', 'R18 U2 own text', JSON.stringify([{ key: 'nm', type: 'text', name: 'Your name' }]), 'sendEmail=0&thank_you_message[thankYou]=' + encodeURIComponent('Merci, à bientôt!') + '&thank_you_message[done]=' + encodeURIComponent('Bien reçu'));
made.forms.push(F1.form_id, F2.form_id);
const P1 = ctl('page', F1.form_id);
const P2 = ctl('page', F2.form_id);
const stored = (fid) => php(`global $wpdb; $s = $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM {$wpdb->prefix}emsfb_form WHERE form_id = %d", ${fid})); echo md5((string) $s);`);
const s1 = stored(F1.form_id);

async function confirm(browser, loc, w, F, P, tag) {
  const ctx = await browser.newContext({ viewport: { width: w, height: 800 }, isMobile: w < 500, hasTouch: w < 500 });
  const p = await ctx.newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
  await p.goto(P.url, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(`[id="${F.ids.nm}_"]`, { timeout: 20000 });
  await p.fill(`[id="${F.ids.nm}_"]`, loc === 'en_US' ? 'Visitor' : 'بازدیدکننده');
  const t0 = Date.now();
  await p.click('#btn_send_efb');
  await p.waitForSelector('#doneTitleEfb', { timeout: 20000 }).catch(() => {});
  const ms = Date.now() - t0;
  await p.waitForTimeout(300);
  const r = await p.evaluate(() => {
    const g = (id) => { const e = document.getElementById(id); return e ? e.innerText.replace(/\s+/g, ' ').trim() : null; };
    return { title: g('doneTitleEfb'), msg: g('doneMessageEfb'), track: g('doneTrackEfb'), over: document.documentElement.scrollWidth - innerWidth };
  });
  r.ms = ms; r.errs = errs;
  await shot(p, `u2-confirm-${tag}-${loc}-${w}`);
  await ctx.close();
  return r;
}

(async () => {
  const browser = await W.launch();
  try {
    /* A. The confirmation. */
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const r = await confirm(browser, loc, w, F1, P1, 'defaults');
      t(`A ${loc} ${w}: the confirmation is shown`, r.title !== null, r);
      if (loc === 'fa_IR') {
        t(`A ${loc}: "Done" reads "${FA.done}"`, r.title === FA.done, r.title);
        t(`A ${loc}: "Thank you" reads "${FA.thanks}"`, r.msg === FA.thanks, r.msg);
        t(`A ${loc}: "Confirmation Code" reads "${FA.code}"`, !!r.track && r.track.indexOf(FA.code + ':') === 0, r.track);
      } else if (loc === 'ar' && arHas('Done', 'Thank you', 'Confirmation Code')) {
        t(`A ${loc}: the ar pack's words ("${ar('Done')}", "${ar('Thank you')}", "${ar('Confirmation Code')}")`, r.title === ar('Done') && r.msg === ar('Thank you') && !!r.track && r.track.indexOf(ar('Confirmation Code') + ':') === 0, r);
      } else {
        t(`A ${loc}: the English texts as stored ("Done", "Thank you", "Confirmation Code")`, r.title === 'Done' && r.msg === 'Thank you' && !!r.track && r.track.indexOf('Confirmation Code:') === 0, r);
      }
      t(`A ${loc}: no sideways scroll, no page errors`, r.over <= 0 && r.errs.length === 0, r);
      console.log(`  ${loc} ${w}: click to confirmation ${r.ms} ms`);
      const o = await confirm(browser, loc, w, F2, P2, 'own');
      t(`A ${loc}: a text the owner wrote is shown as written`, o.title === 'Bien reçu' && o.msg === 'Merci, à bientôt!', o);
    }
    t('A: the form itself is not changed', stored(F1.form_id) === s1);

    /* B. Verification messages with the site's phrases. */
    const verifyJs = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'verify-efb.js'), 'utf8');
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const tx = JSON.parse(php(`$k = \\Emsfb\\Verification::public_keys(); $o = array(); foreach ($k as $x) $o[$x] = wp_specialchars_decode(\\Emsfb\\Verification::t($x), ENT_QUOTES); $o['__day'] = wp_specialchars_decode(\\Emsfb\\Verification::limit_text(array('limit' => 'day', 'retry_after' => 77400)), ENT_QUOTES); echo wp_json_encode($o);`));
      const lang = loc.slice(0, 2);
      const rtl = loc !== 'en_US';
      const html = `<!doctype html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:16px sans-serif;margin:16px}.efb-vrf-error{color:#b00020}</style></head><body>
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
window.fetch=async function(){var a=T_.q.shift();return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${verifyJs}</script></body></html>`;
      const ctx = await browser.newContext({ viewport: { width: w, height: 600 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.setContent(html);
      await p.waitForTimeout(200);
      const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 60, expires_in: 600 };
      const WRONG = { success: false, code: 'efb_verify_wrong', status: 422, message: tx.vrfWrong, attempts_left: 2 };
      const DAY = { success: false, code: 'efb_verify_limit', status: 429, message: tx.__day, retry_after: 77400, limit: 'day' };
      await p.evaluate((a) => { T_.q.push(a.s, a.w); }, { s: SENT, w: WRONG });
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(500);
      await p.fill('#e1_vrf-code', '000000');
      await p.click('#e1_vrf-check');
      await p.waitForTimeout(400);
      const wrong = await p.$eval('#e1_vrf-error', (e) => e.textContent);
      await shot(p, `u2-verify-wrong-${loc}-${w}`);
      await p.setContent(html);
      await p.waitForTimeout(200);
      await p.evaluate((a) => { T_.q.push(a.d); }, { d: DAY });
      await p.fill('#e1_', 'a@example.com');
      await p.click('#e1_vrf-send');
      await p.waitForTimeout(500);
      const day = await p.$eval('#e1_vrf-error', (e) => e.textContent);
      await shot(p, `u2-verify-day-${loc}-${w}`);
      if (loc === 'fa_IR') {
        t(`B ${loc}: the wrong code line is Persian, with the attempts left ("${wrong}")`, /^کد تأیید نامعتبر است\. تلاش دوباره \((حداکثر )?۲\)$/.test(wrong), wrong);
        t(`B ${loc}: no more codes today is Persian, with the wait in hours and minutes ("${day}")`, /حد مجاز/.test(day) && /\(۲۱ ساعت ۳۰ دقیقه\)$/.test(day) && !/[A-Za-z]/.test(day), day);
      } else if (loc === 'ar' && (arHas('That code is not correct. %s attempts left.') || arHas('Invalid Confirmation Code.', 'Try again'))) {
        // QA r19 U4: "(Max 2)" where the pack has "Max": the number is the most tries left
        const want = arHas('That code is not correct. %s attempts left.') ? ar('That code is not correct. %s attempts left.').replace('%s', '٢') : `${ar('Invalid Confirmation Code.')} ${ar('Try again')} (${arHas('Max') ? ar('Max') + ' ' : ''}٢)`;
        t(`B ${loc}: the wrong code line in the ar pack's words, with the attempts left ("${wrong}")`, wrong === want, { wrong, want });
      } else {
        t(`B ${loc}: the wrong code line as before (English)`, wrong === 'That code is not correct. ' + (loc === 'ar' ? '٢' : '2') + ' attempts left.', wrong);
      }
      if (loc === 'ar' && arHas('Rate limit exceeded. Please try again later.')) {
        t(`B ${loc}: no more codes today in the ar pack's words, with the wait in brackets ("${day}")`, day.indexOf(ar('Rate limit exceeded. Please try again later.') + ' (') === 0 && /\)$/.test(day) && !/[A-Za-z]/.test(day), day);
      } else if (loc !== 'fa_IR') {
        t(`B ${loc}: no more codes today as before (English, whole)`, /^You have received the most codes allowed for today\. Please try again tomorrow, in .+ h .+ min\.$/.test(day), day);
      }
      t(`B ${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }

    /* C. The owner's dashboard notices. */
    const msg = ctl('f14-seed', F1.form_id, JSON.stringify([{ id_: F1.ids.nm, name: 'Your name', type: 'text', value: 'Held', amount: 2 }]), 'entry_status=1').msg_id;
    php(`\\Emsfb\\Spam::record(${msg}, array('too_fast')); global $wpdb; $top = (int) $wpdb->get_var("SELECT MAX(msg_id) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id < ${msg}"); foreach (get_users(array('role'=>'administrator','fields'=>'ID')) as $u) { update_user_meta($u, 'emsfb_spam_held_seen', $top); } echo 1;`);
    W.wpEval(`set_transient('doing_cron', sprintf('%.22F', time() + 540));`);
    php(`global $wpdb; \\Emsfb\\Notify_Queue::ready(true); $now = time(); $wpdb->insert($wpdb->prefix . 'emsfb_notify_q', array('form_id' => ${F1.form_id}, 'track' => 'R18U2W', 'channel' => 'webhook', 'dest' => 'https://hooks.example.test/r18', 'idem' => 'r18u2', 'payload' => wp_json_encode(array('url' => 'https://hooks.example.test/r18', 'body' => '{}')), 'state' => 'queued', 'attempts' => 1, 'next_at' => $now - 7300, 'created' => $now - 7600, 'updated' => $now - 7300)); echo 1;`);
    const A = W.admin();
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
        return { held: g('[data-efb-notice="spam_held"]'), late: g('[data-efb-nq-late]') };
      });
      const el = await p.$('[data-efb-notice="spam_held"]');
      if (el) await el.scrollIntoViewIfNeeded();
      await shot(p, `u2-held-${loc}-${w}`);
      const el2 = await p.$('.efb-nq-notice');
      if (el2) await el2.scrollIntoViewIfNeeded();
      await shot(p, `u2-queue-late-webhook-${loc}-${w}`);
      if (loc === 'fa_IR') {
        t(`C ${loc}: the held notice is Persian ("${n.held}")`, !!n.held && /خطر هرزنامه/.test(n.held) && !/held as possible spam/.test(n.held), n.held);
        t(`C ${loc}: the late webhook line does not say "e-mail delivery" and names the webhook ("${n.late}")`, !!n.late && !/ایمیل/.test(n.late) && /Webhook/.test(n.late) && /در انتظار تحویل/.test(n.late), n.late);
      } else {
        if (loc === 'ar' && arHas('Spam risk', 'Responses')) {
          t(`C ${loc}: the held notice in the ar pack's words ("${n.held}")`, !!n.held && n.held.indexOf(`${ar('Spam risk')} — ${ar('Responses')}:`) !== -1 && !/held as possible spam/.test(n.held), n.held);
        } else {
          t(`C ${loc}: the held notice as before (English)`, !!n.held && /answers? (was|were) held as possible spam/.test(n.held), n.held);
        }
        if (loc === 'ar' && arHas('Waiting for Delivery', 'Everything is saved')) {
          t(`C ${loc}: the late webhook line in the ar pack's words, naming the webhook ("${n.late}")`, !!n.late && n.late.indexOf(ar('Waiting for Delivery')) !== -1 && /Webhook/.test(n.late) && n.late.indexOf(ar('Everything is saved')) !== -1 && !/has been waiting/.test(n.late), n.late);
        } else {
          t(`C ${loc}: the late line as before (English)`, !!n.late && /has been waiting for more than an hour/.test(n.late), n.late);
        }
      }
      const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      t(`C ${loc}: no sideways scroll, no page errors`, ov <= 0 && errs.length === 0, { ov, errs });
      await ctx.close();
    }
  } finally {
    await browser.close();
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); console.log(`\nRESULTS: ${passed} passed, ${failed + 1} failed`); process.exit(1); });
