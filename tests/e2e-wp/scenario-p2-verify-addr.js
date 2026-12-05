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
 *  f02wait Next / Send before the code is verified and while it is checked (P2 close-ux): the reason at the field in
 *         a live region ("Please wait, we are checking your code…"), Next busy but clickable, then Next works; the later
 *         phrases reach the page (window.efb_vrf_text); fa_IR / ar 375, en 1280.
 *
 *  f17-loc  "Use my location" (F17 P2-1, AdnADR): the button only on a click and only in a secure context (hidden when
 *         isSecureContext is false); a mocked position (Playwright geolocation) → GET geo/reverse → the Nominatim
 *         stand-in: one request from the server with 4 decimals and the plugin's user agent, nothing from the browser
 *         to OpenStreetMap, the parts filled (province, city after its list, street, plaque, postal code) and sent;
 *         partly filled (focus on the first empty required part), no address, permission denied, timeout; 404 for a
 *         form without lookup / locate; the privacy line and the attribution by the button; axe; fa_IR / ar 375, en 1280.
 *  f17-name {name:<group>} in a real admin e-mail subject (whole name, a part, the fallback of an unknown group).
 *  f17-same "Same as previous address" (F17 P2-3, AdnADR): the builder offers the billing group to the shipping group
 *         (named by its heading), "Use my location" switch; setNameAddress refuses a wrong source; the page: the box
 *         "Same as Billing address" (unticked), ticked → parts copied, read-only / disabled, kept in step with the
 *         billing parts; unticked → editable with the values; sent ticked → the shipping rows are the billing values,
 *         the first with same_as; AdnADR off → no box; axe; fa_IR / ar 375, en 1280.
 *
 * Wired in tests/e2e-wp/run.js.
 */
'use strict';

const path = require('path');

module.exports = function (S) {
  const { scenario, R, ctl, wp, CFG, sleep, SHOT, openNewForm, addTile, closePanel, openField } = S;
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
      await require('./lib.js').fillLogin(p, U.login, U.password);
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
      await g.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 }).catch(async (e) => {
        // P2 final: seen twice in the full suite only (never alone); say what the page had, to tell the cause.
        const d = await g.evaluate((i) => { const el = document.getElementById(i + '_'); const box = document.querySelector('[id^="body_efb_"]'); return { url: location.href, ready: document.readyState, iti: typeof window.intlTelInput, field: el ? el.className : null, want: i, box: box ? box.id + ': ' + box.innerText.replace(/\s+/g, ' ').slice(0, 300) : (document.querySelector('.entry-content, main') || document.body).innerText.replace(/\s+/g, ' ').slice(0, 300), inputs: Array.from(document.querySelectorAll('input[id$="_"]')).map((x) => x.id + ':' + x.type).slice(0, 8), scripts: Array.from(document.scripts).filter((x) => /intlTel|pro_els|core-efb/.test(x.src)).map((x) => x.src.replace(/^.*\/wp-content\//, '')) }; }, F.ids.mob).catch(() => null);
        throw new Error('no phone widget: ' + JSON.stringify(d) + ' | ' + e.message);
      });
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
    // E-mail codes are Pro: this site's stand-in activation code (ctl-f21.php pro), off again at the end. It ran on a
    // code another scenario had left behind (P2 final).
    const c21 = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-f21.php'), ...a.map(String)).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
    setupF02();
    // The Settings save checks the stored code with the licence server: the F21 stand-in answers it.
    c21('mu'); c21('license', '30'); c21('pro');
    ctl('f02-settings', JSON.stringify({ account_phone_meta: '' })); // a run stopped mid-way may have left one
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
      // Review 2 S14 (3086e371): no "billing_phone" example any more (a field users can change themselves is not safe).
      R.check('f02ui: Settings: "User meta field with the mobile number", empty by default, left to right, no example placeholder (review 2 S14)', f0.v === '' && f0.dir === 'ltr' && /User meta field/.test(f0.label) && f0.ph === '', f0);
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
      c21('off');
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
      // P2 final run 8: a fixed 0.6 s was sometimes too short (Next pressed while it still looked disabled does nothing);
      // Next is pressed once the block says verified and Next is enabled, and the
      // check reads the page once step 2 is shown (10 s at most).
      await g.waitForFunction((a) => { const e = document.getElementById(a[0] + '_vrf'); const n = document.querySelector('#body_efb_' + a[1] + ' #next_efb'); return e && e.getAttribute('data-state') === 'verified' && n && n.getAttribute('aria-disabled') !== 'true'; }, [F.ids.mob, F.form_id], { timeout: 10000 }).catch(() => {});
      await sleep(300);
      await g.click(`#body_efb_${F.form_id} #next_efb`);
      await g.waitForFunction((fid) => document.getElementById('body_efb_' + fid).dataset.currentstep === '2', F.form_id, { timeout: 10000 }).catch(() => {});
      await sleep(600);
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

  /* ================================================================== F17 phase 2 helpers */
  const c17 = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-f17.php'), ...a.map(String)).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
  const f17Page = (title, groups) => { const f = c17('form', title, JSON.stringify(groups)); f.url = c17('page', title, f.form_id).url; return f; };
  const CITIES = { tehran: [{ n: 'Tehran', l: 'تهران' }, { n: 'Shemiran', l: 'شمیران' }], riyadh: [{ n: 'Riyadh', l: 'الرياض' }, { n: 'Diriyah', l: 'الدرعية' }], isfahan: [{ n: 'Isfahan', l: 'اصفهان' }] };
  /** A visitor (context options: geolocation, permissions, viewport, locale); the CDN's city lists answered here. */
  async function f17Guest(context, url, label, opts, init) {
    const ctx = await context(opts || {}, label);
    const p = await ctx.newPage();
    p.efbOut = [];
    p.on('request', (r) => { const u = r.url(); if (!/^https?:\/\/127\.0\.0\.1/.test(u) && !/^data:/.test(u)) p.efbOut.push(u); });
    await p.route(/json\/cites\/[a-z]{2}\/([a-z_]+)\.json/, (r) => { const m = r.request().url().match(/json\/cites\/[a-z]{2}\/([a-z_]+)\.json/); return r.fulfill({ contentType: 'application/json', body: JSON.stringify(CITIES[m[1]] || [{ n: 'Centre', l: 'Centre' }]) }); });
    if (init) await p.addInitScript(init);
    await p.goto(url, { waitUntil: 'load' });
    await p.waitForFunction(() => window.EFBNameAddr && document.querySelector('[id^="body_efb_"]'), null, { timeout: 20000 });
    await sleep(1200);
    return p;
  }
  const valOf = (p, parts) => p.evaluate((pp) => Object.fromEntries(Object.entries(pp).map(([k, id]) => { const e = document.getElementById(id + '_') || document.getElementById(id + '_options'); return [k, !e ? null : e.tagName === 'SELECT' ? ((e.options[e.selectedIndex] || {}).textContent || '') : e.value]; })), parts);
  async function sendForm(p) {
    const resp = p.waitForResponse((x) => /forms\/message\/add|forms%2Fmessage%2Fadd/.test(x.url()) && x.request().method() === 'POST', { timeout: 30000 }).catch(() => null);
    await p.click('#btn_send_efb');
    const r = await resp;
    let j = null; try { j = r ? await r.json() : null; } catch (e) { j = null; }
    await sleep(1200);
    return { body: j && (j.data || j), sent: r ? r.request().postDataJSON() : null };
  }
  const f17Setup = () => { if (!['1', '3'].includes(String(ctl('state').emsfb_pro))) ctl('plan', 3); ctl('locale', ''); c17('mu'); c17('geo', 'clear'); c17('adr', '1', 'proxy'); };

  /* ================================================================== f17-loc */
  /* ================================================================== f02wait */
  // P2 close-ux (decision 22): Next / Send pressed before the code is verified, or while the code is being checked,
  // always answers at the field in a live region ("Please verify … first" / "Please wait, we are checking your code…"),
  // the button's look follows (aria-disabled + aria-busy while checking), and once verified Next works at once.
  scenario('f02wait', 'F02: Next before verifying and while the code is checked: a polite message at the field (live region), the look in sync, then Next works; fa_IR / ar 375, en 1280', async ({ context }) => {
    setupF02();
    ctl('f12-setting', 'spam_min_time=0');
    const made = [];
    try {
      const F = form('F02 wait for the code', [{ key: 'mob', type: 'mobile', name: 'Mobile', required: 1, otp_enabled: '1', step: 1 }, { key: 'name', type: 'text', name: 'Name', step: 2 }], '', 2);
      made.push(F);
      const run = async (loc, vp, tag) => {
        ctl('f02-rows', String(F.form_id), 'reset');
        ctl('f02-sms', 'clear');
        ctl('locale', loc === 'en' ? '' : loc);
        const g = await guest(context, pageOf(F.form_id), 'f02wait-' + tag, vp ? { viewport: vp } : {}, true);
        let hold = null;
        await g.route(/verify(\/|%2F)check/, async (route) => { await new Promise((res) => { hold = res; setTimeout(res, 8000); }); route.continue(); });
        await g.waitForFunction((i) => !!(document.getElementById(i + '_') && document.getElementById(i + '_').closest('.iti')), F.ids.mob, { timeout: 20000 });
        await typeNumber(g, F.ids.mob, '+989121234567');
        await g.click(byId(F.ids.mob + '_vrf-send'));
        await g.waitForFunction((v) => document.getElementById(v + '_vrf').getAttribute('data-state') === 'code_sent', F.ids.mob, { timeout: 15000 });
        const read = () => g.evaluate((a) => {
          const e = (s) => document.getElementById(a.v + s);
          const n = document.querySelector('#body_efb_' + a.f + ' #next_efb');
          const live = Array.prototype.filter.call(document.querySelectorAll('#body_efb_' + a.f + ' [aria-live], #body_efb_' + a.f + ' [role="alert"], #body_efb_' + a.f + ' [role="status"]'), (x) => x.offsetParent !== null && x.textContent.trim() !== '').map((x) => x.textContent.trim());
          return { state: e('_vrf').getAttribute('data-state'), step: document.getElementById('body_efb_' + a.f).dataset.currentstep, live, ad: n.getAttribute('aria-disabled'), busy: n.getAttribute('aria-busy'), cls: n.className, focus: document.activeElement ? document.activeElement.id : '' };
        }, { v: F.ids.mob, f: F.form_id });
        // (1) Next before the code is typed.
        await g.click(`#body_efb_${F.form_id} #next_efb`);
        await sleep(500);
        const r1 = await read();
        // (2) the code typed, the check held: Next while checking.
        const code = /(\d{6})/.exec((lastSms() || {}).msg || '') ? /(\d{6})/.exec(lastSms().msg)[1] : '';
        await g.type(byId(F.ids.mob + '_vrf-code'), code);
        await g.waitForFunction((v) => document.getElementById(v + '_vrf').getAttribute('data-state') === 'verifying', F.ids.mob, { timeout: 5000 }).catch(() => {});
        const r2a = await read();
        await g.click(`#body_efb_${F.form_id} #next_efb`, { force: true });
        await sleep(500);
        const r2 = await read();
        if (tag !== 'en-1280') await g.screenshot({ path: SHOT('f02wait-checking-' + tag), fullPage: true });
        else await g.screenshot({ path: SHOT('f02wait-checking-' + tag) });
        const sc = await phone(g);
        sc.texts = await g.evaluate(() => { const t = window.efb_vrf_text || {}; return ['vrfChecking', 'vrfCaptchaFirst', 'vrfCaptchaDone', 'vrfAccount'].filter((k) => typeof t[k] === 'string' && t[k] !== '').length; });
        if (hold) hold();
        await g.waitForFunction((v) => document.getElementById(v + '_vrf').getAttribute('data-state') === 'verified', F.ids.mob, { timeout: 15000 }).catch(() => {});
        await sleep(400);
        const r3 = await read();
        await g.click(`#body_efb_${F.form_id} #next_efb`);
        await g.waitForFunction((fid) => document.getElementById('body_efb_' + fid).dataset.currentstep === '2', F.form_id, { timeout: 8000 }).catch(() => {});
        const r4 = await read();
        await g.context().close();
        return { r1, r2a, r2, r3, r4, sc };
      };
      const en = await run('en', null, 'en-1280');
      console.log(JSON.stringify(en, null, 1));
      R.check('f02wait: Next before the code: "Please verify … first" in a live region at the field, still step 1', en.r1.step === '1' && en.r1.live.some((t) => /verify/i.test(t)), en.r1);
      R.check('f02wait: Next while the code is checked: "Please wait, we are checking your code…" in a live region, still step 1', en.r2.step === '1' && en.r2.live.some((t) => /checking your code/i.test(t)), en.r2);
      R.check('f02wait: while checking, Next looks off and says so (aria-disabled, aria-busy)', en.r2a.ad === 'true' && en.r2a.busy === 'true', en.r2a);
      R.check('f02wait: verified: the wait message gone, Next on (no aria-disabled / aria-busy)', en.r3.state === 'verified' && !en.r3.live.some((t) => /checking your code|verify .* first|before continuing/i.test(t)) && en.r3.ad !== 'true' && en.r3.busy !== 'true', en.r3);
      R.check('f02wait: verified: Next goes to step 2 at once', en.r4.step === '2', en.r4);
      R.check('f02wait: the later F02 phrases reach the page (window.efb_vrf_text: checking, CAPTCHA first / done, account), so a translated site does not fall back to English', en.sc.texts === 4, en.sc);
      for (const loc of ['fa_IR', 'ar']) {
        const x = await run(loc, { width: 375, height: 812 }, loc + '-375');
        R.check(`f02wait: ${loc} 375: the messages at the field (live), right to left, no sideways scroll, then step 2`, x.r1.live.length > 0 && x.r2.live.length > 0 && x.r2.step === '1' && x.r4.step === '2' && x.sc.dir === 'rtl' && x.sc.scroll <= 0, x);
      }
    } finally {
      ctl('locale', '');
      del(...made);
      teardownF02();
    }
  });

  scenario('f17-loc', 'F17 phase 2: "Use my location": click only, secure context only, reverse through the site (4 decimals, plugin UA), filled / partly / none / denied / timeout, 404, axe, fa_IR / ar 375, en 1280', async ({ context }) => {
    f17Setup();
    const made = [];
    try {
      const IRF = f17Page('F17 locate IR', [{ kind: 'address', format: 'ir', locate: 1 }]); made.push(IRF.form_id);
      const SAF = f17Page('F17 locate SA', [{ kind: 'address', format: 'sa', locate: 1 }]); made.push(SAF.form_id);
      const NOF = f17Page('F17 locate none', [{ kind: 'address', format: 'ir' }]); made.push(NOF.form_id);
      const IR = IRF.groups[0], SA = SAF.groups[0];
      const stored = c17('rows', IRF.form_id).find((r) => r && r.id_ === IR.grp) || {};
      R.check('f17-loc: the form keeps addr_locate "1" on the group\'s first part (saved through the sanitizer)', stored.addr_locate === '1', stored.addr_locate);
      const geo = (lat, lon) => ({ geolocation: { latitude: lat, longitude: lon }, permissions: ['geolocation'] });
      let p = await f17Guest(context, IRF.url, 'f17loc-ir', geo(35.68919975, 51.3889736));
      const box = `.efb-addr-locate[data-grp="${IR.grp}"]`;
      const ui = await p.evaluate((b) => { const x = document.querySelector(b); const btn = x && x.querySelector('.efb-adl-go'); const n = x && document.getElementById(btn.getAttribute('aria-describedby')); return x && { hidden: x.hidden, inFs: !!x.closest('fieldset.efb-cmp'), btn: btn.textContent.trim(), h: Math.round(btn.getBoundingClientRect().height), notice: n ? n.textContent : '', attr: !!x.querySelector('a[href="https://www.openstreetmap.org/copyright"]'), secure: window.isSecureContext }; }, box);
      R.check('f17-loc: the button in the group\'s fieldset (secure context), 44 px, "Use my location", the privacy line (through this site) and the OpenStreetMap attribution next to it', ui && !ui.hidden && ui.inFs && ui.btn === 'Use my location' && ui.h >= 44 && /through this site/.test(ui.notice) && ui.attr && ui.secure, ui);
      await sleep(600);
      R.check('f17-loc: nothing is asked before a click (no reverse request)', c17('geo').calls.length === 0, c17('geo').calls);
      await p.click(box + ' .efb-adl-go');
      await p.waitForFunction((b) => /filled in/.test(document.querySelector(b + ' .efb-adl-status').textContent), box, { timeout: 15000 }).catch(() => null);
      await sleep(1500);
      const calls = c17('geo').calls;
      const st = await p.evaluate((b) => ({ status: document.querySelector(b + ' .efb-adl-status').textContent, busy: document.querySelector(b).getAttribute('aria-busy') }), box);
      R.check('f17-loc: one request from the server to /reverse with the position rounded to 4 decimals (35.6892, 51.389) and the plugin\'s user agent; the browser sent nothing to OpenStreetMap', calls.length === 1 && /\/reverse\?/.test(calls[0].url) && /lat=35\.6892&/.test(calls[0].url) && /lon=51\.389&/.test(calls[0].url) && !/35\.68919/.test(calls[0].url) && calls[0].ua === 'EasyFormBuilder/' + calls[0].ua.split('/')[1].split(' ')[0] + ' (+https://wordpress.org/plugins/easy-form-builder/)' && p.efbOut.filter((u) => /openstreetmap|nominatim/.test(u)).length === 0, { calls, out: p.efbOut });
      const got = await valOf(p, IR.parts);
      R.check('f17-loc: the parts filled: the province from the list, the city after its list, street, plaque, postal code; "filled in, please check" in the live region', /Tehran/.test(got.state) && /Tehran/.test(got.city) && /ولیعصر/.test(got.street) && got.plaque === '12' && got.postal === '1234567890' && /filled in/.test(st.status) && st.busy === null, { got, st });
      const ax = await axe(p, box);
      R.check('f17-loc: axe: no serious or critical issue in the block', Array.isArray(ax) && ax.length === 0, ax);
      await p.evaluate((b) => document.querySelector(b).scrollIntoView({ block: 'center' }), box);
      await p.screenshot({ path: SHOT('f17-loc-filled-en-1280') });
      const sent = await sendForm(p);
      R.check('f17-loc: the filled form is sent and stored (the server checks the values like typed ones)', sent.body && sent.body.success === true, sent.body);
      await p.context().close();
      // The same place again (another visitor 2 m away): the server's cache, no new request.
      p = await f17Guest(context, IRF.url, 'f17loc-cache', geo(35.68921, 51.38898));
      await p.click(box + ' .efb-adl-go');
      await p.waitForFunction((b) => /filled in/.test(document.querySelector(b + ' .efb-adl-status').textContent), box, { timeout: 15000 }).catch(() => null);
      R.check('f17-loc: a position 2 m away: the same rounded place from the server\'s cache (no second request)', c17('geo').calls.length === 1, c17('geo').calls.length);
      await p.context().close();
      // Partly filled: Riyadh's region and city only → the first empty required part gets the focus.
      p = await f17Guest(context, SAF.url, 'f17loc-sa', geo(24.7136, 46.6753));
      const sbox = `.efb-addr-locate[data-grp="${SA.grp}"]`;
      await p.click(sbox + ' .efb-adl-go');
      await p.waitForFunction((b) => /Part of the address/.test(document.querySelector(b + ' .efb-adl-status').textContent), sbox, { timeout: 15000 }).catch(() => null);
      await sleep(800);
      const part = await p.evaluate((a) => ({ status: document.querySelector(a.b + ' .efb-adl-status').textContent, focus: document.activeElement && document.activeElement.id }), { b: sbox });
      const sav = await valOf(p, SA.parts);
      R.check('f17-loc: partly found (region and city only): "Part of the address was filled in…", the focus on the first empty required part (building number)', /Part of the address/.test(part.status) && part.focus === SA.parts.building_no + '_' && /Riyadh|الرياض/.test(sav.state) && /Riyadh/.test(sav.city), { part, sav });
      await p.context().close();
      // No address at the place.
      p = await f17Guest(context, SAF.url, 'f17loc-none', geo(1.5, 1.5));
      await p.click(sbox + ' .efb-adl-go');
      await p.waitForFunction((b) => /No address found/.test(document.querySelector(b + ' .efb-adl-status').textContent), sbox, { timeout: 15000 }).catch(() => null);
      R.check('f17-loc: no address at the place: "No address found", nothing filled', await p.evaluate((b) => /No address found/.test(document.querySelector(b + ' .efb-adl-status').textContent), sbox), null);
      await p.context().close();
      // Permission denied and timeout (the browser's answers, made here).
      const fake = (code) => `(() => { const g = { getCurrentPosition: (ok, err) => setTimeout(() => err({ code: ${code}, message: 'x' }), 50) }; Object.defineProperty(Navigator.prototype, 'geolocation', { get: () => g, configurable: true }); })();`;
      const n0 = c17('geo').calls.length;
      p = await f17Guest(context, SAF.url, 'f17loc-denied', {}, fake(1));
      await p.click(sbox + ' .efb-adl-go');
      await sleep(800);
      const den = await p.evaluate((b) => ({ s: document.querySelector(b + ' .efb-adl-status').textContent, dis: document.querySelector(b + ' .efb-adl-go').disabled }), sbox);
      R.check('f17-loc: permission denied: "Location access was not allowed. Type the address yourself…", the button usable again, nothing sent', /not allowed/.test(den.s) && !den.dis && c17('geo').calls.length === n0, den);
      await p.context().close();
      p = await f17Guest(context, SAF.url, 'f17loc-timeout', {}, fake(3));
      await p.click(sbox + ' .efb-adl-go');
      await sleep(800);
      R.check('f17-loc: timeout / unavailable: "Your location could not be found…"', /could not be found/.test(await p.evaluate((b) => document.querySelector(b + ' .efb-adl-status').textContent, sbox)), null);
      await p.context().close();
      // Not a secure context: the button stays hidden.
      p = await f17Guest(context, SAF.url, 'f17loc-http', {}, `Object.defineProperty(window, 'isSecureContext', { get: () => false, configurable: true });`);
      R.check('f17-loc: not a secure context (plain HTTP): the button stays hidden', await p.evaluate((b) => document.querySelector(b).hidden === true, sbox), null);
      await p.context().close();
      // The route is not a public proxy.
      const req = (await context({}, 'f17loc-api')).request;
      const s404 = (await req.get(CFG.base + '/wp-json/Emsfb/v1/geo/reverse?lat=35.7&lon=51.4&fid=' + NOF.form_id)).status();
      const s400 = (await req.get(CFG.base + '/wp-json/Emsfb/v1/geo/reverse?lat=95&lon=51.4&fid=' + IRF.form_id)).status();
      R.check('f17-loc: geo/reverse answers 404 for a form without lookup / locate, 400 for a latitude out of range', s404 === 404 && s400 === 400, { s404, s400 });
      // fa_IR and ar at 375 px.
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        p = await f17Guest(context, SAF.url, 'f17loc-' + loc, Object.assign(geo(24.7136, 46.6753), { viewport: { width: 375, height: 812 }, locale: loc.replace('_', '-') }));
        await p.click(sbox + ' .efb-adl-go');
        await sleep(3500);
        const lay = await p.evaluate((b) => { const x = document.querySelector(b); const r = x.querySelector('.efb-adl-go').getBoundingClientRect(); return { dir: getComputedStyle(x).direction, fits: r.left >= -1 && r.right <= innerWidth + 1, h: r.height, scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth }; }, sbox);
        const axl = await axe(p, sbox);
        await p.evaluate((b) => document.querySelector(b).scrollIntoView({ block: 'start' }), sbox);
        await p.screenshot({ path: SHOT('f17-loc-' + loc + '-375') });
        R.check(`f17-loc: ${loc} 375 px: right to left, the button fits (44 px), no sideways scroll, axe clean`, lay.dir === 'rtl' && lay.fits && lay.h >= 44 && lay.scroll <= 0 && Array.isArray(axl) && axl.length === 0, { lay, axl });
        await p.context().close();
      }
    } finally {
      ctl('locale', '');
      del(...made);
    }
  });

  /* ================================================================== f17-name */
  scenario('f17-name', 'F17 phase 2: {name:<group>} in a real admin e-mail subject (the whole name, a part), sent by a visitor', async ({ context }) => {
    f17Setup();
    const made = [];
    try {
      ctl('mails', 'clear');
      const f = c17('form', 'F17 name tag', JSON.stringify([{ kind: 'name', format: 'pfl' }]), '', JSON.stringify({ email_sub: 'Lead {name:@g0@} / {name:@g0@:last} / {name:zz|Friend}' }));
      made.push(f.form_id);
      const url = c17('page', 'F17 name tag', f.form_id).url;
      const N = f.groups[0];
      const p = await f17Guest(context, url, 'f17name');
      await p.selectOption(`[id="${N.parts.prefix}_options"]`, { label: 'Dr' }).catch(() => p.selectOption(`[id="${N.parts.prefix}_options"]`, { index: 3 }));
      for (const [k, v] of [['first', 'Sara'], ['last', 'Ahmadi']]) { await p.fill(`[id="${N.parts[k]}_"]`, v); await p.press(`[id="${N.parts[k]}_"]`, 'Tab'); }
      await sleep(500);
      const sent = await sendForm(p);
      let mails = [];
      for (let i = 0; i < 30 && !mails.some((m) => /^Lead /.test(m.subject || '')); i++) { await sleep(500); mails = ctl('mails') || []; }
      const sub = (mails.find((m) => /^Lead /.test(m.subject || '')) || {}).subject || '';
      R.check('f17-name: the admin e-mail subject: {name:<group>} = "Dr Sara Ahmadi", {name:<group>:last} = "Ahmadi", an unknown group its fallback', sent.body && sent.body.success === true && sub === 'Lead Dr Sara Ahmadi / Ahmadi / Friend', { sub, body: sent.body });
      await p.context().close();
    } finally {
      del(...made);
    }
  });

  /* ================================================================== f17-same */
  scenario('f17-same', 'F17 phase 2: "Same as previous address": the builder\'s choice, the box, copy / read-only / in step / untick, stored copy with same_as, AdnADR off, axe, fa_IR / ar 375, en 1280', async ({ context, adminPage }) => {
    f17Setup();
    const made = [];
    try {
      // The builder: two Iranian addresses; the second offers the first; "Use my location" can be switched on.
      const panel = async (loc, vp) => {
        ctl('locale', loc === 'en' ? '' : loc);
        const a = await adminPage(vp ? { viewport: vp, locale: loc.replace('_', '-') } : {}, 'f17same-b-' + loc);
        await openNewForm(a);
        const addIr = async (n) => {
          await a.evaluate(() => document.getElementById('address_b').click());
          await a.waitForSelector('.efb-na-pick', { timeout: 8000 });
          await a.click('.efb-na-pick[data-fmt="ir"]');
          await a.waitForFunction((k) => valj_efb.filter((r) => r.addr_scheme === 'ir' && r.type !== 'option').length === k, 8 * n, { timeout: 10000 });
          await sleep(1200);
        };
        await addIr(1);
        await addIr(2);
        const g = await a.evaluate(() => { const rows = valj_efb.filter((r) => r.addr_scheme === 'ir' && r.type !== 'option'); return { first: rows[0].cmp_grp, second: rows[8].cmp_grp, dataId: rows[8].dataId, dataId1: rows[0].dataId }; });
        await openField(a, { dataId: g.dataId });
        await a.waitForSelector('#addrCopyFromEl', { timeout: 8000 });
        return { a, g };
      };
      const { a, g } = await panel('en');
      const ui = await a.evaluate(() => { const s = document.getElementById('addrCopyFromEl'); const l = document.querySelector('label[for="addrCopyFromEl"]'); const loc = document.getElementById('addrLocateEl'); return { opts: Array.from(s.options).map((o) => o.value), label: l && l.textContent, dis: s.disabled, help: s.getAttribute('aria-describedby'), h: s.getBoundingClientRect().height, loc: loc && !loc.disabled, locLabel: (document.querySelector('label[for="addrLocateEl"]') || {}).textContent }; });
      R.check('f17-same: builder: the second address offers the first ("Offer \\"Same as\\" another address", No + one group), 44 px, its help; "Use my location" switch enabled with AdnADR', ui.opts.length === 2 && ui.opts[0] === '' && ui.opts[1] === g.first && /Same as/.test(ui.label) && !ui.dis && ui.help === 'addrCopyFromElHelp' && ui.h >= 44 && ui.loc && /Use my location/.test(ui.locLabel), ui);
      await a.selectOption('#addrCopyFromEl', g.first);
      await a.click('#addrLocateEl');
      await sleep(400);
      const kept = await a.evaluate((gr) => { const r = valj_efb.find((x) => x.cmp_grp === gr); return { cf: r.addr_copy_from, lc: r.addr_locate }; }, g.second);
      R.check('f17-same: builder: the choice and the switch are written on the group\'s first part (addr_copy_from, addr_locate "1")', kept.cf === g.first && kept.lc === '1', kept);
      const axb = await axe(a, '#efbNaPanel');
      R.check('f17-same: builder: axe clean in the group block', Array.isArray(axb) && axb.length === 0, axb);
      await a.evaluate(() => document.getElementById('addrCopyFromEl').scrollIntoView({ block: 'center' }));
      await a.screenshot({ path: SHOT('f17-same-builder-en-1280') });
      await closePanel(a);
      const api = await a.evaluate((gg) => {
        const out = {};
        try { efbBuilderApi.setNameAddress(gg.dataId1, { addr_copy_from: gg.second }, { refresh: false }); out.below = 'accepted'; } catch (e) { out.below = e.code; }
        try { out.ok = efbBuilderApi.setNameAddress(gg.dataId, { addr_copy_from: '' }, { refresh: false }).changed; } catch (e) { out.ok = e.code; }
        return out;
      }, g);
      R.check('f17-same: AutoPilot: setNameAddress refuses a source below (invalid_setting) and removes the choice with ""', api.below === 'invalid_setting' && api.ok && Object.values(api.ok)[0].addr_copy_from === '', api);
      await a.context().close();
      for (const loc of ['fa_IR', 'ar']) {
        const r = await panel(loc, { width: 375, height: 812 });
        const ph = await phone(r.a);
        await r.a.evaluate(() => document.getElementById('addrCopyFromEl').scrollIntoView({ block: 'center' }));
        await sleep(300);
        await r.a.screenshot({ path: SHOT('f17-same-builder-' + loc + '-375') });
        R.check(`f17-same: builder ${loc} 375 px: the choice is shown, right to left, no sideways scroll`, ph.dir === 'rtl' && ph.scroll <= 0, ph);
        await r.a.context().close();
      }
      ctl('locale', '');
      // The page.
      const F = f17Page('F17 same', [{ kind: 'address', format: 'ir', heading: 'Billing address' }, { kind: 'address', format: 'ir', heading: 'Shipping address', copy_from: 0 }]); made.push(F.form_id);
      const B = F.groups[0], SH = F.groups[1];
      const rows = c17('rows', F.form_id);
      R.check('f17-same: the form keeps addr_copy_from (the billing group) on the shipping group\'s first part', (rows.find((r) => r && r.id_ === SH.grp) || {}).addr_copy_from === B.grp, null);
      let p = await f17Guest(context, F.url, 'f17same-page');
      const box = `.efb-addr-same[data-grp="${SH.grp}"]`;
      const bx = await p.evaluate((b) => { const x = document.querySelector(b); const cb = x && x.querySelector('input[type=checkbox]'); const l = x && x.querySelector('label'); return x && { first: x.parentElement.matches('fieldset.efb-cmp') && x === x.parentElement.querySelector(':scope > :not(legend)'), checked: cb.checked, label: l.textContent, bdi: !!l.querySelector('bdi'), lh: Math.round(l.getBoundingClientRect().height), desc: document.getElementById(cb.getAttribute('aria-describedby')).textContent }; }, box);
      R.check('f17-same: the box first in the shipping fieldset: "Same as Billing address" (the name in <bdi>), unticked, a 44 px label, its hint', bx && bx.first && !bx.checked && bx.label === 'Same as Billing address' && bx.bdi && bx.lh >= 44 && /copied here/.test(bx.desc), bx);
      // The billing address.
      await p.selectOption(`[id="${B.parts.state}_options"]`, { index: 1 });
      await sleep(1500);
      await p.selectOption(`[id="${B.parts.city}_options"]`, { index: 1 });
      for (const [k, v] of [['street', 'خیابان ولیعصر'], ['plaque', '12'], ['postal', '1234567890']]) { await p.fill(`[id="${B.parts[k]}_"]`, v); await p.press(`[id="${B.parts[k]}_"]`, 'Tab'); }
      await sleep(600);
      await p.click(box + ' label');
      await sleep(3000);
      const bill = await valOf(p, B.parts), ship = await valOf(p, SH.parts);
      const lockd = await p.evaluate((pp) => ({ street: document.getElementById(pp.street + '_').readOnly && document.getElementById(pp.street + '_').getAttribute('aria-readonly') === 'true', state: document.getElementById(pp.state + '_options').disabled }), SH.parts);
      R.check('f17-same: ticked: the shipping parts take the billing values (province, city, street, plaque, postal code); text parts read-only (aria-readonly), lists disabled', ['state', 'city', 'street', 'plaque', 'postal'].every((k) => ship[k] === bill[k] && bill[k]) && lockd.street && lockd.state, { bill, ship, lockd });
      await p.fill(`[id="${B.parts.street}_"]`, 'خیابان انقلاب');
      await p.press(`[id="${B.parts.street}_"]`, 'Tab');
      await sleep(900);
      R.check('f17-same: a later change of the billing street is copied (kept in step)', (await valOf(p, SH.parts)).street === 'خیابان انقلاب', null);
      const axs = await axe(p, `fieldset[data-cmp="${SH.grp}"]`);
      R.check('f17-same: axe: no serious or critical issue in the shipping fieldset with the box', Array.isArray(axs) && axs.length === 0, axs);
      await p.evaluate((b) => document.querySelector(b).scrollIntoView({ block: 'center' }), box);
      await p.screenshot({ path: SHOT('f17-same-page-en-1280') });
      await p.click(box + ' label');
      await sleep(500);
      const open = await p.evaluate((pp) => ({ ro: document.getElementById(pp.street + '_').readOnly, dis: document.getElementById(pp.state + '_options').disabled, v: document.getElementById(pp.street + '_').value }), SH.parts);
      R.check('f17-same: unticked: the parts are editable again and keep the copied values', !open.ro && !open.dis && open.v === 'خیابان انقلاب', open);
      await p.click(box + ' label');
      await sleep(2500);
      const sent = await sendForm(p);
      const entry = c17('entry', F.form_id).entry;
      const sRows = (entry && entry.rows || []).filter((r) => r && r.grp === SH.grp);
      const bRows = (entry && entry.rows || []).filter((r) => r && r.grp === B.grp);
      const sp = Object.fromEntries(sRows.map((r) => [r.part, r.value])), bp = Object.fromEntries(bRows.map((r) => [r.part, r.value]));
      R.check('f17-same: sent ticked: the request carries na_same {shipping: billing}; the stored shipping rows are the billing values, the first with same_as', sent.body && sent.body.success === true && sent.sent && sent.sent.na_same && sent.sent.na_same[SH.grp] === B.grp && sRows.length >= 4 && ['street', 'plaque', 'postal'].every((k) => sp[k] === bp[k]) && sRows[0].same_as === B.grp, { body: sent.body, na: sent.sent && sent.sent.na_same, sp, bp, first: sRows[0] });
      await p.context().close();
      // fa_IR and ar at 375 px.
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        p = await f17Guest(context, F.url, 'f17same-' + loc, { viewport: { width: 375, height: 812 }, locale: loc.replace('_', '-') });
        await p.click(box + ' label');
        await sleep(800);
        const lay = await p.evaluate((b) => { const x = document.querySelector(b); const r = x.getBoundingClientRect(); return { dir: getComputedStyle(x).direction, fits: r.left >= -1 && r.right <= innerWidth + 1, scroll: document.documentElement.scrollWidth - document.documentElement.clientWidth, label: x.querySelector('label').textContent }; }, box);
        const axl = await axe(p, `fieldset[data-cmp="${SH.grp}"]`);
        await p.evaluate((b) => document.querySelector(b).scrollIntoView({ block: 'start' }), box);
        await p.screenshot({ path: SHOT('f17-same-page-' + loc + '-375') });
        R.check(`f17-same: ${loc} 375 px: the box right to left, fits, no sideways scroll, axe clean`, lay.dir === 'rtl' && lay.fits && lay.scroll <= 0 && Array.isArray(axl) && axl.length === 0, { lay, axl });
        await p.context().close();
      }
      ctl('locale', '');
      // The add-on off: no box, the shipping address is filled by hand as before.
      c17('adr', '0', 'proxy');
      p = await f17Guest(context, F.url, 'f17same-off');
      R.check('f17-same: AdnADR off: no "Same as" box', await p.evaluate(() => document.querySelectorAll('.efb-addr-same').length === 0), null);
      await p.context().close();
    } finally {
      ctl('locale', '');
      c17('adr', '1', 'proxy');
      del(...made);
    }
  });

  /* ================================================================== p2va-qa */
  scenario('p2va-qa', 'P2-VERIFY-ADDR QA: two forms on one page in another theme, double clicks, a slow reverse lookup, the back button, odd input; "Send code" twice', async ({ context }) => {
    f17Setup();
    const made = [];
    const theme0 = wp('eval', 'echo get_stylesheet();').trim();
    try {
      wp('theme', 'activate', 'twentytwentythree');
      const A = c17('form', 'QA same', JSON.stringify([{ kind: 'address', format: 'ir', heading: 'Billing address' }, { kind: 'address', format: 'ir', heading: 'Shipping address', copy_from: 0 }])); made.push(A.form_id);
      const L = c17('form', 'QA locate', JSON.stringify([{ kind: 'address', format: 'ir', locate: 1 }])); made.push(L.form_id);
      const url = c17('page', 'QA two forms', A.form_id + ',' + L.form_id).url;
      const B = A.groups[0], SH = A.groups[1], G = L.groups[0];
      const sbox = `.efb-addr-same[data-grp="${SH.grp}"]`, lbox = `.efb-addr-locate[data-grp="${G.grp}"]`;
      c17('geo', 'clear');
      let p = await f17Guest(context, url, 'p2va-two', { geolocation: { latitude: 35.6892, longitude: 51.389 }, permissions: ['geolocation'] });
      const both = await p.evaluate((a) => ({ forms: document.querySelectorAll('[id^="body_efb_"]').length, same: !!document.querySelector(a.s), loc: !!document.querySelector(a.l) && !document.querySelector(a.l).hidden, theme: document.body.className.includes('wp-theme-twentytwentythree') || !!document.querySelector('link[href*="twentytwentythree"]') }), { s: sbox, l: lbox });
      R.check('p2va-qa: two forms on one page (Twenty Twenty-Three): the "Same as" box of one and the "Use my location" button of the other are both there', both.forms === 2 && both.same && both.loc, both);
      // A slow lookup and a double click: one request, "Finding…" and a busy button meanwhile, then filled.
      let browserCalls = 0;
      await p.route(/geo\/reverse|geo%2Freverse/, async (r) => { browserCalls++; await sleep(2500); return r.continue(); });
      await p.dblclick(lbox + ' .efb-adl-go');
      await sleep(700);
      const mid = await p.evaluate((b) => ({ s: document.querySelector(b + ' .efb-adl-status').textContent, busy: document.querySelector(b).getAttribute('aria-busy'), dis: document.querySelector(b + ' .efb-adl-go').disabled }), lbox);
      await p.waitForFunction((b) => /filled in/.test(document.querySelector(b + ' .efb-adl-status').textContent), lbox, { timeout: 20000 }).catch(() => null);
      await sleep(1200);
      const got = await valOf(p, G.parts), other = await valOf(p, B.parts);
      R.check('p2va-qa: a double click on "Use my location" with a slow answer: one request, "Finding your address…" and a busy, disabled button while waiting, then the parts of that form only', browserCalls === 1 && c17('geo').calls.length === 1 && /Finding/.test(mid.s) && mid.busy === 'true' && mid.dis && /Tehran/.test(got.city) && got.postal === '1234567890' && !other.postal, { browserCalls, server: c17('geo').calls.length, mid, got, other });
      // Odd input in the source, then a double click on the box: it ends unticked, the parts open.
      await p.selectOption(`[id="${B.parts.state}_options"]`, { index: 1 });
      await sleep(1500);
      await p.selectOption(`[id="${B.parts.city}_options"]`, { index: 1 });
      p.efbDialog = 0; p.on('dialog', (d) => { p.efbDialog++; d.dismiss().catch(() => null); });
      for (const [k, v] of [['street', '<img src=x onerror=alert(1)> خیابان «آزادی» & co'], ['plaque', '12'], ['postal', '1234567890']]) { await p.fill(`[id="${B.parts[k]}_"]`, v); await p.press(`[id="${B.parts[k]}_"]`, 'Tab'); }
      await p.dblclick(sbox + ' label');
      await sleep(1500);
      const dbl = await p.evaluate((a) => ({ cb: document.querySelector(a.b + ' input').checked, ro: document.getElementById(a.st + '_').readOnly, dis: document.getElementById(a.sv + '_options').disabled }), { b: sbox, st: SH.parts.street, sv: SH.parts.state });
      R.check('p2va-qa: a double click on "Same as": unticked again, the parts editable (never a ticked box with open parts or the reverse)', !dbl.cb && !dbl.ro && !dbl.dis, dbl);
      await p.click(sbox + ' label');
      await sleep(2500);
      const ship = await valOf(p, SH.parts), bill = await valOf(p, B.parts);
      R.check('p2va-qa: odd input (markup, quotes, &) is copied as text, the same as the billing field shows it, nothing runs', ship.street === bill.street && /خیابان «آزادی» & co$/.test(ship.street) && p.efbDialog === 0 && !(await p.evaluate(() => !!document.querySelector('img[src="x"]'))), { ship, bill, d: p.efbDialog });
      // The back button: away and back; the box and the parts agree.
      await p.goto(CFG.base + '/', { waitUntil: 'load' });
      await p.goBack({ waitUntil: 'load' });
      await p.waitForFunction(() => window.EFBNameAddr && document.querySelector('[id^="body_efb_"]'), null, { timeout: 20000 });
      await sleep(2500);
      const back = await p.evaluate((a) => { const cb = document.querySelector(a.b + ' input'); const st = document.getElementById(a.st + '_'); return { cb: cb.checked, ro: st.readOnly, v: st.value, src: document.getElementById(a.bs + '_').value }; }, { b: sbox, st: SH.parts.street, bs: B.parts.street });
      R.check('p2va-qa: back button: the box and the parts agree (ticked = locked with the billing values, unticked = open)', back.cb ? back.ro && back.v === back.src : !back.ro, back);
      await p.context().close();
    } finally {
      try { wp('theme', 'activate', theme0 || 'twentytwentyfive'); } catch (e) { /* keep going */ }
      ctl('locale', '');
      del(...made);
    }
    // F02: "Send code" clicked twice quickly sends one SMS.
    setupF02();
    const made2 = [];
    try {
      const F = form('F02 QA', [{ key: 'mob', type: 'mobile', name: 'Mobile', required: 1, otp_enabled: '1' }]);
      made2.push(F);
      ctl('f02-rows', String(F.form_id), 'reset');
      ctl('f02-sms', 'clear');
      const g = await guest(context, pageOf(F.form_id), 'p2va-f02', {}, true);
      let sends = 0;
      g.on('request', (r) => { if (/verify\/send|verify%2Fsend/.test(r.url()) && r.method() === 'POST') sends++; });
      await typeNumber(g, F.ids.mob, '+989121234567');
      await g.dblclick(byId(F.ids.mob + '_vrf-send'));
      await sleep(2500);
      R.check('p2va-qa: "Send code" double-clicked: one request, one SMS', sends === 1 && smsCount() === 1, { sends, sms: smsCount() });
      await g.context().close();
    } finally {
      del(...made2);
      teardownF02();
    }
  });
};
