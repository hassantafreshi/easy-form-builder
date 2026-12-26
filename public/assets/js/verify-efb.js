/**
 * F02 in the visitor's page: one-time codes for a mobile number or an e-mail address, and the
 * "type it twice" e-mail box. Spec: docs/feature-gaps/F02-verification-otp.fa.md (§3).
 *
 * UMD: window.EFBVerify in the page, require() in Node (the pure helpers are tested there; the
 * server twins are in includes/class-Emsfb-verification.php).
 *
 * State of a field (§3.2): idle → sending → code_sent → verifying → verified; expired and error
 * can go back to sending. The token is kept in memory only (never in web storage, never in the
 * answers), bound to the value it was issued for: a changed value drops it. The server decides
 * in any case (Verification::validate_submission()).
 *
 * Mixed scripts (an English sentence on a Persian page, a Persian page with a +98 number): the
 * status lines use unicode-bidi: plaintext (CSS) and every inserted value is a <bdi>.
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory(root || {});
  else root.EFBVerify = factory(root);
}(typeof window !== 'undefined' ? window : this, function (root) {
  'use strict';

  /* ================================================================ pure helpers */

  const EMAIL_MODES = ['none', 'retype', 'otp', 'retype_otp'];
  const STATES = ['idle', 'sending', 'code_sent', 'verifying', 'verified', 'expired', 'error'];
  const INVISIBLE = /[ ؜​-‏‪-‮⁠-⁩﻿]/g;

  function asciiDigits(s) {
    return String(s == null ? '' : s)
      .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06F0))
      .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
  }
  /** Only the digits of a typed or pasted code ("کد شما: ۱۲۳۴۵۶" → "123456"), at most len. */
  function codeDigits(s, len) {
    const d = asciiDigits(s).replace(/[^0-9]/g, '');
    return len ? d.slice(0, len) : d;
  }
  /** Verification::normalize_destination('sms'): E.164 or null. */
  function normPhone(raw) {
    let v = asciiDigits(raw).replace(INVISIBLE, '').trim();
    let plus = v.indexOf('+') === 0;
    if (!plus && v.indexOf('00') === 0) { v = v.slice(2); plus = true; }
    v = v.replace(/[^0-9]/g, '');
    if (!plus) return null;
    v = '+' + v;
    return /^\+[1-9][0-9]{7,14}$/.test(v) ? v : null;
  }
  /** Verification::normalize_destination('email'): the submit handler's normalization, lower case; null when invalid. */
  function normEmail(raw) {
    let v = asciiDigits(raw).replace(/＠/g, '@').replace(/[．。٫۔]/g, '.').replace(INVISIBLE, '').trim().toLowerCase();
    if (v.length > 254) return null;
    return /^[^\s@<>()",;:\\[\]]+@[a-z0-9¡-￿](?:[a-z0-9¡-￿-]*[a-z0-9¡-￿])?(?:\.[a-z0-9¡-￿](?:[a-z0-9¡-￿-]*[a-z0-9¡-￿])?)+$/.test(v) ? v : null;
  }
  function normDest(channel, raw) {
    return channel === 'sms' ? normPhone(raw) : (channel === 'email' ? normEmail(raw) : null);
  }
  /** ASCII digits in the page language's digits (fa: ۰-۹, ar: ٠-٩). */
  function localDigits(s, locale) {
    const l = String(locale || '').toLowerCase();
    if (l.indexOf('fa') === 0) return String(s).replace(/[0-9]/g, (d) => String.fromCharCode(0x06F0 + Number(d)));
    if (l === 'ar' || l.indexOf('ar_') === 0 || l.indexOf('ar-') === 0 || l === 'ary') return String(s).replace(/[0-9]/g, (d) => String.fromCharCode(0x0660 + Number(d)));
    return String(s);
  }
  /** QA r20 U1: one unit of a wait in the form of its own count ("٣ ساعات", "ساعتين"). Twin: Verification::unit(). */
  function unit(u, k, n) {
    const x = u[k + 'x'];
    return String(x && x[n] != null ? x[n] : u[k]).split('%s').join(String(n));
  }
  /**
   * R6 G2-3: "4 min", "22 h 39 min" (minutes rounded up; hm / m = the phrases vrfHMin / vrfMin). Twin:
   * Verification::duration(). QA r20 U1: u = WordPress' units (window.efb_vrf_units, emsfb_wait_units_efb()): each
   * count in its own form ("٢١ ساعة ٣٠ دقيقة", "٤ دقائق", "ساعتين") when the phrases are the ones made of them.
   */
  function fmtWait(sec, hm, m, u) {
    const n = Math.max(1, Math.ceil((Number(sec) || 0) / 60));
    const ok = !!u && typeof u === 'object' && typeof u.h === 'string' && typeof u.m === 'string';
    if (ok && n >= 60 && hm === u.hm) return unit(u, 'h', Math.floor(n / 60)) + (n % 60 ? ' ' + unit(u, 'm', n % 60) : '');
    if (ok && n < 60 && m === u.m) return unit(u, 'm', n);
    return String(n >= 60 ? hm || '%1$s h %2$s min' : m || '%s min').replace('%1$s', Math.floor(n / 60)).replace('%2$s', n % 60).replace('%s', n);
  }
  /** The resend countdown: 59 → "0:59", 125 → "2:05"; an hour or more as fmtWait(). */
  function fmtTime(sec, hm, m, u) {
    sec = Math.max(0, Math.floor(Number(sec) || 0));
    if (sec >= 3600) return fmtWait(sec, hm, m, u);
    return Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');
  }
  /** Splits a phrase with %s / %1$s / %2$s into text parts and value indexes: [{t:'…'}, {v:0}, …]. */
  function parts(tpl) {
    const out = [];
    const re = /%(\d)\$s|%s/g;
    let last = 0; let auto = 0; let m;
    tpl = String(tpl == null ? '' : tpl);
    while ((m = re.exec(tpl))) {
      if (m.index > last) out.push({ t: tpl.slice(last, m.index) });
      out.push({ v: m[1] ? Number(m[1]) - 1 : auto++ });
      last = m.index + m[0].length;
    }
    if (last < tpl.length) out.push({ t: tpl.slice(last) });
    return out;
  }
  /** The plain text of a phrase with its values isolated (FSI … PDI), for aria and tests. */
  function fill(tpl, vals) {
    return parts(tpl).map((p) => (p.t !== undefined ? p.t : '⁨' + String(vals[p.v] == null ? '' : vals[p.v]) + '⁩')).join('');
  }
  function iso(v) {
    const list = Array.isArray(v) ? v : String(v == null ? '' : v).split(/[\s,]+/);
    const out = [];
    list.forEach((c) => { c = String(c).trim().toLowerCase(); if (/^[a-z]{2}$/.test(c) && out.indexOf(c) === -1) out.push(c); });
    return out;
  }
  function on(v) { return v === 1 || v === '1' || v === true || v === 'true'; }
  function plain(v, max) {
    if (v == null || typeof v === 'object') return '';
    return String(v).replace(/<[^>]*>/g, '').replace(/["<>]/g, '').replace(/\s+/g, ' ').trim().slice(0, max);
  }
  /** Verification::sanitize_key() (save rule of one field key; iso list checked against the server's table there). */
  function sanitizeKey(k, v) {
    switch (k) {
      case 'otp_enabled':
      case 'otp_skip_account': return on(typeof v === 'string' ? v.trim().toLowerCase() : v) ? '1' : '0';
      case 'otp_channel': return 'sms';
      case 'otp_required_when':
      case 'email_otp_required_when': return v === 'always' ? 'always' : 'filled';
      case 'email_confirm_mode': return EMAIL_MODES.indexOf(v) !== -1 ? v : 'none';
      case 'otp_countries': return iso(v).slice(0, 60);
      case 'otp_btn_label':
      case 'email_retype_label': return plain(v, 60);
      case 'email_otp_subject': return plain(v, 150);
      case 'email_otp_body': {
        if (v == null || typeof v === 'object') return '';
        let t = String(v).replace(/\r\n|\r|\n/g, '@n#').replace(/<[^>]*>/g, '').replace(/["<>]/g, '').replace(/[ \t]+/g, ' ');
        return t.slice(0, 1000).trim();
      }
    }
    return '';
  }
  function emailMode(f) {
    const m = f && typeof f.email_confirm_mode === 'string' ? f.email_confirm_mode : 'none';
    return EMAIL_MODES.indexOf(m) !== -1 ? m : 'none';
  }
  /** Verification::field_spec(). */
  function fieldSpec(f) {
    if (!f || typeof f !== 'object') return null;
    if (f.type === 'mobile' && on(f.otp_enabled)) return { channel: 'sms', otp: true, retype: false, when: f.otp_required_when === 'always' ? 'always' : 'filled', skip: on(f.otp_skip_account) };
    if (f.type === 'email' && emailMode(f) !== 'none') {
      const m = emailMode(f);
      return { channel: 'email', otp: m === 'otp' || m === 'retype_otp', retype: m === 'retype' || m === 'retype_otp', when: f.email_otp_required_when === 'always' ? 'always' : 'filled', skip: on(f.otp_skip_account) };
    }
    return null;
  }
  /** The state machine of §3.2 (pure): the next state of a field, or the same one when the event does not apply. */
  function reduce(state, ev) {
    switch (ev) {
      case 'send': return ['idle', 'expired', 'error', 'code_sent'].indexOf(state) !== -1 ? 'sending' : state;
      case 'sent': return state === 'sending' ? 'code_sent' : state;
      case 'send_failed': return state === 'sending' ? 'error' : state;
      case 'send_kept': return state === 'sending' ? 'code_sent' : state; // QA r12 V1: a refused resend keeps the code sent
      case 'check': return state === 'code_sent' ? 'verifying' : state;
      case 'wrong': return state === 'verifying' ? 'code_sent' : state;
      case 'ok': return state === 'verifying' ? 'verified' : state;
      case 'locked': return 'error';
      case 'expire': return ['code_sent', 'verifying', 'verified'].indexOf(state) !== -1 ? 'expired' : state;
      case 'edit':
      case 'value_changed': return 'idle';
    }
    return state;
  }

  /** Review 2 S15: how long the page keeps a pass (seconds; 30 s before the server's end); 0 or less: drop it now. */
  function passSeconds(ttl) {
    const n = ttl === undefined || ttl === null || ttl === '' ? 1200 : Number(ttl);
    return (Number.isFinite(n) ? n : 1200) - 30;
  }
  /** Review 2 S13: whether a solved token goes back for the next try (refused before the CAPTCHA was checked). */
  function tokenBack(cp, code, data) {
    return !!(cp && cp.captcha) && String(code || '').indexOf('efb_captcha_') !== 0 && !(data && typeof data.captcha_pass === 'string');
  }
  const api = { asciiDigits, codeDigits, normPhone, normEmail, normDest, localDigits, fmtTime, fmtWait, parts, fill, sanitizeKey, fieldSpec, emailMode, reduce, passSeconds, tokenBack, STATES, EMAIL_MODES };
  if (typeof document === 'undefined') return api;

  /* ================================================================ page runtime */

  const ctrls = {}; // "fid|vid" → control
  const T = (k, fb) => {
    const sources = [root.efb_var && root.efb_var.text, root.ajax_object_efm && root.ajax_object_efm.text, root.efb_vrf_text]; // efb_vrf_text: Verification::page_texts()
    for (const s of sources) { if (s && typeof s[k] === 'string' && s[k] !== '') return s[k]; }
    return fb;
  };
  const locale = () => (root.efb_var && (root.efb_var.wp_lan || root.efb_var.language)) || (root.ajax_object_efm && root.ajax_object_efm.language) || document.documentElement.lang || 'en';
  const restUrl = () => (root.efb_request_health && root.efb_request_health.rest_url) || ((root.efb_var && root.efb_var.rest_url) ? root.efb_var.rest_url + 'Emsfb/v1/' : '/wp-json/Emsfb/v1/');

  /** Fills an element with a phrase whose values are <bdi> (text only, never HTML). */
  function setMixed(el, tpl, vals) {
    if (!el) return;
    el.textContent = '';
    parts(tpl).forEach((p) => {
      if (p.t !== undefined) { el.appendChild(document.createTextNode(p.t)); return; }
      const b = document.createElement('bdi');
      const v = vals[p.v];
      if (v && typeof v === 'object') { b.setAttribute('dir', v.dir || 'auto'); b.textContent = String(v.text); } else { b.textContent = String(v == null ? '' : v); }
      el.appendChild(b);
    });
  }

  function fieldRow(fid, vid) {
    try {
      const rows = typeof root.get_structure_by_form_id_efb === 'function' ? root.get_structure_by_form_id_efb(fid) : root.valj_efb;
      return (rows || []).find((x) => x && x.id_ === vid) || null;
    } catch (e) { return null; }
  }
  function fieldName(c) {
    const row = fieldRow(c.fid, c.vid);
    if (row && row.name) return String(row.name);
    const lab = document.getElementById(c.vid + '_lab');
    return lab ? lab.textContent.replace(/\*\s*$/, '').trim() : c.vid;
  }

  /** The current value of the field as the server will normalize it (null = not a valid destination). */
  function currentValue(c) {
    if (!c.input) return null;
    if (c.channel === 'sms') {
      let iti = null;
      try { iti = root.intlTelInput && typeof root.intlTelInput.getInstance === 'function' ? root.intlTelInput.getInstance(c.input) : null; } catch (e) { iti = null; }
      if (iti && typeof iti.getNumber === 'function') {
        if (c.input.value.trim() === '') return null;
        if (typeof iti.isValidNumber === 'function' && iti.isValidNumber() === false) return null;
        return normPhone(iti.getNumber());
      }
      return normPhone(c.input.value);
    }
    return normEmail(c.input.value);
  }
  function rawEmpty(c) { return !c.input || String(c.input.value || '').trim() === ''; }

  function emit(c) {
    try { document.dispatchEvent(new CustomEvent('efb:verify-state', { detail: { form_id: c.fid, field_id: c.vid, channel: c.channel, state: c.state } })); } catch (e) { /* old browsers */ }
  }
  function setState(c, s) {
    if (c.state === s) return;
    c.state = s;
    if (c.wrap) c.wrap.setAttribute('data-state', s);
    emit(c);
  }
  function showError(c, text) {
    if (!c.err) return;
    c.err.textContent = text || '';
    c.err.hidden = !text;
  }
  function stopTimers(c) {
    if (c.timer) { clearInterval(c.timer); c.timer = null; }
    if (c.ttlTimer) { clearTimeout(c.ttlTimer); c.ttlTimer = null; }
    if (c.helpTimer) { clearTimeout(c.helpTimer); c.helpTimer = null; }
  }
  function abortOtp(c) {
    if (c.otpAbort) { try { c.otpAbort.abort(); } catch (e) { /* ignore */ } c.otpAbort = null; }
  }
  function refreshSend(c) {
    if (!c.send) return;
    const v = currentValue(c);
    const match = !c.retype || confirmMatches(c);
    const busy = c.state === 'sending' || c.state === 'verifying' || c.state === 'verified' || c.state === 'code_sent';
    const offline = typeof navigator !== 'undefined' && navigator.onLine === false;
    // R11 V1: a new address refused for today keeps Send off for that address only (one already sent a code can go).
    c.send.disabled = !(v && match && !busy && !offline && !c.locked && !(c.lockedValue && v === c.lockedValue));
  }
  function confirmMatches(c) {
    if (!c.confirm) return true;
    const a = normEmail(c.input ? c.input.value : '');
    const b = normEmail(c.confirm.value);
    return !!a && a === b;
  }

  /** Back to idle: the token is dropped, the code box closes, the main input is editable again. */
  function reset(c, keepError) {
    stopTimers(c);
    abortOtp(c);
    c.token = null; c.verifiedValue = null; c.challenge = null; c.exempt = false;
    if (c.box) c.box.hidden = true;
    if (c.code) { c.code.value = ''; c.code.removeAttribute('aria-invalid'); }
    if (c.input) { c.input.readOnly = false; c.input.classList.remove('efb-vrf-done'); }
    if (c.status) c.status.textContent = '';
    if (!keepError) showError(c, '');
    if (c.send) c.send.hidden = false;
    setState(c, 'idle');
    refreshSend(c);
  }

  async function post(c, route, body) {
    const fid = Number(c.fid);
    let rt = null;
    try { rt = root.EFBRuntime ? await root.EFBRuntime.prepare(fid) : null; } catch (e) { const er = new Error(e.message || ''); er.code = e.code || 'efb_context_expired'; er.status = e.status || 409; throw er; }
    if (!rt || !rt.runtime_token) { const er = new Error(T('nonceExpired', 'Your session has expired. Please refresh the page and try again.')); er.code = 'efb_context_expired'; er.status = 409; throw er; }
    let r;
    try {
      r = await fetch(restUrl() + route, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': rt.nonce, 'sid': rt.sid, 'form-id': String(fid) },
        // F12: the form's hidden trap field travels with a code request too (a bot filling every field is refused).
        body: JSON.stringify(Object.assign({ form_id: fid, field_id: c.vid, runtime_token: rt.runtime_token }, (() => { try { const hp = root.document && root.document.getElementById('efb-hp-' + fid); return hp ? { efb_hp: String(hp.value || '') } : {}; } catch (e) { return {}; } })(), body)),
      });
    } catch (e) {
      if (root.EFBRequestHealth) root.EFBRequestHealth.report('verify', 0);
      const er = new Error(T('vrfFailed', 'We could not send the code. Please try again shortly.')); er.code = 'network'; er.status = 0; throw er;
    }
    let j = null;
    try { j = await (window.efb_json_efb ? window.efb_json_efb(r) : r.json()); } catch (e) { j = null; }
    // A refusal is HTTP 200 with success:false (the plugin's envelope; Verification::envelope()), its meaning in status.
    if (!r.ok || !j || j.success === false) {
      const status = j && j.success === false && j.status ? Number(j.status) : r.status;
      if (status >= 500 && root.EFBRequestHealth) root.EFBRequestHealth.report('verify', status);
      const er = new Error((j && (j.message || (j.data && j.data.m))) || T('vrfFailed', 'We could not send the code. Please try again shortly.'));
      er.code = j && j.code; er.status = status;
      er.data = Object.assign({}, (j && j.data) || {}, j && j.retry_after !== undefined ? { retry_after: j.retry_after } : {}, j && j.attempts_left !== undefined ? { attempts_left: j.attempts_left } : {}, j && typeof j.limit === 'string' ? { limit: j.limit } : {}, j && typeof j.captcha_pass === 'string' ? { captcha_pass: j.captcha_pass, captcha_pass_ttl: j.captcha_pass_ttl } : {});
      if ((er.code === 'efb_context_expired' || er.code === 'efb_identity_changed') && root.EFBRuntime && typeof root.EFBRuntime.reset === 'function') root.EFBRuntime.reset(fid);
      throw er;
    }
    return j || {};
  }

  function startCountdown(c, seconds) {
    if (c.timer) clearInterval(c.timer);
    let left = Math.max(0, Number(seconds) || 0);
    const tick = () => {
      if (!c.timerEl) return;
      if (left <= 0) {
        clearInterval(c.timer); c.timer = null;
        c.timerEl.textContent = '';
        if (c.resend) { c.resend.disabled = false; c.resend.hidden = false; }
        if (c.status) c.status.setAttribute('aria-live', 'polite'); // the end of the wait is announced once (the button appears)
        return;
      }
      setMixed(c.timerEl, T('vrfResendIn', 'Resend in %s'), [{ text: localDigits(fmtTime(left, T('vrfHMin', '%1$s h %2$s min'), T('vrfMin', '%s min'), root.efb_vrf_units), locale()), dir: left >= 3600 ? 'auto' : 'ltr' }]);
      left--;
    };
    // While the wait runs only "Resend in m:ss" shows (not announced every second: the timer is aria-hidden).
    if (c.resend) { c.resend.disabled = true; c.resend.hidden = true; }
    tick();
    c.timer = setInterval(tick, 1000);
  }

  /** WebOTP (Chrome on Android): fill the code from the SMS; aborted on edit, verify or leaving the page. */
  function startWebOtp(c) {
    abortOtp(c);
    if (c.channel !== 'sms' || !('OTPCredential' in root) || !navigator.credentials || typeof AbortController === 'undefined') return;
    const ac = new AbortController();
    c.otpAbort = ac;
    navigator.credentials.get({ otp: { transport: ['sms'] }, signal: ac.signal }).then((otp) => {
      if (!otp || !otp.code || c.state !== 'code_sent' || c.otpAbort !== ac) return;
      c.code.value = codeDigits(otp.code, c.len);
      check(c);
    }).catch(() => { /* silent by design (§3.6) */ });
  }

  /* F02 phase 2 (P2-1): the form's CAPTCHA comes before any code, for every provider, and one solve covers the code
     and the final submit. verify/send gives back a signed pass once the CAPTCHA passed; while it lives the form's
     widget is hidden ("Security check complete.") and the submit sends the pass in its place, once (the server's
     efb_captcha_pre_verify). EFBCaptcha's needsWidgetToken / beforeSend / reset are wrapped here, so captcha-efb.js
     stays as it is. A widget on a later step gets a copy in the code block; once solved the request goes on (the
     question CAPTCHA "solves" on every key, so there the visitor presses Send again). */
  const cpTok = {}; const cpPass = {};
  function cpBox(fid) { return document.querySelector('.efb-captcha[data-provider][data-formid="' + Number(fid) + '"]'); }
  function cpWidget(cap, fid) { return !!cpBox(fid) && !(typeof cap.isInvisible === 'function' && cap.isInvisible(fid)); }
  function cpProvider(el) { return el ? String(el.getAttribute('data-provider') || '') : ''; }
  function passOf(fid) { const p = cpPass[Number(fid)]; return p && p.e > Date.now() ? p.v : ''; }
  function cpDropInline(fid) {
    document.querySelectorAll('.efb-captcha[data-efb-inline="' + Number(fid) + '"]').forEach((el) => { const w = el.closest('.efb-captcha-inline'); (w || el).remove(); });
    forForm(fid).forEach((c) => { c.cpTok = ''; });
  }
  function cpHook(cap) {
    if (cap._efbVp) return;
    cap._efbVp = 1;
    const nw = cap.needsWidgetToken; const bs = cap.beforeSend; const rs = cap.reset;
    cap.needsWidgetToken = (fid) => !passOf(fid) && nw(fid);
    cap.beforeSend = async (data, fid) => { const p = passOf(fid); if (p && cpWidget(cap, fid)) { data.valid = p; return true; } return bs(data, fid); };
    cap.reset = (fid, ctx) => {
      const n = Number(fid); const p = cpPass[n];
      if (p) {
        clearTimeout(p.t); delete cpPass[n];
        const el = cpBox(n);
        if (el) { el.hidden = false; try { cap.message(el, ''); } catch (e) { /* ignore */ } }
      }
      if (n > 0) delete cpTok[n];
      return rs(fid, ctx);
    };
  }
  /** A pass in the answer (verify/send after the CAPTCHA passed) stands for the form's widget until it ends. */
  function keepPass(c, d) {
    const cap = root.EFBCaptcha; const fid = Number(c.fid);
    if (!d || typeof d.captcha_pass !== 'string' || d.captcha_pass.indexOf('efbvp1.') !== 0 || !cap || !cpWidget(cap, fid)) return;
    cpHook(cap);
    // Review 2 S15: the pass's own time left (a pass used again is not given a new lifetime); none left: a fresh solve.
    const sec = passSeconds(d.captcha_pass_ttl);
    if (cpPass[fid]) clearTimeout(cpPass[fid].t);
    if (sec <= 0) { delete cpPass[fid]; try { cap.reset(fid); } catch (e) { /* ignore */ } return; }
    cpPass[fid] = { v: d.captcha_pass, e: Date.now() + sec * 1000, t: setTimeout(() => cap.reset(fid), sec * 1000) };
    delete cpTok[fid];
    cpDropInline(fid);
    const el = cpBox(fid);
    if (el) { el.hidden = true; try { cap.message(el, T('vrfCaptchaDone', 'Security check complete.'), 'ok'); } catch (e) { /* ignore */ } }
  }
  /** The copy of the form's widget inside this code block (the form's own is on a later step). */
  function cpInline(cap, c) {
    const fid = Number(c.fid); const src = cpBox(fid);
    if (!src || !c.wrap) return null;
    let el = c.wrap.querySelector('.efb-captcha[data-efb-inline]');
    if (el) return el;
    const id = c.vid + '_vrf-cp';
    const w = document.createElement('div');
    w.className = 'efb row mx-0 efb-captcha-box efb-captcha-inline';
    w.id = id; w.tabIndex = -1;
    w.setAttribute('role', 'group');
    w.setAttribute('aria-labelledby', id + '-l');
    const lb = document.createElement('span');
    lb.className = 'efb efb-sr-only'; lb.id = id + '-l'; lb.textContent = T('captchaLabel', 'Security check');
    el = document.createElement('div');
    el.className = src.className;
    ['data-provider', 'data-sitekey', 'data-lang', 'data-efb-captcha', 'data-ctx'].forEach((k) => { const v = src.getAttribute(k); if (v !== null) el.setAttribute(k, v); });
    el.setAttribute('data-efb-inline', String(fid));
    el._vis = 1;
    const m = document.createElement('small');
    m.className = 'efb efb-captcha-msg'; m.setAttribute('role', 'status'); m.setAttribute('aria-live', 'polite');
    w.append(lb, el, m);
    // captcha-efb.js hands a solved token to el._res (and nowhere else): it is re-armed for a later solve.
    const arm = () => { el._res = (t) => { arm(); c.cpTok = t || ''; if (t && cpProvider(el) !== 'question' && (c.state === 'idle' || c.state === 'error' || c.state === 'code_sent') && c.cpWait) send(c); }; };
    arm();
    // After the sentence that asks for it (read first), inside the code block.
    if (c.err && c.err.parentNode) c.err.parentNode.insertBefore(w, c.err.nextSibling); else c.wrap.appendChild(w);
    try { if (!cap.render(el, 1)) cap.scan(); } catch (e) { /* the observer of captcha-efb.js draws it */ }
    return el;
  }
  if (typeof document !== 'undefined') {
    // The form's own widget solved (captcha-efb.js efb:captcha): its token is the next code request's; a block that
    // waited for it goes on.
    document.addEventListener('efb:captcha', (e) => {
      const d = (e && e.detail) || {}; const fid = Number(d.formId);
      if (!(fid > 0) || !d.token || d.ctx === 'tracker') return;
      cpTok[fid] = d.token;
      forForm(fid).forEach((c) => { if (c.cpWait && cpProvider(cpBox(fid)) !== 'question' && (c.state === 'idle' || c.state === 'error' || c.state === 'code_sent')) send(c); });
    });
  }
  /**
   * What a code request sends for the form's CAPTCHA: {} (none), {captcha} (a fresh or solved token), {captcha_pass}
   * (this session's pass) or {wait: el} (a widget to solve first: the form's own when it is on screen, else a copy).
   */
  async function captchaProof(c) {
    const cap = root.EFBCaptcha; const fid = Number(c.fid);
    if (!cap || !cpBox(fid)) return {};
    if (!cpWidget(cap, fid)) {
      let t = '';
      try { t = typeof cap.otpToken === 'function' ? await cap.otpToken(fid, 'efb_otp') : ''; } catch (e) { t = ''; }
      return t ? { captcha: t } : {};
    }
    const p = passOf(fid);
    if (p) return { captcha_pass: p };
    if (c.cpTok) { const t = c.cpTok; c.cpTok = ''; return { captcha: t, src: 'inline' }; }
    if (cpTok[fid]) { const t = cpTok[fid]; delete cpTok[fid]; return { captcha: t, src: 'main' }; }
    const main = cpBox(fid);
    if (main && !main.hidden && main.offsetParent !== null && !main.closest('.d-none')) return { wait: main };
    const el = cpInline(cap, c);
    return el ? { wait: el } : {};
  }

  /** The code's lifetime on this page: the field becomes "expired" when it ends (the server decides anyway). */
  function armTtl(c, ms) {
    if (c.ttlTimer) clearTimeout(c.ttlTimer);
    c.ttlTimer = setTimeout(() => {
      if (c.state !== 'code_sent' && c.state !== 'verifying') return;
      setState(c, 'expired');
      abortOtp(c);
      showError(c, T('vrfExpired', 'The code has expired. Please request a new one.'));
      if (c.resend) { c.resend.disabled = false; c.resend.hidden = false; }
    }, Math.max(0, ms));
  }
  /** A wait or a limit the server gave: Send stays off until it ends (R11 V1: a new address refused today, that address only). */
  function lockFor(c, e, v) {
    if (e.code !== 'efb_verify_cooldown' && e.code !== 'efb_verify_limit') return 0;
    const wait = Number(e.data && e.data.retry_after) || 60;
    const msg = c.lockMsg = e.message || '';
    c.lockUntil = Date.now() + Math.min(wait, 86400) * 1000;
    // QA r12 V3: when the limit ends, its sentence goes too (Send is on again).
    const over = () => { if (c.lockMsg === msg) { if (c.err && !c.err.hidden && c.err.textContent === msg) showError(c, ''); c.lockMsg = ''; } refreshSend(c); };
    if (e.data && e.data.limit === 'new_address') {
      c.lockedValue = v;
      setTimeout(() => { if (c.lockedValue === v) c.lockedValue = null; over(); }, Math.min(wait, 86400) * 1000);
    } else {
      c.locked = true;
      setTimeout(() => { c.locked = false; over(); }, Math.min(wait, 86400) * 1000);
    }
    return wait;
  }
  /**
   * QA r12 V1 (decisions 22, 23): the server refuses a resend (a wait, the daily limit, the CAPTCHA, a blocked request,
   * no sending today) BEFORE it replaces the pending code (Verification::send_code(): limits, then supersede()), and
   * after a network error the code sent before is most likely still the pending one. Such a refusal keeps it usable.
   * Not kept: the provider failed after a new code replaced it, too many attempts, a session that changed.
   */
  function keepsCode(e) {
    return ['efb_verify_provider', 'efb_verify_locked', 'efb_verify_expired', 'efb_context_expired', 'efb_identity_changed'].indexOf(String(e && e.code || '')) === -1;
  }

  async function send(c) {
    if (c.blocked) { showBlocked(c); return; } // QA g3 round 2: the plan cannot send this code: no request, one kind sentence
    const v = currentValue(c);
    if (!v) { showError(c, T('vrfDestination', 'Please enter a valid number or address first.')); return; }
    if (typeof navigator !== 'undefined' && navigator.onLine === false) { showError(c, T('offlineMSend', 'You are offline. Please connect to the internet and try again.')); return; }
    if (c.countries.length && c.channel === 'sms' && !countryOk(c)) { showError(c, T('vrfCountry', 'Verification codes cannot be sent to this country.')); return; }
    // QA r12 V1: a resend while a code is pending: what to give back if the resend is refused.
    const had = c.state === 'code_sent' && c.challenge && (c.expiresAt || 0) > Date.now()
      ? { status: c.status ? Array.prototype.map.call(c.status.childNodes, (n) => n.cloneNode(true)) : null } : null;
    stopTimers(c);
    showError(c, '');
    setState(c, reduce(c.state, 'send'));
    if (c.send) c.send.disabled = true;
    if (c.status) c.status.textContent = T('vrfSending', 'Sending code…');
    try {
      // F12b / F02 phase 2: the form's CAPTCHA comes before any code (every provider). An invisible one gives a token
      // for the action efb_otp; a widget sends its solved token or this session's pass, else its copy opens here and
      // the request goes on once it is solved (the question CAPTCHA: the visitor presses Send again).
      const cp = await captchaProof(c);
      c.cpWait = !!(cp && cp.wait);
      if (c.cpWait && had && c.challenge && (c.expiresAt || 0) > Date.now()) {
        // QA r13 V3: a resend that needs a new security check keeps the code already sent usable (Verify works);
        // the resend goes on by itself once the check is solved.
        setState(c, reduce(c.state, 'send_kept'));
        if (c.status) { c.status.textContent = ''; if (had.status) had.status.forEach((n) => c.status.appendChild(n)); }
        showError(c, T('vrfCaptchaFirst', 'Complete the security check first, then we will send your code.'));
        armTtl(c, c.expiresAt - Date.now());
        if (c.resend) { c.resend.disabled = false; c.resend.hidden = false; }
        try { const b = cp.wait.closest('.efb-captcha-box'); if (b) b.focus(); } catch (e) { /* ignore */ }
        return;
      }
      if (c.cpWait) {
        setState(c, 'idle');
        if (c.status) c.status.textContent = '';
        showError(c, T('vrfCaptchaFirst', 'Complete the security check first, then we will send your code.'));
        refreshSend(c);
        try { const b = cp.wait.closest('.efb-captcha-box'); if (b) b.focus(); } catch (e) { /* ignore */ }
        return;
      }
      let j;
      try {
        j = await post(c, 'verify/send', Object.assign({ destination: v, channel: c.channel, lang: (root.efb_var && root.efb_var.wp_lan) || '' }, cp.captcha ? { captcha: cp.captcha, request_id: (root.crypto && root.crypto.randomUUID) ? root.crypto.randomUUID() : '' } : {}, cp.captcha_pass ? { captcha_pass: cp.captcha_pass } : {}));
      } catch (e) {
        keepPass(c, e.data);
        // The token or pass was not taken: a fresh solve (the form's widget is reset, a copy here is drawn again).
        if (String(e.code || '').indexOf('efb_captcha_') === 0 && root.EFBCaptcha) {
          try { if (cp.captcha_pass || !c.wrap.querySelector('[data-efb-inline]')) root.EFBCaptcha.reset(Number(c.fid)); } catch (x) { /* ignore */ }
          cpDropInline(Number(c.fid));
        } else if (tokenBack(cp, e.code, e.data)) {
          // Review 2 S13: refused before the CAPTCHA was checked (a wait, a limit, the network): the solved token is
          // kept for the next try, so the visitor is not asked to solve a widget that already shows as solved.
          if (cp.src === 'inline') c.cpTok = cp.captcha; else cpTok[Number(c.fid)] = cp.captcha;
        }
        throw e;
      }
      keepPass(c, j);
      c.unavailable = false;
      c.parked = null;
      c.challenge = String(j.challenge_id || '');
      c.sentValue = v;
      c.len = Number(j.code_length) || c.len;
      if (c.code) c.code.setAttribute('maxlength', String(c.len));
      setState(c, 'code_sent');
      if (c.input) c.input.readOnly = true;
      if (c.send) c.send.hidden = true;
      if (c.box) c.box.hidden = false;
      setMixed(c.status, c.channel === 'sms' ? T('vrfSentSms', 'We sent a %1$s-digit code to %2$s.') : T('vrfSentEmail', 'We emailed a %1$s-digit code to %2$s. Check your spam folder too.'),
        [{ text: localDigits(String(c.len), locale()), dir: 'auto' }, { text: String(j.masked || ''), dir: 'ltr' }]);
      startCountdown(c, Number(j.resend_after) || 60);
      c.expiresAt = Date.now() + (Number(j.expires_in) || 300) * 1000;
      armTtl(c, c.expiresAt - Date.now());
      if (c.help) { c.help.hidden = true; c.helpTimer = setTimeout(() => { if (c.help && c.state === 'code_sent') c.help.hidden = false; }, 30000); }
      if (c.code) { c.code.value = ''; try { c.code.focus({ preventScroll: false }); } catch (e) { c.code.focus(); } }
      startWebOtp(c);
    } catch (e) {
      if (had && keepsCode(e) && c.challenge && (c.expiresAt || 0) > Date.now() && currentValue(c) === c.sentValue) {
        // QA r12 V1: the resend was refused, the code already sent still works: the field stays "code sent", the
        // refusal is said in the block, focus goes to the code box, Resend comes back when the wait ends.
        setState(c, reduce(c.state, 'send_kept'));
        if (c.status) { c.status.textContent = ''; if (had.status) had.status.forEach((n) => c.status.appendChild(n)); }
        showError(c, e.message);
        armTtl(c, c.expiresAt - Date.now());
        const wait = lockFor(c, e, v);
        if (wait > 0) startCountdown(c, wait);
        else if (c.resend) { c.resend.disabled = false; c.resend.hidden = false; }
        if (c.code) { try { c.code.focus({ preventScroll: false }); } catch (x) { c.code.focus(); } }
        return;
      }
      if (had) {
        // The pending code ended with this refusal: the field is not left waiting for it (the address can be edited).
        c.challenge = null; abortOtp(c);
        if (c.box) c.box.hidden = true;
        if (c.input) c.input.readOnly = false;
      }
      setState(c, 'error');
      if (c.status) c.status.textContent = '';
      showError(c, e.message);
      if (e.code === 'efb_verify_locked') c.locked = true;
      // QA g3: the site cannot send codes now (its plan, its set-up): Send says so again instead of "Please verify".
      c.unavailable = e.code === 'efb_verify_unavailable';
      lockFor(c, e, v);
      if (c.send) c.send.hidden = false;
      refreshSend(c);
      // R7 C3: the sentence is read and keyboard users stay in the block: focus goes to it when the service refused
      // the site's keys (sending again cannot help) or when focus fell out of the block (Send was disabled meanwhile).
      const a = root.document && root.document.activeElement;
      if (c.err && !c.err.hidden && (e.code === 'efb_captcha_config' || !a || a === root.document.body || a.disabled)) { c.err.setAttribute('tabindex', '-1'); try { c.err.focus(); } catch (x) { /* ignore */ } }
    }
  }

  /** The country the phone widget selected is one of the field's (the server decides anyway: Verification::country_allowed). */
  function countryOk(c) {
    let iti = null;
    try { iti = root.intlTelInput && typeof root.intlTelInput.getInstance === 'function' ? root.intlTelInput.getInstance(c.input) : null; } catch (e) { iti = null; }
    const data = iti && typeof iti.getSelectedCountryData === 'function' ? iti.getSelectedCountryData() : null;
    if (!data || !data.iso2) return true;
    return c.countries.indexOf(String(data.iso2).toLowerCase()) !== -1;
  }

  async function check(c) {
    if (!c.code || (c.state !== 'code_sent')) return;
    const code = codeDigits(c.code.value, c.len);
    c.code.value = code;
    if (code.length !== c.len) { c.code.setAttribute('aria-invalid', 'true'); try { c.code.focus(); } catch (e) { /* ignore */ } return; }
    setState(c, reduce(c.state, 'check'));
    c.code.disabled = true;
    if (c.checkBtn) c.checkBtn.disabled = true;
    navWait(c.fid, true);
    // QA r19 U4: a wrong code puts the focus back in the code box, once it takes input again (a disabled box does not
    // take the focus, which then fell to the page body).
    let refocus = false;
    try {
      const j = await post(c, 'verify/check', { challenge_id: c.challenge, code: code });
      // A value changed while the request ran keeps nothing.
      if (currentValue(c) !== c.sentValue) { reset(c); return; }
      c.token = String(j.token || '');
      c.verifiedValue = c.sentValue;
      stopTimers(c);
      abortOtp(c);
      setState(c, 'verified');
      showError(c, '');
      if (c.box) c.box.hidden = true;
      if (c.input) { c.input.readOnly = false; c.input.classList.add('efb-vrf-done'); c.input.classList.remove('border-danger'); }
      if (c.status) { c.status.textContent = ''; const ok = document.createElement('span'); ok.className = 'efb efb-vrf-ok'; ok.textContent = T('vrfVerified', 'Verified'); c.status.appendChild(ok); }
      if (c.send) c.send.hidden = true;
      if (typeof root.sendback_state_handler_efb_v4 === 'function') { try { root.sendback_state_handler_efb_v4(c.vid, true, 0, c.fid); } catch (e) { /* older core */ } }
      const body = document.getElementById('body_efb_' + c.fid);
      const nextBtn = body ? Array.prototype.find.call(body.querySelectorAll('#next_efb, #btn_send_efb'), (b) => b.offsetParent !== null && !b.classList.contains('d-none')) : null;
      if (nextBtn) { try { nextBtn.focus({ preventScroll: true }); } catch (e) { /* ignore */ } }
    } catch (e) {
      if (e.code === 'efb_verify_wrong') {
        setState(c, reduce(c.state, 'wrong'));
        c.code.value = '';
        c.code.setAttribute('aria-invalid', 'true');
        const left = e.data && e.data.attempts_left !== undefined ? Number(e.data.attempts_left) : NaN;
        if (isFinite(left)) {
          setMixed(c.err, T('vrfWrong', 'That code is not correct. %s attempts left.'), [{ text: localDigits(String(left), locale()), dir: 'auto' }]);
          c.err.hidden = false;
        } else {
          showError(c, e.message);
        }
        refocus = true;
      } else if (e.code === 'efb_verify_locked') {
        setState(c, 'error');
        c.locked = true;
        if (c.box) c.box.hidden = true;
        stopTimers(c); abortOtp(c);
        showError(c, e.message);
      } else if (e.code === 'efb_verify_expired') {
        setState(c, 'expired');
        stopTimers(c); abortOtp(c);
        showError(c, e.message);
        if (c.resend) { c.resend.disabled = false; c.resend.hidden = false; }
      } else {
        setState(c, 'code_sent');
        showError(c, e.message);
      }
    } finally {
      c.code.disabled = false;
      if (c.checkBtn) c.checkBtn.disabled = false;
      if (c.statusSaved && c.state !== 'verified' && c.status) { c.status.textContent = ''; c.statusSaved.forEach((n) => c.status.appendChild(n)); }
      c.statusSaved = null;
      navWait(c.fid, false);
      refreshSend(c);
      if (refocus) { try { c.code.focus({ preventScroll: false }); } catch (x) { try { c.code.focus(); } catch (y) { /* ignore */ } } }
    }
  }

  /**
   * P2 close-ux (decision 22): while a code is being checked, the form's Next / Send look busy (aria-busy, and
   * aria-disabled through core-efb.js's F16-E sync, which reads efb-vrf-wait) but stay clickable, so a press gets
   * the "please wait" sentence at the field instead of nothing (a Bootstrap .disabled button takes no click at all).
   */
  function navWait(fid, on) {
    const body = document.getElementById('body_efb_' + fid);
    if (!body) return;
    const still = on || forForm(fid).some((x) => x.state === 'verifying');
    body.querySelectorAll('#next_efb, #btn_send_efb').forEach((b) => {
      b.classList.toggle('efb-vrf-wait', still);
      if (still) b.setAttribute('aria-busy', 'true'); else b.removeAttribute('aria-busy');
    });
  }

  /** QA r13 V3: after Change, the same address again while its code is still valid: the code box comes back. */
  function unpark(c) {
    const k = c.parked;
    if (!k || c.state !== 'idle' || currentValue(c) !== k.value) return false;
    if ((k.expiresAt || 0) <= Date.now()) { c.parked = null; return false; }
    c.parked = null;
    c.challenge = k.challenge; c.sentValue = k.value; c.expiresAt = k.expiresAt;
    setState(c, 'code_sent');
    if (c.input) c.input.readOnly = true;
    if (c.send) c.send.hidden = true;
    if (c.box) c.box.hidden = false;
    if (c.status) { c.status.textContent = ''; if (k.status) k.status.forEach((n) => c.status.appendChild(n)); }
    armTtl(c, c.expiresAt - Date.now());
    // Resend follows the wait or limit that still runs (its sentence stays), else it can be pressed.
    if (c.lockUntil && c.lockUntil > Date.now() && (c.locked || c.lockedValue === k.value)) startCountdown(c, Math.ceil((c.lockUntil - Date.now()) / 1000));
    else if (c.resend && !c.timer) { c.resend.disabled = false; c.resend.hidden = false; }
    startWebOtp(c);
    return true;
  }

  function onValueChange(c) {
    if (c.confirm) checkConfirm(c, false);
    if (unpark(c)) return;
    if ((c.state === 'verified' || c.state === 'code_sent' || c.state === 'verifying' || c.state === 'expired') && currentValue(c) !== (c.verifiedValue || c.sentValue)) {
      reset(c);
      return;
    }
    refreshSend(c);
    if (c.skip) { clearTimeout(c.probeT); c.probeT = setTimeout(() => probeAccount(c), 600); }
  }

  /**
   * Phase 2 (P2-3): a signed-in visitor (the block has data-skip only then) whose account has this value: the server
   * says so (verify/send with exempt_check: nothing sent, nothing counted) and no code is asked. The submit is checked
   * again on the server (signed out in between = the code is asked there).
   */
  async function probeAccount(c) {
    const v = currentValue(c);
    if (!c.skip || !c.otp || !v || c.probing || c.probed === v || ['sending', 'code_sent', 'verifying', 'verified'].indexOf(c.state) !== -1) return;
    c.probing = true; c.probed = v;
    let j = null;
    try { j = await post(c, 'verify/send', { destination: v, channel: c.channel, exempt_check: 1 }); } catch (e) { j = null; }
    c.probing = false;
    if (!j || j.exempt !== true || currentValue(c) !== v || c.state !== 'idle') return;
    c.exempt = true; c.token = null; c.verifiedValue = v;
    setState(c, 'verified');
    showError(c, '');
    if (c.input) c.input.classList.add('efb-vrf-done');
    if (c.status) { c.status.textContent = ''; const ok = document.createElement('span'); ok.className = 'efb efb-vrf-ok'; ok.textContent = T('vrfAccount', 'Verified with your account'); c.status.appendChild(ok); }
    if (c.send) c.send.hidden = true;
    if (typeof root.sendback_state_handler_efb_v4 === 'function') { try { root.sendback_state_handler_efb_v4(c.vid, true, 0, c.fid); } catch (e) { /* older core */ } }
  }

  /** The second e-mail box: the message is told at the second box, on blur (or at Send). */
  function checkConfirm(c, loud) {
    if (!c.confirm) return true;
    const msg = document.getElementById(c.vid + '_confirm-message');
    const a = String(c.input ? c.input.value : '').trim();
    const b = String(c.confirm.value).trim();
    const bad = b !== '' || loud ? !confirmMatches(c) && !(a === '' && b === '') : false;
    if (bad && (loud || b !== '')) {
      c.confirm.setAttribute('aria-invalid', 'true');
      c.confirm.classList.add('border-danger');
      if (msg) { msg.setAttribute('dir', 'auto'); msg.textContent = mismatchText(c); }
      return false;
    }
    c.confirm.removeAttribute('aria-invalid');
    c.confirm.classList.remove('border-danger');
    if (msg) msg.textContent = '';
    return true;
  }
  function mismatchText(c) {
    const dflt = T('vrfEmailMismatch', 'The email addresses do not match.');
    const row = fieldRow(c.fid, c.vid);
    if (root.EfbRules && typeof root.EfbRules.mismatchMessage === 'function' && row) {
      try { return root.EfbRules.mismatchMessage(row, dflt); } catch (e) { return dflt; }
    }
    return dflt;
  }

  function bind(c) {
    // QA r13 V3: the block's sentence (a wait, a limit, the security check) describes the field too: Send is off and
    // cannot take focus, so a screen reader says why on the field itself.
    if (c.input && c.err && c.err.id) {
      const ids = String(c.input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
      if (ids.indexOf(c.err.id) === -1) { ids.push(c.err.id); c.input.setAttribute('aria-describedby', ids.join(' ')); }
    }
    if (c.input && !c.input.dataset.efbVrf) {
      c.input.dataset.efbVrf = '1';
      ['input', 'change', 'blur', 'countrychange'].forEach((ev) => c.input.addEventListener(ev, () => onValueChange(c)));
    }
    if (c.confirm && !c.confirm.dataset.efbVrf) {
      c.confirm.dataset.efbVrf = '1';
      c.confirm.addEventListener('input', () => { if (c.confirm.getAttribute('aria-invalid') === 'true') checkConfirm(c, false); refreshSend(c); });
      c.confirm.addEventListener('blur', () => { if (c.confirm.value.trim() !== '') checkConfirm(c, false); refreshSend(c); });
    }
    if (c.send) c.send.addEventListener('click', (e) => { e.preventDefault(); send(c); });
    if (c.resend) c.resend.addEventListener('click', (e) => { e.preventDefault(); send(c); });
    if (c.checkBtn) c.checkBtn.addEventListener('click', (e) => { e.preventDefault(); check(c); });
    if (c.edit) c.edit.addEventListener('click', (e) => {
      e.preventDefault();
      // QA r13 V3: the code already sent stays valid on the server: typing the same address back brings it back.
      c.parked = c.state === 'code_sent' && c.challenge && (c.expiresAt || 0) > Date.now()
        ? { challenge: c.challenge, value: c.sentValue, expiresAt: c.expiresAt, status: c.status ? Array.prototype.map.call(c.status.childNodes, (n) => n.cloneNode(true)) : null } : null;
      reset(c);
      // QA r12 V3: Send stays off while a wait or a daily limit lasts: its sentence stays next to it (it was cleared).
      if (c.lockMsg && (c.locked || (c.lockedValue && currentValue(c) === c.lockedValue))) showError(c, c.lockMsg);
      if (c.input) { try { c.input.focus(); } catch (x) { /* ignore */ } }
    });
    if (c.help) c.help.addEventListener('click', (e) => {
      e.preventDefault();
      const open = c.help.getAttribute('aria-expanded') !== 'true';
      c.help.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (c.tips) c.tips.hidden = !open;
    });
    if (c.code) {
      c.code.addEventListener('input', () => {
        const d = codeDigits(c.code.value, c.len);
        if (d !== c.code.value) c.code.value = d;
        c.code.removeAttribute('aria-invalid');
        if (d.length === c.len) check(c); // auto-submit at full length (§3.1)
      });
      c.code.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); check(c); } });
    }
    refreshSend(c);
  }

  /** Finds the blocks of every form on the page (the renderer printed them; nothing here is secret). */
  function init(scope) {
    const doc = scope || document;
    doc.querySelectorAll('.efb-vrf[data-vid]').forEach((w) => {
      const vid = w.getAttribute('data-vid');
      const fid = String(w.getAttribute('data-formid') || '0');
      const key = fid + '|' + vid;
      if (ctrls[key]) return;
      const $ = (sfx) => document.getElementById(vid + sfx);
      const c = {
        fid, vid, wrap: w, channel: w.getAttribute('data-channel') === 'sms' ? 'sms' : 'email', otp: true,
        len: Number(w.getAttribute('data-len')) || 6, when: w.getAttribute('data-when') === 'always' ? 'always' : 'filled',
        retype: w.getAttribute('data-retype') === '1', skip: w.getAttribute('data-skip') === '1', countries: String(w.getAttribute('data-countries') || '').split(',').filter(Boolean),
        input: $('_'), confirm: $('_confirm'), send: $('_vrf-send'), status: $('_vrf-status'), err: $('_vrf-error'), box: $('_vrf-box'),
        code: $('_vrf-code'), checkBtn: $('_vrf-check'), resend: $('_vrf-resend'), timerEl: $('_vrf-timer'), edit: $('_vrf-edit'), help: $('_vrf-help'), tips: $('_vrf-tips'),
        state: 'idle', token: null, verifiedValue: null, sentValue: null, challenge: null, locked: false,
        // QA g3 round 2: a code this site's plan cannot send (data-blocked="plan"); data-drawn="0": the field itself is
        // not drawn on this plan (only the sentence is, in its place).
        blocked: w.getAttribute('data-blocked') === 'plan', drawn: w.getAttribute('data-drawn') !== '0',
      };
      if (c.err && c.drawn) c.err.hidden = true;
      ctrls[key] = c;
      w.setAttribute('data-state', 'idle');
      bind(c);
      if (c.skip && currentValue(c)) setTimeout(() => probeAccount(c), 300); // a value the page filled in (the account's)
    });
    // "Type it twice" without a code: only the second box.
    doc.querySelectorAll('input.efb-email-confirm[data-for]').forEach((box) => {
      const vid = box.getAttribute('data-for');
      const input = document.getElementById(vid + '_');
      const fid = String((input && input.getAttribute('data-formid')) || '0');
      const key = fid + '|' + vid;
      if (ctrls[key]) return;
      const c = { fid, vid, wrap: null, channel: 'email', otp: false, retype: true, when: 'filled', countries: [], input, confirm: box, state: 'idle', token: null, len: 6 };
      ctrls[key] = c;
      bind(c);
    });
  }

  function forForm(fid) {
    return Object.keys(ctrls).filter((k) => k.split('|')[0] === String(fid)).map((k) => ctrls[k]);
  }
  function visible(c) {
    const el = c.drawn === false ? c.wrap : c.input; // a field the plan does not draw: its sentence stands in its place
    return !!(el && el.offsetParent !== null && !el.closest('.d-none, .efb-anim-hide'));
  }
  function stepOf(c) {
    const row = fieldRow(c.fid, c.vid);
    return row && row.step != null ? Number(row.step) : 1;
  }

  /**
   * Next / Send guard (core-efb.js btn_navigate_handle_efb): a visible, filled field of the steps
   * being left that is not verified for its current value (or whose second copy differs) stops the
   * move with the reason at the field. Hidden fields (conditional logic) need nothing.
   */
  function guard(fid, step, btnState, maxStep) {
    const last = btnState === 'btn_send_efb' || (btnState === 'next_efb' && Number(step) >= Number(maxStep));
    for (const c of forForm(fid)) {
      if (!visible(c)) continue;
      if (!last && stepOf(c) > Number(step)) continue;
      const empty = rawEmpty(c);
      /* QA g3 round 2 (owner decision): a code whose channel is not on this plan fails closed whenever it would be
         asked (filled, "always", or a field the plan does not draw): the same kind sentence as the server's, at the
         field, and nothing the visitor typed is cleared. An optional field left empty is not asked. */
      if (c.blocked && c.otp) {
        if (!c.drawn || !empty || c.when === 'always') { showBlocked(c); return false; }
        continue;
      }
      if (c.retype && !(empty && String(c.confirm && c.confirm.value || '').trim() === '') && !checkConfirm(c, true)) {
        focusField(c, c.confirm);
        return false;
      }
      if (!c.otp) continue;
      if (empty) {
        if (c.when === 'always') { needVerify(c); return false; }
        continue;
      }
      const v = currentValue(c);
      if (c.state === 'verifying') { pleaseWait(c); return false; }
      if ((!c.token && !c.exempt) || !v || v !== c.verifiedValue) { needVerify(c); return false; }
    }
    return true;
  }
  function showBlocked(c) {
    showError(c, T('vrfFormBlocked', 'This form cannot be sent right now. Please contact the site owner.'));
    if (c.err) { c.err.setAttribute('dir', 'auto'); c.err.classList.add('efb-vrf-blocked-on'); if (!c.err.hasAttribute('tabindex')) c.err.tabIndex = -1; }
    focusField(c, c.drawn === false ? c.err : c.input);
  }
  function needVerify(c) {
    if (c.unavailable && c.state === 'error') {
      // QA g3: asking to verify again would send the visitor round in circles; the kind reason stays at the field and
      // nothing they typed is cleared.
      showError(c, T('vrfUnavailable', 'Verification is not available right now. Please contact the site owner.'));
      focusField(c, c.input);
      return;
    }
    setMixed(c.err, T('vrfRequired', 'Please verify %s before continuing.'), [{ text: fieldName(c), dir: 'auto' }]);
    c.err.hidden = false;
    focusField(c, c.state === 'code_sent' && c.code ? c.code : (c.send && !c.send.disabled ? c.send : c.input));
  }
  /** Next / Send while the code is checked: the reason in the block's polite live region; the focus stays put. */
  function pleaseWait(c) {
    showError(c, '');
    if (!c.status) return;
    if (!c.statusSaved) c.statusSaved = Array.prototype.slice.call(c.status.childNodes);
    c.status.textContent = '';
    const w = document.createElement('span');
    w.className = 'efb efb-vrf-wait-msg';
    w.textContent = T('vrfChecking', 'Please wait, we are checking your code…');
    c.status.appendChild(w);
    try { c.wrap.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) { /* ignore */ }
  }
  function focusField(c, el) {
    try { (el || c.input).scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) { /* ignore */ }
    try { (el || c.input).focus({ preventScroll: true }); } catch (e) { /* ignore */ }
  }

  /** The request keys (core-efb.js actionSendData_emsFormBuilder): tokens of verified values, second copies. */
  function addToRequest(data, fid) {
    if (!data || typeof data !== 'object') return;
    const tokens = {}; const confirms = {};
    forForm(fid).forEach((c) => {
      if (c.otp && c.token && c.verifiedValue && currentValue(c) === c.verifiedValue) tokens[c.vid] = c.token;
      if (c.retype && c.confirm) confirms[c.vid] = c.confirm.value;
    });
    if (Object.keys(tokens).length) data.verifications = tokens;
    if (Object.keys(confirms).length) data.email_confirms = confirms;
  }

  /** The server refused a field (efb_verify_*): its state goes back so the visitor can verify again. */
  function serverError(fid, vid, code, m) {
    const c = ctrls[String(fid) + '|' + vid];
    if (!c) return;
    let text = m;
    try { text = new DOMParser().parseFromString(String(m || ''), 'text/html').body.textContent || ''; } catch (e) { text = String(m || '').replace(/<[^>]*>/g, ''); }
    if (code === 'efb_verify_mismatch' && c.confirm) { checkConfirm(c, true); return; }
    if (c.otp) reset(c, true);
    showError(c, text);
  }

  if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', () => Object.keys(ctrls).forEach((k) => abortOtp(ctrls[k])));
    window.addEventListener('online', () => Object.keys(ctrls).forEach((k) => refreshSend(ctrls[k])));
    window.addEventListener('offline', () => Object.keys(ctrls).forEach((k) => refreshSend(ctrls[k])));
    const boot = () => { init(document); setTimeout(() => init(document), 1500); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
  }

  return Object.assign(api, { init, guard, addToRequest, serverError, _ctrls: ctrls, _currentValue: currentValue });
}));
