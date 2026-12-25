/**
 * Phase 2, batch P2-FIX-W1: the fixes of the independent review of the wave-1 code (findings R6–R26 of
 * review-wave1-access-small; BUGS-FOUND "P2 review"). On the real site, in Chromium.
 *
 *  fxw-sec05  R23 / R24 (SEC-05 after a change of the site's security keys): a public page view keeps the Pro plan,
 *             the Dashboard and the plugin's screens say which keys cannot be read (en 1280, fa_IR 375, ar 375), a
 *             settings write meanwhile keeps the stored secrets (the old keys back → they read again), and "Remove
 *             the unreadable CAPTCHA keys" clears only those.
 *  fxw-r25    R25: a read-only field a logic rule filled and then no longer fills: the submit is accepted.
 *  fxw-acc    R7 (?efb_pay= no longer skips the lock), R8 / R10 (kiosk restart: a new timer and a new age check),
 *             R9 (a short redirect delay still gives 10 s with reduced motion), R13 (no "next opening" after the
 *             final close), R6 (a timed form sent without its start: "reload the page"), R20 (the access list's
 *             "How dates are written in the list") — the screens at fa_IR 375, ar 375 and en 1280.
 *  fxw-l10n   L10N-1 / decision 23: the phrases saved before the update are kept, and Settings › Localization offers
 *             "Restore the phrases saved before the update" (confirm, then the saved phrases are back).
 *
 * Wired in tests/e2e-wp/run.js. Site control: tests/e2e-wp/ctl-fxw1.php.
 */
'use strict';

const path = require('path');

const SIZES = [['en_US', 1280, 'en-1280'], ['fa_IR', 375, 'fa_IR-375'], ['ar', 375, 'ar-375']];

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, openNewForm, addTile } = S;
  const fx = (...a) => {
    const out = wp('eval-file', path.join(__dirname, 'ctl-fxw1.php'), ...a).trim().split('\n');
    return JSON.parse(out[out.length - 1]);
  };
  const sec = (...a) => {
    const out = wp('eval-file', path.join(__dirname, 'ctl-sec05.php'), ...a).trim().split('\n');
    return JSON.parse(out[out.length - 1]);
  };

  async function notice(adminPage, loc, w, tag) {
    ctl('locale', loc === 'en_US' ? '' : loc);
    const a = await adminPage({ viewport: { width: w, height: w < 600 ? 812 : 900 }, locale: loc.replace('_', '-') }, 'fxw-sec05-' + tag);
    await a.goto(CFG.base + '/wp-admin/index.php', { waitUntil: 'load' });
    const n = await a.$('#efb-secrets-unreadable');
    const d = n ? await n.evaluate((e) => {
      const r = e.getBoundingClientRect();
      // QA r6 G4-7: the confirmation's buttons stay hidden until "Remove the unreadable CAPTCHA keys" is pressed.
      const btns = Array.from(e.querySelectorAll('.button')).filter((b) => !b.closest('[hidden]')).map((b) => { const q = b.getBoundingClientRect(); return { h: q.height, l: q.left, r: q.right }; });
      return { text: e.innerText, role: e.getAttribute('role'), fits: r.left >= 0 && r.right <= innerWidth + 1, scroll: document.documentElement.scrollWidth <= innerWidth + 1, btns, dir: getComputedStyle(e).direction };
    }) : null;
    if (n) { await n.scrollIntoViewIfNeeded(); await sleep(200); }
    await a.screenshot({ path: SHOT('fxw-sec05-' + tag) });
    return { a, d };
  }

  scenario('fxw-sec05', 'R23 / R24: SEC-05 after a change of the security keys — plan kept, notice, secrets never wiped', async ({ context, adminPage }) => {
    fx('mu');
    sec('backup');
    const plan = String(ctl('state').emsfb_pro);
    try {
      fx('sec05-seed');
      let st = fx('sec05-state');
      R.check('fxw-sec05: set-up — Pro (1), the reCAPTCHA secret and the activation code stored encrypted and readable', String(st.emsfb_pro) === '1' && st.secret_sealed && st.secret_reads && st.code_sealed && st.code_reads, st);
      fx('salt', 'moved-host');
      const FP = fx('form', 'SEC05 page e2e', JSON.stringify([{ key: 'email', type: 'email', name: 'Email' }]));
      const g = await (await context({}, 'fxw-sec05-guest')).newPage();
      await g.goto(ctl('page', String(FP.form_id)).url, { waitUntil: 'load' });
      await g.close();
      st = fx('sec05-state');
      R.check('fxw-sec05: R23 after the keys changed, a public page view keeps the plan (emsfb_pro 1, not deleted)', String(st.emsfb_pro) === '1', st);
      R.check('fxw-sec05: R23 the stored code is kept, encrypted (unreadable, flagged)', st.code_sealed && !st.code_reads && st.flags.includes('emsfb_pro_activeCode'), st);
      fx('sec05-touch');
      st = fx('sec05-state');
      R.check('fxw-sec05: R24 a settings write meanwhile keeps the reCAPTCHA secret\'s ciphertext (not \'\')', st.secret_sealed && !st.secret_empty, st);
      let r = await notice(adminPage, 'en_US', 1280, 'en-1280');
      R.check('fxw-sec05: the Dashboard shows the notice: what cannot be read, the soft check meanwhile, the plan kept, the fix', !!r.d && /security keys/i.test(r.d.text) && /reCAPTCHA secret key/.test(r.d.text) && /activation code/.test(r.d.text) && /hidden field/.test(r.d.text) && /plan is kept/.test(r.d.text) && r.d.role === 'alert', r.d);
      await r.a.context().close();
      for (const [loc, tag] of [['fa_IR', 'fa-375'], ['ar', 'ar-375']]) {
        r = await notice(adminPage, loc, 375, tag);
        R.check(`fxw-sec05: ${loc} 375 px — the notice fits, no sideways scroll, right to left, 44 px buttons`, !!r.d && r.d.fits && r.d.scroll && r.d.dir === 'rtl' && r.d.btns.length >= 2 && r.d.btns.every((b) => b.h >= 44 && b.l >= 0 && b.r <= 376), r.d);
        await r.a.context().close();
      }
      ctl('locale', '');
      fx('salt', 'off');
      st = fx('sec05-state');
      R.check('fxw-sec05: R24 with the old keys back, the secret and the code read as they were; nothing is flagged', st.secret_reads && st.code_reads && st.flags.length === 0, st);
      // The admin's explicit choice.
      fx('salt', 'moved-host');
      fx('sec05-state');
      const a = await adminPage({}, 'fxw-sec05-forget');
      await a.goto(CFG.base + '/wp-admin/index.php', { waitUntil: 'load' });
      // QA r6 G4-7: the button first opens a confirmation that lists the keys; nothing is removed before "Remove these keys".
      await a.click('#efb-secrets-forget-open');
      await a.waitForSelector('#efb-secrets-confirm:not([hidden])', { timeout: 5000 });
      const cf = await a.$eval('#efb-secrets-confirm', (e) => ({ text: e.innerText, focus: document.activeElement && document.activeElement.id }));
      R.check('fxw-sec05: the confirmation lists the reCAPTCHA secret key, says the forms keep working, and takes the focus; nothing removed yet', /reCAPTCHA secret key/.test(cf.text) && /keep working/.test(cf.text) && cf.focus === 'efb-secrets-confirm-h' && !fx('sec05-state').secret_empty, cf);
      await Promise.all([a.waitForNavigation({ waitUntil: 'load' }), a.click('#efb-secrets-confirm button[type="submit"]')]);
      const ok = await a.$eval('.notice-success.efb', (e) => e.innerText).catch(() => '');
      await a.screenshot({ path: SHOT('fxw-sec05-forgot-en-1280') });
      st = fx('sec05-state');
      R.check('fxw-sec05: "Remove the unreadable CAPTCHA keys": the secret is cleared, the activation code kept, a success notice', st.secret_empty && st.code_sealed && /removed/.test(ok) && String(st.emsfb_pro) === '1', { st, ok });
      await a.context().close();
    } finally {
      fx('salt', 'off');
      ctl('locale', '');
      sec('restore');
      if (plan) ctl('plan', plan);
      fx('sec05-state');
    }
  });

  /* ------------------------------------------------------------------ fxw-acc */
  const enc = (s) => encodeURIComponent(s);
  const byId = (id) => `[id="${id}"]`;
  const A = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-acl.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  const view = (w) => ({ viewport: { width: w, height: w < 600 ? 812 : 900 } });
  function form(name, kv) {
    const F = ctl('f11-form', name, kv || '', '1');
    F.url = ctl('page', String(F.form_id)).url;
    return F;
  }
  async function open(context, url, label, opts) {
    const p = await (await context(opts || {}, label)).newPage();
    await p.goto(url, { waitUntil: 'load' });
    return p;
  }
  /** Right to left (or not), no sideways scroll, the element inside the screen. */
  async function layout(p, sel) {
    return p.evaluate((s) => {
      const e = document.querySelector(s);
      if (!e) return null;
      const r = e.getBoundingClientRect();
      return { text: e.innerText.replace(/\s+/g, ' ').trim(), dir: getComputedStyle(e).direction, scroll: document.documentElement.scrollWidth <= innerWidth + 1, fits: r.left >= -1 && r.right <= innerWidth + 1 };
    }, sel);
  }
  async function shot(p, sel, name) {
    await p.$eval(sel, (e) => e.scrollIntoView({ block: 'center' })).catch(() => null);
    await sleep(300);
    await p.screenshot({ path: SHOT(name) });
  }
  const okLayout = (d, loc) => !!d && d.scroll && d.fits && (loc === 'en_US' ? d.dir === 'ltr' : d.dir === 'rtl');
  async function pressUnlock(p, button) {
    let got;
    const done = new Promise((ok) => { got = ok; });
    await p.route('**/forms/access/unlock*', async (route) => {
      const r = await route.fetch();
      let j = {};
      try { j = JSON.parse(await r.text()); } catch (e) { j = {}; }
      got(j);
      await route.fulfill({ response: r });
    });
    await p.click(button);
    const res = await Promise.race([done, sleep(20000).then(() => ({ timeout: true }))]);
    await p.unroute('**/forms/access/unlock*');
    await p.waitForLoadState('load');
    await sleep(1200);
    return res;
  }
  async function send(p, F, email) {
    await p.fill(byId(F.email + '_'), email);
    const w = p.waitForResponse((x) => /forms\/message\/add/.test(x.url()), { timeout: 30000 }).catch(() => null);
    await p.click('#btn_send_efb');
    const r = await w;
    let j = null;
    try { j = r ? await r.json() : null; } catch (e) { j = null; }
    return (j && (j.data || j)) || {};
  }

  scenario('fxw-acc', 'R7 / R13 / R6 / R8 / R10 / R9 / R20: the lock on a payment return, the final close, a timed form without its start, the kiosk restart, the reduced-motion redirect, the list\'s date order', async ({ context, adminPage }) => {
    ctl('f11-mu');
    if (String(ctl('state').emsfb_pro) !== '3') ctl('plan', 3);
    try {
      /* R7: ?efb_pay=1 on a password-locked form → the lock screen. */
      const P = form('FXW R7 locked', 'acc_lock=password&acc_pw=open-r7&acc_scope=view_fill');
      const payUrl = P.url + (P.url.indexOf('?') === -1 ? '?' : '&') + 'efb_pay=1';
      /* R13: weekly hours (every day the one minute that was ten minutes ago) and the final close in half an hour, before the
         next opening at any time of the day. */
      const [close, hours] = wp('eval', 'echo wp_date("Y-m-d\\TH:i", time() + 1800) . " " . wp_date("H:i", time() - 600) . "-" . wp_date("H:i", time() - 540);').trim().split(' ');
      const W = form('FXW R13 hours', 'sched_weekly=' + enc('0123456@' + hours) + '&sched_weekly_msg=&sched_close=' + enc(close));
      /* R6: a timed form, its start cookie removed before the submit. */
      const T = form('FXW R6 timed', 'time_limit=5&time_mode=block');
      for (const [loc, w, tag] of SIZES) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        const a = await open(context, payUrl, 'fxw-r7-' + tag, view(w));
        await a.waitForSelector('.efb-acc-card', { timeout: 20000 });
        const d = await layout(a, '.efb-acc-card');
        const formShown = await a.$(byId(P.email + '_')) !== null;
        R.check(`fxw-acc: R7 ${loc} ${w}: ?efb_pay=1 on a password-locked form shows the lock screen, not the form`, okLayout(d, loc) && !formShown, { d, formShown });
        await shot(a, '.efb-acc-card', 'fxw-r7-lock-' + tag);
        await a.context().close();

        const b = await open(context, W.url, 'fxw-r13-' + tag, view(w));
        await b.waitForSelector('[data-efb-gate="hours"]', { timeout: 15000 });
        const g = await b.evaluate(() => { const n = document.querySelector('[data-efb-gate="hours"]'); return { text: n.textContent.trim(), next: n.dataset.efbGateNext || '' }; });
        const gl = await layout(b, '[data-efb-gate="hours"]');
        R.check(`fxw-acc: R13 ${loc} ${w}: the next weekly opening is after the final close → "This form is closed right now." (no "opens again")`, /closed right now/.test(g.text) && !/opens again/.test(g.text) && !g.next && okLayout(gl, loc), { g, gl, close });
        await shot(b, '[data-efb-gate="hours"]', 'fxw-r13-closed-' + tag);
        await b.context().close();

        const c = await open(context, T.url, 'fxw-r6-' + tag, view(w));
        await c.waitForSelector('#efb-timer-' + T.form_id, { timeout: 20000 });
        const jar = await c.context().cookies();
        R.check(`fxw-acc: R6 ${loc}: set-up — the timer started (efb_tl cookie)`, jar.some((k) => k.name === 'efb_tl_' + T.form_id), jar.map((k) => k.name));
        await c.context().clearCookies();
        await c.context().addCookies(jar.filter((k) => k.name !== 'efb_tl_' + T.form_id));
        c.efbFailOnPurpose = /forms\/message\/add/;
        const r = await send(c, T, 'r6.' + tag + '@example.test');
        await sleep(1500);
        const seen = await c.evaluate(() => document.body.innerText);
        // Review 2 S25 (f627e44e): the start travels as a signed token kept by the page, and a missing start never
        // refuses the answers (an older or cached page is stored with the note "Start time unknown" for the owner).
        R.check(`fxw-acc: R6 ${loc} ${w}: a timed form sent after its start cookie is gone is still stored (the page's start token, review 2 S25), no "reload" refusal`, r.success === true && !/reload the page to start it again/.test(JSON.stringify(r)) && !/reload the page to start it again/.test(seen), { r, seen: seen.slice(0, 300) });
        await c.screenshot({ path: SHOT('fxw-r6-time-none-' + tag) });
        await c.context().close();
      }
      ctl('locale', '');

      /* R8 / R10: kiosk, age check and time limit; after the idle restart the next person gets the age check and a new timer. */
      const K = form('FXW R8 kiosk', 'kiosk_on=1&kiosk_idle=1&time_limit=1&time_mode=submit&age_min=18&age_mode=confirm');
      const k = await open(context, K.url, 'fxw-r8');
      await k.waitForSelector('.efb-acc-card', { timeout: 20000 });
      const u1 = await pressUnlock(k, '.efb-acc-btn[value="yes"]');
      await k.waitForSelector('#efb-timer-' + K.form_id, { timeout: 20000 });
      R.check('fxw-acc: R8 set-up — the age check passed, the form and its timer shown', u1.ok === true || !!(await k.$(byId(K.email + '_'))), u1);
      await k.fill(byId(K.email + '_'), 'first.person@example.test');
      // The first person walks away: 1 s idle + 15 s warning → restart.
      await k.waitForSelector('.efb-kiosk-idle', { timeout: 10000 });
      await k.waitForSelector('.efb-acc-card', { timeout: 30000 });
      await sleep(800);
      const age = await k.evaluate((fid) => ({ card: !!document.querySelector('.efb-acc-card .efb-acc-btn[value="yes"]'), form: !!document.querySelector('#body_efb_' + fid + ':not(.d-none)') && !document.getElementById('efb-acc-' + fid) }), K.form_id);
      R.check('fxw-acc: R10 after the kiosk idle restart the next person is asked the age question again', age.card, age);
      await pressUnlock(k, '.efb-acc-btn[value="yes"]');
      await k.waitForSelector('#efb-timer-' + K.form_id, { timeout: 20000 });
      await sleep(600);
      const tv = await k.evaluate((fid) => document.querySelector('#efb-timer-' + fid + ' .efb-timer-v').textContent, K.form_id);
      const secs = (() => { const m = /^(\d+):(\d\d)$/.exec(tv); return m ? Number(m[1]) * 60 + Number(m[2]) : -1; })();
      R.check('fxw-acc: R8 the next person\'s timer starts afresh (about 1:00, not the ~0:40 left of the first person)', secs >= 50, { tv, secs });
      const val = await k.evaluate((id) => document.getElementById(id + '_').value, K.email);
      R.check('fxw-acc: R8 the form is empty for the next person', val === '', val);
      await k.context().close();

      /* R9: reduced motion, rdrct_delay=2 → the countdown says 10 seconds and waits them. */
      const target = CFG.base + '/?efb_e2e_after=r9';
      const D = form('FXW R9 redirect', 'thank_you=rdrct&rePage=' + enc(target) + '&rdrct_delay=2');
      const m = await open(context, D.url, 'fxw-r9', { reducedMotion: 'reduce' });
      await m.waitForSelector(byId(D.email + '_'), { timeout: 20000 });
      await sleep(800);
      await send(m, D, 'r9@example.test');
      await m.waitForSelector('.efb-rd-count', { timeout: 15000 });
      const c1 = await m.evaluate(() => document.querySelector('.efb-rd-count').textContent);
      R.check('fxw-acc: R9 with reduced motion a 2 s delay becomes 10 s, and the countdown says so', /in (10|9) seconds/.test(c1), c1);
      await shot(m, '#efb-final-step', 'fxw-r9-countdown-en-1280');
      await sleep(3500);
      R.check('fxw-acc: R9 no redirect after 3.5 s', !/efb_e2e_after=r9/.test(m.url()) && /in [4-7] seconds/.test(await m.evaluate(() => document.querySelector('.efb-rd-count').textContent)), m.url());
      await m.waitForURL(/efb_e2e_after=r9/, { timeout: 12000 }).catch(() => null);
      R.check('fxw-acc: R9 after the 10 s the visitor is on the next page', /efb_e2e_after=r9/.test(m.url()), m.url());
      await m.context().close();

      /* R20: the access list's step 3 "How dates are written in the list" (en 1280, fa_IR 375, ar 375). */
      A('mu');
      let on = A('on');
      if (!on.acl) on = A('on');
      R.check('fxw-acc: R20 set-up — the Access List add-on is on', !!on.acl, on);
      for (const [loc, w, tag] of SIZES) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        const ad = await adminPage(Object.assign(view(w), { locale: loc.replace('_', '-') }), 'fxw-r20-' + tag);
        await openNewForm(ad);
        await addTile(ad, 'email');
        const saved = ad.waitForResponse((x) => /admin-ajax\.php/.test(x.url()) && /add_form_Emsfb|update_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null);
        await ad.evaluate(() => saveFormEfb(1));
        await saved; await sleep(1200);
        if (await ad.$('#settingModalEfb.show')) { await ad.click('#settingModalEfb-close'); await ad.waitForFunction(() => !document.querySelector('#settingModalEfb.show'), null, { timeout: 8000 }).catch(() => {}); await sleep(500); }
        await ad.evaluate(() => show_setting_window_efb('formSet'));
        await sleep(900);
        await ad.evaluate(() => document.getElementById('access_collapse').click());
        await sleep(600);
        await ad.selectOption('#accLockSel', 'acl');
        await ad.waitForSelector('#efbAccPanel .efb-acl-prog', { timeout: 15000 });
        await ad.fill('#efbAccPanel .efb-acl-paste', 'email,name,born,ends\nr20@example.test,R20,03/02/2001,05/04/2099\n');
        await ad.click('#efbAccPanel .efb-acl-upload');
        await ad.waitForFunction(() => /rows (in use|read)/.test((document.querySelector('#efbAccPanel .efb-acl-msg') || {}).textContent || ''), null, { timeout: 15000 });
        await ad.click('#efbAccPanel .efb-acl-next');
        await ad.waitForFunction(() => /Identity/.test((document.querySelector('.efb-acl-dot[aria-current="step"]') || {}).textContent || ''), null, { timeout: 15000 });
        await ad.check('#efbAccPanel input[value="email_otp"]');
        await sleep(400);
        await ad.click('#efbAccPanel .efb-acl-next');
        await ad.waitForSelector('#efbAccPanel .efb-acl-dord', { timeout: 15000 });
        await ad.selectOption('#efbAccPanel .efb-acl-col[data-col="key"]', 'email');
        await ad.selectOption('#efbAccPanel .efb-acl-col[data-col="exp"]', 'ends');
        const s = await ad.evaluate(() => {
          const sel = document.querySelector('#efbAccPanel .efb-acl-dord');
          const lab = document.querySelector('label[for="' + sel.id + '"]');
          const r = sel.getBoundingClientRect();
          return { label: lab && lab.textContent, opts: [...sel.options].map((o) => o.value + '=' + o.textContent), val: sel.value, help: (document.getElementById(sel.getAttribute('aria-describedby')) || {}).textContent, h: Math.round(r.height), fits: r.left >= -1 && r.right <= innerWidth + 1, scroll: document.documentElement.scrollWidth <= innerWidth + 1, dir: getComputedStyle(sel).direction };
        });
        R.check(`fxw-acc: R20 ${loc} ${w}: step 3 asks "How dates are written in the list" (day first by default / month first), labelled and described`, /How dates are written in the list/.test(s.label || '') && s.opts.join('|') === 'dmy=Day first: 31/12/2026|mdy=Month first: 12/31/2026' && s.val === 'dmy' && /2026-12-31/.test(s.help || '') && s.fits && s.h >= 24 && (loc === 'en_US' ? s.dir === 'ltr' : s.dir === 'rtl'), s);
        if (loc === 'en_US') {
          await ad.selectOption('#efbAccPanel .efb-acl-dord', 'mdy');
          await ad.click('#efbAccPanel .efb-acl-next');
          await ad.waitForFunction(() => /Access/.test((document.querySelector('.efb-acl-dot[aria-current="step"]') || {}).textContent || ''), null, { timeout: 15000 });
          const fid = await ad.evaluate(() => Number(form_ID_emsFormBuilder));
          const cfg = JSON.parse(wp('eval', `echo wp_json_encode(\\Emsfb\\Acl_Store::public_cfg(${fid}));`).trim().split('\n').pop());
          R.check('fxw-acc: R20 "Month first" is saved with the list\'s settings (date_order mdy)', cfg.date_order === 'mdy', cfg);
          await ad.click('#efbAccPanel .efb-acl-back').catch(() => null);
          await ad.waitForSelector('#efbAccPanel .efb-acl-dord', { timeout: 15000 }).catch(() => null);
        }
        await shot(ad, '#efbAccPanel .efb-acl-dord', 'fxw-r20-dates-' + tag);
        await ad.context().close();
      }
    } finally {
      ctl('locale', '');
      // R20's set-up (ctl-acl.php on) stores Pro without an activation code: the plan this scenario set at its start
      // comes back, or the next scenarios meet a site that says Pro but is not (P2 final: f02ex's mobile "unavailable").
      ctl('plan', 3);
    }
  });

  /* ------------------------------------------------------------------ fxw-l10n */
  const L = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-l10n.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  async function l10nTab(a) {
    await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=localization', { waitUntil: 'load' });
    await a.waitForSelector('#nav-text-tab', { timeout: 20000 });
    await a.click('#nav-text-tab');
    await a.waitForSelector('#efbL10nResetAll', { state: 'attached', timeout: 20000 });
    await sleep(600);
  }

  scenario('fxw-l10n', 'L10N-1 / decision 23: the phrases saved before the update are kept and can be restored from Settings › Localization', async ({ adminPage, context }) => {
    L('backup');
    try {
      L('seed', '4.3.1', JSON.stringify({ create: 'Build', no: 'NO' }));
      const g = await (await context({}, 'fxw-l10n-visit')).newPage();
      await g.goto(CFG.base + '/', { waitUntil: 'load' });
      await g.close();
      let st = L('state');
      R.check('fxw-l10n: set-up — the move kept only the change, and the original is in emsfb_l10n_backup', st.mark === '1' && st.text && st.text.create === 'Build' && !('no' in st.text) && st.bk && st.bk.text.no === 'NO', { text: st.text, bk: !!st.bk });
      for (const [loc, w, tag] of SIZES) {
        ctl('locale', loc === 'en_US' ? '' : loc);
        const a = await adminPage(Object.assign(view(w), { locale: loc.replace('_', '-') }), 'fxw-l10n-' + tag);
        await l10nTab(a);
        const d = await a.evaluate(() => {
          const b = document.getElementById('efbL10nRestore');
          if (!b) return null;
          b.scrollIntoView({ block: 'center' });
          const r = b.getBoundingClientRect();
          return { text: b.textContent, h: Math.round(r.height), fits: r.left >= -1 && r.right <= innerWidth + 1, scroll: document.documentElement.scrollWidth <= innerWidth + 1, dir: getComputedStyle(b).direction };
        });
        R.check(`fxw-l10n: ${loc} ${w}: "Restore the phrases saved before the update" is offered (a button, 44 px, inside the screen)`, !!d && /Restore the phrases saved before the update/.test(d.text) && d.h >= 44 && d.fits && (loc === 'en_US' ? d.dir === 'ltr' : d.dir === 'rtl'), d);
        await sleep(300);
        await a.screenshot({ path: SHOT('fxw-l10n-restore-' + tag) });
        if (loc === 'en_US') {
          // The run's page guard accepts the confirm and keeps its text (page.__dialogs).
          await a.click('#efbL10nRestore');
          await a.waitForFunction(() => /are back/.test((document.getElementById('efbL10nDone') || {}).textContent || ''), null, { timeout: 15000 });
          await a.screenshot({ path: SHOT('fxw-l10n-restored-en-1280') });
          await a.waitForLoadState('load');
          await sleep(2000);
          st = L('state');
          const asked = (a.__dialogs || []).join(' | ');
          R.check('fxw-l10n: after the confirm ("Put back every phrase…") the phrases saved before the update are back, the copy kept', /Put back every phrase as it was saved before the update\?/.test(asked) && st.text && st.text.no === 'NO' && st.text.create === 'Build' && Object.keys(st.text).length > 1000 && !!st.bk, { asked, n: st.text && Object.keys(st.text).length, bk: !!st.bk });
        }
        await a.context().close();
      }
    } finally {
      ctl('locale', '');
      L('restore');
    }
  });
};
