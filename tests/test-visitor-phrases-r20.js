/**
 * QA r20 U (r19 critic, items 2 and 6; decision 22), in a real browser with the site's own phrases and WordPress' own
 * units. en 1280, fa_IR 375, ar 375, and he_IL 375 where WordPress' Hebrew is installed. A language whose plugin pack is
 * not installed (ar, he_IL) keeps whole English sentences; with the WordPress.org pack installed (move its files into
 * wp-content/languages/plugins) its own words are checked, and the real numbers.
 *  A. Verification box: the code field's label; the resend countdown reads as a wait ("… لطفاً صبر کنید: ۰:۵۸", not
 *     "Send code (0:58)"); "no more codes today" says 21 h 30 min in every language ("(٢١ ساعة ٣٠ دقيقة)", it was
 *     "(ساعتين دقيقتان)"), and a countdown of an hour or more says the same words as the server.
 *  B. Dashboard: the labels the held-spam, late and failed notices quote («Sent too fast», «Not spam», «تلاش دوباره»)
 *     stay on one line and are isolated from the text around them; the counts use the page's digits. The Dashboard is
 *     also the page where nothing else has loaded includes/functions.php before the notices.
 *  C. Entries: the toast after "Not spam" still says that the entry moved back from spam.
 * Screenshots with EFB_SHOTS=<dir> (EFB_SHOTS_SUFFIX names a set).
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-visitor-phrases-r20.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 700) : '')); } };
if (W.skipWithoutWp('visitor and owner phrases (r20)')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const SHOTS = process.env.EFB_SHOTS || '';
const SUFFIX = process.env.EFB_SHOTS_SUFFIX || '';
const shot = async (p, name, el) => { if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); await (el || p).screenshot({ path: path.join(SHOTS, name + SUFFIX + '.png') }); } };
const LANG = path.join(process.env.EFB_WP_ROOT || '', 'wp-content', 'languages');
const has = (loc, dir) => ['.l10n.php', '.mo'].some((x) => fs.existsSync(path.join(LANG, dir ? 'plugins/easy-form-builder-' + loc + x : loc + x)));
const PACK = { en_US: true, fa_IR: true, ar: has('ar', true), he_IL: has('he_IL', true) }; // fa_IR ships with the plugin
const VIEWS = [['en_US', 1280], ['fa_IR', 375], ['ar', 375]].concat(has('he_IL') && PACK.he_IL ? [['he_IL', 375]] : []);
console.log(`  plugin packs installed: ar ${PACK.ar ? 'yes' : 'no'}, he_IL ${PACK.he_IL ? 'yes' : 'no'}`);
const LATIN = /[A-Za-z]{3,}/;
/* 21 h 30 min and 1 h 1 min, as each language says them with WordPress' own units (test-wait-count-r20.php pins more). */
const WAIT = {
  en_US: ['21 h 30 min', '1 h 1 min'],
  fa_IR: ['۲۱ ساعت ۳۰ دقیقه', '۱ ساعت ۱ دقیقه'],
  ar: PACK.ar ? ['٢١ ساعة ٣٠ دقيقة', 'ساعة واحدة دقيقة واحدة'] : ['٢١ h ٣٠ min', '١ h ١ min'],
  he_IL: ['21 שעות 30 דקות', 'שעה 1 דקה 1'],
};
const digit = (loc, n) => (loc === 'fa_IR' ? String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]) : loc === 'ar' && PACK.ar ? String(n).replace(/\d/g, (d) => '٠١٢٣٤٥٦٧٨٩'[d]) : String(n));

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
    W.wpEval(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_notify_q WHERE track LIKE 'R20U%'"); delete_transient('doing_cron');`);
    ctl('nq-unpark');
    ctl('plan', plan0);
    W.wpEval(`update_option('emsfb_onboarding_pending', ${onb0 === 'null' ? 0 : onb0}, false);`);
  } catch (e) { /* the site is gone */ }
});

const F1 = ctl('f03-form', 'R20 U notices', JSON.stringify([{ key: 'nm', type: 'text', name: 'Your name' }]), 'sendEmail=0');
made.forms.push(F1.form_id);

/** In the page: every label a paragraph quotes, the lines it takes on the screen and whether it is isolated. */
const LABELS = (sel) => {
  const el = document.querySelector(sel);
  if (!el) return null;
  const nodes = []; const w = document.createTreeWalker(el, NodeFilter.SHOW_TEXT); let s = '';
  while (w.nextNode()) { nodes.push([w.currentNode, s.length]); s += w.currentNode.data; }
  const at = (i) => { let k = 0; while (k + 1 < nodes.length && nodes[k + 1][1] <= i) k++; return [nodes[k][0], i - nodes[k][1]]; };
  const out = [];
  for (const m of s.matchAll(/«([^»]+)»/g)) {
    const r = document.createRange(); r.setStart(...at(m.index)); const e = at(m.index + m[0].length - 1); r.setEnd(e[0], e[1] + 1);
    const tops = []; for (const b of r.getClientRects()) { if (b.width > 0 && !tops.some((y) => Math.abs(y - b.top) < 6)) tops.push(b.top); }
    out.push({ label: m[1], lines: tops.length, bdi: !!at(m.index + 1)[0].parentElement.closest('bdi') });
  }
  const box = el.getBoundingClientRect();
  return { text: s.replace(/\s+/g, ' ').trim(), labels: out, l: Math.round(box.left), r: Math.round(box.right), w: innerWidth };
};

(async () => {
  const browser = await W.launch();
  const A = W.admin();
  const open = async (w) => {
    const ctx = await browser.newContext({ viewport: { width: w, height: 900 }, isMobile: w < 500, hasTouch: w < 500 });
    const p = await ctx.newPage();
    const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
    return { ctx, p, errs };
  };
  const login = async (p) => { await p.goto(W.url() + '/wp-login.php'); await W.submitLogin(p, A.user, A.pass); };
  try {
    /* A. The verification box. */
    const verifyJs = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'verify-efb.js'), 'utf8');
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const S = JSON.parse(php(`$k = \\Emsfb\\Verification::public_keys(); $o = array(); foreach ($k as $x) $o[$x] = wp_specialchars_decode(\\Emsfb\\Verification::t($x), ENT_QUOTES); $u = function_exists('emsfb_wait_units_efb') ? emsfb_wait_units_efb() : null; echo wp_json_encode(array('tx' => $o, 'units' => $u ? array('h' => $u['h'], 'm' => $u['m'], 'hm' => $u['hm'], 'hx' => (object) $u['hx'], 'mx' => (object) $u['mx']) : null, 'day' => wp_specialchars_decode(\\Emsfb\\Verification::limit_text(array('limit' => 'day', 'retry_after' => 77400)), ENT_QUOTES)));`));
      const tx = S.tx;
      const rtl = loc !== 'en_US';
      const html = `<!doctype html><html lang="${loc.slice(0, 2)}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:16px sans-serif;margin:16px}.efb-vrf-error{color:#b00020}button{font:inherit;margin:4px}</style></head><body>
<div id="body_efb_7"><label for="e1_">Email</label>
<div class="efb efb-vrf-row" id="e1_vrf-row"><input type="email" id="e1_" data-formid="7"><button type="button" class="efb btn efb-vrf-send" id="e1_vrf-send" data-vid="e1" aria-describedby="e1_vrf-status" disabled>${tx.vrfSend}</button></div>
<div class="efb efb-vrf" id="e1_vrf" data-vid="e1" data-formid="7" data-channel="email" data-len="6" data-when="filled" data-retype="0" data-countries="">
<div class="efb efb-vrf-status fs-7" id="e1_vrf-status" role="status" aria-live="polite"></div>
<div class="efb efb-vrf-error fs-7 text-danger" id="e1_vrf-error" role="alert"></div>
<div class="efb efb-vrf-box" id="e1_vrf-box" hidden><label for="e1_vrf-code">${tx.vrfCodeLabel}</label>
<div class="efb efb-vrf-coderow"><input type="text" id="e1_vrf-code" inputmode="numeric" maxlength="6"><button type="button" id="e1_vrf-check">${tx.vrfVerify}</button></div>
<div class="efb efb-vrf-actions fs-7"><button type="button" id="e1_vrf-resend" disabled>${tx.vrfResend}</button> <span id="e1_vrf-timer" aria-hidden="true"></span> <button type="button" id="e1_vrf-edit">${tx.vrfEdit}</button></div></div></div></div>
<script>window.T_={q:[]};window.efb_vrf_text=${JSON.stringify(tx)};${S.units ? 'window.efb_vrf_units=' + JSON.stringify(S.units) + ';' : ''}
window.EFBRuntime={prepare:async function(){return {runtime_token:'rt',nonce:'n',sid:'s'};}};
window.efb_var={rest_url:'/wp-json/',text:{},wp_lan:${JSON.stringify(loc)}};
window.fetch=async function(){var a=T_.q.shift();return {ok:true,status:200,json:async function(){return a;}};};</script>
<script>${verifyJs}</script></body></html>`;
      const { ctx, p, errs } = await open(w);
      const run = async (answer) => {
        await p.setContent(html);
        await p.waitForTimeout(150);
        await p.evaluate((a) => { T_.q.push(a); }, answer);
        await p.fill('#e1_', 'a@example.com');
        await p.click('#e1_vrf-send');
        await p.waitForTimeout(500);
        return p.evaluate(() => { const g = (i) => document.getElementById(i).textContent.replace(/\s+/g, ' ').trim(); return { label: g('e1_vrf-box') && document.querySelector('label[for="e1_vrf-code"]').textContent.trim(), timer: g('e1_vrf-timer'), error: g('e1_vrf-error'), resend: g('e1_vrf-resend'), over: document.documentElement.scrollWidth - innerWidth }; });
      };
      const SENT = { success: true, challenge_id: 'c1', masked: 'a***@example.com', code_length: 6, resend_after: 60, expires_in: 600 };
      const a = await run(SENT);
      await shot(p, `u3-verify-sent-${loc}-${w}`);
      const long = await run(Object.assign({}, SENT, { resend_after: 3660 }));
      const day = await run({ success: false, code: 'efb_verify_limit', status: 429, message: S.day, retry_after: 77400, limit: 'day' });
      await shot(p, `u1-verify-day-${loc}-${w}`);
      if (loc === 'fa_IR') {
        t(`A ${loc}: the code field's label is Persian ("${a.label}")`, a.label === 'کد تأیید', a.label);
        t(`A ${loc}: the countdown reads as a wait before sending again ("${a.timer}")`, /^ارسال کد \(تلاش دوباره\) — لطفاً صبر کنید: [۰۱]:[۰-۹]{2}$/.test(a.timer), a.timer);
        t(`A ${loc}: the button after it says "again" ("${a.resend}")`, a.resend === 'ارسال کد (تلاش دوباره)', a.resend);
        t(`A ${loc}: no more codes today: "(${WAIT[loc][0]})"`, / \(۲۱ ساعت ۳۰ دقیقه\)$/.test(day.error) && !LATIN.test(day.error), day.error);
      } else if (loc === 'en_US' || !PACK[loc]) {
        t(`A ${loc}: English as before ("Verification code", "Resend in 0:59", "Resend code")`, a.label === 'Verification code' && /^Resend in \S+$/.test(a.timer) && a.resend === 'Resend code', a);
        t(`A ${loc}: no more codes today: the sentence whole, with the real time (${WAIT[loc][0]})`, day.error === `You have received the most codes allowed for today. Please try again tomorrow, in ${WAIT[loc][0]}.`, day.error);
      } else {
        t(`A ${loc} (pack): the label and the countdown in the pack's words ("${a.label}", "${a.timer}")`, !LATIN.test(a.label) && !LATIN.test(a.timer) && /: \S+$/.test(a.timer), a);
        t(`A ${loc} (pack): no more codes today says the real time "(${WAIT[loc][0]})"`, day.error.endsWith(` (${WAIT[loc][0]})`) && !LATIN.test(day.error), day.error);
      }
      t(`A ${loc}: a countdown of an hour or more says the real time too ("${long.timer}")`, long.timer.indexOf(WAIT[loc][1]) !== -1, long.timer);
      t(`A ${loc}: no sideways scroll, no page errors`, a.over <= 0 && long.over <= 0 && day.over <= 0 && errs.length === 0, { a, long, day, errs });
      await ctx.close();
    }

    /* B. The dashboard notices. */
    const msg = ctl('f14-seed', F1.form_id, JSON.stringify([{ id_: F1.ids.nm, name: 'Your name', type: 'text', value: 'Held', amount: 2 }]), 'entry_status=1').msg_id;
    php(`\\Emsfb\\Spam::record(${msg}, array('too_fast')); global $wpdb; $top = (int) $wpdb->get_var("SELECT MAX(msg_id) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id < ${msg}"); foreach (get_users(array('role'=>'administrator','fields'=>'ID')) as $u) { update_user_meta($u, 'emsfb_spam_held_seen', $top); } echo 1;`);
    W.wpEval(`set_transient('doing_cron', sprintf('%.22F', time() + 540));`);
    php(`global $wpdb; \\Emsfb\\Notify_Queue::ready(true); $now = time(); foreach (array(array('R20UL', 'queued', 1), array('R20UF', 'failed', 5)) as $j) $wpdb->insert($wpdb->prefix . 'emsfb_notify_q', array('form_id' => ${F1.form_id}, 'track' => $j[0], 'channel' => 'email', 'dest' => 'owner@example.test', 'idem' => strtolower($j[0]), 'payload' => wp_json_encode(array('to' => 'owner@example.test', 'subject' => 'r20', 'message' => 'r20')), 'state' => $j[1], 'attempts' => $j[2], 'next_at' => $now - 7300, 'created' => $now - 7600, 'updated' => $now - 7300)); echo 1;`);
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const { ctx, p, errs } = await open(w);
      await login(p);
      const res = await p.goto(W.url() + '/wp-admin/index.php');
      const body = await p.content();
      const held = await p.evaluate(LABELS, '[data-efb-notice="spam_held"] p');
      const late = await p.evaluate(LABELS, '[data-efb-nq-late]');
      const fail = await p.evaluate(LABELS, '.efb-nq-notice p');
      const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      for (const [n, s] of [['held', '[data-efb-notice="spam_held"]'], ['queue', '.efb-nq-notice']]) { const e = await p.$(s); if (e) { await e.scrollIntoViewIfNeeded(); await shot(p, `u3-${n}-${loc}-${w}`); } }
      t(`B ${loc}: the Dashboard opens whole with its three lines (held, failed, late), no PHP error`, res.status() === 200 && !!held && !!late && !!fail && !/Fatal error|Uncaught|There has been a critical error/i.test(body) && !!(await p.$('#wpfooter')), { st: res.status(), held, late, fail });
      if (held && late && fail) {
        if (PACK[loc] && loc !== 'en_US') {
          const all = held.labels.concat(late.labels, fail.labels);
          t(`B ${loc}: every quoted label stays on one line (${all.map((x) => '«' + x.label + '»: ' + x.lines).join(', ')})`, all.length >= 4 && all.every((x) => x.lines === 1), all);
          t(`B ${loc}: ... and is isolated from the text around it (<bdi>)`, all.length >= 4 && all.every((x) => x.bdi), all);
          const one = digit(loc, 1);
          t(`B ${loc}: the counts are in the page's digits ("${one}")`, [held, late, fail].every((x) => new RegExp(`: ${one}\\. `).test(x.text)) && (loc === 'he_IL' || ![held, late, fail].some((x) => /[0-9]/.test(x.text))), [held.text, late.text, fail.text]);
        } else {
          t(`B ${loc}: the English sentences as before, with their own digits`, held.text === '1 answer was held as possible spam: it was sent faster than the minimum time. Review it and choose Not spam to send its notifications.' && /^1 notification has been waiting for more than an hour\. /.test(late.text) && /^1 notification could not be delivered, even after several tries\. /.test(fail.text), [held.text, late.text, fail.text]);
        }
        t(`B ${loc}: the notices stay inside the screen, no page errors`, over <= 0 && [held, late, fail].every((x) => x.l >= 0 && x.r <= x.w) && errs.length === 0, { over, errs });
      }
      await ctx.close();
    }

    /* C. Entries: the toast after "Not spam". */
    for (const [loc, w] of VIEWS) {
      ctl('locale', loc);
      const fid = ctl('f03-form', 'R20 U entries ' + loc, JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]), 'sendEmail=0').form_id;
      made.forms.push(fid);
      const id = Number(ctl('f14-seed', fid, JSON.stringify([{ id_: 'x', name: 'Name', type: 'text', value: 'Row', amount: 2 }]), 'entry_status=1').msg_id);
      const { ctx, p, errs } = await open(w);
      await login(p);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector('#efbEntTab-spam', { timeout: 15000 });
      const tabs = await p.evaluate(() => ({ spam: document.getElementById('efbEntTab-spam').textContent.replace(/[\d۰-۹٠-٩\s()]+$/, '').trim(), all: (document.getElementById('efbEntTab-all') || { textContent: '' }).textContent.replace(/[\d۰-۹٠-٩\s()]+$/, '').trim() }));
      await p.focus('#efbEntTab-spam'); await p.keyboard.press('Enter');
      await p.waitForSelector(`tr[data-msgid="${id}"] [data-ent="menu"]`, { timeout: 15000 });
      await p.focus(`tr[data-msgid="${id}"] [data-ent="menu"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntMenu');
      const k = await p.evaluate(() => document.querySelectorAll('#efbEntMenu [role="menuitem"]').length);
      for (let i = 0; i < k; i++) { const op = await p.evaluate(() => document.activeElement && document.activeElement.getAttribute('data-op')); if (op === 'unspam') break; await p.keyboard.press('ArrowDown'); }
      await p.keyboard.press('Enter');
      await p.waitForFunction(() => { const e = document.getElementById('efbEntToast'); return e && !e.hidden && e.textContent.trim(); }, null, { timeout: 15000 });
      const toast = await p.evaluate(LABELS, '#efbEntToast');
      await shot(p, `u3-toast-${loc}-${w}`);
      const text = toast.text;
      if (PACK[loc] && loc !== 'en_US') {
        t(`C ${loc}: the toast says that the entry moved, from «${tabs.spam}» to «${tabs.all}» ("${text}")`, text.indexOf(`«${tabs.spam}» › «${tabs.all}»`) !== -1 && text.indexOf(`: ${digit(loc, 1)} — `) !== -1, { text, tabs });
        t(`C ${loc}: ... its labels on one line, isolated; it stays inside the screen`, toast.labels.length === 2 && toast.labels.every((x) => x.lines === 1 && x.bdi) && toast.l >= 0 && toast.r <= toast.w, toast);
      } else {
        t(`C ${loc}: the toast as before (English)`, /^\S+ entry moved back from spam\./.test(text), text);
      }
      t(`C ${loc}: no page errors`, errs.length === 0, errs);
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
