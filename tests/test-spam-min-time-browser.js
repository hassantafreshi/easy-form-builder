/**
 * QA round 6 G3-6: the anti-spam minimum time (spam_min_time, 3 s on a fresh install) marked a real person as spam
 * when they filled the form fast (autofill, paste) and pressed Send within 3 seconds: the page never waited, the
 * entry was stored as spam, nothing was sent, and the owner was told nothing.
 *
 * Now:
 *  1. the page knows how long to wait (forms/session/prepare answers "wait") and holds the request until the
 *     minimum time has passed, showing its usual "sending" state; the entry is stored as a normal one. A bot without
 *     JavaScript still trips the server check (tests/test-spam-runtime-http.php);
 *  2. an entry whose only reason is too_fast is still stored (never dropped) and shows "Possible spam" in the list;
 *  3. the owner sees a notice on the dashboard: "1 answer was held as possible spam" with a Review link to the
 *     form's Spam tab;
 *  4. "Not spam" on such an entry sends the form's normal notification; "Not spam" on any other spam entry (a
 *     filled trap field) sends nothing, as before. Nothing is deleted.
 * en 1280, fa_IR 375, ar 375.
 * QA r14 T2 (a used site): other entries' queued notifications are set aside meanwhile (ctl nq-park; WP-Cron sent
 * their retries in the middle of the count), and the mails of a "Not spam" are the files that were not there before
 * it (not the last N of the folder: readdir order is not the order of writing) that carry the entry's own code; the
 * owner's settings are put back byte for byte at the end.
 *
 * Run: EFB_WP_ROOT=<site> EFB_WP_URL=<url> node tests/test-spam-min-time-browser.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const os = require('os');
const W = require('./wp-env');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
const done = () => { console.log(`\nRESULTS: ${passed} passed, ${failed} failed`); process.exit(failed ? 1 : 0); };
if (W.skipWithoutWp('spam minimum time: wait, possible spam')) process.exit(0);

const CTL = path.join(__dirname, 'e2e-wp', 'ctl.php');
const ctl = (...a) => { const o = W.wpEval(`$args=json_decode(${JSON.stringify(JSON.stringify(a.map(String)))},true);include ${JSON.stringify(CTL)};`).trim().split('\n'); return JSON.parse(o[o.length - 1]); };
const php = (code) => W.wpEval(code).trim();
const SHOT = process.env.EFB_SHOT_DIR || '';
const shot = (p, n) => (SHOT ? p.screenshot({ path: path.join(SHOT, n) }) : Promise.resolve());

const KEYS = ['spam_honeypot', 'spam_min_time', 'spam_action'];
// QA r14 T3: the owner's settings as stored (siteState() writes the plan "3" as the number 3) are put back exactly at
// the end (decision 23 on test sites). QA r15 T3: also when the run is stopped (W.keepSite: Ctrl-C, SIGTERM; after a
// kill -9 the next test that keeps the site puts them back first).
W.keepSite(['WPLANG', 'usermeta:emsfb_spam_held_seen']); // QA r16 T1: it switches the language (ctl locale) and opens Entries as the administrator
ctl('nq-park');
process.on('exit', () => {
  try { ctl('nq-unpark'); } catch (e) { /* the site is gone */ }
});
const was = ctl('f12-setting', '');
ctl('f12-setting', 'spam_honeypot=1&spam_min_time=3&spam_action=spam');
const WAS = W.siteState({ plan: 3 });
const mailDir = path.join(os.tmpdir(), 'efb-g36-mail-' + process.pid);
const stopMail = W.captureMail(mailDir);
process.on('exit', () => { try { stopMail(); } catch (e) { /* already removed */ } }); // also when the run is stopped
const files = () => { try { return fs.readdirSync(mailDir); } catch (e) { return []; } };
// The mails written since `seen` (a Set of file names) that carry the tracking code `track`.
const newMails = (seen, track) => files().filter((f) => !seen.has(f)).map((f) => { try { return fs.readFileSync(path.join(mailDir, f), 'utf8'); } catch (e) { return ''; } }).filter((x) => x.includes(track));
const F = ctl('f03-form', 'G3-6 quick', JSON.stringify([{ key: 'nm', type: 'text', name: 'Your name' }]));
const FID = F.form_id;
const P = ctl('page', FID);
const last = () => { const e = ctl('f14-entries', FID); return e.length ? e[e.length - 1] : null; };
const reasons = (id) => ((ctl('f14-log', id) || []).filter((r) => r.action === 'spam').pop() || {}).meta || '';

(async () => {
  const browser = await W.launch();
  try {
    /* 1. A person who sends within the minimum time: the page waits, the entry is a normal one. */
    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      // The page's own clock: when the session answered and when the answer was posted (fetch, as the page sends it).
      await p.addInitScript(() => {
        const f = window.fetch; window.__efb = {};
        window.fetch = function (u, o) {
          const url = String(u && u.url ? u.url : u);
          if (/message\/add/.test(url) && !window.__efb.add) window.__efb.add = Date.now();
          const sent = Date.now();
          const r = f.apply(this, arguments);
          // QA r14 V1: the page counts the wait from when the server issued it: when the request left + elapsed_ms.
          if (/session\/prepare/.test(url)) r.then((res) => { if (!window.__efb.prep) { window.__efb.prep = Date.now(); res.clone().json().then((j) => { window.__efb.waitMs = j.wait_ms; window.__efb.from = typeof j.elapsed_ms === 'number' ? Math.min(window.__efb.prep, sent + j.elapsed_ms) : window.__efb.prep; }, () => {}); } }, () => {});
          return r;
        };
      });
      const at = {};
      const before = ctl('f14-entries', FID).length;
      await p.goto(P.url, { waitUntil: 'domcontentloaded' });
      await p.waitForSelector(`[id="${F.ids.nm}_"]`);
      await p.focus(`[id="${F.ids.nm}_"]`);
      await p.fill(`[id="${F.ids.nm}_"]`, loc === 'en_US' ? 'Quick Visitor' : 'بازدیدکننده');
      for (let i = 0; i < 40 && !at.prep; i++) { await p.waitForTimeout(50); at.prep = await p.evaluate(() => window.__efb.prep); }
      // QA r11: the server's own milliseconds left (wait_ms; t0 is a whole second, so 2-3 s for a 3 s minimum).
      for (let i = 0; i < 20 && typeof at.need !== 'number'; i++) { at.need = await p.evaluate(() => window.__efb.waitMs); if (typeof at.need !== 'number') await p.waitForTimeout(25); }
      if (typeof at.need !== 'number') at.need = 3000;
      at.from = (await p.evaluate(() => window.__efb.from)) || at.prep;
      await p.click('#btn_send_efb');
      await p.waitForTimeout(900);
      await shot(p, `g3-6-wait-${loc}-${w}.png`);
      at.add = await p.evaluate(() => window.__efb.add);
      // From when the server issued the wait (QA r14 V1); 2 ms for the two clock readings.
      t(`${loc}: nothing is sent before the minimum time`, !at.add || at.add - at.from >= at.need - 2, { gap: at.add ? at.add - at.from : null, need: at.need });
      for (let i = 0; i < 80 && ctl('f14-entries', FID).length === before; i++) await p.waitForTimeout(150);
      at.add = await p.evaluate(() => window.__efb.add).catch(() => at.add);
      const e = last();
      t(`${loc}: the answer is sent after the wait (not before the server's minimum: wait_ms of the session's answer, at most 3 s)`, at.add && at.add - at.from >= at.need - 2 && at.need > 1000 && at.need <= 3000, { gap: at.add ? at.add - at.from : null, need: at.need });
      t(`${loc}: the entry is stored as a normal one, not spam`, e && Number(e.entry_status) === 0 && reasons(e.msg_id) === '', e && { st: e.entry_status, why: reasons(e.msg_id) });
      await p.waitForTimeout(800);
      const ov = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      t(`${loc}: no sideways scroll`, ov <= 0, ov);
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }

    /* 2-4. Entries held as spam: one only too fast (possible spam), one with a filled trap field (spam). */
    const rows = JSON.stringify([{ id_: F.ids.nm, name: 'Your name', type: 'text', value: 'Held Visitor', amount: 2 }]);
    const heldE = ctl('f14-seed', FID, rows, 'entry_status=1');
    const trapE = ctl('f14-seed', FID, rows, 'entry_status=1');
    const held = heldE.msg_id, trap = trapE.msg_id;
    php(`\\Emsfb\\Spam::record(${held}, array('too_fast')); \\Emsfb\\Spam::record(${trap}, array('honeypot','too_fast')); echo 1;`);
    // Answers held before this test (other tests' quick sends) count as seen: only this test's entries are new.
    php(`global $wpdb; $top = (int) $wpdb->get_var("SELECT MAX(msg_id) FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id < ${held}"); foreach (get_users(array('role'=>'administrator','fields'=>'ID')) as $u) { update_user_meta($u, 'emsfb_spam_held_seen', $top); } echo 1;`);

    for (const [loc, w] of [['en_US', 1280], ['fa_IR', 375], ['ar', 375]]) {
      ctl('locale', loc);
      const ctx = await browser.newContext({ viewport: { width: w, height: 900 } });
      const p = await ctx.newPage();
      const errs = []; p.on('pageerror', (e) => errs.push(String(e)));
      const A = W.admin();
      await p.goto(W.url() + '/wp-login.php');
      await W.submitLogin(p, A.user, A.pass);
      await p.goto(W.url() + '/wp-admin/index.php');
      const n = await p.evaluate(() => { const el = document.querySelector('[data-efb-notice="spam_held"]'); if (!el) return null; const a = el.querySelector('a[href*="show-messages"]'); return { text: el.innerText.replace(/\s+/g, ' ').trim(), href: a ? a.getAttribute('href') : '' }; });
      t(`${loc}: the dashboard tells the owner about the held answer`, !!n, n);
      if (loc === 'en_US') t(`${loc}: "1 answer was held as possible spam" (only the too-fast one)`, n && /\b1 answer was held as possible spam/.test(n.text), n && n.text);
      t(`${loc}: Review opens the form's Spam tab`, n && n.href.indexOf('id=' + FID) !== -1 && /efbq=/.test(n.href), n && n.href);
      await shot(p, `g3-6-notice-${loc}-${w}.png`);
      if (n && n.href) {
        await p.goto(new URL(n.href, W.url() + '/wp-admin/').toString());
        await p.waitForSelector('.efb-ent-badge', { timeout: 20000 }).catch(() => {});
        const b = await p.evaluate(([h, s]) => {
          const row = (id) => { const c = document.querySelector(`[data-id="${id}"], [data-msg-id="${id}"], tr[data-msgid="${id}"]`); return c ? (c.closest('tr') || c) : null; };
          // QA r7 B2: what the owner sees, not the text: the badge's computed colour on its computed background.
          const lum = (c) => { const v = (c.match(/[\d.]+/g) || [0, 0, 0]).slice(0, 3).map((n) => { n /= 255; return n <= 0.03928 ? n / 12.92 : Math.pow((n + 0.055) / 1.055, 2.4); }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
          const ratio = (x) => { const s = getComputedStyle(x); let e = x, bg = s.backgroundColor; while (e && /rgba\(.*, 0\)|transparent/.test(bg)) { e = e.parentElement; bg = e ? getComputedStyle(e).backgroundColor : 'rgb(255,255,255)'; } const a = lum(s.color), b = lum(bg); return Math.round(((Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)) * 100) / 100; };
          const bad = (id) => { const r = row(id); const x = r && r.querySelector('.efb-ent-badge'); return x ? { t: x.textContent.trim(), cls: x.className, cr: ratio(x), fg: getComputedStyle(x).color, bg: getComputedStyle(x).backgroundColor } : null; };
          return { held: bad(h), trap: bad(s), overflow: document.documentElement.scrollWidth - innerWidth };
        }, [held, trap]);
        if (loc === 'en_US') t(`${loc}: the too-fast entry reads "Possible spam", the trap one "Spam"`, b.held && b.held.t === 'Possible spam' && b.trap && b.trap.t === 'Spam', b);
        else t(`${loc}: the too-fast entry has the possible-spam badge`, b.held && /efb-ent-badge-possible/.test(b.held.cls) && b.trap && !/possible/.test(b.trap.cls), b);
        t(`${loc}: the "Possible spam" badge is readable (computed contrast >= 4.5:1)`, b.held && b.held.cr >= 4.5, b.held);
        t(`${loc}: the "Spam" badge is readable (computed contrast >= 4.5:1)`, b.trap && b.trap.cr >= 4.5, b.trap);
        await shot(p, `g3-6-list-${loc}-${w}.png`);
      }
      t(`${loc}: no page errors`, errs.length === 0, errs);
      await ctx.close();
    }

    const unspam = (id) => php(`wp_set_current_user(1); if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php'; echo wp_json_encode(\\Emsfb\\Entries::apply_op(${FID}, 'unspam', array(${id})));`);
    let seen = new Set(files());
    unspam(trap);
    const gotTrap = newMails(seen, trapE.track);
    t('"Not spam" on a trap-field entry sends nothing (as before)', gotTrap.length === 0, gotTrap.map((x) => x.slice(0, 120)));
    seen = new Set(files());
    unspam(held);
    const got = newMails(seen, heldE.track);
    const jobs = php(`global $wpdb; echo wp_json_encode($wpdb->get_results($wpdb->prepare("SELECT dest, state FROM {$wpdb->prefix}emsfb_notify_q WHERE track = %s", ${JSON.stringify(heldE.track)})));`);
    t('"Not spam" on a possible-spam entry sends the normal notification to the owner', got.some((x) => /owner@example\.test/.test(x)), { mails: got.map((x) => x.slice(0, 120)), jobs });
    const es = ctl('f14-entries', FID);
    const st = (id) => { const e = es.find((x) => Number(x.msg_id) === Number(id)); return e ? Number(e.entry_status) : null; };
    t('both are normal entries now, nothing deleted', st(held) === 0 && st(trap) === 0, { held: st(held), trap: st(trap) });
    const notice = php(`wp_set_current_user(1); if (!class_exists('\\\\Emsfb\\\\Entries')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/admin/class-Emsfb-entries.php'; ob_start(); if (method_exists('\\\\Emsfb\\\\Spam_Notice','render_held')) \\Emsfb\\Spam_Notice::render_held(); echo trim(ob_get_clean()) === '' ? 'none' : 'shown';`);
    t('the notice is gone once nothing is held', notice === 'none', notice);
  } finally {
    await browser.close();
    stopMail();
    ctl('nq-unpark');
    ctl('locale', 'en_US');
    ctl('f12-setting', KEYS.map((k) => k + '=' + (was[k] === null || was[k] === undefined ? 'del' : encodeURIComponent(was[k]))).join('&'));
    W.siteState(WAS);
  }
  done();
})().catch((e) => { console.log('[FAIL] crashed: ' + (e && e.stack || e)); failed++; done(); });
