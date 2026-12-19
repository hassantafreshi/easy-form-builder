/**
 * QA r13 N2 + N4 (decision 22): the owner's notice about notifications, and how the entry's history reads them.
 *  N2. With WP-Cron not running (DISABLE_WP_CRON and no system cron, or a lost event) queued notifications were never
 *      tried again and the owner was never told (the notice listed only "failed" jobs). Now a job overdue by more
 *      than an hour shows the notice too, says plainly that scheduled tasks seem not to run, and "Try again now"
 *      sends it at once, without WP-Cron (the owner is answered first). Overdue by less: no notice. Showing the
 *      notice also puts a lost retry event back.
 *  N4. The notice's buttons said nothing when the request failed (a network error left them disabled): now a plain
 *      message, the buttons back and the focus on the button. The English history sentences in fa / ar ("A
 *      notification (E-mail) could not be sent…") showed their final period at the line start: each history
 *      sentence is isolated with its own direction.
 * WP-Cron is kept from running for the whole test (its lock is held), as on a site where it does not run. QA r14 T2:
 * it was held for the browser part only, so a WP-Cron run started by a page load in the first part (the notice had
 * just put the retry event back, due now) could pick up the cut-off send before the notice was read.
 * en_US 1280, fa_IR 375, ar 375; keyboard only.
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-notify-notice-r13.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 600) : '')); } };
if (W.skipWithoutWp('notification notice')) process.exit(0);
const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim().split('\n').pop();
const setLocale = (l) => W.wpEval(`update_option('WPLANG', ${JSON.stringify(l === 'en_US' ? '' : l)});`);
const SHOTS = process.env.EFB_SHOTS || '';
const shot = async (p, name) => { if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); await p.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: false }); } };

ctl('nq-park');
const lang0 = php(`echo wp_json_encode(get_option('WPLANG', ''));`);
let fid = 0;
process.on('exit', () => { try { W.wpEval(`delete_transient('doing_cron');`); setLocale(JSON.parse(lang0) || 'en_US'); ctl('r13n-mu', 'off'); if (fid) ctl('f14-clear', fid); W.wpEval(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_notify_q WHERE track LIKE 'R13NO%'");`); ctl('nq-unpark'); } catch (e) { /* the site is gone */ } });

ctl('r13n-mu');
ctl('set-option', 'efb_r13n', JSON.stringify({ slow: 0 }));
fid = ctl('f03-form', 'R13 N2 notice', JSON.stringify([{ key: 'nm', type: 'text', name: 'Name' }]), 'sendEmail=0').form_id;
/* A job of an entry of that form: channel e-mail to $to, its next try $ago seconds ago (state queued) or its send
 * cut off $ago seconds ago (state sending). */
const job = (tag, to, ago, state) => Number(php(`global $wpdb; \\Emsfb\\Notify_Queue::ready(true); $now = time();
$wpdb->insert($wpdb->prefix . 'emsfb_notify_q', array('form_id' => ${fid}, 'track' => 'R13NO${tag}', 'channel' => 'email', 'dest' => ${JSON.stringify(to)}, 'idem' => '', 'payload' => wp_json_encode(array('to' => ${JSON.stringify(to)}, 'subject' => 'R13 N2', 'message' => '<p>N2</p>', 'headers' => array())), 'state' => '${state || 'queued'}', 'attempts' => 1, 'next_at' => $now - ${ago}, 'created' => $now - ${ago} - 300, 'updated' => $now - ${ago}));
echo (int) $wpdb->insert_id;`));
const notice = () => php(`wp_set_current_user(1); ob_start(); \\Emsfb\\Notify_Queue::render_notice(); echo wp_json_encode(ob_get_clean());`);
// WP-Cron that does not run (as with DISABLE_WP_CRON and no system cron): its lock is held for 9 minutes, so no page
// load of this test starts it.
const noCron = () => W.wpEval(`set_transient('doing_cron', sprintf('%.22F', time() + 540));`);
const clearJobs = () => W.wpEval(`global $wpdb; $wpdb->query("DELETE FROM {$wpdb->prefix}emsfb_notify_q WHERE track LIKE 'R13NO%'");`);

(async () => {
  /* N2, the notice itself (WP-Cron held off, as below: the retry event the notice puts back is due at once). */
  noCron();
  clearJobs();
  job('A', 'owner-r13o@example.test', 1800);
  const n30 = JSON.parse(notice());
  t('N2: a job 30 minutes late (WP-Cron may just not have run yet): no notice', n30 === '', n30.slice(0, 200));
  clearJobs();
  job('B', 'owner-r13o@example.test', 7300);
  W.wpEval(`wp_clear_scheduled_hook('emsfb_notify_retry');`);
  const n2h = JSON.parse(notice());
  const txt = n2h.replace(/<[^>]+>/g, ' ');
  t('N2: a job 2 hours late: the owner\'s notice is shown, naming it', /owner-r13o@example\.test/.test(n2h), txt.slice(0, 300));
  t('N2: it says plainly that scheduled tasks (WP-Cron) seem not to run', /scheduled tasks/i.test(txt) && /WP-Cron/.test(txt), txt.slice(0, 400));
  t('N2: it offers "Try again now", and no "I have dealt with it" (the job is not given up)', /data-efb-nq="retry"/.test(n2h) && !/data-efb-nq="dismiss"/.test(n2h), n2h.slice(0, 300));
  t('N2: showing it puts the lost retry event back', Number(php(`echo (int) wp_next_scheduled('emsfb_notify_retry');`)) > 0);
  clearJobs();
  job('C', 'cut-r13o@example.test', 4000, 'sending');
  t('N2: a send cut off more than an hour ago (never picked up again) is listed too', /cut-r13o@example\.test/.test(JSON.parse(notice())));
  clearJobs();

  /* N2 + N4 in the browser. */
  const browser = await W.launch();
  const A = W.admin();
  const views = [{ loc: 'en_US', w: 1280, h: 900 }, { loc: 'fa_IR', w: 375, h: 800 }, { loc: 'ar', w: 375, h: 800 }];
  try {
    for (const v of views) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      noCron();
      clearJobs();
      ctl('set-option', 'efb_r13n_log', 'del');
      ctl('set-option', 'efb_r13n', JSON.stringify({ slow: 3 }));
      const owner = `owner-${v.loc.toLowerCase()}-r13o@example.test`;
      const jid = job(v.loc.replace('_', ''), owner, 7300);
      // …and one that failed after its last try (the notice of QA r12 S4), sent again by the same button.
      const fid2 = job(v.loc.replace('_', '') + 'F', `failed-${v.loc.toLowerCase()}-r13o@example.test`, 9000, 'failed');
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: v.w < 500, hasTouch: v.w < 500 });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/index.php', { waitUntil: 'networkidle' });
      const sel = '[data-efb-notice="notify_failed"]';
      const shown = await p.$(sel);
      t(`${tag}: N2: the notice is on the dashboard, naming the job 2 hours late`, !!shown && (await p.$eval(sel, (n) => n.textContent)).includes(owner));
      if (!shown) { await shot(p, `n2-notice-${v.loc}-${v.w}`); await ctx.close(); continue; }
      await p.$eval(sel, (n) => n.scrollIntoView({ block: 'center' }));
      await shot(p, `n2-notice-${v.loc}-${v.w}`);
      t(`${tag}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));

      // N4: the request fails (network): a message, the buttons back, the focus on the button.
      const status = () => p.$eval(`${sel} .efb-nq-status`, (s) => s.textContent.trim());
      const state = () => p.evaluate((s) => { const b = document.querySelector(s + ' [data-efb-nq="retry"]'); return { disabled: b.disabled, focus: document.activeElement === b }; }, sel);
      await p.route('**/admin-ajax.php', (r) => (r.request().method() === 'POST' ? r.abort('failed') : r.continue()));
      await p.focus(`${sel} [data-efb-nq="retry"]`); await p.keyboard.press('Enter');
      await p.waitForTimeout(800);
      const s1 = await status(), b1 = await state();
      t(`${tag}: N4: a network error says so plainly`, s1.length > 10, s1);
      t(`${tag}: N4: …and gives the buttons back, the focus on "Try again now"`, !b1.disabled && b1.focus, b1);
      await shot(p, `n4-notice-network-error-${v.loc}-${v.w}`);
      await p.unroute('**/admin-ajax.php');
      await p.route('**/admin-ajax.php', (r) => (r.request().method() === 'POST' ? r.fulfill({ status: 200, contentType: 'application/json', body: '{"success":false}' }) : r.continue()));
      await p.$eval(`${sel} .efb-nq-status`, (s) => { s.textContent = ''; });
      await p.focus(`${sel} [data-efb-nq="retry"]`); await p.keyboard.press('Enter');
      await p.waitForTimeout(800);
      const s2 = await status(), b2 = await state();
      t(`${tag}: N4: a refused request says so too, buttons back`, s2.length > 10 && !b2.disabled, { s2, b2 });
      await p.unroute('**/admin-ajax.php');

      // N2: "Try again now" sends the late job at once (no WP-Cron), the owner is answered first.
      await p.$eval(`${sel} .efb-nq-status`, (s) => { s.textContent = ''; });
      await p.focus(`${sel} [data-efb-nq="retry"]`);
      const t0 = Date.now();
      await p.keyboard.press('Enter');
      await p.waitForFunction((s) => document.querySelector(s + ' .efb-nq-status').textContent.trim().length > 0, sel, { timeout: 15000 }).catch(() => {});
      const ms = Date.now() - t0;
      t(`${tag}: N2: "Try again now" answers at once (${ms} ms; the send takes 3 s)`, ms < 2500, ms);
      let log = [];
      for (let i = 0; i < 40 && !log.length; i++) { await p.waitForTimeout(250); log = (ctl('option', 'efb_r13n_log') || []).filter((l) => l.to === owner); }
      await p.waitForTimeout(500);
      log = (ctl('option', 'efb_r13n_log') || []).filter((l) => l.to === owner);
      const st = php(`global $wpdb; echo wp_json_encode($wpdb->get_col("SELECT state FROM {$wpdb->prefix}emsfb_notify_q WHERE id IN (${jid}, ${fid2}) ORDER BY id"));`);
      t(`${tag}: N2: …then the late e-mail is sent, once, and its job is done`, log.length === 1 && JSON.parse(st)[0] === 'done', { log, st });
      for (let i = 0; i < 40 && JSON.parse(php(`global $wpdb; echo wp_json_encode($wpdb->get_col("SELECT state FROM {$wpdb->prefix}emsfb_notify_q WHERE id = ${fid2}"));`))[0] !== 'done'; i++) await p.waitForTimeout(250);
      const fl = (ctl('option', 'efb_r13n_log') || []).filter((l) => /^failed-/.test(l.to));
      t(`${tag}: …and the failed one too, once`, fl.length === 1, fl);
      await shot(p, `n2-notice-after-retry-${v.loc}-${v.w}`);
      await p.reload({ waitUntil: 'networkidle' });
      t(`${tag}: N2: after a reload the notice is gone`, !(await p.$(sel)));
      t(`${tag}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }

    /* N4: the entry's history in fa / ar: an English sentence keeps its period at its end. */
    const seed = ctl('f14-seed', fid, JSON.stringify([{ id_: 'x', name: 'Name', type: 'text', value: 'History', amount: 2 }]));
    php(`\\Emsfb\\Entries::log(${seed.msg_id}, 'notify', '', null, null, 'email:queued'); \\Emsfb\\Entries::log(${seed.msg_id}, 'notify', '', null, null, 'webhook:failed:4'); echo 1;`);
    for (const v of views.slice(1)) {
      const tag = `${v.loc} ${v.w}`;
      setLocale(v.loc);
      const ctx = await browser.newContext({ viewport: { width: v.w, height: v.h }, isMobile: true, hasTouch: true });
      const p = await ctx.newPage();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'networkidle' });
      await p.waitForFunction(() => typeof fun_get_messages_by_id === 'function');
      await p.evaluate((f) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(f); }, fid);
      await p.waitForSelector(`[data-ent="open"][data-msgid="${seed.msg_id}"]`);
      await p.focus(`button.efb-act-open[data-msgid="${seed.msg_id}"]`); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntVtHist', { timeout: 15000 });
      await p.focus('#efbEntVtHist'); await p.keyboard.press('Enter');
      await p.waitForSelector('#efbEntVpHist:not([hidden]) .efb-ent-hist-txt');
      const lines = await p.evaluate(() => [...document.querySelectorAll('#efbEntVpHist .efb-ent-hist-txt')].filter((s) => /^A notification/.test(s.textContent.trim())).map((s) => {
        const text = s.textContent; const node = document.createTreeWalker(s, NodeFilter.SHOW_TEXT); const rects = [];
        for (let n = node.nextNode(); n; n = node.nextNode()) for (let i = 0; i < n.data.length; i++) if (n.data[i].trim()) { const r = document.createRange(); r.setStart(n, i); r.setEnd(n, i + 1); const b = r.getBoundingClientRect(); rects.push({ c: n.data[i], x: b.left, y: b.top }); }
        const first = rects[0], last = rects[rects.length - 1];
        return { text: text.trim().slice(0, 80), last: last.c, periodAtEnd: last.c === '.' && Math.abs(last.y - rects[rects.length - 2].y) < 4 ? last.x > rects[rects.length - 2].x : last.y > first.y };
      }));
      await p.$eval('#efbEntVpHist', (n) => n.scrollIntoView({ block: 'center' }));
      await p.waitForTimeout(900); // the viewer has faded in
      await shot(p, `n4-history-${v.loc}-${v.w}`);
      t(`${tag}: N4: the English history sentences end with their period after the last word (isolated, left to right)`, lines.length === 2 && lines.every((l) => l.periodAtEnd), lines);
      await ctx.close();
    }
  } catch (e) {
    t('unexpected error', false, String(e && e.stack || e));
  } finally {
    await browser.close();
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
