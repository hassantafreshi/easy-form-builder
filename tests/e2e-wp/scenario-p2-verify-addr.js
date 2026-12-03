/**
 * Phase 2, batch P2-VERIFY-ADDR, on the real site, in Chromium (docs/feature-gaps/F02-verification-otp.fa.md and
 * F17-localized-name-address.fa.md, the "Phase 2" sections). SMS through the WP SMS stand-in (efb-e2e-f02.php),
 * CAPTCHA services through stand-in scripts (Playwright routes) and the siteverify mock (efb-e2e-f12b.php), the
 * reverse lookup through the Nominatim stand-in (efb-e2e-f17.php): no request leaves the machine.
 *
 *  f02ex  Signed in, no code (P2-3): a subscriber whose account e-mail and phone meta (account_phone_meta) match sees
 *         "Verified with your account" on both fields, no SMS, no e-mail; the entry is stored with verified_via=account
 *         and its time; another address still asks for a code; a guest with the same values gets no shortcut (no
 *         data-skip, a code asked). axe; fa_IR / ar 375, en 1280.
 *  f02vc  The verified column (P2-2): the response viewer's badge with the time in <bdi>, "Verified with the account",
 *         a grey "Not verified" for an old entry; the server CSV's "<name> (verified)" column; axe; fa_IR / ar 375,
 *         en 1280.
 *  f02ui  The admin side of P2-3: the builder switch "Skip the code for signed-in users…" under an e-mail with a code
 *         and a mobile with a code (hidden without a code), saved as otp_skip_account; Settings › Verification's
 *         "User meta field with the mobile number" saved and cleaned; axe; fa_IR / ar 375, en 1280.
 *  f02hs  Human Shield guards verify/send (P2-5): with the add-on on in "soft block", "Send code" carries the human
 *         token (minted for verify/send) and the SMS goes out; the same request without a token is refused, no SMS;
 *         the add-on's settings screen has the switch and the per-IP budget; axe; fa_IR / ar 375, en 1280.
 *  f02cp  CAPTCHA before a code (S3/S6): a reCAPTCHA v2 checkbox on the last step; "Send code" on step 1 opens a copy
 *         of the widget in the code block ("Complete the security check first…", no request, no SMS); solving it
 *         sends the code by itself (the token in verify/send); the answer's pass hides the form's own widget on the
 *         last step ("Security check complete.") and the submit sends the pass in its place: stored, nothing asked
 *         twice. A refused token: no SMS, the copy drawn again. axe on the code block; fa_IR / ar 375, en 1280.
 *
 * Wired in tests/e2e-wp/run.js.
 */
'use strict';

const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, openNewForm, addTile, closePanel } = S;
  const byId = (id) => `[id="${id}"]`;
  const form = (name, fields, row0, steps) => ctl('f03-form', name, JSON.stringify(fields), row0 || '', String(steps || 1));
  const pageOf = (fid) => ctl('page', String(fid)).url;
  const ctlb = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-f12b.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  const del = (...ids) => ids.forEach((f) => { try { ctl('f12-delete-form', String(f.form_id || f)); } catch (e) { /* gone */ } });
  const lastSms = () => { const l = ctl('f02-sms'); const a = Array.isArray(l) ? l : Object.values(l || {}); return a[a.length - 1] || null; };
  const smsCount = () => { const l = ctl('f02-sms'); return (Array.isArray(l) ? l : Object.values(l || {})).length; };
  const AXE = path.join(__dirname, '..', '..', 'node_modules', 'axe-core', 'axe.min.js');
  const AXE_MAIN = path.join('/home/user/easy-form-builder', 'node_modules', 'axe-core', 'axe.min.js');
  const GOOGLE = 'siteKey=e2e-v2-site-placeholder&secretKey=e2e-v2-secret-placeholder&spam_min_time=0&captcha_provider=recaptcha_v2';
  const GOOGLE_DEL = 'siteKey=del&secretKey=del&captcha_provider=del';

  /* A stand-in of Google's script: a "Verify" button per checkbox that hands over a token the mocked siteverify
     answers from (f12b.<base64 JSON answer>.<random>); window.__cbNext.google sets the next answer. */
  const FAKE = `(function(){
    var W = window, n = 0;
    W.__cbRenders = W.__cbRenders || [];
    function tok(a) { var o = { success: true, hostname: '@home', challenge_ts: '@now' }; a = a || {}; for (var k in a) o[k] = a[k];
      return 'f12b.' + btoa(JSON.stringify(o)).split('+').join('-').split('/').join('_').split('=').join('') + '.' + Math.random().toString(36).slice(2) + Date.now(); }
    W.grecaptcha = { ready: function (cb) { cb(); }, reset: function () {}, execute: function () {},
      render: function (el, o) {
        var id = n++; W.__cbRenders.push({ id: id, inline: el.getAttribute('data-efb-inline') || '' });
        var b = document.createElement('button'); b.type = 'button'; b.className = 'efb-fake-cap'; b.style.minHeight = '44px'; b.style.minWidth = '120px';
        b.textContent = 'Verify'; b.onclick = function () { var a = (W.__cbNext || {}).google; if (W.__cbNext) delete W.__cbNext.google; o.callback(tok(a)); b.textContent = 'Verified'; };
        el.appendChild(b); return id; } };
  })();`;
  async function guest(context, url, label, opts, noCaptcha) {
    const ctx = await context(opts || {}, label);
    await ctx.route(/^https:\/\/(www\.google\.com|www\.recaptcha\.net)\/recaptcha\//, (route) => route.fulfill({ status: 200, contentType: 'application/javascript', body: FAKE }));
    const g = await ctx.newPage();
    await g.goto(url, { waitUntil: 'load' });
    await g.waitForSelector('[id^="body_efb_"]', { state: 'attached', timeout: 20000 });
    await g.waitForFunction((n) => (n || window.EFBCaptcha) && window.EFBVerify, !!noCaptcha, { timeout: 20000 });
    await sleep(800);
    return g;
  }
  const block = (g, vid) => g.evaluate((v) => {
    const e = (s) => document.getElementById(v + s);
    const il = e('_vrf') ? e('_vrf').querySelector('.efb-captcha-inline') : null;
    return { state: e('_vrf') ? e('_vrf').getAttribute('data-state') : null, error: e('_vrf-error') && !e('_vrf-error').hidden ? e('_vrf-error').textContent : '',
      inline: !!il, inlineBtn: !!(il && il.querySelector('.efb-fake-cap')), boxOpen: e('_vrf-box') ? !e('_vrf-box').hidden : false };
  }, vid);
  /** Types a number the way a person does; the phone widget's utilities load late, so it waits for "Send code". */
  async function typeNumber(g, vid, num) {
    await g.waitForFunction(() => !!(window.intlTelInputUtils || (window.intlTelInput && window.intlTelInput.utils)), null, { timeout: 15000 }).catch(() => null);
    for (let i = 0; i < 3; i++) {
      await g.fill(byId(vid + '_'), '');
      await g.click(byId(vid + '_'));
      await g.keyboard.type(num);
      await g.press(byId(vid + '_'), 'Tab');
      const ok = await g.waitForFunction((v) => { const b = document.getElementById(v + '_vrf-send'); return b && !b.disabled; }, vid, { timeout: 5000 }).then(() => true).catch(() => false);
      if (ok) break;
    }
    await sleep(300);
  }
  async function axe(g, sel) {
    await g.addScriptTag({ path: require('fs').existsSync(AXE) ? AXE : AXE_MAIN }).catch(() => null);
    return g.evaluate(async (s) => {
      if (!window.axe) return null;
      const r = await axe.run(document.querySelector(s), { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] }, resultTypes: ['violations'] });
      return r.violations.filter((v) => ['serious', 'critical'].includes(v.impact)).map((v) => v.id + ':' + v.nodes.length);
    }, sel);
  }
  const phone = (g) => g.evaluate(() => ({ dir: getComputedStyle(document.body).direction, scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth }));
  const setupF02 = () => {
    if (!['1', '3'].includes(String(ctl('state').emsfb_pro))) ctl('plan', 3);
    ctl('f11-mu'); ctl('f02-mu');
    ctl('set-option', 'efb_e2e_f02_plan', '1');
    ctl('addon-flag', 'AdnSS', '1');
    ctl('f02-wpsms', '1', 'ok');
    ctl('f02-settings', JSON.stringify({ sms: { allowed_countries: ['ir'] } }));
  };
  const teardownF02 = () => { ctl('f02-wpsms', '0'); ctl('addon-flag', 'AdnSS', '0'); ctl('set-option', 'efb_e2e_f02_plan', 'del'); };

  /* ================================================================== f02ex */
  scenario('f02ex', 'F02 phase 2: a signed-in visitor whose account has the e-mail / number needs no code; another value and a guest still do; axe, fa_IR / ar 375, en 1280', async ({ context }) => {
    setupF02();
    ctl('f02-settings', JSON.stringify({ account_phone_meta: 'billing_phone' }));
    const U = ctl('user', 'efb_e2e_vrf', 'subscriber');
    wp('user', 'meta', 'update', String(U.id), 'billing_phone', '+989121234567');
    const made = [];
    const wait = (g, vid, st) => g.waitForFunction((a) => { const e = document.getElementById(a[0] + '_vrf'); return e && e.getAttribute('data-state') === a[1]; }, [vid, st], { timeout: 8000 }).then(() => true).catch(() => false);
    const look = (g, vid) => g.evaluate((v) => {
      const e = (s) => document.getElementById(v + s);
      return { state: e('_vrf').getAttribute('data-state'), skip: e('_vrf').getAttribute('data-skip'), status: e('_vrf-status').textContent, send: !!e('_vrf-send') && !e('_vrf-send').hidden && !e('_vrf-send').disabled };
    }, vid);
    async function member(opts, label, to) {
      const ctx = await context(opts || {}, label);
      const p = await ctx.newPage();
      await p.goto(CFG.base + '/wp-login.php?redirect_to=' + encodeURIComponent(to), { waitUntil: 'domcontentloaded' });
      await p.fill('#user_login', U.login);
      await p.fill('#user_pass', U.password);
      await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click('#wp-submit')]);
      await p.waitForFunction(() => window.EFBVerify, null, { timeout: 20000 });
      return p;
    }
    async function typeIn(g, vid, v) { await g.fill(byId(vid + '_'), ''); await g.click(byId(vid + '_')); await g.keyboard.type(v); await g.press(byId(vid + '_'), 'Tab'); await sleep(1300); }
    try {
      const F = form('F02 account exemption', [
        { key: 'eml', type: 'email', name: 'Email', required: 1, email_confirm_mode: 'otp', otp_skip_account: '1' },
        { key: 'mob', type: 'mobile', name: 'Mobile', required: 1, otp_enabled: '1', otp_skip_account: '1' },
      ]);
      made.push(F);
      ctl('f02-rows', String(F.form_id), 'reset');
      ctl('f02-sms', 'clear');
      const url = pageOf(F.form_id);
      const g = await member({}, 'f02ex-user', url);
      const probes = [];
      g.on('request', (r) => { if (/verify\/send|verify%2Fsend/.test(r.url())) { try { probes.push(JSON.parse(r.postData() || '{}')); } catch (e) { probes.push({}); } } });
      await g.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
      await sleep(600);
      await typeIn(g, F.ids.eml, 'someone.else@example.test');
      let e1 = await look(g, F.ids.eml);
      R.check('f02ex: signed in, another e-mail: no shortcut, "Send code" offered', e1.skip === '1' && e1.state === 'idle' && e1.send, e1);
      await typeIn(g, F.ids.eml, 'EFB_E2E_VRF@example.test');
      await wait(g, F.ids.eml, 'verified');
      e1 = await look(g, F.ids.eml);
      R.check('f02ex: the account e-mail (any case): "Verified with your account", no "Send code", nothing sent', e1.state === 'verified' && /Verified with your account/.test(e1.status) && !e1.send && probes.every((p) => p.exempt_check === 1), { e1, probes: probes.length });
      await typeNumber(g, F.ids.mob, '+989121234567');
      await wait(g, F.ids.mob, 'verified');
      const m1 = await look(g, F.ids.mob);
      R.check('f02ex: the number of the account\'s phone meta: verified with the account, no SMS', m1.state === 'verified' && /Verified with your account/.test(m1.status) && smsCount() === 0, { m1, sms: smsCount() });
      const ax = await axe(g, `#body_efb_${F.form_id}`);
      R.check('f02ex: axe: no serious or critical issue in the form with both fields verified with the account', Array.isArray(ax) && ax.length === 0, ax);
      await g.screenshot({ path: SHOT('f02ex-account-en-1280'), fullPage: true });
      const ra = g.waitForResponse((x) => /forms\/message\/add|forms%2Fmessage%2Fadd/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} ${(await g.isVisible(`#body_efb_${F.form_id} #btn_send_efb`)) ? '#btn_send_efb' : '#next_efb'}`);
      const rr = await ra;
      let a = null; try { a = rr ? await rr.json() : null; } catch (e) { a = null; }
      a = a && (a.data || a);
      await sleep(800);
      const rows = (ctl('entries', String(F.form_id)) || []).slice(-1)[0];
      const cont = rows ? (Array.isArray(rows.content) ? rows.content : Object.values(rows.content || {})) : [];
      const re = cont.find((x) => x && x.id_ === F.ids.eml) || {};
      const rm = cont.find((x) => x && x.id_ === F.ids.mob) || {};
      R.check('f02ex: Send stores the entry; both rows verified_via=account with the time (UTC), set by the server', !!a && a.success === true && re.verified === 'email' && re.verified_via === 'account' && rm.verified === 'sms' && rm.verified_via === 'account' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(re.verified_at || ''), { a: a && a.success, re, rm });
      await g.context().close();

      // A guest with the very same values: no data-skip, no probe, a code is asked.
      const h = await guest(context, url, 'f02ex-guest', {}, true);
      const gp = [];
      h.on('request', (r) => { if (/verify\/send|verify%2Fsend/.test(r.url())) gp.push(r.postData()); });
      await typeIn(h, F.ids.eml, 'efb_e2e_vrf@example.test');
      const ge = await look(h, F.ids.eml);
      R.check('f02ex: a guest with the account e-mail: no shortcut (no data-skip, no probe), "Send code" offered', ge.skip === null && ge.state === 'idle' && ge.send && gp.length === 0, { ge, gp: gp.length });
      // Asked outside the page (no sign-in cookie): the server's answer is never "exempt".
      const forged = await fetch(CFG.base + '/wp-json/Emsfb/v1/verify/send', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ form_id: F.form_id, field_id: F.ids.eml, destination: 'efb_e2e_vrf@example.test', exempt_check: 1 }) }).then((x) => x.json()).catch(() => null);
      R.check('f02ex: a guest who asks the server directly (exempt_check) is not exempt', !forged || forged.exempt !== true, forged);
      await h.context().close();

      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        const p = await member({ viewport: { width: 375, height: 812 }, locale: loc.replace('_', '-') }, 'f02ex-' + loc, url);
        await sleep(600);
        await typeIn(p, F.ids.eml, 'efb_e2e_vrf@example.test');
        await wait(p, F.ids.eml, 'verified');
        const st = await look(p, F.ids.eml);
        const ph = await phone(p);
        const dir = await p.evaluate((v) => getComputedStyle(document.getElementById(v + '_vrf')).direction, F.ids.eml);
        await p.screenshot({ path: SHOT('f02ex-account-' + loc + '-375'), fullPage: true });
        R.check(`f02ex: ${loc} 375 px: verified with the account, right to left, no sideways scroll`, st.state === 'verified' && st.status.length > 5 && dir === 'rtl' && ph.scroll <= 0, { st, dir, ph });
        await p.context().close();
      }
    } finally {
      ctl('locale', '');
      ctl('f02-settings', JSON.stringify({ account_phone_meta: '' }));
      del(...made);
      teardownF02();
    }
  });

  /* ================================================================== f02vc */
  scenario('f02vc', 'F02 phase 2: the verified column: viewer badge with time / account / "Not verified", the CSV column, axe, fa_IR / ar 375, en 1280', async ({ adminPage }) => {
    if (!['1', '3'].includes(String(ctl('state').emsfb_pro))) ctl('plan', 3);
    const made = [];
    try {
      const F = form('F02 verified column', [
        { key: 'mob', type: 'mobile', name: 'Mobile', otp_enabled: '1' },
        { key: 'eml', type: 'email', name: 'Email', email_confirm_mode: 'otp' },
      ]);
      made.push(F);
      const seed = (rows, extra) => ctl('f14-seed', String(F.form_id), JSON.stringify(rows), extra || '');
      const s1 = seed([{ id_: F.ids.mob, name: 'Mobile', type: 'mobile', value: '+989121234567', verified: 'sms', verified_at: '2027-01-15 08:00:00' },
        { id_: F.ids.eml, name: 'Email', type: 'email', value: 'sara@example.test', verified: 'email', verified_via: 'account', verified_at: '2027-01-15 08:01:00' }], 'date=2027-01-15 08:02:00');
      const s2 = seed([{ id_: F.ids.mob, name: 'Mobile', type: 'mobile', value: '+989120000000' }, { id_: F.ids.eml, name: 'Email', type: 'email', value: 'old@example.test' }], 'date=2026-01-01 10:00:00');
      async function openList(admin) {
        await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb', { waitUntil: 'load' });
        await admin.waitForFunction(() => typeof fun_get_messages_by_id === 'function' && window.EfbEntries, null, { timeout: 20000 });
        const btn = await admin.$(`.efb-act-msg[data-id="${F.form_id}"]`);
        if (btn) await btn.click(); else await admin.evaluate((id) => { form_type_emsFormBuilder = 'form'; fun_get_messages_by_id(Number(id)); }, F.form_id);
        await admin.waitForSelector('#efbEnt .efb-ent-table', { timeout: 20000 });
        await sleep(500);
      }
      const badges = (admin) => admin.evaluate(() => Array.from(document.querySelectorAll('#resp_efb .efb-vrf-badge')).map((b) => ({ v: b.dataset.verified, via: b.dataset.via || '', text: b.textContent.trim(), bdi: !!b.querySelector('bdi'), title: b.getAttribute('title') || '' })));
      async function view(admin, id) {
        await admin.click(`#btn-m-${id}`);
        await admin.waitForFunction(() => document.querySelectorAll('#resp_efb .efb-msg-field-row').length >= 2, null, { timeout: 20000 });
        await sleep(400);
      }
      const admin = await adminPage();
      await openList(admin);
      await view(admin, s1.msg_id);
      let b = await badges(admin);
      const sms = b.find((x) => x.v === 'sms') || {};
      const acc = b.find((x) => x.v === 'email') || {};
      R.check('f02vc: viewer: "Verified by SMS" with the time in <bdi>, the UTC time in its title', /Verified by SMS/.test(sms.text) && sms.bdi && sms.title === '2027-01-15 08:00:00 UTC', sms);
      R.check('f02vc: viewer: "Verified with the account" for an account entry', acc.via === 'account' && /Verified with the account/.test(acc.text) && acc.bdi, acc);
      const ax = await axe(admin, '#resp_efb');
      R.check('f02vc: axe: no serious or critical issue in the response viewer with the badges', Array.isArray(ax) && ax.length === 0, ax);
      await admin.screenshot({ path: SHOT('f02vc-viewer-en-1280') });
      await admin.keyboard.press('Escape');
      await openList(admin);
      await view(admin, s2.msg_id);
      b = await badges(admin);
      R.check('f02vc: viewer: an old entry of a code field: a grey "Not verified" on both', b.length === 2 && b.every((x) => x.v === 'none' && /Not verified/.test(x.text)), b);
      await admin.keyboard.press('Escape');
      await openList(admin);
      await admin.click('#efbEnt [data-ent="export"]');
      await admin.waitForSelector('#efbEntDlg #efbXGo', { timeout: 8000 });
      const dl = admin.waitForEvent('download', { timeout: 30000 });
      await admin.click('#efbXGo');
      const d = await dl;
      const file = SHOT('f02vc-' + d.suggestedFilename()).replace(/\.png$/, '');
      await d.saveAs(file);
      const lines = require('fs').readFileSync(file, 'utf8').replace(/^\uFEFF/, '').split('\r\n');
      const head = lines[0].split(',');
      const iM = head.indexOf('Mobile (verified)');
      const iE = head.indexOf('Email (verified)');
      const row = (needle) => (lines.find((l) => l.indexOf(needle) !== -1) || '').split(',');
      R.check('f02vc: CSV: "Mobile (verified)" after "Mobile", "Email (verified)" after "Email"', iM === head.indexOf('Mobile') + 1 && iE === head.indexOf('Email') + 1, head);
      R.check('f02vc: CSV: "Yes (2027-01-15 08:00 UTC)" for the verified entry, "No" for the old one', row('sara@example.test')[iM] === 'Yes (2027-01-15 08:00 UTC)' && row('old@example.test')[iM] === 'No' && row('old@example.test')[iE] === 'No', { a: row('sara@example.test'), b: row('old@example.test') });
      await admin.context().close();
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        const p = await adminPage({ viewport: { width: 375, height: 812 }, locale: loc.replace('_', '-') }, 'f02vc-' + loc);
        await openList(p);
        await view(p, s1.msg_id);
        const bb = await badges(p);
        const lay = await p.evaluate(() => { const b = document.querySelector('#resp_efb .efb-vrf-badge'); const r = b && b.getBoundingClientRect(); return { dir: getComputedStyle(document.getElementById('resp_efb')).direction, fits: !!r && r.left >= -1 && r.right <= innerWidth + 1 }; });
        await p.screenshot({ path: SHOT('f02vc-viewer-' + loc + '-375') });
        R.check(`f02vc: ${loc} 375 px: the badges with their time, right to left, inside the screen`, bb.length === 2 && bb.every((x) => x.bdi) && lay.dir === 'rtl' && lay.fits, { bb, lay });
        await p.context().close();
      }
    } finally {
      ctl('locale', '');
      del(...made);
    }
  });

  /* ================================================================== f02ui */
  scenario('f02ui', 'F02 phase 2: the builder switch otp_skip_account and the settings field account_phone_meta; axe, fa_IR / ar 375, en 1280', async ({ adminPage }) => {
    setupF02();
    try {
      const shots = async (loc, vp) => {
        ctl('locale', loc === 'en' ? '' : loc);
        const admin = await adminPage(vp ? { viewport: vp, locale: loc.replace('_', '-') } : {}, 'f02ui-' + loc);
        await openNewForm(admin);
        const e = await addTile(admin, 'email');
        await admin.click(`#dropZoneEFB [data-id="${e.dataId}"] label, #dropZoneEFB [data-id="${e.dataId}"]`, { position: { x: 20, y: 10 } });
        await admin.waitForSelector('#vrfEmailModeEl', { timeout: 10000 });
        const hidden0 = await admin.evaluate(() => { const b = document.getElementById('vrfSkipEl'); return !b || b.closest('[data-vrf-show]').offsetParent === null; });
        await admin.selectOption('#vrfEmailModeEl', 'otp');
        await sleep(400);
        const sw = await admin.evaluate(() => { const b = document.getElementById('vrfSkipEl'); if (!b) return null; const r = b.getBoundingClientRect(); return { shown: b.closest('[data-vrf-show]').offsetParent !== null, pressed: b.getAttribute('aria-pressed'), label: (document.querySelector('label[for="vrfSkipEl"]') || {}).textContent || '', help: b.getAttribute('aria-describedby'), h: r.height, w: r.width }; });
        return { admin, e, hidden0, sw };
      };
      const { admin, e, hidden0, sw } = await shots('en');
      R.check('f02ui: the switch is hidden while the e-mail has no code, shown for "code", off by default, labelled, with its help line', hidden0 && sw && sw.shown && sw.pressed === 'false' && /Skip the code for signed-in users/.test(sw.label) && sw.help === 'vrfSkipElHelp', { hidden0, sw });
      await admin.click('#vrfSkipEl');
      await sleep(300);
      const on = await admin.evaluate(() => document.getElementById('vrfSkipEl').getAttribute('aria-pressed'));
      const ax = await axe(admin, '.efb-vrf-ctl:has(#vrfSkipEl)');
      R.check('f02ui: axe: no serious or critical issue in the switch block (a pressed-state button, its label and help)', Array.isArray(ax) && ax.length === 0, ax);
      await admin.screenshot({ path: SHOT('f02ui-builder-switch-en-1280') });
      const m = await addTile(admin, 'mobile');
      await admin.click(`#dropZoneEFB [data-id="${m.dataId}"] label, #dropZoneEFB [data-id="${m.dataId}"]`, { position: { x: 20, y: 10 } });
      await sleep(600);
      const mob0 = await admin.evaluate(() => { const b = document.getElementById('vrfSkipSmsEl'); return b ? b.closest('[data-vrf-show]').offsetParent !== null : null; });
      R.check('f02ui: the mobile\'s switch is hidden while its code is off', mob0 === false, mob0);
      await closePanel(admin);
      const saved = admin.waitForResponse((x) => /admin-ajax\.php/.test(x.url()) && /add_form_Emsfb|update_form_Emsfb/.test(x.request().postData() || ''), { timeout: 20000 }).catch(() => null);
      await admin.evaluate(() => saveFormEfb(1));
      const sres = await saved;
      const sj = sres ? await sres.json() : {};
      await sleep(800);
      const fid0 = Number(String((sj.data && (sj.data.value || sj.data.id)) || '').replace(/\D+/g, '')) || await admin.evaluate(() => Number(form_ID_emsFormBuilder));
      const rows0 = (ctl('form', String(fid0)) || {}).form_structer || [];
      const er = rows0.find((r) => r && r.id_ === e.id_) || {};
      R.check('f02ui: switched on and saved: otp_skip_account = "1" on the e-mail row', on === 'true' && er.otp_skip_account === '1' && er.email_confirm_mode === 'otp', { on, er: { k: er.otp_skip_account, m: er.email_confirm_mode } });
      if (fid0) del(fid0);
      // Settings › Verification: the user meta field of the mobile number.
      await admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=verify', { waitUntil: 'load' });
      await admin.waitForSelector('#vrfs-PhoneMeta', { timeout: 20000 });
      const f0 = await admin.evaluate(() => { const i = document.getElementById('vrfs-PhoneMeta'); const l = document.querySelector('label[for="vrfs-PhoneMeta"]'); return { v: i.value, dir: i.getAttribute('dir'), label: l ? l.textContent : '', ph: i.placeholder }; });
      R.check('f02ui: Settings: "User meta field with the mobile number", empty by default, left to right, an example as placeholder', f0.v === '' && f0.dir === 'ltr' && /User meta field/.test(f0.label) && f0.ph === 'billing_phone', f0);
      await admin.fill('#vrfs-PhoneMeta', " billing phone'<b>");
      const axs = await axe(admin, '#vrfs-PhoneMeta');
      await admin.screenshot({ path: SHOT('f02ui-settings-en-1280'), fullPage: false });
      await Promise.all([admin.waitForEvent('load', { timeout: 30000 }), admin.click('#save-stng-efb')]);
      const kept = ctl('f02-settings').settings.account_phone_meta;
      R.check('f02ui: Save keeps a meta key only ("billingphoneb"); axe clean around the field', kept === 'billingphoneb' && Array.isArray(axs) && axs.length === 0, { kept, axs });
      ctl('f02-settings', JSON.stringify({ account_phone_meta: '' }));
      await admin.context().close();
      for (const loc of ['fa_IR', 'ar']) {
        const r = await shots(loc, { width: 375, height: 812 });
        const ph = await phone(r.admin);
        await r.admin.evaluate(() => document.getElementById('vrfSkipEl').scrollIntoView({ block: 'center' }));
        await sleep(300);
        await r.admin.screenshot({ path: SHOT('f02ui-builder-switch-' + loc + '-375') });
        R.check(`f02ui: ${loc} 375 px: the switch is shown, right to left, no sideways scroll`, r.sw && r.sw.shown && ph.dir === 'rtl' && ph.scroll <= 0, { sw: r.sw, ph });
        await r.admin.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb&state=setting&tab=verify', { waitUntil: 'load' });
        await r.admin.waitForSelector('#vrfs-PhoneMeta', { timeout: 20000 });
        await r.admin.evaluate(() => document.getElementById('vrfs-PhoneMeta').scrollIntoView({ block: 'center' }));
        await r.admin.screenshot({ path: SHOT('f02ui-settings-' + loc + '-375') });
        await r.admin.context().close();
      }
    } finally {
      ctl('locale', '');
      teardownF02();
    }
  });

  /* ================================================================== f02hs */
  scenario('f02hs', 'F02 phase 2: Human Shield guards verify/send (token on "Send code", refused without it), its settings fields; axe, fa_IR / ar 375, en 1280', async ({ context, adminPage }) => {
    const planBefore = String(ctl('state').emsfb_pro);
    setupF02();
    const hsSet = (patch) => wp('eval', `$o = get_option('emsfb_human_shield_settings', array()); if (!is_array($o)) $o = array(); update_option('emsfb_human_shield_settings', array_merge($o, json_decode('${JSON.stringify(patch)}', true)), false); echo 'ok';`);
    const hsBefore = wp('eval', "echo wp_json_encode(get_option('emsfb_human_shield_settings', null));").trim();
    ctl('addon-flag', 'AdnHSH', '1');
    hsSet({ enabled: 1, mode: 'soft_block', protect_verify_send: 1, verify_send_ip_per_minute: 5, ip_allowlist: '', ip_blocklist: '' });
    const made = [];
    try {
      const F = form('F02 shield', [{ key: 'mob', type: 'mobile', name: 'Mobile', required: 1, otp_enabled: '1' }]);
      made.push(F);
      ctl('f02-rows', String(F.form_id), 'reset');
      ctl('f02-sms', 'clear');
      // The test browser reports navigator.webdriver (the shield counts it against the score); a visitor's does not.
      const g0 = await context({}, 'f02hs');
      await g0.addInitScript(() => { Object.defineProperty(Navigator.prototype, 'webdriver', { get: () => false }); });
      const g = await g0.newPage();
      await g.goto(pageOf(F.form_id), { waitUntil: 'load' });
      await g.waitForFunction(() => window.EFBVerify, null, { timeout: 20000 });
      await g.waitForFunction(() => !!window.EFBHumanShield, null, { timeout: 15000 });
      const heads = [];
      g.on('request', (r) => { if (/verify\/send|verify%2Fsend/.test(r.url())) heads.push(r.headers()); });
      await g.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
      // A person: a few moves and keys before the request (the shield scores the page's interaction).
      await g.mouse.move(200, 300); await g.mouse.move(420, 380, { steps: 12 });
      await g.mouse.wheel(0, 120);
      await typeNumber(g, F.ids.mob, '+989121234567');
      await sleep(1500);
      const resp = g.waitForResponse((x) => /verify\/send|verify%2Fsend/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(byId(F.ids.mob + '_vrf-send'));
      const r1 = await resp;
      let j1 = null; try { j1 = r1 ? await r1.json() : null; } catch (e) { j1 = null; }
      await sleep(800);
      const b = await block(g, F.ids.mob);
      R.check('f02hs: "Send code" carries the human token (X-EFB-Human-Token), the shield lets it through, one SMS, the code box opens',
        heads.length >= 1 && !!heads[heads.length - 1]['x-efb-human-token'] && !!j1 && j1.success === true && smsCount() === 1 && b.boxOpen, { h: heads.map((h) => !!h['x-efb-human-token']), j1: j1 && { success: j1.success, code: j1.code, m: j1.message }, sms: smsCount(), b });
      await g.screenshot({ path: SHOT('f02hs-code-sent-en-1280'), fullPage: true });
      await g.context().close();
      const bare = await fetch(CFG.base + '/wp-json/Emsfb/v1/verify/send', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ form_id: F.form_id, field_id: F.ids.mob, destination: '+989121234568' }) }).then((x) => x.json()).catch(() => null);
      const code = bare && ((bare.data && bare.data.code) || bare.code);
      R.check('f02hs: the same request without a token is refused by the shield (efb_human_shield_blocked), no SMS', !!bare && bare.success === false && code === 'efb_human_shield_blocked' && smsCount() === 1, { bare, sms: smsCount() });
      // The add-on's settings screen (Human Shield is a Pro add-on: on other plans its screen is the Pro card).
      ctl('plan', 1);
      const shot = async (loc, vp) => {
        ctl('locale', loc === 'en' ? '' : loc);
        const a = await adminPage(vp ? { viewport: vp, locale: loc.replace('_', '-') } : {}, 'f02hs-' + loc);
        await a.goto(CFG.base + '/wp-admin/admin.php?page=Emsfb_human_shield_efb', { waitUntil: 'load' });
        await a.waitForSelector('.efb-hs-tab', { timeout: 20000 });
        const tab = await a.$('.efb-hs-tab[data-tab="protection"]');
        if (tab) await tab.click();
        await a.waitForSelector('[data-setting="verify_send_ip_per_minute"]', { timeout: 20000 });
        await a.evaluate(() => document.querySelector('[data-setting="verify_send_ip_per_minute"]').scrollIntoView({ block: 'center' }));
        await sleep(300);
        return a;
      };
      const a = await shot('en');
      const st = await a.evaluate(() => { const n = document.querySelector('[data-setting="verify_send_ip_per_minute"]'); const c = document.querySelector('[data-setting="protect_verify_send"]'); return { n: n.value, c: c.checked, nl: n.closest('label').textContent, cl: c.closest('label').textContent }; });
      R.check('f02hs: settings: "Verification code requests per IP/min" = 5 and "Protect verification code requests" on', st.n === '5' && st.c && /Verification code requests per IP\/min/.test(st.nl) && /Protect verification code requests/.test(st.cl), st);
      const ax = await axe(a, '.efb-hs-field:has([data-setting="verify_send_ip_per_minute"])');
      const ax2 = await axe(a, '.efb-hs-toggle:has([data-setting="protect_verify_send"])');
      R.check('f02hs: axe: no serious or critical issue on the two new settings', Array.isArray(ax) && ax.length === 0 && Array.isArray(ax2) && ax2.length === 0, { ax, ax2 });
      await a.screenshot({ path: SHOT('f02hs-settings-en-1280') });
      await a.context().close();
      for (const loc of ['fa_IR', 'ar']) {
        const p = await shot(loc, { width: 375, height: 812 });
        const ph = await phone(p);
        await p.screenshot({ path: SHOT('f02hs-settings-' + loc + '-375') });
        R.check(`f02hs: ${loc} 375 px: the settings screen right to left, no sideways scroll`, ph.dir === 'rtl' && ph.scroll <= 0, ph);
        await p.context().close();
      }
    } finally {
      ctl('locale', '');
      del(...made);
      if (hsBefore && hsBefore !== 'null') wp('eval', `update_option('emsfb_human_shield_settings', json_decode('${hsBefore.replace(/'/g, "\\'")}', true), false);`);
      else wp('eval', "delete_option('emsfb_human_shield_settings');");
      ctl('addon-flag', 'AdnHSH', '0');
      teardownF02();
      if (String(ctl('state').emsfb_pro) !== planBefore) ctl('plan', Number(planBefore) || 3);
    }
  });

  /* ================================================================== f02cp */
  scenario('f02cp', 'F02 phase 2: CAPTCHA before a code (copy in the code block, solved once for the code and the submit), refused token, axe, fa_IR / ar 375, en 1280', async ({ context }) => {
    setupF02();
    ctlb('mu'); ctlb('mock', '1'); ctlb('rl-reset');
    ctl('f12-setting', GOOGLE);
    const made = [];
    try {
      const F = form('F02 captcha before code', [{ key: 'mob', type: 'mobile', name: 'Mobile', required: 1, otp_enabled: '1', step: 1 }, { key: 'name', type: 'text', name: 'Name', step: 2 }], 'captcha=1&captcha_provider=recaptcha_v2', 2);
      made.push(F);
      ctl('f02-rows', String(F.form_id), 'reset');
      ctl('f02-sms', 'clear');
      const g = await guest(context, pageOf(F.form_id), 'f02cp');
      const sends = [];
      g.on('request', (r) => { if (/verify\/send|verify%2Fsend/.test(r.url())) { try { sends.push(JSON.parse(r.postData() || '{}')); } catch (e) { sends.push({}); } } });
      await g.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
      await typeNumber(g, F.ids.mob, '+989121234567');
      await g.click(byId(F.ids.mob + '_vrf-send'));
      await sleep(1200);
      let b = await block(g, F.ids.mob);
      R.check('f02cp: "Send code" with the CAPTCHA on a later step: the copy of the widget opens in the code block with "Complete the security check first…", no request, no SMS',
        b.inline && b.inlineBtn && /Complete the security check first/.test(b.error) && sends.length === 0 && smsCount() === 0 && b.state === 'idle', { b, sends: sends.length });
      const ax = await axe(g, byId(F.ids.mob + '_vrf'));
      R.check('f02cp: axe: no serious or critical issue in the code block with the CAPTCHA copy', Array.isArray(ax) && ax.length === 0, ax);
      await g.screenshot({ path: SHOT('f02cp-inline-en-1280'), fullPage: true });
      // Solve the copy: the code request goes on by itself, with the token.
      const resp = g.waitForResponse((x) => /verify\/send|verify%2Fsend/.test(x.url()), { timeout: 20000 }).catch(() => null);
      await g.click(`${byId(F.ids.mob + '_vrf')} .efb-captcha-inline .efb-fake-cap`);
      const r1 = await resp;
      let j1 = null; try { j1 = r1 ? await r1.json() : null; } catch (e) { j1 = null; }
      await sleep(900);
      b = await block(g, F.ids.mob);
      R.check('f02cp: solving the copy sends the code at once (the token in verify/send), one SMS, a pass back, the copy gone',
        !!j1 && j1.success === true && /^f12b\./.test((sends[0] || {}).captcha || '') && smsCount() === 1 && /^efbvp1\./.test(j1.captcha_pass || '') && !b.inline && b.boxOpen, { j1: j1 && { success: j1.success, code: j1.code }, b });
      const code = /(\d{6})/.exec((lastSms() || {}).msg || '') ? /(\d{6})/.exec(lastSms().msg)[1] : '';
      const chk = g.waitForResponse((x) => /verify\/check|verify%2Fcheck/.test(x.url()), { timeout: 20000 }).catch(() => null);
      await g.fill(byId(F.ids.mob + '_vrf-code'), '');
      await g.type(byId(F.ids.mob + '_vrf-code'), code);
      await chk;
      await sleep(600);
      await g.click(`#body_efb_${F.form_id} #next_efb`);
      await sleep(900);
      const main = await g.evaluate((fid) => {
        const el = document.querySelector('.efb-captcha[data-provider][data-formid="' + fid + '"]');
        const box = el && el.closest('.efb-captcha-box');
        const m = box && box.querySelector('.efb-captcha-msg');
        return { hidden: !!(el && el.hidden), msg: m ? m.textContent : null, msgShown: !!(m && m.getBoundingClientRect().height > 0), needs: window.EFBCaptcha.needsWidgetToken(fid), step: document.getElementById('body_efb_' + fid).dataset.currentstep };
      }, F.form_id);
      R.check('f02cp: on the last step the form\'s own widget is hidden and says "Security check complete."; no second solve is asked', main.step === '2' && main.hidden && main.msg === 'Security check complete.' && main.msgShown && main.needs === false, main);
      await g.fill(byId(F.ids.name + '_'), 'Sara');
      await g.press(byId(F.ids.name + '_'), 'Tab');
      const sub = { v: null };
      g.on('request', (rq) => { if (/forms\/message\/add|forms%2Fmessage%2Fadd/.test(rq.url())) sub.v = rq.postData(); });
      const ra = g.waitForResponse((x) => /forms\/message\/add|forms%2Fmessage%2Fadd/.test(x.url()), { timeout: 30000 }).catch(() => null);
      await g.click(`#body_efb_${F.form_id} ${(await g.isVisible(`#body_efb_${F.form_id} #btn_send_efb`)) ? '#btn_send_efb' : '#next_efb'}`);
      const rr = await ra;
      let a = null; try { a = rr ? await rr.json() : null; } catch (e) { a = null; }
      a = a && (a.data || a);
      await sleep(900);
      const valid = (() => { try { return JSON.parse(sub.v).valid || ''; } catch (e) { return ''; } })();
      R.check('f02cp: Send stores the entry with the pass in place of the widget token (one solve for the code and the submit)', !!a && a.success === true && /^efbvp1\./.test(valid), { a: a && { success: a.success, m: a.m }, valid: valid.slice(0, 12) });
      await g.context().close();

      // A refused token: no SMS, the copy is drawn again for a fresh solve.
      ctl('f02-rows', String(F.form_id), 'reset');
      ctlb('rl-reset');
      ctl('f02-sms', 'clear');
      const h = await guest(context, pageOf(F.form_id), 'f02cp-bad');
      await h.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
      await typeNumber(h, F.ids.mob, '+989121234567');
      await h.click(byId(F.ids.mob + '_vrf-send'));
      await sleep(1000);
      await h.evaluate(() => { window.__cbNext = { google: { success: false, 'error-codes': ['invalid-input-response'] } }; });
      const rb = h.waitForResponse((x) => /verify\/send|verify%2Fsend/.test(x.url()), { timeout: 20000 }).catch(() => null);
      await h.click(`${byId(F.ids.mob + '_vrf')} .efb-captcha-inline .efb-fake-cap`);
      const jb = await (await rb).json().catch(() => null);
      await sleep(900);
      await h.click(byId(F.ids.mob + '_vrf-send'));
      await sleep(1000);
      b = await block(h, F.ids.mob);
      R.check('f02cp: a token the service refuses: no SMS, the refusal said, and Send code draws a fresh copy to solve', !!jb && jb.success === false && /^efb_captcha_/.test(jb.code || '') && smsCount() === 0 && b.inline && b.inlineBtn, { jb: jb && jb.code, b });
      await h.context().close();

      // fa_IR and ar at 375 px: the block with the copy, right to left, no sideways scroll, 44 px.
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        ctl('f02-rows', String(F.form_id), 'reset');
        ctlb('rl-reset');
        const p = await guest(context, pageOf(F.form_id), 'f02cp-' + loc, { viewport: { width: 375, height: 812 }, locale: loc.replace('_', '-') });
        await p.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
        await typeNumber(p, F.ids.mob, '+۹۸۹۱۲۱۲۳۴۵۶۷');
        await p.click(byId(F.ids.mob + '_vrf-send'), { timeout: 8000 });
        await sleep(1200);
        const lay = await p.evaluate((v) => {
          const w = document.getElementById(v + '_vrf'); const il = w && w.querySelector('.efb-captcha-inline'); const btn = il && il.querySelector('.efb-fake-cap');
          const r = il ? il.getBoundingClientRect() : null;
          return { dir: getComputedStyle(w).direction, fits: !!r && r.left >= -1 && r.right <= innerWidth + 1, btnH: btn ? btn.getBoundingClientRect().height : 0, err: document.getElementById(v + '_vrf-error').textContent };
        }, F.ids.mob);
        const ph = await phone(p);
        await p.screenshot({ path: SHOT('f02cp-inline-' + loc + '-375'), fullPage: true });
        R.check(`f02cp: ${loc} 375 px: the code block with the CAPTCHA copy is right to left, fits, 44 px target, no sideways scroll, a translated or English sentence`, lay.dir === 'rtl' && lay.fits && lay.btnH >= 44 && ph.scroll <= 0 && lay.err.length > 10, { lay, ph });
        await p.context().close();
      }
    } finally {
      ctl('locale', '');
      del(...made);
      ctlb('mock', '0');
      ctl('f12-setting', GOOGLE_DEL);
      teardownF02();
    }
  });
};
