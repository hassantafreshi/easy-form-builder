/**
 * Phase 2, batch P2-VERIFY-ADDR, on the real site, in Chromium (docs/feature-gaps/F02-verification-otp.fa.md and
 * F17-localized-name-address.fa.md, the "Phase 2" sections). SMS through the WP SMS stand-in (efb-e2e-f02.php),
 * CAPTCHA services through stand-in scripts (Playwright routes) and the siteverify mock (efb-e2e-f12b.php), the
 * reverse lookup through the Nominatim stand-in (efb-e2e-f17.php): no request leaves the machine.
 *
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
  const { scenario, R, ctl, wp, CFG, sleep, SHOT } = S;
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
  async function guest(context, url, label, opts) {
    const ctx = await context(opts || {}, label);
    await ctx.route(/^https:\/\/(www\.google\.com|www\.recaptcha\.net)\/recaptcha\//, (route) => route.fulfill({ status: 200, contentType: 'application/javascript', body: FAKE }));
    const g = await ctx.newPage();
    await g.goto(url, { waitUntil: 'load' });
    await g.waitForSelector('[id^="body_efb_"]', { state: 'attached', timeout: 20000 });
    await g.waitForFunction(() => window.EFBCaptcha && window.EFBVerify, null, { timeout: 20000 });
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
