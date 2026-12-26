/**
 * F11 phase 2 / F22 on the visitor's page: the lock screen (P24 access_gate: password, age, an add-on's list),
 * the welcome and prefill of an unlocked visitor, the landing screen, the time limit, the timed redirect's
 * countdown and kiosk mode. Spec: docs/feature-gaps/F11-form-limits-resume.fa.md ("فاز ۲ — اجرا"), F22.
 *
 * Nothing secret is here: the lock is decided on the server (forms/access/unlock sets an HttpOnly cookie and
 * the page is reloaded), the welcome and prefill come from forms/access/me for this visitor only, and every
 * check runs again at the submit. Loaded only on pages whose form uses one of these keys (efb_public_enqueue).
 */
(function (root) {
  'use strict';
  const V = root.efb_access_var || {};
  const T = (k, fb) => (V.text && V.text[k]) || fb;
  const REST = V.rest || '/wp-json/Emsfb/v1/forms/access/';
  const on = (v) => v === true || v === 1 || v === '1' || v === 'true';

  function digits(s) {
    const lang = String(V.digits || '').toLowerCase();
    const base = lang === 'fa' ? 0x06F0 : (lang === 'ar' ? 0x0660 : 0);
    return base ? String(s).replace(/[0-9]/g, (d) => String.fromCharCode(base + Number(d))) : String(s);
  }
  function fill(t, n) { return String(t).replace('%s', digits(n)); }

  async function post(path, body) {
    const r = await fetch(REST + path, { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    let j = null;
    try { j = await (window.efb_json_efb ? window.efb_json_efb(r) : r.json()); } catch (e) { j = null; }
    return { status: r.status, data: j };
  }

  /** Row 0 of each form on the page (core parses ajax_value_forms; before that it is a JSON string). */
  function forms() {
    const list = (root.ajax_object_efm && Array.isArray(root.ajax_object_efm.ajax_value_forms)) ? root.ajax_object_efm.ajax_value_forms : [];
    return list.map((f) => {
      let rows = f.form_structer;
      if (typeof rows === 'string') { try { rows = JSON.parse(rows); } catch (e) { rows = null; } }
      return { id: Number(f.id), row0: rows && rows[0] ? rows[0] : {} };
    }).filter((f) => f.id > 0);
  }

  /* ------------------------------------------------------------------ lock screen */
  function lockBoot(card) {
    if (!card || card.dataset.efbAccBooted) return;
    card.dataset.efbAccBooted = '1';
    const fid = Number(card.dataset.formid);
    const form = card.querySelector('.efb-acc-form');
    // "fill" scope: the form is shown under the card but cannot be used until it is unlocked.
    if (card.dataset.scope === 'fill') {
      const body = document.getElementById('body_efb_' + fid);
      if (body) { body.setAttribute('inert', ''); body.classList.add('efb-acc-inert'); }
    }
    if (!form) return;
    const err = card.querySelector('.efb-acc-err');
    const btns = Array.from(form.querySelectorAll('button[type="submit"]'));
    let submitter = null;
    btns.forEach((b) => b.addEventListener('click', () => { submitter = b; }));
    card.querySelectorAll('.efb-acc-alt').forEach((alt) => alt.addEventListener('click', () => send(alt.dataset.step || '', {})));
    function busy(yes) {
      form.setAttribute('aria-busy', yes ? 'true' : 'false');
      btns.forEach((b) => {
        b.disabled = yes;
        if (yes) { b.dataset.label = b.textContent; b.textContent = T('accChecking', 'Checking…'); } else if (b.dataset.label) b.textContent = b.dataset.label;
      });
    }
    function showErr(m) {
      if (!err) return;
      err.textContent = m || T('accNetErr', 'We could not check that right now. Please try again.');
      err.classList.remove('d-none');
      form.querySelectorAll('.efb-acc-input').forEach((i) => i.setAttribute('aria-invalid', 'true'));
      const first = form.querySelector('.efb-acc-input');
      if (first) first.focus();
    }
    // S28: back to the same page; a payer's return (efb_pay, taken out of the address by the payment script) goes with it.
    function again() {
      const q = card.dataset.ret || '';
      if (q) {
        try {
          const u = new URL(location.href);
          new URLSearchParams(q).forEach((v, k) => u.searchParams.set(k, v));
          if (u.toString() !== location.href) { location.replace(u.toString()); return; }
        } catch (e) { /* reload below */ }
      }
      location.reload();
    }
    async function send(step, input) {
      busy(true);
      let res;
      const b = { form_id: fid, step: step, input: input };
      try { res = await post('unlock', b); if (res && res.data && res.data.retry) res = await post('unlock', b); } catch (e) { res = null; }
      const d = res && res.data;
      if (d && d.ok) { again(); return; }
      busy(false);
      if (d && (d.final || d.code === 'efb_access_next')) { again(); return; }
      // Back to another step (a code that ended): the message survives the reload.
      if (d && d.step && d.step !== (form.dataset.step || '')) { try { sessionStorage.setItem('efb_acc_msg_' + fid, d.message || ''); } catch (e) {} again(); return; }
      showErr(d && d.message);
    }
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const input = {};
      form.querySelectorAll('.efb-acc-input').forEach((i) => { input[i.name] = i.value; });
      if (submitter && submitter.name) input[submitter.name] = submitter.value;
      const empty = Array.from(form.querySelectorAll('.efb-acc-input')).find((i) => String(i.value).trim() === '');
      if (empty) { showErr((root.efb_var && root.efb_var.text && root.efb_var.text.enterTheValueThisField) || T('accEmpty', 'Please fill in this field.')); empty.focus(); return; }
      send(form.dataset.step || '', input);
      submitter = null;
    });
    form.querySelectorAll('.efb-acc-input').forEach((i) => i.addEventListener('input', () => { i.removeAttribute('aria-invalid'); if (err) err.classList.add('d-none'); }));
    try { const m = sessionStorage.getItem('efb_acc_msg_' + fid); if (m) { sessionStorage.removeItem('efb_acc_msg_' + fid); showErr(m); } } catch (e) {}
  }

  /* ------------------------------------------------------------------ unlocked: welcome and prefill */
  function fieldEl(body, id) {
    return body.querySelector('[id="' + CSS.escape(id) + '_"]') || body.querySelector('[id="' + CSS.escape(id) + '_options"]');
  }
  function setValue(body, fid, id, value, lock) {
    const el = fieldEl(body, id);
    if (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA' || el.tagName === 'SELECT')) {
      if (el.tagName === 'SELECT') {
        const o = Array.from(el.options).find((x) => x.value === value || x.textContent.trim() === value);
        if (!o) return false;
        el.value = o.value;
      } else el.value = value;
      el.setAttribute('data-efb-prefilled', '1');
      if (lock) { el.readOnly = true; if (el.tagName === 'SELECT') el.setAttribute('aria-readonly', 'true'); el.classList.add('efb-acc-locked'); }
      try { if (typeof root.handle_change_event_efb_v4 === 'function') root.handle_change_event_efb_v4(el, fid); else el.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}
      return true;
    }
    // A radio or checkbox list: the choice whose value or label is the value.
    const box = body.querySelector('[data-id="' + CSS.escape(id) + '-el"]') || body.querySelector('#' + CSS.escape(id));
    if (!box) return false;
    const c = Array.from(box.querySelectorAll('input[type="radio"],input[type="checkbox"]')).find((x) => x.value === value || (x.labels && x.labels[0] && x.labels[0].textContent.trim() === value));
    if (!c) return false;
    c.checked = true;
    try { c.dispatchEvent(new Event('change', { bubbles: true })); c.click && c.checked === false && c.click(); } catch (e) {}
    return true;
  }
  /*
   * The form's first field a visitor can use. The spam trap (Spam::honeypot_html(): .efb-hp, inert, tabindex -1) is
   * printed with the page, before the fields are drawn: it neither says "the form is drawn" nor takes the focus.
   */
  function firstField(body) {
    return [...body.querySelectorAll('input:not([type="hidden"]):not([disabled]),select,textarea')]
      .find((el) => !el.closest('.efb-hp,[inert],[aria-hidden="true"]') && el.getAttribute('tabindex') !== '-1') || null;
  }
  function whenRendered(fid, cb, tries) {
    const body = document.getElementById('body_efb_' + fid);
    if (body && firstField(body)) { cb(body); return; }
    if ((tries || 0) > 60) return;
    setTimeout(() => whenRendered(fid, cb, (tries || 0) + 1), 250);
  }
  async function unlocked(f) {
    let res;
    try { res = await post('me', { form_id: f.id }); } catch (e) { return; }
    const d = res && res.data;
    if (!d || !d.unlocked) return;
    const body = document.getElementById('body_efb_' + f.id);
    if (body && (d.welcome || d.leave)) {
      const bar = document.createElement('div');
      bar.className = 'efb efb-acc-welcome d-flex flex-wrap align-items-center justify-content-between gap-2 my-2 p-2 px-3';
      bar.setAttribute('role', 'status');
      const w = document.createElement('span');
      w.className = 'efb efb-acc-welcome-t';
      w.setAttribute('dir', 'auto');
      w.textContent = d.welcome || '';
      const out = document.createElement('button');
      out.type = 'button';
      out.className = 'efb btn btn-link p-0 efb-acc-leave';
      out.textContent = d.leave || T('accLeave', 'Not you? Sign out');
      out.addEventListener('click', async () => { out.disabled = true; try { await post('reset', { form_id: f.id }); } catch (e) {} location.reload(); });
      bar.appendChild(w); bar.appendChild(out);
      body.parentNode.insertBefore(bar, body);
    }
    const pre = d.prefill && typeof d.prefill === 'object' ? d.prefill : {};
    if (Object.keys(pre).length) whenRendered(f.id, (b) => { Object.keys(pre).forEach((k) => setValue(b, f.id, k, String(pre[k]), !!d.lock_prefill)); });
  }

  /* ------------------------------------------------------------------ landing screen */
  function landing(f) {
    const body = document.getElementById('body_efb_' + f.id);
    if (!body || document.getElementById('efb-land-' + f.id)) return;
    const r = f.row0;
    const card = document.createElement('section');
    card.className = 'efb efb-land-card efb-gate-card my-4 p-4 text-center';
    card.id = 'efb-land-' + f.id;
    card.setAttribute('aria-labelledby', 'efb-land-' + f.id + '-t');
    const h = document.createElement('h2');
    h.className = 'efb fs-3 mb-2'; h.id = 'efb-land-' + f.id + '-t'; h.setAttribute('dir', 'auto');
    h.textContent = r.land_title || r.formName || '';
    card.appendChild(h);
    if (r.land_text) { const p = document.createElement('p'); p.className = 'efb efb-land-text mb-3'; p.setAttribute('dir', 'auto'); p.textContent = r.land_text; card.appendChild(p); }
    const lim = Number(r.time_limit) || 0;
    if (lim > 0) { const p = document.createElement('p'); p.className = 'efb efb-land-time fs-6 mb-3'; p.innerHTML = '<i class="efb bi-stopwatch me-1" aria-hidden="true"></i>'; p.appendChild(document.createTextNode(fill(T('timeIntro', 'You have %s minutes to fill this form.'), lim))); card.appendChild(p); }
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'efb btn btn-primary btn-lg efb-land-start px-5';
    b.textContent = r.land_btn || T('landStart', 'Start');
    card.appendChild(b);
    body.classList.add('d-none');
    body.parentNode.insertBefore(card, body);
    b.addEventListener('click', () => {
      card.remove();
      body.classList.remove('d-none');
      whenRendered(f.id, (bd) => { const first = firstField(bd); if (first) try { first.focus(); } catch (e) {} });
      if (lim > 0) timer(f);
    });
  }

  /* ------------------------------------------------------------------ time limit */
  function mmss(s) { s = Math.max(0, Math.floor(s)); return digits(Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')); }
  /*
   * Review 2 S25: the signed start token of forms/access/start, kept in the page (and, outside kiosk mode, in this tab's
   * sessionStorage, so a reload keeps the same start without the cookie) and sent with the submit (core-efb.js) and
   * the draft. No cookie is needed, so a blocked cookie never refuses an honest visitor.
   */
  const tls = {};
  const TL_RE = /^\d{9,11}\.[a-f0-9]{16}\.[a-f0-9]{32}$/;
  function tlToken(fid) {
    fid = Number(fid);
    if (tls[fid]) return tls[fid];
    try { const v = root.EFB_NO_LOCAL_SAVE ? '' : (root.sessionStorage.getItem('efb_tl_' + fid) || ''); if (TL_RE.test(v)) return (tls[fid] = v); } catch (e) { /* storage blocked */ }
    return '';
  }
  function setToken(fid, tok, sync) {
    fid = Number(fid);
    if (typeof tok !== 'string' || !TL_RE.test(tok)) return;
    tls[fid] = tok;
    try { if (!root.EFB_NO_LOCAL_SAVE) root.sessionStorage.setItem('efb_tl_' + fid, tok); } catch (e) { /* storage blocked: the page keeps it */ }
    // A resumed draft names an earlier start: the running timer follows it.
    if (sync && timers[fid]) timers[fid].sync();
  }
  /** After the answer was stored: the next answer starts its own timer. */
  function tlDone(fid) {
    fid = Number(fid);
    delete tls[fid];
    try { root.sessionStorage.removeItem('efb_tl_' + fid); } catch (e) { /* nothing kept */ }
  }
  const timers = {};
  /** start failed: a quiet card above the form with "Try again" (the answers are accepted anyway). */
  function startFailed(f, body) {
    if (document.getElementById('efb-timer-' + f.id)) return;
    const box = document.createElement('div');
    box.className = 'efb efb-timer efb-timer-fail d-flex flex-wrap align-items-center justify-content-center gap-2 my-2 p-2';
    box.id = 'efb-timer-' + f.id;
    box.setAttribute('role', 'status');
    box.innerHTML = '<i class="efb bi-stopwatch" aria-hidden="true"></i><span class="efb" dir="auto"></span><button type="button" class="efb btn btn-sm btn-outline-secondary efb-timer-retry"></button>';
    box.querySelector('span').textContent = T('timeStartFail', 'The timer could not start. Your answers are still accepted.');
    const b = box.querySelector('button');
    b.textContent = T('timeRetry', 'Try again');
    b.addEventListener('click', () => { box.remove(); timer(f); });
    body.parentNode.insertBefore(box, body);
  }
  async function timer(f) {
    const body = document.getElementById('body_efb_' + f.id);
    if (!body || document.getElementById('efb-timer-' + f.id)) return;
    let res;
    try { res = await post('start', { form_id: f.id, tl: tlToken(f.id) }); } catch (e) { res = null; }
    const d = res && res.data;
    if (!d || !d.ok || !d.ends_at) { if (!(res && res.status === 403 && d && d.code === 'efb_access_required')) startFailed(f, body); return; }
    if (d.tl) setToken(f.id, d.tl, false);
    const skew = Date.now() / 1000 - Number(d.now || Date.now() / 1000);
    let ends = Number(d.ends_at) + skew;
    timers[f.id] = { sync: async () => {
      try { const r2 = await post('start', { form_id: f.id, tl: tlToken(f.id) }); const d2 = r2 && r2.data; if (d2 && d2.ok && d2.ends_at) { ends = Number(d2.ends_at) + Date.now() / 1000 - Number(d2.now || Date.now() / 1000); if (d2.tl) setToken(f.id, d2.tl, false); tick(); } } catch (e) { /* the shown time stays */ }
    } };
    const box = document.createElement('div');
    box.className = 'efb efb-timer d-flex align-items-center justify-content-center gap-2 my-2 p-2';
    box.id = 'efb-timer-' + f.id;
    box.innerHTML = '<i class="efb bi-stopwatch" aria-hidden="true"></i><span class="efb efb-timer-l"></span> <span class="efb efb-timer-v" role="timer" aria-live="off"></span><span class="efb visually-hidden efb-timer-say" aria-live="assertive"></span>';
    box.querySelector('.efb-timer-l').textContent = T('timeLeftL', 'Time left');
    body.parentNode.insertBefore(box, body);
    const v = box.querySelector('.efb-timer-v');
    const say = box.querySelector('.efb-timer-say');
    const said = {};
    const tick = () => {
      const left = ends - Date.now() / 1000;
      v.textContent = mmss(left);
      box.classList.toggle('efb-timer-low', left <= 60);
      [[300, 'timeWarn', 5], [60, 'timeWarn', 1], [10, 'timeWarnS', 10]].forEach(([at, k, n]) => {
        if (left <= at && left > at - 5 && !said[at]) { said[at] = 1; say.textContent = fill(T(k, k === 'timeWarnS' ? '%s seconds left' : '%s minutes left'), n); }
      });
      if (left <= 0) { clearInterval(iv); timeUp(f, d.mode || f.row0.time_mode); }
    };
    const iv = setInterval(tick, 1000);
    tick();
  }
  function timeUp(f, mode) {
    const body = document.getElementById('body_efb_' + f.id);
    if (!body) return;
    if (mode !== 'block') {
      // Auto-submit: the visible step's send (or next, until the last step); the server accepts it for 2 more minutes.
      const say = document.querySelector('#efb-timer-' + f.id + ' .efb-timer-say');
      if (say) say.textContent = T('timeUpSend', 'Time is up. Sending your answers…');
      let n = 0;
      const step = () => {
        const send = body.querySelector('#btn_send_efb:not(.d-none), .btn-send-efb:not(.d-none)');
        if (send && send.offsetParent !== null) { send.click(); setTimeout(() => { if (body.querySelector('.efb-final-step,#efb-final-step') === null && !document.querySelector('#efb-final-step')) blockCard(f); }, 8000); return; }
        const next = body.querySelector('#next_efb:not(.d-none), .next-efb:not(.d-none)');
        if (next && next.offsetParent !== null && n++ < 30) { next.click(); setTimeout(step, 400); return; }
        blockCard(f);
      };
      step();
      return;
    }
    blockCard(f);
  }
  function blockCard(f) {
    const body = document.getElementById('body_efb_' + f.id);
    if (!body || document.getElementById('efb-timeup-' + f.id)) return;
    if (document.getElementById('efb-final-step') && document.getElementById('efb-final-step').closest('#body_efb_' + f.id) && /track|efb-tnx/i.test(body.innerHTML)) return;
    body.setAttribute('inert', '');
    body.classList.add('efb-acc-inert');
    const c = document.createElement('div');
    c.className = 'efb efb-gate-card text-center my-3 p-4';
    c.id = 'efb-timeup-' + f.id;
    c.setAttribute('role', 'alert');
    c.innerHTML = '<div class="efb efb-gate-icon display-4 mb-2" aria-hidden="true"><i class="efb bi-hourglass-bottom"></i></div><p class="efb fs-5 mb-0" dir="auto"></p>';
    c.querySelector('p').textContent = T('timeUpM', 'The time to fill this form is over.');
    body.parentNode.insertBefore(c, body);
    const t = document.getElementById('efb-timer-' + f.id);
    if (t) t.remove();
  }

  /* ------------------------------------------------------------------ timed redirect (core-efb.js calls these) */
  function redirectCountdown(n) {
    return '<p class="efb text-center efb-rd-count" dir="auto" aria-live="polite" aria-atomic="true">' + fill(T('rdCount', 'Going to the next page in %s seconds.'), n).replace(/</g, '&lt;') + '</p>';
  }
  function redirectTick(box, n) {
    let left = n;
    const iv = setInterval(() => {
      left--;
      const p = box.querySelector('.efb-rd-count');
      if (!p || left < 0) { clearInterval(iv); return; }
      // Announced every 5 seconds and in the last 3 (aria-live), shown every second.
      if (left % 5 === 0 || left <= 3) p.setAttribute('aria-live', 'polite'); else p.setAttribute('aria-live', 'off');
      p.textContent = fill(T('rdCount', 'Going to the next page in %s seconds.'), left);
    }, 1000);
    return iv;
  }

  /* ------------------------------------------------------------------ kiosk */
  function kiosk(f) {
    root.EFB_NO_LOCAL_SAVE = true;
    try { localStorage.removeItem('sendback'); } catch (e) {}
    const r = f.row0;
    const resetS = Math.max(2, Number(r.kiosk_reset) || 5);
    const idleS = Number(r.kiosk_idle) || 0;
    const restart = async () => {
      try { localStorage.removeItem('sendback'); sessionStorage.clear(); } catch (e) {}
      // R8 / R10: the server ends this person's session, age answer and timer, so the next person starts afresh.
      try { await post('reset', { form_id: f.id }); } catch (e) {}
      location.reload();
    };
    document.addEventListener('efb:submit-result', (e) => {
      if (!e.detail || Number(e.detail.form_id) !== f.id || !e.detail.ok) return;
      setTimeout(() => {
        const host = document.getElementById('efb-final-step') || document.getElementById('body_efb_' + f.id);
        if (!host) return;
        const p = document.createElement('div');
        p.className = 'efb text-center my-3 efb-kiosk-next';
        p.innerHTML = '<p class="efb mb-2" aria-live="polite"></p><button type="button" class="efb btn btn-primary"></button>';
        const msg = p.querySelector('p');
        const btn = p.querySelector('button');
        btn.textContent = T('kioskNew', 'Start a new answer');
        btn.addEventListener('click', restart);
        host.appendChild(p);
        let left = resetS;
        msg.textContent = fill(T('kioskReset', 'The form starts again in %s seconds.'), left);
        const iv = setInterval(() => { left--; if (left <= 0) { clearInterval(iv); restart(); return; } if (left % 5 === 0 || left <= 3) msg.textContent = fill(T('kioskReset', 'The form starts again in %s seconds.'), left); }, 1000);
      }, 300);
    });
    if (idleS > 0) {
      let last = Date.now();
      let warn = null;
      const touch = () => { last = Date.now(); if (warn) { warn.remove(); warn = null; } };
      ['pointerdown', 'keydown', 'input', 'touchstart', 'wheel'].forEach((ev) => document.addEventListener(ev, touch, { passive: true, capture: true }));
      setInterval(() => {
        const body = document.getElementById('body_efb_' + f.id);
        const dirty = body && Array.from(body.querySelectorAll('input,textarea,select')).some((i) => (i.type === 'checkbox' || i.type === 'radio') ? i.checked : (i.type !== 'hidden' && String(i.value || '') !== '' && !i.readOnly));
        const idle = (Date.now() - last) / 1000;
        if (!dirty || idle < idleS) return;
        const grace = 15 - Math.floor(idle - idleS);
        if (grace <= 0) { restart(); return; }
        if (!warn) {
          warn = document.createElement('div');
          warn.className = 'efb efb-kiosk-idle';
          warn.setAttribute('role', 'alertdialog');
          warn.setAttribute('aria-modal', 'true');
          warn.setAttribute('aria-labelledby', 'efb-kiosk-idle-t');
          warn.innerHTML = '<div class="efb efb-kiosk-idle-box p-4 text-center"><p class="efb fs-5 mb-3" id="efb-kiosk-idle-t" aria-live="assertive"></p><button type="button" class="efb btn btn-primary btn-lg"></button></div>';
          const b = warn.querySelector('button');
          b.textContent = T('kioskStay', "I'm still here");
          b.addEventListener('click', touch);
          document.body.appendChild(warn);
          b.focus();
        }
        warn.querySelector('p').textContent = fill(T('kioskIdle', 'Are you still there? The form will be cleared in %s seconds.'), grace);
      }, 1000);
    }
  }

  // Kiosk mode: nothing of the answers is written to the browser, from the first keystroke on.
  try { if (forms().some((f) => on(f.row0.kiosk_on))) root.EFB_NO_LOCAL_SAVE = true; } catch (e) {}

  /* ------------------------------------------------------------------ boot */
  function boot() {
    document.querySelectorAll('.efb-acc-card').forEach(lockBoot);
    forms().forEach((f) => {
      const r = f.row0;
      const locked = !!document.getElementById('efb-acc-' + f.id);
      if (on(r.kiosk_on)) kiosk(f);
      if (locked) return;
      if (r.acc_lock || Number(r.age_min) > 0) unlocked(f);
      if (on(r.land_on)) landing(f);
      else if (Number(r.time_limit) > 0) whenRendered(f.id, () => timer(f));
    });
  }
  const api = { boot, redirectCountdown, redirectTick, digits, tlToken, setToken, tlDone, _mmss: mmss };
  root.EFBAccess = api;
  if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 0));
    else setTimeout(boot, 0);
  }
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
