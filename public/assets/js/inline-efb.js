/**
 * F16 / F20-P21: inline validation and the error summary, as one small module any EFB page can use
 * (window.EFBInline, contract version 1; docs/a11y/inline-validation-contract.en.md).
 *
 *  - a field's error: the text under the field (textContent, never HTML), aria-invalid and the message
 *    first in aria-describedby (the description and F03 hints kept), a hidden "Error:" before it for screen
 *    readers (CSS reads data-efb-prefix, so textContent stays the message), cleared the same way;
 *  - one polite live region per form, a GOV.UK-style error summary with links that move focus to the field
 *    (a radio group: the chosen or first choice; a select; a phone; a file button), focus on a step;
 *  - "blur" timing for any form (attach(): nothing while typing, checked when leaving a changed field,
 *    cleared while typing once right, every field on Send) and a "leave this page?" warning while unsent;
 *  - numbers in the page's digits and lists joined the page's way (Intl), for messages;
 *  - readNumber(): a number as a person writes it (12,50 · ۱۲٫۵ · 1.250,50) as the clean one, and the same while typing in
 *    the plugin's number boxes, on a form's page and in the builder.
 *
 * The form runtime (core-efb.js) keeps its own checks and calls these; another add-on (the customer portal)
 * can call attach() on its own form. Nothing here talks to the server: the server stays authoritative and its
 * answer ({field_id, m, code} or errors: [...], see efb_inline_error()) is shown with applyServer().
 */
(function (root) {
  'use strict';
  const D = () => root.document;
  const S = (v) => (v === null || v === undefined ? '' : String(v));

  /** A phrase of the page (efb_var / ajax_object_efm / efb_inline_text), else the English fallback. */
  function T(k, fb) {
    for (const o of [root.efb_inline_text, root.efb_var && root.efb_var.text, root.ajax_object_efm && root.ajax_object_efm.text]) {
      if (o && typeof o[k] === 'string' && o[k] !== '') return o[k];
    }
    return fb;
  }
  function locale(el) {
    const v = (root.efb_var && (root.efb_var.wp_lan || root.efb_var.language)) || (root.ajax_object_efm && (root.ajax_object_efm.wp_lan || root.ajax_object_efm.language)) || (el && el.closest && (el.closest('[lang]') || {}).lang) || (D().documentElement.lang) || 'en';
    return S(v).replace('_', '-');
  }
  /** A number in the page's digits (fa: ۳, ar: ٣). */
  const loc_ = (l) => (l ? S(l).replace('_', '-') : locale());
  function num(n, loc) { try { return Number(n).toLocaleString(loc_(loc)); } catch (e) { return S(n); } }
  /** "a, b and c" in the page's language (Persian and Arabic join with their own words and commas). */
  function list(items, loc, type) {
    items = (items || []).map(S).filter((x) => x !== '');
    try { if (root.Intl && Intl.ListFormat) return new Intl.ListFormat(loc_(loc), { style: 'long', type: type || 'conjunction' }).format(items); } catch (e) { /* old browser */ }
    return items.join(', ');
  }
  const esc = (v) => S(v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  /** The text of a server message (it may hold <b>): parsed, never run (DOMParser runs no handler). */
  function plain(m) {
    m = S(m);
    if (m.indexOf('<') === -1) return m;
    try { return new root.DOMParser().parseFromString(m, 'text/html').body.textContent || ''; } catch (e) { return m.replace(/<[^>]*>/g, ''); }
  }

  /* --- where things are */
  /** The form (or the root given to attach()) of an element. */
  function scopeOf(el) {
    return (el && el.closest && (el.closest('[data-efb-inline]') || el.closest('.body_efb') || el.closest('form'))) || D();
  }
  function byId(scope, id) {
    if (!id) return null;
    const d = D();
    if (scope && scope !== d && scope.querySelector) {
      try { const x = scope.querySelector('#' + (root.CSS && CSS.escape ? CSS.escape(id) : id)); if (x) return x; } catch (e) { /* odd id */ }
    }
    return d.getElementById(id);
  }
  /** The field id (EFB: data-vid, else the id without its trailing "_"). */
  function fieldId(el) { return (el && el.dataset && el.dataset.vid) || S(el && el.id).replace(/_(options)?$/, ''); }
  /** The message box of a field: data-efb-msg, "{id}-message", or EFB's "{field}_-message". */
  function msgOf(el) {
    if (!el) return null;
    const sc = scopeOf(el);
    const a = el.getAttribute && el.getAttribute('data-efb-msg');
    return byId(sc, a) || (el.id ? byId(sc, el.id + '-message') : null) || byId(sc, fieldId(el) + '_-message');
  }
  /** Where aria-invalid goes: a choice of a group → the group (role group / radiogroup), else the field. */
  function hostOf(el) {
    if (el && (el.type === 'radio' || el.type === 'checkbox')) {
      const g = el.closest && el.closest('[role="radiogroup"], [role="group"]');
      if (g) return g;
    }
    return el;
  }
  const visible = (el) => !!(el && (el.offsetWidth || el.offsetHeight || (el.getClientRects && el.getClientRects().length)));
  const focusable = (el) => el && !el.disabled && el.getAttribute('aria-hidden') !== 'true' && visible(el);

  /* --- aria-describedby */
  function ids(el) { return S(el && el.getAttribute('aria-describedby')).split(/\s+/).filter(Boolean); }
  function setIds(el, list) { if (list.length) el.setAttribute('aria-describedby', list.join(' ')); else el.removeAttribute('aria-describedby'); }

  /* --- one field */
  /**
   * Show a field's error. opts: msgEl (the box), announce (true: "{label}: {message}" in the form's live region),
   * label, quiet (an error already shown keeps its words until the field is left: "punish late").
   */
  function setError(el, msg, opts) {
    opts = opts || {};
    if (!el) return null;
    const m = opts.msgEl || msgOf(el);
    const host = hostOf(el);
    const shown = m && m.style.display !== 'none' && m.textContent !== '';
    if (m) m._efbSeq = (m._efbSeq || 0) + 1;
    if (m && !(opts.quiet && shown)) m.textContent = opts.html ? plain(msg) : S(msg);
    if (m) mark(m, true);
    if (host && host.setAttribute) {
      host.setAttribute('aria-invalid', 'true');
      if (m && m.id && ids(host).indexOf(m.id) === -1) setIds(host, [m.id].concat(ids(host)));
    }
    if (opts.announce && !(opts.quiet && shown)) announce(scopeOf(el), (opts.label ? opts.label + ': ' : '') + (m ? m.textContent : plain(msg)));
    return m;
  }
  /**
   * Clear a field's error: the box emptied and hidden, aria-invalid and the box's id removed (the rest kept). While a
   * pointer is down (the field was left by pressing Send) it waits for the pointer to come up, so the box closing does
   * not move Send away from under it; an error shown meanwhile cancels it.
   */
  function clearError(el, opts) {
    opts = opts || {};
    if (!el) return;
    const m0 = opts.msgEl || msgOf(el);
    if (down && !opts.now) { const seq = m0 ? (m0._efbSeq = (m0._efbSeq || 0) + 1) : 0, t0 = m0 ? m0.textContent : ''; queue.push(() => { if (!m0 || (m0._efbSeq === seq && m0.textContent === t0)) clearError(el, Object.assign({}, opts, { now: true })); }); return; }
    const m = m0;
    const host = hostOf(el);
    if (m) { m.textContent = ''; m.style.display = 'none'; m.removeAttribute('data-efb-prefix'); }
    if (host && host.removeAttribute) {
      host.removeAttribute('aria-invalid');
      if (m && m.id) setIds(host, ids(host).filter((x) => x !== m.id));
    }
    // A summary on screen loses the line of a field put right; the last one hides it. Not while a pointer is down:
    // leaving the field by clicking Send would move Send away under the pointer (the click lost).
    const box = scopeOf(el).querySelector && scopeOf(el).querySelector('.efb-errsum:not(.d-none)');
    const id = fieldId(hostOf(el)).replace(/"/g, '');
    if (box) later(() => {
      const a = box.querySelector('a[data-efb-field="' + id + '"]');
      if (!a) return;
      a.closest('li').remove();
      const n = box.querySelectorAll('li').length, t = box.querySelector('.efb-errsum-t');
      if (!n) hideSummary(null, box); else if (t) t.textContent = sumTitle(n);
    });
  }
  let down = false;
  const queue = [];
  function later(fn) { if (down) queue.push(fn); else fn(); }
  if (root.document && root.addEventListener) {
    let timer = null;
    const up = () => { clearTimeout(timer); timer = null; down = false; setTimeout(() => { while (queue.length) queue.shift()(); }, 0); };
    root.addEventListener('pointerdown', () => { clearTimeout(timer); timer = null; down = true; }, true);
    // A finger: the browser leaves the field and clicks only after pointerup, so it counts as down until the click (at most 400 ms).
    root.addEventListener('pointerup', (e) => { if (e.pointerType === 'touch') { clearTimeout(timer); timer = setTimeout(up, 400); } else up(); }, true);
    root.addEventListener('pointercancel', up, true); // the finger scrolls: no pointerup, no click
    root.addEventListener('click', () => { if (timer) up(); }, true);
  }
  /** The look of a shown message box: block, its own direction (mixed scripts keep their order), the hidden prefix. */
  function mark(m, on) {
    m.style.display = on ? 'block' : 'none';
    m.setAttribute('dir', 'auto');
    m.style.unicodeBidi = 'plaintext';
    m.classList.add('efb-field-error');
    m.setAttribute('data-efb-prefix', T('a11yErrPrefix', 'Error:') + ' ');
  }
  function isShown(el) { const m = msgOf(el); return !!(m && m.style.display !== 'none' && m.textContent !== ''); }

  /* --- the form */
  /** The polite live region of a form (EFB renders efb-live-{id}; anything else gets one). */
  function live(scope) {
    scope = scope || D().body;
    let r = scope.querySelector ? scope.querySelector('[data-efb-live]') : null;
    if (!r) {
      const fid = scope.dataset && scope.dataset.formid;
      r = fid ? D().getElementById('efb-live-' + fid) : null;
    }
    if (!r) {
      r = D().createElement('div');
      r.className = 'efb efb-vh';
      r.setAttribute('role', 'status');
      r.setAttribute('aria-live', 'polite');
      r.setAttribute('aria-atomic', 'true');
      r.setAttribute('data-efb-live', '');
      (scope === D() ? D().body : scope).appendChild(r);
    }
    return r;
  }
  /** Say a sentence once (emptied first, written a moment later, so the same words are read again). */
  function announce(scope, text) {
    const r = live(scope);
    r.textContent = '';
    setTimeout(() => { r.textContent = S(text); }, 50);
    return r;
  }
  /** The element to focus for a field id: its input, the chosen (else first) choice, the select, a file button, or the field. */
  function target(scope, id) {
    const sc = scope || D();
    const own = byId(sc, id);
    // A field of several boxes (fill in the blanks): the first box marked invalid; a matrix: the first question without an answer.
    const bad = own && own.querySelector && own.querySelector('input[aria-invalid="true"]:not([disabled]), [data-point][tabindex="0"][aria-checked="false"]');
    if (bad && focusable(bad)) return bad;
    if (own && /^(INPUT|SELECT|TEXTAREA)$/.test(own.tagName) && focusable(own)) return own;
    const order = [byId(sc, id + '_'), byId(sc, id + '_options'), byId(sc, id + '_yn')];
    for (const c of order) {
      if (!c) continue;
      if (/^(INPUT|SELECT|TEXTAREA|BUTTON)$/.test(c.tagName) && focusable(c)) return c;
      const inner = c.querySelector && (c.querySelector('input:checked') || c.querySelector('input:not([type="hidden"]), select, textarea, button, [tabindex="0"]'));
      if (focusable(inner)) return inner;
    }
    const w = byId(sc, id);
    if (w) {
      const inner = w.querySelector('input:not([type="hidden"]):not([disabled]), select, textarea, button, [tabindex="0"], canvas[tabindex]');
      if (focusable(inner)) return inner;
      if (!w.hasAttribute('tabindex')) w.setAttribute('tabindex', '-1');
      return w;
    }
    return null;
  }
  function focusField(scope, id) {
    const t = target(scope, id);
    if (!t) return null;
    try { t.focus({ preventScroll: true }); } catch (e) { t.focus(); }
    try { t.scrollIntoView({ block: 'center', behavior: reduced() ? 'auto' : 'smooth' }); } catch (e) { /* old browser */ }
    return t;
  }
  const reduced = () => !!(root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches);

  /**
   * The error summary at the top of a form: items [{id, label, message}]. opts: focus (default true), box (the
   * container; else the form's .efb-errsum, made at the start of scope). Returns the box, or null when empty.
   */
  function summary(scope, items, opts) {
    opts = opts || {};
    items = (items || []).filter((x) => x && x.id);
    let box = opts.box || (scope.querySelector && scope.querySelector('.efb-errsum'));
    if (!items.length) { if (box) hideSummary(scope, box); return null; }
    if (!box) {
      box = D().createElement('div');
      box.className = 'efb efb-errsum';
      scope.insertBefore(box, scope.firstChild);
    }
    const n = items.length;
    const tid = (box.id || ('efb-errsum-' + Math.random().toString(36).slice(2, 8))) + '-t';
    box.setAttribute('tabindex', '-1');
    box.setAttribute('aria-labelledby', tid);
    box.innerHTML = '<div role="alert"><h2 class="efb efb-errsum-t" id="' + esc(tid) + '">' + esc(sumTitle(n)) + '</h2><ul class="efb efb-errsum-l">'
      + items.map((x) => '<li><a href="#' + esc(x.id) + '_" data-efb-field="' + esc(x.id) + '" dir="auto">' + (x.label && !namesField(x.message, x.label) ? '<bdi>' + esc(plain(x.label)) + '</bdi>: ' : '') + esc(plain(x.message)) + '</a></li>').join('') + '</ul></div>';
    box.classList.remove('d-none');
    box.hidden = false;
    if (!box._efbBound) {
      box._efbBound = true;
      box.addEventListener('click', (e) => {
        const a = e.target && e.target.closest ? e.target.closest('a[data-efb-field]') : null;
        if (!a) return;
        e.preventDefault();
        focusField(scope, a.getAttribute('data-efb-field'));
      });
    }
    if (opts.focus !== false) { try { box.focus({ preventScroll: true }); } catch (e) { box.focus(); } try { box.scrollIntoView({ block: 'start', behavior: reduced() ? 'auto' : 'smooth' }); } catch (e) { /* idem */ } }
    return box;
  }
  /** The message names the field as a whole word (its start, any case; or inside): not said twice. */
  const bare = (t) => S(plain(t)).replace(/[\u2066-\u2069\u200e\u200f]/g, '').trim();
  const namesField = (msg, label) => {
    const l = bare(label), m = bare(msg);
    if (l === '') return false;
    const word = (at) => !/[\p{L}\p{N}\p{M}]/u.test(m.charAt(at - 1) || ' ') && !/^[\p{L}\p{N}\p{M}]/u.test(m.slice(at + l.length));
    if (m.toLowerCase().indexOf(l.toLowerCase()) === 0 && word(0)) return true;
    for (let at = m.indexOf(l, 1); at !== -1; at = m.indexOf(l, at + 1)) if (word(at)) return true;
    return false;
  };
  const sumTitle = (n) => (n === 1 ? T('a11yErrSumOne', 'There is a problem') : T('a11yErrSumN', '%s problems need your attention').replace('%s', num(n)));
  function hideSummary(scope, box) {
    box = box || (scope && scope.querySelector && scope.querySelector('.efb-errsum'));
    if (!box) return;
    box.innerHTML = '';
    box.classList.add('d-none');
  }
  /** A step was shown: focus on it (no scroll jump) and say "Step 2 of 4". */
  function focusStep(fieldset, text) {
    if (!fieldset) return;
    if (!fieldset.hasAttribute('tabindex')) fieldset.setAttribute('tabindex', '-1');
    try { fieldset.focus({ preventScroll: true }); } catch (e) { fieldset.focus(); }
    if (text) announce(scopeOf(fieldset), text);
  }

  /* --- the server's answer */
  /**
   * {success:false, field_id, m, code} or {errors:[{field_id, m, code, label}]} (efb_inline_error() / efb_inline_errors()):
   * every named field shows its sentence, the summary lists them. Returns the number of fields marked.
   */
  function applyServer(scope, data, opts) {
    opts = opts || {};
    if (!data) return 0;
    const list = Array.isArray(data.errors) ? data.errors : (data.field_id ? [{ field_id: data.field_id, m: data.m, code: data.code }] : []);
    const items = [];
    list.forEach((x) => {
      const t = target(scope, x.field_id);
      if (!t) return;
      setError(t, x.m, { html: true });
      items.push({ id: x.field_id, label: x.label || labelOf(scope, x.field_id), message: plain(x.m) });
    });
    if (items.length && opts.summary !== false) summary(scope, items, opts);
    return items.length;
  }
  function labelOf(scope, id) {
    // QA2-020: a repeater copy ({field}_r{n}) is named by its input ("Email, row 2"), as a screen reader reads it.
    const ri = /_r\d+$/.test(id) ? byId(scope, id + '_') : null;
    if (ri && ri.getAttribute('aria-label')) return S(ri.getAttribute('aria-label')).trim();
    const l = byId(scope, id + '_lab') || byId(scope, id + '_labG') || (scope.querySelector && scope.querySelector('label[for="' + id + '_"], label[for="' + id + '"]'));
    return l ? S(l.textContent).replace(/\*\s*$/, '').trim() : '';
  }

  /* --- attach(): any form, blur timing */
  /**
   * opts: validate(el) → '' or a message (required), fields (selector, default inputs / selects / textareas
   * with a name or an id), timing 'blur' (default) | 'change', summary (default true), onValid(form, event).
   * Returns {check(): items, reset()}.
   */
  function attach(form, opts) {
    opts = opts || {};
    if (!form || typeof opts.validate !== 'function') return null;
    form.setAttribute('data-efb-inline', '1');
    const sel = opts.fields || 'input:not([type="hidden"]):not([type="submit"]):not([type="button"]), select, textarea';
    const st = new WeakMap(); // pristine | dirty | shown
    const timers = new WeakMap();
    const idOf = (el) => { const h = hostOf(el); return fieldId(h !== el ? h : el); }; // a choice: its group
    const run = (el, quiet) => {
      const msg = S(opts.validate(el));
      if (msg) { setError(el, msg, { quiet: quiet, announce: !quiet, label: labelOf(form, idOf(el)) }); st.set(el, 'shown'); }
      else { clearError(el); if (st.get(el) === 'shown') st.set(el, 'dirty'); }
      return msg;
    };
    const fieldOf = (e) => (e.target && e.target.matches && e.target.matches(sel) ? e.target : null);
    form.addEventListener('input', (e) => {
      const el = fieldOf(e);
      if (!el) return;
      if (st.get(el) !== 'shown') { st.set(el, 'dirty'); return; }
      clearTimeout(timers.get(el));
      timers.set(el, setTimeout(() => run(el, true), 250));
    });
    form.addEventListener(opts.timing === 'change' ? 'change' : 'focusout', (e) => {
      const el = fieldOf(e);
      if (!el || (opts.timing !== 'change' && !st.get(el))) return; // passed with Tab only: no "required" yet
      run(el, false);
    });
    if (opts.timing !== 'change') form.addEventListener('change', (e) => { const el = fieldOf(e); if (el && (el.type === 'radio' || el.type === 'checkbox' || el.tagName === 'SELECT')) { st.set(el, 'dirty'); run(el, false); } });
    const check = () => {
      const items = [];
      const seen = {};
      form.querySelectorAll(sel).forEach((el) => {
        if (!visible(el) || el.disabled) return;
        const key = el.type === 'radio' ? 'r:' + el.name : el;
        if (typeof key === 'string') { if (seen[key]) return; seen[key] = 1; }
        // Checked now: a re-check still waiting from typing would later clear what the server answers for this field.
        clearTimeout(timers.get(el));
        timers.delete(el);
        const msg = run(el, false);
        if (msg) items.push({ id: idOf(el), label: labelOf(form, idOf(el)), message: msg });
      });
      if (opts.summary !== false) summary(form, items);
      else if (items.length) focusField(form, items[0].id);
      return items;
    };
    form.addEventListener('submit', (e) => {
      if (check().length) { e.preventDefault(); return; }
      hideSummary(form);
      if (typeof opts.onValid === 'function') opts.onValid(form, e);
    });
    return { check: check, reset: () => { form.querySelectorAll(sel).forEach((el) => { st.delete(el); clearError(el); }); hideSummary(form); } };
  }

  /* --- numbers a person writes */
  /** The languages of a page that write 12,50 and 1.250. */
  const COMMA = /^(de|es|it|nl|pt|tr|id|da|el|ro|hr|sl|sr|vi|fr|ru|pl|cs|sv|nb|nn|fi|uk|sk|hu|bg|lt|lv|et|kk|uz|az|ka|be|mk|sq|bs|is)(-|$)/i;
  const commaPage = () => { const l = D() ? locale() : ''; return COMMA.test(l) && !/^(de-CH|es-(MX|US|DO|GT|PA|PE|PR|SV|HN|NI))/i.test(l); };
  const ascii = (v) => S(v).replace(/[۰-۹٠-٩０-９]/g, (c) => { const n = c.charCodeAt(0); return String(n - (n >= 0xFF10 ? 0xFF10 : n >= 0x6F0 ? 0x6F0 : 0x660)); });
  const grouped = (p) => p.length > 1 && /^\d{1,3}$/.test(p[0]) && p[p.length - 1].length === 3 && (p.slice(1).every((x) => x.length === 3) || (p[0].length < 3 && p.slice(1, -1).every((x) => x.length === 2)));
  /**
   * A number as a person writes it, as the clean number a form stores: 12,50 · ۱۲٫۵ · 1.250,50 · 1 250,5 · € 12.50 → 12.50 …
   * '' for nothing, null when it is not one number. One comma before exactly three digits is a thousands sign ("1,500"),
   * on a page whose language writes a decimal comma a decimal sign; opt.ask: null there, so that the caller can ask.
   * opt.money (an amount): there "1.500" is 1500 on such a page.
   */
  function readNumber(v, opt) {
    opt = opt || {};
    const local = /[۰-۹٠-٩]/.test(S(v)), comma = opt.comma === undefined ? commaPage() : opt.comma;
    let s = ascii(v).replace(/[\u00AD\u061C\u200B-\u200F\u202A-\u202E\u2060-\u2069\uFEFF]/g, '').replace(/[\u2212\u2010-\u2015\uFE63\uFF0D]/g, '-')
      .replace(/\uFF0E/g, '.').replace(/[\uFF0C\u060C]/g, ',').replace(/[\s\u2007\u2009\u202F]/g, ' ').replace(/[’`]/g, "'").trim();
    s = s.replace(/^(-?) *(?:\p{Sc}|[%\u066A]) */u, '$1').replace(/ *(?:\p{Sc}|[%\u066A])$/u, '');
    if (s === '') return '';
    if (s.length > 40) return null;
    const neg = s.charAt(0) === '-';
    if (neg) s = s.slice(1).trim();
    if (local) s = s.replace(/^(\d+)\/(\d*)$/, '$1\u066B$2'); // ۱۲/۵ is how Persian writes 12.5
    if (!/^[\d ,.'\u066B\u066C]*\d[\d ,.'\u066B\u066C]*$/.test(s)) return null;
    const marks = s.replace(/\d/g, ''), last = marks.charAt(marks.length - 1), kinds = Array.from(new Set(marks));
    let head = s, tail = null;
    const cut = () => { const i = s.lastIndexOf(last); head = s.slice(0, i); tail = s.slice(i + 1); };
    if (last && /[,.\u066B]/.test(last) && marks.indexOf(last) === marks.length - 1) {
      if (kinds.length > 1) cut(); // 1.250,50
      else if (last === '\u066B' || !(grouped(s.split(last)) && s.charAt(0) !== '0')) cut(); // 12,50 · 0,125 · 1250,125
      else if (last === ',') { if (opt.ask) return null; if (comma) cut(); } // 1,500
      else if (!(opt.money && comma)) cut(); // 1.500
      else if (opt.ask) return null;
    }
    const g = head.replace(/\d/g, '');
    if (g !== '') { // what is left are thousands signs, of one kind and in their places
      if (/\u066B/.test(g) || new Set(g).size > 1 || !grouped(head.split(g.charAt(0)))) return null;
      head = head.split(g.charAt(0)).join('');
    }
    if (head === '' && !tail) return null;
    const out = (head.replace(/^0+(?=\d)/, '') || '0') + (tail ? '.' + tail : '');
    return (neg && /[1-9]/.test(out) ? '-' : '') + out;
  }

  /*
   * A number box (type="number") drops what it does not know: "12,50" became 1250, "۱۲٫۵" became 5. Here the number is
   * read as it was typed and the box holds the clean one. Such a box does not tell its text ("12." reads "12") nor where
   * the caret is, so two things are kept: raw, what was typed (null: not known), and view, what the box shows then.
   * Every key is compared with what it had to make of view; when something else came out (the caret stood in the middle,
   * a part was selected, undo) the box is right and nothing is written over it. Only boxes of the plugin (class efb).
   */
  const typed = new WeakMap(), odd = new WeakMap();
  let own = false, came = 0, late = 0; // our own insertText: its input event comes at once, or after the key's own event
  const numBox = (el) => el && el.tagName === 'INPUT' && el.type === 'number' && el.closest && el.closest('.efb') ? el : null;
  const isMoney = (el) => el.classList.contains('payefb') || el.hasAttribute('data-efb-money');
  const isBad = (el) => !!(el.validity && el.validity.badInput);
  const emptyBox = (el) => el.value === '' && !isBad(el);
  const fire = (el, k) => el.dispatchEvent(new Event(k, { bubbles: true }));
  /** Can the box be showing this text? */
  const holds = (el, s) => (s === '' ? emptyBox(el) : el.value === '' ? isBad(el) && !/^-?\d*\.?\d+$/.test(s) : el.value === s || el.value + '.' === s);
  const seen = (el) => (emptyBox(el) ? '' : el.value || null);
  const exact = (v) => (v === null ? null : v.replace('.', '\u066B')); // the point of the box is a decimal sign, never a thousands one
  function put(el, str, all) {
    own = true;
    came = 0;
    try { if (all) el.select(); if (D().execCommand && D().execCommand('insertText', false, str)) { late += came ? 0 : 1; return true; } } catch (e) { /* below */ } finally { own = false; }
    return false;
  }
  function whole(el, str) {
    const t = typed.get(el), ok = put(el, str, true) && (str.slice(-1) === '.' || Number(el.value) === Number(str));
    if (!ok && str.slice(-1) !== '.') { el.value = str; if (t) t.late = true; fire(el, 'input'); }
    if (t && holds(el, str)) t.view = str;
  }
  /** One more character of the text a person types (as: the one the box got for it); the box shows the number it makes. */
  function took(el, ch, as) {
    const t = typed.get(el);
    if (t.view === null || !holds(el, t.view + as)) {
      t.raw = holds(el, as) ? ch : null; // it took the place of what was selected, or stands in the middle
      t.view = t.raw === null ? seen(el) : as;
      if (as === '.') t.mid = t.raw === null && ch !== as ? ch : ''; // 1|250 and a comma: read when the box is left
      return;
    }
    t.raw = (t.raw === null ? exact(t.view) : t.raw) + ch;
    t.view += as;
    const want = readNumber(t.raw, { money: isMoney(el) }), open = /[.,\u066B\u060C\uFF0C]$/.test(ch) && !/[^\d\-].*[^\d\-]$/.test(t.raw);
    if (want && Number(want) !== Number(t.view)) whole(el, want + (open ? '.' : ''));
  }
  function start(el, moved) { if (numBox(el)) { const o = (moved && typed.get(el)) || {}; typed.set(el, { raw: emptyBox(el) ? '' : null, view: seen(el), late: o.late, mid: o.mid }); } }
  /** A character on its way into the box. true: it was put in here, or has no place in it. */
  function key(el, d, force) {
    const t = typed.get(el), money = isMoney(el);
    if (money && /[eE+]/.test(d)) return true;
    const c = ascii(d).replace(/[\u2212\u2010-\u2015\uFE63\uFF0D]/, '-');
    if (c !== d) t.local = true;
    const k = d === '/' && (t.local || /^(fa|ps|ur|ckb)/i.test(locale(el))) ? '\u066B' : d, had = t.raw === null ? t.view || '' : t.raw;
    const mark = /[,\u060C\u066B\uFF0C]/.test(k) || (d === '.' && /[^\d\-]/.test(had));
    if (c === d && !mark && !force) return false;
    if (mark && /[^\d\-]/.test(had)) { // a second sign: the first ones were thousands signs, or this one is
      if (t.raw !== null && /[^\d]$/.test(had)) return true;
      const n = readNumber(had + k, { money: money });
      if (t.raw === null && n === null) { if (d === '.' && !force) return false; put(el, '.', false); return true; } // the browser knows where the caret is
      t.raw = had + k;
      if (n !== null) whole(el, n + (/[.\u066B]/.test(k) || new Set(t.raw.replace(/[\d\-]/g, '')).size > 1 ? '.' : ''));
      return true;
    }
    const as = mark ? '.' : c, was = el.value + isBad(el);
    if (put(el, as, false)) { if (as === '.' || el.value + isBad(el) !== was) took(el, mark ? k : c, as); }
    else if (mark) { if (t.raw !== null) t.raw += k; }
    else { const n = readNumber(had + c, { money: money }); if (n) { t.raw = had + c; whole(el, n); } }
    return true;
  }
  /*
   * A text box with the owner's signs (a number format, a number mask) sets the thousands signs itself, so the other sign
   * typed there went lost: 12.50 became 1250 where "," is the decimal sign. It stays until it is clear what it is (three
   * digits behind it: thousands; fewer: decimals, read when the box is left), and so does what is no number (5-3).
   * o: dec, digits (-1: any), tail (what is written behind the number). true: the box stays as it is typed.
   */
  const held = new WeakMap(), thousands = new WeakSet();
  function holdNumber(el, e, o) {
    const norm = (v) => ascii(v).replace(/[\u060C\uFF0C]/g, ',').replace(/[\u2212\u2010-\u2015\uFE63\uFF0D]/g, '-'), k = (e && e.inputType) || '', x = o.dec === ',' ? '.' : ',';
    const word = e && e.type === 'compositionend', data = e && typeof e.data === 'string' ? e.data : '', one = !word && Array.from(data).length === 1;
    const ins = word ? /[.,\u066B\u060C]/.test(data) : !k || /^insert/.test(k); // word: a phone's keyboard, done with a word
    const cut = o.tail ? el.value.split(o.tail).join('') : el.value; // typed behind the "€"
    const stay = () => { if (o.tail && el.value.indexOf(o.tail) !== -1) el.value = cut; return true; };
    let v = norm(cut);
    if (/\d[^\d]*-/.test(v)) return stay();
    if (ins && !one) { // pasted, or filled in
      if (!word && data && data.trim() !== el.value.trim()) return false; // into a number that stands there
      const m = v.trim().match(/^(?:[A-Z]{3}\s?)?([^\p{L}]+?)(?:\s?[A-Z]{3})?$/u), n = readNumber(v, { comma: x === '.' }) === null && m && m[1] !== v.trim() ? m[1] : v;
      if (/\p{L}/u.test(n) && !/^\P{L}*\d\P{L}*$/u.test(n.replace(/^\s*\p{L}+\.?\s*|\s*\p{L}+\.?\s*$/gu, ''))) return true; // 5 x 10
      const r = v.lastIndexOf(x) > v.indexOf(o.dec) && v.indexOf(o.dec) !== -1 ? readNumber(n) : null; // 1,250.50 where 1.250,50 is written
      if (r) { el.value = r.replace('.', o.dec); return false; }
      if (n !== v) el.value = v = n;
      const q = v.trim(), at = word || o.digits === 0 || v.indexOf(o.dec) !== -1 ? -1 : q.lastIndexOf(x), h = q.slice(0, at), d = q.slice(at + 1); // the whole number at once
      if (at !== -1 && /^\d+$/.test(d) && /^\D*(\d*|\d{1,3}([.,]\d{3})+)$/.test(h) && (d.length !== 3 || /^\D*(0*|\d{4,})$/.test(h))) { el.value = h + o.dec + d; return false; }
      held.set(el, x);
    }
    let ch = one && ins ? norm(data) : '';
    if (ch === o.dec && o.digits !== 0 && /^\s*-?\s*[.,\u066B]$/.test(v)) return stay(); // .5
    if (ch === '/' && /^(fa|ps|ur|ckb)/i.test(locale(el))) { el.value = v = v.replace('/', o.dec); ch = o.dec; }
    if (ch === '\u066B') ch = o.dec;
    const dot = o.dec.replace('.', '\\.');
    if (one && ins && new RegExp('^\\D*[1-9]\\d{0,2}(' + dot + '\\d{3})+' + (ch === x ? '[.,]$' : '$')).test(v)) { // the same, key by key
      if (ch === x) el.value = v.replace(/[.,]/g, '') + o.dec;
      else if (o.digits > 0 && o.digits < 3) return stay();
      return false;
    }
    if ((ch === x && v.indexOf(o.dec) === -1) || (ch === o.dec && o.digits === 0)) held.set(el, ch);
    const s = held.get(el), i = s ? v.lastIndexOf(s) : -1, head = v.slice(0, i), tail = v.slice(i + 1);
    if (i === -1 || !/^\d*$/.test(tail) || (s === x && v.indexOf(o.dec) !== -1)) { held.delete(el); return false; }
    if (s === o.dec || tail.length < 3) return stay();
    held.delete(el);
    if (tail.length !== 3 || (!thousands.has(el) && /^\D*(0*|\d{4,})$/.test(head))) el.value = head + o.dec + tail;
    else thousands.add(el);
    return false;
  }
  function numbers(doc) {
    doc.addEventListener('focusin', (e) => start(e.target), true);
    doc.addEventListener('pointerdown', (e) => start(e.target, true), true);
    doc.addEventListener('keydown', (e) => { if (/^(Arrow|Home|End|Page)/.test(e.key || '')) start(e.target, true); }, true);
    doc.addEventListener('beforeinput', (e) => {
      const el = numBox(e.target);
      if (own) return;
      late = 0;
      if (!el || /^delete|Composition/.test(e.inputType || '')) return;
      const d = typeof e.data === 'string' ? e.data : (e.dataTransfer ? e.dataTransfer.getData('text/plain') : '');
      if (!d) return;
      if (!typed.has(el)) start(el);
      const t = typed.get(el), all = Array.from(d), sel = String(D().getSelection ? D().getSelection() : '').replace(',', '.');
      if (sel) { t.raw = sel === t.view || sel === t.view + '.' ? '' : null; t.view = t.raw; } // it takes the place of all, or of a part
      if (all.length === 1) { if (key(el, d)) e.preventDefault(); return; }
      let n = readNumber(d, { money: isMoney(el) });
      if (n === d) return;
      if (e.inputType === 'insertText') { e.preventDefault(); all.forEach((c) => key(el, c, true)); return; } // a phone's keyboard gave several at once
      if (n === null) { // EUR 12,50; "5 x 10" would stand there as 510
        const m = d.trim().match(/^(?:[A-Z]{3}\s?)?([^\p{L}]+?)(?:\s?[A-Z]{3})?$/u);
        n = m ? readNumber(m[1], { money: isMoney(el) }) : null;
        if (n === null && /^[\d.eE+-]+$/.test(d.trim())) return;
        if (n === null) { e.preventDefault(); refuse(el, true); t.no = true; return; }
      }
      if (n === '') return;
      e.preventDefault(); // pasted, or put in by the keyboard
      if (e.inputType === 'insertReplacementText' || !put(el, n, false)) whole(el, n);
      t.raw = null;
      t.view = seen(el);
    }, true);
    doc.addEventListener('compositionstart', (e) => { const t = numBox(e.target) && typed.get(e.target); if (t) t.base = t.raw === null ? exact(t.view) : t.raw; }, true);
    doc.addEventListener('input', (e) => {
      const el = numBox(e.target), t = el && typed.get(el);
      if (own) { came = 1; return; }
      if (!t || (late && late--)) return;
      t.no = false;
      const k = e.inputType || '';
      if (k === 'insertText' && typeof e.data === 'string' && e.data.length === 1) { took(el, e.data, e.data); return; }
      const v = t.view === null ? null : t.view.slice(0, -1), r = t.raw && t.raw.slice(0, -1);
      if (k === 'deleteContentBackward' && t.raw && v && holds(el, v)) { // the last one is gone: 12. stays 12. with the next digit behind the point
        t.raw = r === v || (/\d/.test(v) && Number(readNumber(r, { money: isMoney(el) }) || NaN) === Number(v)) ? r : exact(v);
        t.view = v;
        return;
      }
      t.raw = emptyBox(el) ? '' : null;
      t.view = seen(el);
    }, true);
    doc.addEventListener('compositionend', (e) => { // a phone's keyboard that writes whole words: "12,5" arrived as 125
      const el = numBox(e.target), t = el && typed.get(el), d = S(e.data);
      if (!t || typeof t.base !== 'string') return;
      const raw = t.base + d, n = readNumber(raw, { money: isMoney(el) }), same = ascii(raw).replace(/\D/g, '') === el.value.replace(/\D/g, '');
      t.base = null;
      if (!n || !(same || el.value === '')) return;
      if (Number(n) !== Number(el.value) || el.value === '' || /[^\d]$/.test(raw)) whole(el, n + (/[^\d]$/.test(raw) && n.indexOf('.') === -1 ? '.' : ''));
      t.raw = raw;
      t.view = holds(el, n + '.') && /[^\d]$/.test(raw) ? n + '.' : n;
    }, true);
    doc.addEventListener('focusout', (e) => {
      held.delete(e.target);
      thousands.delete(e.target);
      const el = numBox(e.target), t = el && typed.get(el);
      if (!t) return;
      const txt = t.raw || (t.mid ? el.value.replace('.', t.mid) : ''), n = /[^\d\-.]/.test(txt) ? readNumber(txt, { money: isMoney(el) }) : null;
      if (el.value === '' && t.view && holds(el, t.view) && /^-?\d+\.$/.test(t.view)) { el.value = t.view.slice(0, -1); t.late = true; } // a browser in German calls "12." no number
      typed.delete(el);
      const plain = (t.raw || '').replace(/[^\d]+$/, '');
      if (plain && el.value !== plain && readNumber(plain) === null) odd.set(el, el.value); // 1,250,5 stands there as 12505
      if (n && (el.value === '' || Number(el.value) !== Number(n))) { el.value = n; t.late = true; }
      if (t.late) fire(el, 'change');
      if (t.no) refuse(el); // what was pasted is not there: the change of leaving took the sentence away
    }, true);
  }
  const refuse = (el, say) => setError(el, notNumber(el), { announce: say, label: labelOf(scopeOf(el), fieldId(el)) });
  /** The sentence for text that is no number, with an example in the page's own signs. */
  const notNumber = (el) => T('mskFormat_', 'The %1$s field is not in the correct format (example: %2$s).').replace('%1$s', labelOf(scopeOf(el), fieldId(el))).replace('%2$s', num(12.5));
  /** The box holds what is no number. */
  const unread = (el) => !!numBox(el) && (el.value === '' ? isBad(el) : odd.get(el) === el.value);
  if (D() && D().addEventListener) numbers(D());

  /* --- "leave this page?" */
  const dirty = new Set();
  let bound = false;
  /** Warn before leaving while this form holds answers the visitor typed (trusted input / change only). */
  function watch(form) {
    if (!form || form._efbWatch) return;
    form._efbWatch = true;
    const on = (e) => { if (e.isTrusted && !form._efbClean) dirty.add(form); };
    form.addEventListener('input', on);
    form.addEventListener('change', on);
    if (!bound) {
      bound = true;
      root.addEventListener('beforeunload', (e) => {
        let any = false;
        dirty.forEach((f) => { if (f.isConnected !== false && !f._efbClean) any = true; });
        if (!any) return undefined;
        e.preventDefault();
        e.returnValue = '';
        return '';
      });
    }
  }
  /** The answers were sent (or saved elsewhere): no warning for this form any more. */
  function clean(form, forever) { dirty.delete(form); if (forever && form) form._efbClean = true; }
  const isDirty = (form) => dirty.has(form);

  const api = {
    version: 1,
    features: ['field_error', 'live_region', 'summary', 'focus', 'server_errors', 'timing', 'unsaved', 'digits', 'list', 'read_number'],
    T, num, readNumber, unread, notNumber, holdNumber, list, plain, locale,
    setError, clearError, isShown, msgOf, hostOf, fieldId,
    live, announce, target, focusField, focusStep, summary, hideSummary, applyServer, labelOf,
    attach, watch, clean, isDirty, later, busy: () => down,
  };
  root.EFBInline = api;
  if (typeof module === 'object' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
