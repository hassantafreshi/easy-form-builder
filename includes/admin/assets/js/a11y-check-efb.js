/*!
 * Easy Form Builder - the accessibility check of the builder (F16 phase 2 "I", docs/feature-gaps/F16-a11y-inline-validation.fa.md §17).
 *
 * audit(rows, opts) reads the form (valj_efb) and returns what may keep someone from filling it in:
 *   [{rule: 'A1'…'A12', severity: 'error'|'warning'|'info', field_id, step, fix}]
 * fix(rows, issue) returns a changed copy of the form for the issues that have a one-click fix (owner decision 22:
 * a fix, not only a complaint). Both are pure (Node tests: tests/test-a11y-audit.js). In the builder the page part adds
 * a "Check accessibility" button with the count of what it found; each issue has "Go to field" and, where it can, "Fix";
 * a fix is one undo step. Nothing is blocked and nothing is saved by the check itself.
 *
 *  A1  hidden label and no label text                      error    go to field
 *  A2  hidden label, only a placeholder says what to type   warning  fix: show the label (the placeholder becomes it)
 *  A3  the same label twice in one step                     warning  go to field
 *  A4  a placeholder over 40 characters used as instructions info   fix: move it to the help text
 *  A5  a picture choice without a text (its alt)            error    go to field
 *  A6  a link whose text says nothing ("click here")        warning  go to field
 *  A7  a custom text colour under 4.5:1 on the background   warning  fix: the default colour
 *  A8  a timed redirect after sending                       warning  (form settings)
 *  A9  autofill turned off on a personal field              warning  fix: autofill back on
 *  A10 an HTML block: an image without alt, a skipped heading level  warning  go to field
 *  A11 a picture CAPTCHA without another way                info     (settings)
 *  A12 errors shown while typing (older forms)              info     fix: "Switch to recommended" (after leaving a field)
 */
(function (root, factory) {
  var api = factory(root);
  if (typeof module === 'object' && module.exports) { module.exports = api; } else { root.EfbA11yCheck = api; }
})(typeof self !== 'undefined' ? self : this, function (root) {
  'use strict';

  var NOT_FIELD = ['form', 'step', 'option', 'r_matrix'];
  var NO_LABEL_NEEDED = ['html', 'heading', 'link', 'divider', 'space', 'section', 'steps', 'image', 'paragraph', 'hidden', 'booking', 'repeater'];
  var PERSONAL = { email: 1, tel: 1, mobile: 1, firstName: 1, lastName: 1, fullName: 1, address: 1, postalcode: 1, zipcode: 1 };
  var VAGUE = ['click here', 'here', 'more', 'read more', 'link', 'this', 'this link', 'click', 'اینجا', 'کلیک کنید', 'اینجا کلیک کنید', 'بیشتر', 'هنا', 'اضغط هنا', 'انقر هنا', 'المزيد', 'hier', 'klicken sie hier', 'ici', 'cliquez ici', 'aquí', 'haz clic aquí'];
  var LONG_PLACEHOLDER = 40;
  var SEV = { error: 0, warning: 1, info: 2 };

  function on(v) { return v === 1 || v === '1' || v === true || v === 'true'; }
  function txt(v) { return typeof v === 'string' ? v.replace(/<[^>]*>/g, ' ').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim() : ''; }
  function isField(r) { return !!r && typeof r === 'object' && NOT_FIELD.indexOf(r.type) === -1; }
  function kind(r) { return String(r.elementId || r.type || ''); }
  function clone(x) { return JSON.parse(JSON.stringify(x)); }

  /* WCAG relative luminance and contrast of two #rrggbb colours. */
  function lum(hex) {
    var h = String(hex).replace('#', '');
    if (!/^[0-9a-f]{6}$/i.test(h)) return null;
    var c = [0, 2, 4].map(function (i) { var v = parseInt(h.substr(i, 2), 16) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function contrast(a, b) {
    var x = lum(a), y = lum(b);
    if (x === null || y === null) return null;
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
  }
  /** A colour class of the builder (colorDEfb-1a2b3c) as #1a2b3c, else null. */
  function classColor(c) { var m = /colorDEfb-([0-9a-f]{6})\b/i.exec(String(c || '')); return m ? '#' + m[1].toLowerCase() : null; }

  /** The background a step's text is read on: the step's own colour (F19 step_bg_color), else the page's (opts.bg), else white. */
  function bgOf(rows, step, opts) {
    var s = rows.find(function (r) { return r && r.type === 'step' && Number(r.step) === Number(step); });
    var c = s && typeof s.step_bg_color === 'string' && /^#[0-9a-f]{6}$/i.test(s.step_bg_color) ? s.step_bg_color : null;
    return c || (opts && opts.bg) || '#ffffff';
  }

  var COLOR_KEYS = [['label_text_color', 'text-labelEfb'], ['el_text_color', 'text-labelEfb'], ['message_text_color', 'text-muted']];

  function audit(rows, opts) {
    opts = opts || {};
    var out = [];
    if (!Array.isArray(rows) || !rows.length) return out;
    var r0 = rows[0] || {};
    var add = function (rule, severity, r, extra) {
      out.push(Object.assign({ rule: rule, severity: severity, field_id: r ? r.id_ : null, name: r ? txt(r.name) : '', step: r ? Number(r.step) || 1 : 0, fix: null }, extra || {}));
    };
    var seen = {};
    rows.forEach(function (r, i) {
      if (i === 0 || !isField(r)) return;
      var k = kind(r);
      var name = txt(r.name);
      var ph = txt(r.placeholder);
      var hidden = on(r.hflabel);
      var needs = NO_LABEL_NEEDED.indexOf(k) === -1 && NO_LABEL_NEEDED.indexOf(r.type) === -1;
      if (needs && hidden && !name) add('A1', 'error', r);
      else if (needs && hidden && ph) add('A2', 'warning', r, { fix: 'show_label' });
      if (needs && name) {
        var key = (Number(r.step) || 1) + '|' + name.toLowerCase();
        if (seen[key]) add('A3', 'warning', r, { other: seen[key] }); else seen[key] = r.id_;
      }
      if (needs && ph.length > LONG_PLACEHOLDER) add('A4', 'info', r, { fix: txt(r.message) ? null : 'move_placeholder' });
      if (k === 'imgRadio') {
        var bare = rows.filter(function (o) { return o && o.type === 'option' && o.parent === r.id_ && !txt(o.value); }).length;
        if (bare) add('A5', 'error', r, { count: bare });
      }
      if (k === 'link' && VAGUE.indexOf(txt(r.value).toLowerCase().replace(/[.!…:]+$/, '')) !== -1) add('A6', 'warning', r);
      var bg = bgOf(rows, r.step, opts);
      var low = COLOR_KEYS.filter(function (ck) { var c = classColor(r[ck[0]]); var ratio = c ? contrast(c, bg) : null; return ratio !== null && ratio < 4.5; });
      if (low.length) add('A7', 'warning', r, { keys: low.map(function (ck) { return ck[0]; }), ratio: Math.round(contrast(classColor(r[low[0][0]]), bg) * 10) / 10, fix: 'default_colors' });
      if (PERSONAL[k] && String(r.autocomplete || '') === 'off') add('A9', 'warning', r, { fix: 'autocomplete_on' });
      if (k === 'html' && typeof r.value === 'string') {
        var html = r.value.replace(/@efb@sq#/g, "'").replace(/@efb@dq#/g, '"');
        var imgs = html.match(/<img\b[^>]*>/gi) || [];
        var noAlt = imgs.filter(function (t) { return !/\balt\s*=/i.test(t); }).length;
        var levels = (html.match(/<h([1-6])\b/gi) || []).map(function (h) { return Number(h.charAt(2)); });
        var skip = levels.some(function (lv, j) { return j > 0 && lv > levels[j - 1] + 1; });
        if (noAlt || skip) add('A10', 'warning', r, { images: noAlt, skip: skip });
      }
    });
    if (r0.thank_you === 'rdrct') add('A8', 'warning', null);
    if (on(r0.captcha) && opts.captcha !== 'none' && opts.captcha !== 'other') add('A11', 'info', null);
    if (r0.val_timing !== 'blur') add('A12', 'info', null, { fix: 'timing_blur' });
    out.sort(function (a, b) { return SEV[a.severity] - SEV[b.severity] || a.step - b.step; });
    return out;
  }

  /** The form with the one-click fix of an issue applied (a copy), or null when the issue has none. */
  function fix(rows, issue) {
    if (!issue || !issue.fix || !Array.isArray(rows)) return null;
    var list = clone(rows);
    var r = issue.field_id ? list.find(function (x, i) { return i > 0 && x && x.id_ === issue.field_id; }) : null;
    switch (issue.fix) {
      case 'show_label':
        if (!r) return null;
        r.hflabel = '0';
        if (!txt(r.name)) r.name = txt(r.placeholder);
        return list;
      case 'move_placeholder':
        if (!r || txt(r.message)) return null;
        r.message = r.placeholder;
        r.placeholder = '';
        return list;
      case 'default_colors':
        if (!r) return null;
        COLOR_KEYS.forEach(function (ck) { if (classColor(r[ck[0]])) r[ck[0]] = ck[1]; });
        return list;
      case 'autocomplete_on':
        if (!r) return null;
        r.autocomplete = '';
        return list;
      case 'timing_blur':
        list[0].val_timing = 'blur';
        return list;
      default:
        return null;
    }
  }

  var pure = { audit: audit, fix: fix, contrast: contrast, classColor: classColor, VAGUE: VAGUE, LONG_PLACEHOLDER: LONG_PLACEHOLDER };
  if (typeof document === 'undefined' || typeof window === 'undefined') return pure;

  /* ================================================================== page */

  var W = window;
  function P() { return W.EfbProductivity || null; }
  function T(k, d) { return (W.efb_var && W.efb_var.text && W.efb_var.text[k]) || d; }
  function el(t, a, k) { return P().el(t, a, k); }
  function num(n) { return P() ? P().num(n) : String(n); }
  function rows() { try { return typeof valj_efb !== 'undefined' && Array.isArray(valj_efb) ? valj_efb : null; } catch (e) { return null; } } /* eslint-disable-line no-undef */
  function opts() { return { captcha: W.efb_var && W.efb_var.captcha_kind ? String(W.efb_var.captcha_kind) : undefined }; }

  var MSG = {
    A1: ['a11yA1', 'This field has no label. Screen readers cannot say what to type.'],
    A2: ['a11yA2', 'The label is hidden and only the placeholder says what to type. The placeholder goes away while typing.'],
    A3: ['a11yA3', 'Two fields in this step have the same label. Give each one its own.'],
    A4: ['a11yA4', 'The placeholder is long. Instructions are easier to read as help text under the field.'],
    A5: ['a11yA5', 'A picture choice has no text. People who cannot see the picture cannot choose it.'],
    A6: ['a11yA6', 'The link text does not say where it goes (for example “click here”).'],
    A7: ['a11yA7', 'The text colour is hard to read on the background (contrast %s:1, at least 4.5:1 is needed).'],
    A8: ['a11yA8', 'After sending, the page moves on by itself after a few seconds. Some people need more time to read the message.'],
    A9: ['a11yA9', 'Autofill is off for a personal field. Visitors have to type it all.'],
    A10: ['a11yA10', 'The HTML block has an image without a text (alt) or skips a heading level.'],
    A11: ['a11yA11', 'The CAPTCHA asks a picture puzzle. Visitors who cannot see it need another way.'],
    A12: ['a11yA12', 'Errors are shown while visitors are still typing. Showing them after the visitor leaves a field is easier to follow.'],
  };
  var FIXES = {
    show_label: ['a11yFixShowLabel', 'Show the label'],
    move_placeholder: ['a11yFixMoveHelp', 'Move to the help text'],
    default_colors: ['a11yFixColor', 'Use the default colour'],
    autocomplete_on: ['a11yFixAutofill', 'Turn autofill on'],
    timing_blur: ['a11yFixTiming', 'Switch to recommended'],
  };
  function message(i) { var m = MSG[i.rule]; return String(T(m[0], m[1])).replace('%s', num(i.ratio || '')); }

  var last = [];
  function paintBtn() {
    var b = document.getElementById('efbA11yBtn');
    if (!b) return;
    var l = rows();
    last = l ? audit(l, opts()) : [];
    var n = last.filter(function (i) { return i.severity !== 'info'; }).length;
    var badge = b.querySelector('.efb-a11y-n');
    badge.textContent = n ? num(n) : '';
    badge.hidden = !n;
    b.classList.toggle('efb-a11y-has', n > 0);
    b.setAttribute('aria-label', T('a11yCheck', 'Check accessibility') + (n ? ' (' + String(T('a11yIssuesN', '%s to look at')).replace('%s', num(n)) + ')' : ''));
  }
  var paintT = null;
  function later() { if (paintT) clearTimeout(paintT); paintT = setTimeout(paintBtn, 400); }

  function apply(issue, label) {
    var B = W.EfbBulk;
    if (!B || typeof B.commit !== 'function') return Promise.resolve(false);
    return B.commit(label, function (l) { var n = fix(l, issue); return n ? { list: n, ids: issue.field_id ? [issue.field_id] : [] } : null; });
  }
  function goTo(issue, dlg) {
    if (!issue.field_id) return;
    if (dlg) dlg.close();
    var s = document.querySelector('#dropZoneEFB section.efbField[data-id="' + issue.field_id + '-id"]');
    if (s) { try { s.scrollIntoView({ block: 'center' }); } catch (e) { /* old browsers */ } }
    if (typeof W.show_setting_window_efb === 'function') { try { W.show_setting_window_efb(issue.field_id + '-id'); } catch (e) { /* the panel is the builder's */ } }
    else if (s) s.click();
  }

  var curDlg = null;
  function open() {
    if (!P()) return;
    // One check window at a time (a second click or shortcut while it is open keeps the same one).
    if (curDlg && curDlg.el && document.body.contains(curDlg.el)) { if (curDlg.redraw) curDlg.redraw(); return curDlg; }
    var box = el('div', { class: 'efb efb-a11y-body' });
    var dlg = P().dialog({ id: 'efbA11yDlg', wide: true, title: T('a11yCheck', 'Check accessibility'), body: box, foot: [el('button', { type: 'button', class: 'efb btn btn-outline-secondary efb-pd-btn', 'data-pd': 'close', text: T('close', 'Close') })] });
    function draw(focusFirst) {
      var l = rows() || [];
      var list = audit(l, opts());
      last = list;
      box.textContent = '';
      var sum = el('p', { class: 'efb efb-a11y-sum', role: 'status', 'aria-live': 'polite', text: list.length ? String(T('a11yFound', 'Found %s things to look at. Nothing is blocked: the form still saves.')).replace('%s', num(list.length)) : T('a11yNoIssue', 'Nothing found. Well done.') });
      box.appendChild(sum);
      if (!list.length) return;
      var ul = el('ul', { class: 'efb efb-a11y-list' });
      list.forEach(function (i) {
        var sevTxt = i.severity === 'error' ? T('a11ySevError', 'Problem') : (i.severity === 'warning' ? T('a11ySevWarn', 'Check') : T('a11ySevInfo', 'Tip'));
        var head = el('div', { class: 'efb efb-a11y-head' }, [
          el('span', { class: 'efb efb-a11y-sev efb-a11y-' + i.severity, text: sevTxt }),
          i.name ? el('bdi', { class: 'efb efb-a11y-field', text: i.name }) : null,
          i.step && (W.EfbBulk && W.EfbBulk.steps && W.EfbBulk.steps().length > 1) ? el('span', { class: 'efb efb-a11y-step', text: String(T('revStepN', 'Step %s')).replace('%s', num(i.step)) }) : null,
        ].filter(Boolean));
        var acts = el('div', { class: 'efb efb-a11y-acts' });
        if (i.fix && FIXES[i.fix]) {
          var f = FIXES[i.fix];
          acts.appendChild(el('button', { type: 'button', class: 'efb btn btn-sm btn-primary efb-a11y-fix', 'data-rule': i.rule, onclick: function () {
            var label = String(T('a11yFixed', 'Accessibility: %s')).replace('%s', T(f[0], f[1]));
            apply(i, label).then(function () { draw(true); paintBtn(); if (W.EfbBulk && W.EfbBulk.say) W.EfbBulk.say(label); });
          } }, [el('i', { class: 'efb bi-magic', 'aria-hidden': 'true' }), el('span', { text: T(f[0], f[1]) })]));
        }
        if (i.field_id) acts.appendChild(el('button', { type: 'button', class: 'efb btn btn-sm btn-outline-secondary efb-a11y-go', 'data-rule': i.rule, onclick: function () { goTo(i, dlg); } }, [el('i', { class: 'efb bi-box-arrow-in-right', 'aria-hidden': 'true' }), el('span', { text: T('a11yGoTo', 'Go to field') })]));
        ul.appendChild(el('li', { class: 'efb efb-a11y-item', 'data-rule': i.rule }, [head, el('p', { class: 'efb efb-a11y-msg', text: message(i) }), acts]));
      });
      box.appendChild(ul);
      if (focusFirst) { var b = box.querySelector('button'); if (b) b.focus(); }
    }
    draw(false);
    dlg.redraw = function () { draw(true); };
    curDlg = dlg;
    return dlg;
  }

  function mount() {
    if (!document.getElementById('dropZoneEFB') || document.getElementById('efbA11yBtn')) { paintBtn(); return; }
    var tools = document.getElementById('efbPdTools');
    if (!tools) return;
    var b = el('button', { type: 'button', class: 'efb btn nav-link efb-pd-nav efb-a11y-btn', id: 'efbA11yBtn', title: T('a11yCheck', 'Check accessibility'), onclick: open }, [
      el('i', { class: 'efb bi-universal-access', 'aria-hidden': 'true' }),
      el('span', { class: 'efb efb-pd-nav-label', text: T('a11yCheckShort', 'Accessibility') }),
      el('span', { class: 'efb efb-a11y-n', 'aria-hidden': 'true', hidden: true }),
    ]);
    tools.appendChild(b);
    paintBtn();
  }

  /* F16 phase 2: Settings › General › Theme compatibility (list_form-efb.js draws it). Out of the way in a closed
   * section; open by itself when the switch is on, so a site that needed it sees why. */
  W.efb_compat_settings_html_efb = function (settings, cls) {
    var on = !!(settings && [1, '1', true, 'true'].indexOf(settings.legacy_link_buttons) !== -1);
    var esc = function (x) { return String(x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    return '<details class="efb card-body ' + esc(cls || '') + ' py-1 mt-3" data-f16="compat"' + (on ? ' open' : '') + '>'
      + '<summary class="efb fw-bold fs-6 mb-1">' + esc(T('compatTitle', 'Theme compatibility')) + '</summary>'
      + '<div class="efb form-check mt-2"><input type="checkbox" class="efb form-check-input" id="legacyLinkBtn_efb"' + (on ? ' checked' : '') + ' aria-describedby="legacyLinkBtnHelp_efb">'
      + '<label class="efb form-check-label" for="legacyLinkBtn_efb">' + esc(T('legacyBtn', 'Use links for the Next, Previous and Send buttons (older themes)')) + '</label></div>'
      + '<small class="efb text-muted d-block mt-1 fs-7" id="legacyLinkBtnHelp_efb">' + esc(T('legacyBtnHelp', 'Forms now use real buttons, which work better with keyboards and screen readers and look the same. Turn this on only if your theme shows these buttons wrongly.')) + '</small></details>';
  };
  W.efb_compat_settings_patch_efb = function () {
    var i = document.getElementById('legacyLinkBtn_efb');
    return i ? { legacy_link_buttons: i.checked ? '1' : '0' } : {};
  };

  /* F16 phase 2 "J": high contrast for this admin user only (user meta efb_admin_hc); switched live, kept on reload. */
  function hcOn() { return document.body.classList.contains('efb-hc'); }
  function hcSheet(on) {
    var l = document.getElementById('efb-admin-hc-css-css');
    if (on && !l && P() && W.efb_var && W.efb_var.admin_hc_css) {
      l = el('link', { rel: 'stylesheet', id: 'efb-admin-hc-css-css', href: W.efb_var.admin_hc_css });
      document.head.appendChild(l);
    }
    if (l) l.disabled = !on;
  }
  function hcPaint() {
    var b = document.getElementById('efbHcBtn');
    if (b) b.setAttribute('aria-pressed', hcOn() ? 'true' : 'false');
  }
  function hcToggle() {
    var on = !hcOn();
    document.body.classList.toggle('efb-hc', on);
    hcSheet(on);
    hcPaint();
    var v = W.efb_var || {};
    if (!v.ajax_url) return;
    var fd = new FormData();
    fd.append('action', 'efb_admin_hc_Emsfb');
    fd.append('on', on ? '1' : '0');
    fd.append('nonce', v.nonce || '');
    fetch(v.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.data || j.data.success !== true) { if (typeof W.alert_message_efb === 'function') W.alert_message_efb('', T('a11yHcNotSaved', 'High contrast is on for this page only; it could not be saved.'), 6, 'warning'); }
    }).catch(function () { /* the page keeps the choice until it is reloaded */ });
  }
  function mountHc() {
    if (document.getElementById('efbHcBtn')) { hcPaint(); return; }
    if (!P()) return;
    var host = document.querySelector('#navbar .efb.d-flex') || document.getElementById('efbPdTools');
    if (!host) return;
    var b = el('button', { type: 'button', class: 'efb btn nav-link efb-hc-btn mx-1', id: 'efbHcBtn', title: T('a11yHighContrast', 'High contrast'), 'aria-pressed': 'false', onclick: hcToggle }, [
      el('i', { class: 'efb bi-circle-half', 'aria-hidden': 'true' }),
      el('span', { class: 'efb visually-hidden', text: T('a11yHighContrast', 'High contrast') }),
    ]);
    host.insertBefore(b, host.firstChild);
    hcPaint();
  }
  if (W.efb_var && Number(W.efb_var.admin_hc) === 1 && document.body && !hcOn()) document.body.classList.add('efb-hc');
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mountHc); else setTimeout(mountHc, 0);

  document.addEventListener('efb:form-changed', later);
  document.addEventListener('efb:canvas-rendered', function () { mount(); later(); });
  (function hook() {
    var prev = W.efbPdBuilderBuiltEfb;
    if (typeof prev === 'function' && !prev.efbA11y) {
      var f = function () { var r = prev.apply(this, arguments); try { mount(); } catch (e) { /* the builder works without it */ } return r; };
      f.efbA11y = true;
      W.efbPdBuilderBuiltEfb = f;
    }
  })();
  if (document.getElementById('dropZoneEFB')) setTimeout(mount, 0);

  return Object.assign({}, pure, { open: open, mount: mount, issues: function () { return last.slice(); }, refresh: paintBtn });
});
