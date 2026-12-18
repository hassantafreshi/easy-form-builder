/**
 * F11 phase 2 / F22 in the builder: weekly opening hours (inside "Access and limits"), the form lock (password,
 * age gate, an add-on's access list: P24), and the "Start and end screens" section (landing screen, timed
 * redirect, endings by answer, time limit, kiosk mode). Spec: docs/feature-gaps/F11-form-limits-resume.fa.md
 * ("فاز ۲ — اجرا") and F22-access-list.fa.md.
 *
 * Every key lives in valj_efb[0] as a string ('' = not set) and is checked again on the server
 * (sanitize_obj_msg_efb → Form_Gate::sanitize_key / Form_Access::sanitize_key). acc_pw is write-only: the save
 * hashes it into its own option and the form keeps acc_pw_set = '1'.
 * Add-ons add a section of the lock with window.efbAccessPanels[id] = { mount(el, row0), label } (the Access
 * List add-on: id 'acl'). A missing add-on opens the F18 upgrade dialog.
 */
(function (root) {
  'use strict';

  /* efb_var.text holds esc_html__() output (an apostrophe arrives as &#039;); this file escapes once where it writes
     (esc() / textContent), so a phrase is decoded once here and never shows an entity. */
  const decT = (s) => String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const T = (k, fb) => {
    try { if (root.efb_var && root.efb_var.text && root.efb_var.text[k]) return decT(root.efb_var.text[k]); } catch (e) {}
    return fb;
  };
  const esc = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  const row0 = () => (typeof valj_efb !== 'undefined' && valj_efb[0]) ? valj_efb[0] : {};
  const val = (k) => { const r = row0(); return Object.prototype.hasOwnProperty.call(r, k) && r[k] != null ? String(r[k]) : ''; };
  const on = (k) => ['1', 'true'].includes(val(k));
  const icon = () => (typeof iconMarginGlobal !== 'undefined' ? iconMarginGlobal : 'me-1');
  const f11 = () => (root.efb_var && root.efb_var.f11) || {};
  const ascii = (s) => String(s == null ? '' : s).replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06F0)).replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));
  const note = () => { if (typeof efbApiNoteUserEditEfb === 'function') { try { efbApiNoteUserEditEfb(); } catch (e) {} } };

  /* ------------------------------------------------------------------ rules (twin of Form_Access::sanitize_key) */
  const RANGES = { age_min: [1, 120], rdrct_delay: [0, 30], time_limit: [1, 240], kiosk_reset: [2, 120], kiosk_idle: [0, 3600] };
  const BOOLS = ['land_on', 'kiosk_on'];
  const TEXTS = { acc_title: 200, land_title: 200, land_btn: 60, acc_forgot: 300, sched_weekly_msg: 300 };
  const AREAS = { acc_text: 600, land_text: 600 };
  const KEYS = ['acc_lock', 'acc_scope', 'acc_title', 'acc_text', 'acc_forgot', 'acc_pw', 'age_min', 'age_mode', 'land_on', 'land_title', 'land_text', 'land_btn', 'rdrct_delay', 'end_rules', 'time_limit', 'time_mode', 'kiosk_on', 'kiosk_reset', 'kiosk_idle', 'sched_weekly', 'sched_weekly_msg'];

  function efb_access_value_efb(key, v) {
    if (RANGES[key]) {
      if (v == null || typeof v === 'object' || typeof v === 'boolean') return '';
      const d = ascii(String(v).trim());
      if (!/^\d{1,6}$/.test(d)) return '';
      const n = Number(d);
      return (n < RANGES[key][0] || n > RANGES[key][1]) ? '' : String(n);
    }
    if (BOOLS.includes(key)) return [true, 1, '1', 'true', 'on'].includes(v) ? '1' : '';
    if (TEXTS[key]) return String(v == null ? '' : v).replace(/<[^>]*>?/g, '').replace(/[\r\n\t]+/g, ' ').replace(/\s{2,}/g, ' ').trim().slice(0, TEXTS[key]);
    if (AREAS[key]) return String(v == null ? '' : v).replace(/<[^>]*>?/g, '').trim().slice(0, AREAS[key]);
    if (key === 'acc_lock') return typeof v === 'string' && /^[a-z][a-z0-9_]{1,23}$/.test(v) ? v : '';
    if (key === 'acc_scope') return v === 'fill' ? 'fill' : 'view_fill';
    if (key === 'age_mode') return v === 'dob' ? 'dob' : 'confirm';
    if (key === 'time_mode') return v === 'block' ? 'block' : 'submit';
    if (key === 'acc_pw') return typeof v === 'string' && v !== '' && v.length <= 200 ? v : '';
    if (key === 'sched_weekly') return weeklyEncode(weeklyParse(v));
    if (key === 'end_rules') return endEncode(endDecode(v));
    return null;
  }

  /* ------------------------------------------------------------------ weekly hours (A1) */
  /** 'DAYS@HH:MM-HH:MM;…' → [{days:[0..6], a:'HH:MM', b:'HH:MM'}] (twin of Form_Gate::weekly_parse). */
  function weeklyParse(v) {
    const out = [];
    String(v == null ? '' : ascii(v)).split(';').forEach((part) => {
      const m = /^\s*([0-6]{1,7})@(\d{2}):(\d{2})-(\d{2}):(\d{2})\s*$/.exec(part);
      if (!m || out.length >= 14) return;
      const a = Number(m[2]) * 60 + Number(m[3]), b = Number(m[4]) * 60 + Number(m[5]);
      if (Number(m[3]) > 59 || Number(m[5]) > 59 || a >= 1440 || b > 1440 || a === b) return;
      out.push({ days: Array.from(new Set(m[1].split('').map(Number))).sort(), a: m[2] + ':' + m[3], b: m[4] + ':' + m[5] });
    });
    return out;
  }
  function weeklyEncode(list) {
    return list.filter((w) => w.days.length && /^\d{2}:\d{2}$/.test(w.a) && /^\d{2}:\d{2}$/.test(w.b) && w.a !== w.b).slice(0, 14).map((w) => w.days.join('') + '@' + w.a + '-' + w.b).join(';');
  }
  function dayNames() {
    const lang = String((root.efb_var && (root.efb_var.wp_lan || root.efb_var.language)) || 'en').replace('_', '-');
    const out = [];
    for (let d = 0; d < 7; d++) {
      let n = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][d];
      try { n = new Intl.DateTimeFormat(lang, { weekday: 'short', timeZone: 'UTC' }).format(new Date(Date.UTC(2023, 0, 1 + d))); } catch (e) {}
      out.push(n);
    }
    return out;
  }
  function weeklyRowHtml(w, i) {
    const names = dayNames();
    const sow = Number(f11().start_of_week != null ? f11().start_of_week : 1) || 0;
    const order = Array.from({ length: 7 }, (_, k) => (sow + k) % 7);
    const days = order.map((d) => `<label class="efb efb-wk-day"><input type="checkbox" class="efb form-check-input efb-wk-d" value="${d}" ${w.days.includes(d) ? 'checked' : ''}><span class="efb">${esc(names[d])}</span></label>`).join('');
    return `<fieldset class="efb efb-wk-row border rounded-3 p-2 mb-2" data-i="${i}">
      <legend class="efb visually-hidden">${esc(T('schedWeeklyRow', 'Opening hours %s').replace('%s', String(i + 1)))}</legend>
      <div class="efb efb-wk-days d-flex flex-wrap gap-1 mb-2">${days}</div>
      <div class="efb d-flex flex-wrap align-items-end gap-2">
        <label class="efb efb-wk-t">${esc(T('schedFrom', 'From'))}<input type="time" class="efb form-control efb-wk-a" value="${esc(w.a)}" required></label>
        <label class="efb efb-wk-t">${esc(T('schedTo', 'To'))}<input type="time" class="efb form-control efb-wk-b" value="${esc(w.b === '24:00' ? '23:59' : w.b)}" required></label>
        <button type="button" class="efb btn btn-sm btn-outline-danger efb-wk-del" aria-label="${esc(T('schedWeeklyDel', 'Remove these hours'))}"><i class="efb bi-trash" aria-hidden="true"></i></button>
      </div>
    </fieldset>`;
  }
  function efbAccessSchedEls() {
    const list = weeklyParse(val('sched_weekly'));
    const tz = esc((root.efb_var && root.efb_var.site_tz) || '');
    return `<div class="efb mt-3 mb-2" id="efbWeeklyEl">
      <div class="efb mb-1 fw-bold"><i class="efb bi-clock-history fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('schedWeekly', 'Weekly opening hours'))}</div>
      <small class="efb form-text text-muted d-block mb-2" id="efbWeeklyHelp">${esc(T('schedWeeklyHelp', 'Empty = open at all hours. Times are in the site time zone (%s). An end before the start runs past midnight.').replace('%s', tz))}</small>
      <div class="efb efb-wk-list" aria-describedby="efbWeeklyHelp">${list.map(weeklyRowHtml).join('')}</div>
      <button type="button" class="efb btn btn-sm btn-outline-pink efb-wk-add"><i class="efb bi-plus-lg ${icon()}" aria-hidden="true"></i>${esc(T('schedWeeklyAdd', 'Add opening hours'))}</button>
      <small class="efb text-danger d-none d-block mt-1 efb-wk-err" role="alert"></small>
      <div class="efb mt-2"><label for="schedWeeklyMsgEl" class="efb mb-1">${esc(T('schedWeeklyMsg', 'Message outside the opening hours (%s = next opening)'))}</label>
      <input type="text" maxlength="300" class="efb form-control efb h-d-efb border-d rounded-4 efb-acc-k" id="schedWeeklyMsgEl" data-key="sched_weekly_msg" value="${esc(val('sched_weekly_msg'))}"></div>
    </div>`;
  }
  function weeklyRead(box) {
    const list = [];
    let bad = false;
    box.querySelectorAll('.efb-wk-row').forEach((r) => {
      const days = Array.from(r.querySelectorAll('.efb-wk-d:checked')).map((c) => Number(c.value)).sort();
      const a = r.querySelector('.efb-wk-a').value, b = r.querySelector('.efb-wk-b').value;
      const ok = days.length && /^\d{2}:\d{2}$/.test(a) && /^\d{2}:\d{2}$/.test(b) && a !== b;
      r.classList.toggle('border-danger', !ok);
      if (!ok) bad = true; else list.push({ days, a, b });
    });
    const err = box.querySelector('.efb-wk-err');
    if (err) { err.textContent = bad ? T('schedWeeklyErr', 'Pick at least one day and two different times for each row.') : ''; err.classList.toggle('d-none', !bad); }
    return weeklyEncode(list);
  }

  /* ------------------------------------------------------------------ lock (A4, A5, F22) */
  function providers() {
    const known = (f11().access || ['password', 'age']).filter((p) => p !== 'age');
    const list = [['', T('accLockNone', 'No lock')], ['password', T('accPwOn', 'A password')]];
    list.push(['acl', T('accAcl', 'An access list (Google Sheet, webhook or a list)') + (known.includes('acl') ? '' : ' — Pro')]);
    known.forEach((p) => { if (!['password', 'acl'].includes(p) && root.efbAccessPanels && root.efbAccessPanels[p]) list.push([p, root.efbAccessPanels[p].label || p]); });
    return list;
  }
  function efbAccessLockEls() {
    const lock = val('acc_lock');
    // QA r9 A5: each choice takes its own direction (dir="auto"): an English one not translated yet on a right-to-left
    // screen was cut at its start in the closed select at 375 px ("s list (Google Sheet, …"); now its end is cut (…).
    const opts = providers().map(([v, l]) => `<option value="${esc(v)}" dir="auto" ${lock === v ? 'selected' : ''}>${esc(l)}</option>`).join('');
    const pwSet = on('acc_pw_set');
    return `<div class="efb mt-3 mb-2 efb-acc-sec" id="efbAccLockEl">
      <div class="efb mb-1 fw-bold"><i class="efb bi-lock fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('accLock', 'Who can open this form'))}</div>
      <label for="accLockSel" class="efb mb-1">${esc(T('accLockSel', 'Lock'))}</label>
      <select class="efb form-select efb border-d rounded-4 efb-acc-k" id="accLockSel" data-key="acc_lock" style="text-overflow:ellipsis">${opts}</select>
      <div class="efb efb-acc-lock-more ${lock ? '' : 'd-none'}">
        <div class="efb mt-2 efb-acc-pw ${lock === 'password' ? '' : 'd-none'}">
          <label for="accPwEl" class="efb mb-1">${esc(pwSet ? T('accPwChange', 'New password (empty = keep the current one)') : T('accPwLabel', 'Password'))}</label>
          <input type="password" autocomplete="new-password" maxlength="200" class="efb form-control efb h-d-efb border-d rounded-4 efb-acc-k" id="accPwEl" data-key="acc_pw" dir="ltr" aria-describedby="accPwHelp">
          <small class="efb form-text text-muted d-block mt-1" id="accPwHelp">${esc(pwSet ? T('accPwIsSet', 'A password is set. It is stored only as a hash and is never shown.') : T('accPwHelp', 'Visitors type it to open the form. It is stored only as a hash.'))}</small>
        </div>
        <div class="efb mt-2 efb-acc-acl ${lock === 'acl' ? '' : 'd-none'}" id="efbAccPanel"></div>
        <label for="accScopeSel" class="efb mb-1 mt-2">${esc(T('accScope', 'What the lock covers'))}</label>
        <select class="efb form-select efb border-d rounded-4 efb-acc-k" id="accScopeSel" data-key="acc_scope">
          <option value="view_fill" dir="auto" ${val('acc_scope') !== 'fill' ? 'selected' : ''}>${esc(T('accScopeVF', 'Seeing and filling the form'))}</option>
          <option value="fill" dir="auto" ${val('acc_scope') === 'fill' ? 'selected' : ''}>${esc(T('accScopeF', 'Filling only (the form is visible)'))}</option>
        </select>
        ${inputEl('accTitleEl', 'acc_title', T('accTitle', 'Title of the lock screen'), 200)}
        ${areaEl('accTextEl', 'acc_text', T('accText', 'Text of the lock screen'))}
        ${inputEl('accForgotEl', 'acc_forgot', T('accForgot', 'Text under “Forgot?” (who to contact)'), 300)}
      </div>
      <div class="efb mt-3">
        <label for="ageMinEl" class="efb mb-1"><i class="efb bi-person-check fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('ageMin', 'Minimum age (empty = no age check)'))}</label>
        <input type="text" inputmode="numeric" maxlength="3" class="efb form-control efb h-d-efb border-d rounded-4 efb-acc-k" id="ageMinEl" data-key="age_min" value="${esc(val('age_min'))}" aria-describedby="ageMinHelp">
        <small class="efb form-text text-muted d-block mt-1" id="ageMinHelp">${esc(T('ageHelp', 'Visitors confirm their age before they see the form. This is not an identity check.'))}</small>
        <label for="ageModeSel" class="efb mb-1 mt-2">${esc(T('ageMode', 'How visitors answer'))}</label>
        <select class="efb form-select efb border-d rounded-4 efb-acc-k" id="ageModeSel" data-key="age_mode">
          <option value="confirm" dir="auto" ${val('age_mode') !== 'dob' ? 'selected' : ''}>${esc(T('ageModeC', 'A button: “I am old enough”'))}</option>
          <option value="dob" dir="auto" ${val('age_mode') === 'dob' ? 'selected' : ''}>${esc(T('ageModeD', 'Date of birth'))}</option>
        </select>
      </div>
    </div>`;
  }
  function inputEl(id, key, label, max, type) {
    return `<div class="efb mt-2 mb-2"><label for="${id}" class="efb mb-1">${esc(label)}</label>
      <input type="${type || 'text'}" maxlength="${max}" class="efb form-control efb h-d-efb border-d rounded-4 efb-acc-k" id="${id}" data-key="${key}" value="${esc(val(key))}"></div>`;
  }
  function areaEl(id, key, label) {
    return `<div class="efb mt-2 mb-2"><label for="${id}" class="efb mb-1">${esc(label)}</label>
      <textarea rows="3" maxlength="600" class="efb form-control efb border-d rounded-4 efb-acc-k" id="${id}" data-key="${key}">${esc(val(key))}</textarea></div>`;
  }
  function numEl(id, key, label, help, max) {
    return `<div class="efb mt-2 mb-2"><label for="${id}" class="efb mb-1">${esc(label)}</label>
      <input type="text" inputmode="numeric" maxlength="${max || 4}" class="efb form-control efb h-d-efb border-d rounded-4 efb-acc-k" id="${id}" data-key="${key}" value="${esc(val(key))}"${help ? ` aria-describedby="${id}Help"` : ''}>
      ${help ? `<small class="efb form-text text-muted d-block mt-1" id="${id}Help">${esc(help)}</small>` : ''}</div>`;
  }
  function toggleEl(id, key, label) {
    const active = on(key);
    return `<div class="efb mx-1 my-3"><button type="button" id="${id}" data-key="${key}" class="efb mx-0 btn h-s-efb btn-toggle efb-acc-k ${active ? 'active' : ''}" aria-pressed="${active ? 'true' : 'false'}" autocomplete="off"><div class="efb handle"></div></button>
      <label class="efb form-check-label" for="${id}">${esc(label)}</label></div>`;
  }

  /* ------------------------------------------------------------------ endings (A8) */
  function endDecode(v) {
    if (Array.isArray(v)) return v;
    if (typeof v !== 'string' || v.indexOf('b64:') !== 0) return [];
    try { const j = JSON.parse(decodeURIComponent(escape(atob(v.slice(4))))); return Array.isArray(j) ? j : []; } catch (e) { return []; }
  }
  function endEncode(list) {
    const ok = (list || []).filter((r) => r && /^[A-Za-z0-9_-]{1,64}$/.test(String(r.f || '')) && (r.t || r.m || r.u)).slice(0, 10)
      .map((r) => ({ f: String(r.f), op: ['is', 'not', 'has', 'gt', 'lt', 'empty'].includes(r.op) ? r.op : 'is', v: String(r.v || '').slice(0, 200), t: String(r.t || '').slice(0, 150), m: String(r.m || '').slice(0, 1000), u: /^https?:\/\//i.test(String(r.u || '').trim()) ? String(r.u).trim().slice(0, 500) : '' }));
    return ok.length ? 'b64:' + btoa(unescape(encodeURIComponent(JSON.stringify(ok)))) : '';
  }
  function fieldOpts(cur) {
    const skip = ['step', 'html', 'link', 'heading', 'pdate', 'yesNo_', 'esign', 'file', 'dadfile', 'payment', 'stripe', 'persiapay', 'paypal'];
    return [`<option value="">—</option>`].concat((typeof valj_efb !== 'undefined' ? valj_efb : []).filter((x, i) => i > 0 && x && x.id_ && x.type && !skip.includes(x.type) && x.type !== 'option' && !x.parent)
      .map((x) => `<option value="${esc(x.id_)}" ${cur === x.id_ ? 'selected' : ''}>${esc(String(x.name || x.id_))}</option>`)).join('');
  }
  function endRowHtml(r, i) {
    const ops = [['is', T('endOpIs', 'is')], ['not', T('endOpNot', 'is not')], ['has', T('endOpHas', 'contains')], ['gt', T('endOpGt', 'is more than')], ['lt', T('endOpLt', 'is less than')], ['empty', T('endOpEmpty', 'is empty')]]
      .map(([v, l]) => `<option value="${v}" ${r.op === v ? 'selected' : ''}>${esc(l)}</option>`).join('');
    const n = i + 1;
    return `<fieldset class="efb efb-end-row border rounded-3 p-2 mb-2" data-i="${i}">
      <legend class="efb fs-7 fw-bold px-1">${esc(T('endRuleN', 'Ending %s').replace('%s', String(n)))}</legend>
      <div class="efb row g-2">
        <div class="efb col-12"><label class="efb fs-7" for="endF${i}">${esc(T('endWhen', 'When the answer to'))}</label><select id="endF${i}" class="efb form-select form-select-sm efb-end-f">${fieldOpts(r.f)}</select></div>
        <div class="efb col-6"><label class="efb fs-7" for="endO${i}">${esc(T('endOp', 'Condition'))}</label><select id="endO${i}" class="efb form-select form-select-sm efb-end-op">${ops}</select></div>
        <div class="efb col-6"><label class="efb fs-7" for="endV${i}">${esc(T('endVal', 'Value'))}</label><input id="endV${i}" type="text" maxlength="200" class="efb form-control form-control-sm efb-end-v" value="${esc(r.v || '')}"></div>
        <div class="efb col-12"><label class="efb fs-7" for="endT${i}">${esc(T('endTitle', 'Title of this ending'))}</label><input id="endT${i}" type="text" maxlength="150" class="efb form-control form-control-sm efb-end-t" value="${esc(r.t || '')}"></div>
        <div class="efb col-12"><label class="efb fs-7" for="endM${i}">${esc(T('endText', 'Text of this ending'))}</label><textarea id="endM${i}" rows="2" maxlength="1000" class="efb form-control form-control-sm efb-end-m">${esc(r.m || '')}</textarea></div>
        <div class="efb col-12"><label class="efb fs-7" for="endU${i}">${esc(T('endUrl', 'Or go to this address (optional)'))}</label><input id="endU${i}" type="url" dir="ltr" maxlength="500" class="efb form-control form-control-sm efb-end-u" value="${esc(r.u || '')}" placeholder="https://"></div>
      </div>
      <button type="button" class="efb btn btn-sm btn-outline-danger mt-2 efb-end-del"><i class="efb bi-trash ${icon()}" aria-hidden="true"></i>${esc(T('endDel', 'Remove this ending'))}</button>
    </fieldset>`;
  }
  function endRead(box) {
    const list = [];
    box.querySelectorAll('.efb-end-row').forEach((r) => list.push({ f: r.querySelector('.efb-end-f').value, op: r.querySelector('.efb-end-op').value, v: r.querySelector('.efb-end-v').value, t: r.querySelector('.efb-end-t').value, m: r.querySelector('.efb-end-m').value, u: r.querySelector('.efb-end-u').value }));
    return list;
  }

  /* ------------------------------------------------------------------ start and end screens section */
  function startEndEls() {
    if (['login', 'register'].includes(row0().type)) return '<!--efb start and end screens: not for login forms-->';
    const rules = endDecode(val('end_rules'));
    return `
          <!-- start and end screens (F11 phase 2) -->
          <div class="efb d-grid gap-2">
            <button class="efb btn btn-outline-light mt-3" id="startend_collapse" type="button" data-bs-toggle="collapse" data-bs-target="#collapseStartEnd" aria-expanded="false" aria-controls="collapseStartEnd">
              <i class="efb bi-signpost-split me-1" aria-hidden="true"></i>${esc(T('startEnd', 'Start and end screens'))}
            </button>
          </div>
          <div class="efb mb-3 mt-3 collapse" id="collapseStartEnd">
            <div class="efb mb-3 px-3 row" id="efbStartEndBox">
              ${toggleEl('landOnEl', 'land_on', T('landOn', 'Show a start screen before the form'))}
              <div class="efb efb-land-more ${on('land_on') ? '' : 'd-none'}">
                ${inputEl('landTitleEl', 'land_title', T('landTitle', 'Title (empty = the form name)'), 200)}
                ${areaEl('landTextEl', 'land_text', T('landText', 'Description'))}
                ${inputEl('landBtnEl', 'land_btn', T('landBtn', 'Start button label'), 60)}
              </div>
              ${numEl('rdDelayEl', 'rdrct_delay', T('rdDelay', 'Seconds before the redirect after sending (0-30)'), T('rdDelayHelp', 'Only when “After sending” goes to another page. A countdown and a “Stay on this page” button are shown.'), 2)}
              <div class="efb mt-3" id="efbEndRulesEl">
                <div class="efb mb-1 fw-bold"><i class="efb bi-flag fs-7 ${icon()}" aria-hidden="true"></i>${esc(T('endRules', 'Endings by answer'))}</div>
                <small class="efb form-text text-muted d-block mb-2">${esc(T('endRulesHelp', 'The first ending that matches is shown after sending; otherwise the usual thank-you message. Conditional Logic confirmation rules come first.'))}</small>
                <div class="efb efb-end-list">${rules.map(endRowHtml).join('')}</div>
                <button type="button" class="efb btn btn-sm btn-outline-pink efb-end-add"><i class="efb bi-plus-lg ${icon()}" aria-hidden="true"></i>${esc(T('endAdd', 'Add an ending'))}</button>
              </div>
              ${numEl('timeLimitEl', 'time_limit', T('timeLimit', 'Time to fill the form (minutes, empty = no limit)'), T('timeLimitHelp', 'The clock starts when the form is shown (or Start is pressed) and keeps running on reload.'), 3)}
              <div class="efb mt-2 mb-2"><label for="timeModeSel" class="efb mb-1">${esc(T('timeMode', 'When the time is up'))}</label>
                <select class="efb form-select efb border-d rounded-4 efb-acc-k" id="timeModeSel" data-key="time_mode">
                  <option value="submit" ${val('time_mode') !== 'block' ? 'selected' : ''}>${esc(T('timeModeS', 'Send the answers automatically'))}</option>
                  <option value="block" ${val('time_mode') === 'block' ? 'selected' : ''}>${esc(T('timeModeB', 'Close the form'))}</option>
                </select></div>
              ${toggleEl('kioskOnEl', 'kiosk_on', T('kioskOn', 'Kiosk mode (a shared device)'))}
              <div class="efb efb-kiosk-more ${on('kiosk_on') ? '' : 'd-none'}">
                <small class="efb form-text text-muted d-block mb-2">${esc(T('kioskHelp', 'After each answer the form starts again. Nothing is kept in the browser; “Save and continue later” and partial answers are turned off.'))}</small>
                ${numEl('kioskResetEl', 'kiosk_reset', T('kioskResetL', 'Seconds before the form starts again'), '', 3)}
                ${numEl('kioskIdleEl', 'kiosk_idle', T('kioskIdleL', 'Clear an unfinished answer after this many idle seconds (empty = never)'), '', 4)}
              </div>
            </div>
          </div>
          <!-- start and end screens end -->`;
  }

  /* ------------------------------------------------------------------ events */
  function write(key, v) {
    if (typeof valj_efb === 'undefined' || !valj_efb[0]) return;
    if (v === '' && key === 'acc_pw') { delete valj_efb[0].acc_pw; return; }
    valj_efb[0][key] = v;
    note();
  }
  function efb_access_change_efb(el) {
    const key = el && el.getAttribute('data-key');
    if (!key || !KEYS.includes(key)) return;
    let v;
    if (el.classList.contains('btn-toggle')) {
      const isOn = !el.classList.contains('active');
      el.classList.toggle('active', isOn);
      el.setAttribute('aria-pressed', isOn ? 'true' : 'false');
      v = isOn ? '1' : '';
    } else v = efb_access_value_efb(key, el.value);
    if (RANGES[key] && el.value !== v) el.value = v;
    if (key === 'acc_lock' && v === 'acl' && !((f11().access || []).includes('acl'))) {
      el.value = val('acc_lock');
      if (typeof efb_capability_prompt_efb === 'function') efb_capability_prompt_efb('addon:AdnACL', 1, el);
      return;
    }
    write(key, v);
    const sec = el.closest('#efbAccLockEl');
    if (key === 'acc_lock' && sec) {
      sec.querySelector('.efb-acc-lock-more').classList.toggle('d-none', !v);
      sec.querySelector('.efb-acc-pw').classList.toggle('d-none', v !== 'password');
      const panel = sec.querySelector('#efbAccPanel');
      panel.classList.toggle('d-none', !(v && v !== 'password'));
      mountPanel(panel, v);
    }
    if (key === 'land_on') { const m = document.querySelector('.efb-land-more'); if (m) m.classList.toggle('d-none', v !== '1'); }
    if (key === 'kiosk_on') { const m = document.querySelector('.efb-kiosk-more'); if (m) m.classList.toggle('d-none', v !== '1'); if (v === '1') { valj_efb[0].draft_on = ''; valj_efb[0].partial_on = ''; ['draftOnEl', 'partialOnEl'].forEach((id) => { const t = document.getElementById(id); if (t) { t.classList.remove('active'); t.setAttribute('aria-pressed', 'false'); } }); } }
  }
  function mountPanel(panel, id) {
    if (!panel) return;
    panel.innerHTML = '';
    const p = root.efbAccessPanels && root.efbAccessPanels[id];
    if (p && typeof p.mount === 'function') { try { p.mount(panel, row0()); } catch (e) { panel.textContent = String(e && e.message || e); } }
    else if (id === 'acl') panel.innerHTML = aclUnavailableHtml();
  }
  /* QA g3: a form saved with the access list on a site that cannot run it now (below Pro, or the add-on is off) says
     why, instead of an empty panel: the form stays closed to visitors (fail closed) and the list is kept. */
  function aclReason() {
    const cap = root.efb_var && root.efb_var.capabilities && root.efb_var.capabilities.features && root.efb_var.capabilities.features['setting:form_access_list'];
    if (cap && (cap.reason === 'plan' || cap.reason === 'addon')) return cap.reason;
    return Number(root.efb_var && root.efb_var.setting && root.efb_var.setting.package_type) === 1 ? 'addon' : 'plan';
  }
  function aclUnavailableHtml() {
    const plan = aclReason() === 'plan';
    const base = (root.efb_var && root.efb_var.ajax_url) ? String(root.efb_var.ajax_url).replace(/admin-ajax\.php.*$/, '') : '/wp-admin/';
    // Round 2: %s = the plan's name as the rest of the admin writes it (pro), isolated in the sentence.
    const text = plan ? T('accAclNeedsPlan', 'The access list needs the %s plan. Until you upgrade, this form stays closed: visitors see "This form is not available right now." Your list and its settings are kept.')
      : T('accAclAddonOff', 'The Access List add-on is off, so this form stays closed: visitors see "This form is not available right now." Turn the add-on on in Add-ons. Your list and its settings are kept.');
    const link = plan ? `<a class="efb efb-acc-acl-plan" href="${esc(base + 'admin.php?page=Emsfb_addon')}" role="button" onclick="if(typeof efb_upgrade_prompt_efb==='function'){event.preventDefault();efb_upgrade_prompt_efb({feature:'addon:AdnACL',fallback:'pro',origin:'form_settings',opener:this});}">${esc(T('unavSeePlans', 'See the plans'))}</a>`
      : `<a class="efb efb-acc-acl-addons" href="${esc(base + 'admin.php?page=Emsfb_addon')}">${esc(T('addons', 'Add-ons'))}</a>`;
    return `<div class="efb efb-acc-acl-off alert alert-warning fs-7 mb-2 p-2" role="note" id="efbAccAclOff" data-reason="${plan ? 'plan' : 'addon'}" dir="auto" style="unicode-bidi:plaintext;overflow-wrap:anywhere">${String(text).split('%s').map(esc).join(`<bdi>${esc(T('pro', 'Pro'))}</bdi>`)} ${link}</div>`;
  }
  if (typeof document !== 'undefined') {
    document.addEventListener('change', (e) => {
      const t = e.target;
      if (!t || !t.closest) return;
      if (t.classList && t.classList.contains('efb-acc-k') && !t.classList.contains('btn-toggle')) { efb_access_change_efb(t); return; }
      const wk = t.closest('#efbWeeklyEl');
      if (wk && t.closest('.efb-wk-list')) { write('sched_weekly', weeklyRead(wk)); return; }
      const er = t.closest('#efbEndRulesEl');
      if (er) write('end_rules', endEncode(endRead(er)));
    });
    document.addEventListener('input', (e) => {
      const t = e.target;
      if (t && t.closest && t.closest('#efbEndRulesEl') && t.matches('input,textarea')) write('end_rules', endEncode(endRead(t.closest('#efbEndRulesEl'))));
    });
    document.addEventListener('click', (e) => {
      const t = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!t) return;
      if (t.classList.contains('efb-acc-k') && t.classList.contains('btn-toggle')) { efb_access_change_efb(t); return; }
      const wk = t.closest('#efbWeeklyEl');
      if (wk && t.classList.contains('efb-wk-add')) {
        const list = wk.querySelector('.efb-wk-list');
        list.insertAdjacentHTML('beforeend', weeklyRowHtml({ days: [1, 2, 3, 4, 5], a: '09:00', b: '17:00' }, list.children.length));
        write('sched_weekly', weeklyRead(wk));
        const first = list.lastElementChild.querySelector('input');
        if (first) first.focus();
        return;
      }
      if (wk && t.classList.contains('efb-wk-del')) { const add = wk.querySelector('.efb-wk-add'); t.closest('.efb-wk-row').remove(); write('sched_weekly', weeklyRead(wk)); if (add) add.focus(); return; }
      const er = t.closest('#efbEndRulesEl');
      if (er && t.classList.contains('efb-end-add')) {
        const list = er.querySelector('.efb-end-list');
        if (list.children.length >= 10) return;
        list.insertAdjacentHTML('beforeend', endRowHtml({ f: '', op: 'is', v: '', t: '', m: '', u: '' }, list.children.length));
        const s = list.lastElementChild.querySelector('select');
        if (s) s.focus();
        return;
      }
      if (er && t.classList.contains('efb-end-del')) { const add = er.querySelector('.efb-end-add'); t.closest('.efb-end-row').remove(); write('end_rules', endEncode(endRead(er))); if (add) add.focus(); }
    });
    document.addEventListener('shown.bs.collapse', (e) => {
      if (!e.target || e.target.id !== 'collapseAccess') return;
      const panel = document.getElementById('efbAccPanel');
      if (panel && !panel.childElementCount && val('acc_lock') && val('acc_lock') !== 'password') mountPanel(panel, val('acc_lock'));
    });
  }

  const api = { efb_access_value_efb, efbAccessSchedEls, efbAccessLockEls, startEndEls, efb_access_change_efb, efbWeeklyParse: weeklyParse, efbWeeklyEncode: weeklyEncode, efbEndDecode: endDecode, efbEndEncode: endEncode };
  Object.keys(api).forEach((k) => { root[k] = api[k]; });
  root.efbAccessPanels = root.efbAccessPanels || {};
  root.EFB_ACCESS_KEYS = KEYS;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
