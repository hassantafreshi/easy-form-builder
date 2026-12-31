/**
 * What in a form a visitor could not fill, said to the owner beside the switch and once more after a save (nothing is
 * refused or changed): a required field nobody can fill, a minimum of choices nobody can reach, a list without a choice, a
 * choice without a text, a map that takes no place, a latest day before the earliest one, "Redirect page" without an address. The page and the submit treat them the same way:
 * twin of Emsfb\Form_Heal::reach_patch() (includes/class-Emsfb-form-heal.php).
 */
(function (root) {
  'use strict';
  const LISTS = ['select', 'radio', 'checkbox', 'multiselect', 'imgRadio', 'chlRadio', 'chlCheckBox', 'trmCheckbox', 'ranking', 'table_matrix', 'paySelect', 'payRadio', 'payCheckbox', 'payMultiselect'];
  const PLACES = ['stateProvince', 'statePro', 'cityList', 'city'];
  const COUNTED = ['checkbox', 'payCheckbox', 'chlCheckBox', 'multiselect', 'payMultiselect'];
  const NO_DEFAULT = ['file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder', 'esign', 'maps', 'blanks', 'ranking', 'table_matrix'];
  const INPUTS = LISTS.concat(NO_DEFAULT, ['text', 'firstName', 'lastName', 'email', 'tel', 'mobile', 'url', 'number', 'textarea', 'password', 'date', 'advdate', 'pdate', 'ardate', 'color', 'range', 'postalcode',
    'address_line', 'conturyList', 'country', 'stateProvince', 'statePro', 'cityList', 'city', 'yesNo', 'switch', 'rating', 'pointr5', 'pointr10', 'prcfld']);
  const OPENS = ['show_field', 'hide_field', 'enable_field', 'disable_field', 'set_value', 'copy_value', 'calculate'];
  const on = (v) => v === true || v === 1 || v === '1' || v === 'true';
  const flat = (v) => typeof v === 'string' || typeof v === 'number' || typeof v === 'boolean';
  const text = (v) => (flat(v) ? String(v).trim() : '');
  const arr = (v) => (Array.isArray(v) ? v : []);

  function closed(r) {
    const R = root.EfbRules;
    return on(r.hidden) || on(r.disabled) || (!!R && typeof R.isReadonly === 'function' && !!R.isReadonly(r));
  }
  /* The field starts with a value for every visitor (the page's address fills it only for those who come with the link).
   * names: the texts and ids a list's default can name (null = not known here). */
  function hasDefault(r, names) {
    if (NO_DEFAULT.indexOf(r.type) !== -1) return false;
    const all = [].concat(r.value).filter((v) => text(v) !== '').map(String);
    if (LISTS.indexOf(r.type) !== -1) return names === null ? all.length > 0 : all.some((v) => names.indexOf(v) !== -1);
    return all.some(sure);
  }
  /* A default that is never empty: words, or a tag every page fills in; not only {get:…}, {cookie:…} or {user:…} without a fallback. */
  function sure(v) {
    const S = root.EFBSmart;
    if (v.indexOf('{') === -1 || !S || typeof S.parse !== 'function') return true;
    return S.parse(v).some((p) => (p.t === 'text' ? p.v.trim() !== '' : String(p.fb || '').trim() !== '' || ['date', 'form', 'site'].indexOf(p.ns) !== -1));
  }

  /** The problems of a form's rows, in their order: [{code, id, dataId, name, n}] ("formSet" is the form's settings). */
  function problems(rows) {
    const out = [];
    if (!Array.isArray(rows) || !rows[0] || typeof rows[0] !== 'object') return out;
    const r0 = rows[0], kids = {}, names = {}, bare = {}, grp = {}, opens = {}, shown = {};
    let rules = 0; // of the add-on: with one, the page and the submit leave out what is hidden
    if (r0.thank_you === 'rdrct' && ['', 'null', 'undefined'].indexOf(text(r0.rePage)) !== -1) out.push({ code: 'redirect', id: 'formSet', dataId: 'formSet', name: '' });
    rows.forEach((r, i) => {
      if (i < 1 || !r || typeof r !== 'object') return;
      if (r.type === 'option' || r.type === 'r_matrix') { const box = text(r.value) !== '' ? kids : bare; box[r.parent] = (box[r.parent] || 0) + 1; if (box === kids) (names[r.parent] = names[r.parent] || []).push(String(r.value), String(r.id_)); }
      if (r.cmp_grp && (on(r.addr_lookup) || on(r.addr_locate) || r.addr_copy_from)) grp[r.cmp_grp] = 1;
    });
    arr(r0.logic_rules).forEach((rule) => {
      if (!rule || typeof rule !== 'object' || ('enabled' in rule && (!rule.enabled || rule.enabled === '0'))) return;
      if (arr(rule.actions).length && rule.conditions && arr(rule.conditions.items).length) rules++;
      arr(rule.actions).forEach((a) => { if (a && OPENS.indexOf(a.type) !== -1) opens[a.target] = 1; if (a && a.type === 'show_field') shown[a.target] = 1; });
    });
    arr(r0.conditions).forEach((c) => { if (c && c.id_) { opens[c.id_] = shown[c.id_] = 1; if (on(c.state)) rules++; } });
    let above = false; // a country or state list above fills an empty list below it
    const autofill = Number(r0.autofill_id) > 0 || ('autofill_id' in r0 && on(r0.auto_fill)) || on(r0.autofill_api);
    rows.forEach((r, i) => {
      if (i < 1 || !r || typeof r !== 'object') return;
      const put = (code, n) => out.push({ code: code, id: r.id_, dataId: r.dataId || r.id_ + '-id', name: text(r.name), n: n });
      if (rules && r0.type === 'payment' && on(r.hidden) && !shown[r.id_] && (/^(prcfld|pay(Radio|Select|Checkbox|Multiselect))$/.test(r.type) || (r.type === 'calc' && on(r.calc_as_price)))) put('hiddenprice', r.type);
      if (INPUTS.indexOf(r.type) === -1) return;
      const dyn = !!r.dyn_src && r.dyn_src !== '0', n = (kids[r.id_] || 0) + (on(r.op_other) ? 1 : 0), list = (LISTS.indexOf(r.type) !== -1 || (!above && PLACES.indexOf(r.type) !== -1 && !r.cmp_grp)) && !dyn;
      if (['conturyList', 'country', 'stateProvince', 'statePro'].indexOf(r.type) !== -1) above = true;
      if (list && n < 1) put('nochoice');
      if (list && bare[r.id_]) put('emptychoice');
      if (on(r.required) && !(list && n < 1) && closed(r) && !hasDefault(r, dyn ? null : names[r.id_] || []) && !autofill && !opens[r.id_] && !(r.cmp_grp && grp[r.cmp_grp])) put('closed');
      if (on(r.disabled) && r.prefill_key && r.prefill_key !== '0') put('keyoff');
      if (r.type === 'maps' && on(r.required) && 'mark' in r && Number(r.mark) < 1) put('mapshow');
      if (r.type === 'advdate' && root.efbCalUnreadEfb && root.efbCalUnreadEfb(r.id_)) put('unread', root.efbCalUnreadEfb(r.id_));
      if (r.type === 'date' && /^\d{4}-/.test(r.milen) && /^\d{4}-/.test(r.mlen) && r.milen > r.mlen) put('dates');
      if (COUNTED.indexOf(r.type) !== -1 && parseInt(r.minSelect, 10) > 0 && !(list && n < 1)) {
        const max = parseInt(r.maxSelect, 10) || 0, most = Math.min(max > 0 ? max : Infinity, dyn ? Infinity : n);
        if (parseInt(r.minSelect, 10) > most) put('min', most);
      }
    });
    return out;
  }

  const decT = (s) => String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&');
  const T = (k, fb) => {
    try { if (root.efb_var && root.efb_var.text && root.efb_var.text[k]) return decT(root.efb_var.text[k]); } catch (e) {}
    return fb;
  };
  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function sentence(p) {
    switch (p.code) {
      case 'dates': return T('cal_b_err_minmax', 'The earliest date is after the latest date.');
      case 'unread': return p.n;
      case 'mapshow':
      case 'closed': return T('chkClosed', 'Visitors cannot fill this field, so it is not required.');
      case 'keyoff': return T('chkKeyOff', 'A disabled field is not filled from the page address.');
      case 'hiddenprice': return T('chkHiddenPrice', 'This price is hidden, so it is not counted in a form with rules.') + (p.n === 'calc' ? '' : ' ' + T('chkHiddenPriceDo', 'To count it, show the field and disable it instead.'));
      case 'nochoice': return T('chkNoChoice', 'This field has no choices yet, so visitors can leave it empty.');
      case 'emptychoice': return T('chkEmptyChoice', 'A choice has no text. An answer without a text cannot be stored.');
      case 'min': return T('chkMin', 'At most %1$s can be chosen here, so a higher minimum counts as %2$s.').replace(/%(?:[12]\$)?s/g, String(p.n));
      case 'redirect': return T('chkRedirect', 'The address of the page is missing. Visitors see the thank-you message instead.');
      default: return '';
    }
  }

  /** The notes of the open settings panel, each right after the control it is about. */
  const AT = { mapshow: ['requiredEl', 'marksEl'], dates: ['mLenEl'], closed: ['requiredEl', 'hiddenEl', 'disabledEl', 'readonlyEl'], keyoff: ['prefillKeyEl'], hiddenprice: ['hiddenEl'], nochoice: ['optionListeHeadfb'], emptychoice: ['optionListefb'], min: ['selectMultiSelectMinEl', 'chMinSelectEl'], redirect: ['thankYouredirectEl'] };
  function refresh() {
    const panel = document.getElementById('sideMenuConEfb');
    if (!panel || typeof valj_efb === 'undefined') return;
    const open = String(root.efbOpenSettingIdEfb || ''), want = {};
    problems(valj_efb).forEach((p) => {
      if (p.dataId !== open) return;
      AT[p.code].forEach((id) => {
        const el = panel.querySelector('#' + id);
        if (el && (p.code !== 'closed' || el.classList.contains('active'))) want[id] = sentence(p);
      });
    });
    panel.querySelectorAll('.efb-chk-note').forEach((n) => { if (want[n.dataset.at] === undefined) n.remove(); });
    Object.keys(want).forEach((id) => {
      const el = panel.querySelector('#' + id), host = el.classList.contains('btn-toggle') || id === 'chMinSelectEl' ? el.parentElement : el;
      let n = panel.querySelector('.efb-chk-note[data-at="' + id + '"]');
      if (!n) {
        n = document.createElement('small');
        n.className = 'efb efb-chk-note d-block text-darkb fs-7 my-1 mx-1';
        n.dataset.at = id;
        n.setAttribute('role', 'status');
        n.setAttribute('dir', 'auto');
        if (host === el) el.insertAdjacentElement('afterend', n); else host.appendChild(n);
      }
      if (n.dataset.t !== want[id]) { n.dataset.t = want[id]; n.innerHTML = '<i class="efb bi-info-circle mx-1" aria-hidden="true"></i>' + esc(want[id]); }
    });
  }
  let timers = [];
  function later() { timers.forEach(clearTimeout); timers = [80, 450].map((ms) => setTimeout(() => { try { refresh(); } catch (e) { /* the panel works without the notes */ } }, ms)); }
  if (typeof document !== 'undefined' && document.addEventListener) ['click', 'change'].forEach((ev) => document.addEventListener(ev, later, true));

  /** The note of the "Saved" dialog: each field by its name (a press opens its settings) and what a visitor meets there. */
  function savedNote(rows) {
    const list = problems(rows).filter((p) => p.code !== 'closed'); // a hidden required field is no mistake: its switch says it
    if (!list.length) return '';
    const items = list.slice(0, 8).map((p) => {
      const name = p.code === 'redirect' ? T('redirectPage', 'Redirect page') : p.name || T('field', 'Field');
      return `<li data-code="${p.code}"><button type="button" class="efb-pay-ready-note__fix" data-id="${esc(p.id)}" onclick="efb_pay_open_field_efb(this.dataset.id)">${esc(name)}</button> ${esc(sentence(p))}</li>`;
    }).join('');
    return `<div class="efb-dlg__note efb-dlg__note--warn efb-pay-ready-note" id="efbCheckNote" role="status" dir="auto"><i class="bi bi-info-circle" aria-hidden="true"></i><span><strong>${esc(T('chkSaved', 'Saved. Please have a look at this:'))}</strong><ul class="efb-pay-ready-note__list">${items}</ul></span></div>`;
  }

  const api = { problems: problems, sentence: sentence, refresh: refresh, later: later, savedNote: savedNote };
  root.efbFormCheck = api;
  if (typeof module === 'object' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
