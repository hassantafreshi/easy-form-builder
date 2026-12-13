/*
 * Easy Form Builder — F17 localized name and address (window.EFBNameAddr, contract version 1, F20 P22).
 * Twin of Emsfb\Address_Schemes (includes/class-Emsfb-address-schemes.php), same data (includes/data/name-address-efb.json).
 *
 * Display (any page: entries, CSV, the customer portal): nameText(), addressText(), groups(), groupText().
 * On a form: the check of a part while the visitor types (core-efb.js calls check()), the Saudi "short address or full
 * address" rule (notRequired()), a city box when the province's city list cannot load (cityFailed()), and fill() /
 * parts() for the Address & Postal add-on (address search, postcode → city). The server checks everything again.
 * The page gets only the formats its form uses (window.efb_na_data, merged by every form on the page).
 */
(function (W) {
  'use strict';
  var DIG = { '۰': '0', '۱': '1', '۲': '2', '۳': '3', '۴': '4', '۵': '5', '۶': '6', '۷': '7', '۸': '8', '۹': '9', '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9', '−': '-', '‐': '-', '–': '-', '‏': '', '‎': '' };
  var RX = {};
  function data() { var d = W.efb_na_data || (W.efb_var && W.efb_var.name_address && W.efb_var.name_address.display) || {}; return { schemes: d.schemes || {}, names: d.names || {}, words: d.words || [] }; }
  function latin(s) { return String(s == null ? '' : s).replace(/[۰-۹٠-٩−‐–‎‏]/g, function (c) { return DIG[c]; }); }
  function rx(src) {
    if (!RX[src]) { try { RX[src] = new RegExp(String(src).replace(/\\x\{/g, '\\u{'), 'u'); } catch (e) { RX[src] = /^[\s\S]*$/; } }
    return RX[src];
  }
  function len(s) { return Array.from(s).length; }
  /** The stored value of a part (Address_Schemes::normalize). def: {n, nm, fmt, ltr}. */
  function normalize(def, v) {
    v = String(v == null ? '' : v).replace(/\s+/g, ' ').trim();
    var nm = def.nm || '';
    if (def.n || nm || def.ltr) v = latin(v);
    if (nm.indexOf('u') >= 0) v = v.toUpperCase();
    if (nm.indexOf('s') >= 0) v = v.replace(/[ -]/g, '');
    if (nm.indexOf('x') >= 0) v = v.replace(/ /g, '');
    if (def.fmt === 'us' && /^\d{9}$/.test(v)) v = v.slice(0, 5) + '-' + v.slice(5);
    if ((def.fmt === 'uk' || def.fmt === 'ca') && /^[A-Z0-9]{5,7}$/.test(v)) v = v.slice(0, -3) + ' ' + v.slice(-3);
    if (def.fmt === 'jp' && /^\d{7}$/.test(v)) v = v.slice(0, 3) + '-' + v.slice(3);
    return v;
  }
  function nameOk(v) { return /^[\p{L}\p{M}][\p{L}\p{M}‌‍ '’.\-]{0,59}$/u.test(String(v)); }
  /** {ok, value, code} (Address_Schemes::check_value). */
  function checkValue(def, value, words) {
    var v = normalize(def, value);
    if (v === '') return { ok: true, value: '', code: '' };
    if (/[\x00-\x1F\x7F]/.test(v)) return { ok: false, value: v, code: 'format' };
    var n = len(v);
    if ((def.mn !== undefined && def.mn !== '' && n < Number(def.mn)) || (def.mx !== undefined && def.mx !== '' && n > Number(def.mx))) return { ok: false, value: v, code: 'length' };
    if (def.rx) {
      var ok = rx(def.rx).test(v);
      if (!ok && def.w) ok = (words || data().words).indexOf(v.toLowerCase()) !== -1;
      if (!ok) return { ok: !!def.opt, value: v, code: def.opt ? 'hint' : 'format' };
    }
    return { ok: true, value: v, code: '' };
  }

  /* ---------------- display (P22) ---------------- */

  function sep(locale) {
    var l = String(locale || (W.efb_var && W.efb_var.wp_lan) || (typeof document !== 'undefined' && document.documentElement.lang) || 'en').slice(0, 2).toLowerCase();
    return ['fa', 'ar', 'ur', 'ps', 'ku'].indexOf(l) >= 0 ? '، ' : (['ja', 'zh'].indexOf(l) >= 0 ? '、' : ', ');
  }
  function nameText(parts, format) {
    var order = (format && data().names[format]) || ['prefix', 'first', 'full', 'middle', 'father', 'grandfather', 'last', 'family'];
    var out = [];
    order.forEach(function (p) { var v = parts && parts[p] != null ? String(parts[p]).trim() : ''; if (v) out.push(v); });
    return out.join(' ');
  }
  function addressText(scheme, parts, locale, multiline, labels) {
    parts = parts || {}; labels = labels || {};
    var s = data().schemes[scheme];
    var lines = s && s.disp ? s.disp : [Object.keys(parts)];
    var sp = sep(locale), done = {}, out = [];
    lines.forEach(function (line) {
      var items = [];
      line.forEach(function (tok) {
        var lab = tok.charAt(0) === '#';
        tok = tok.replace(/^#/, '');
        var txt = '', pend = '';
        tok.split(/([+~])/).forEach(function (x) {
          if (x === '+' || x === '~') { pend = x === '+' ? ' ' : '-'; return; }
          done[x] = true;
          var v = parts[x] != null ? String(parts[x]).trim() : '';
          if (!v) return;
          txt += (txt ? pend : '') + v;
          pend = '';
        });
        if (!txt) return;
        if (lab && labels[tok] && String(labels[tok]).trim()) txt = String(labels[tok]).trim() + ' ' + txt;
        items.push(txt);
      });
      if (items.length) out.push(items.join(sp));
    });
    Object.keys(parts).forEach(function (p) { var v = String(parts[p] == null ? '' : parts[p]).trim(); if (!done[p] && v) out.push(v); });
    return out.join(multiline ? '\n' : sp);
  }
  /** The groups of an answer's rows (Address_Schemes::groups). */
  function groups(rows, labels) {
    var map = {}, order = [];
    (rows || []).forEach(function (r) {
      if (!r || !r.grp || !r.part || !r.cmp) return;
      var g = String(r.grp);
      if (!map[g]) { map[g] = { grp: g, kind: String(r.cmp), set: r.sch ? String(r.sch) : '', parts: {}, labels: {}, full: '' }; order.push(g); }
      map[g].parts[r.part] = r.value == null ? '' : String(r.value).replace(/@efb@dq#/g, '"');
      map[g].labels[r.part] = labels && labels[r.id_] ? labels[r.id_] : (r.name || '');
      if (r.na_full) map[g].full = String(r.na_full);
    });
    return order.map(function (g) { return map[g]; });
  }
  function groupText(g, locale, multiline) {
    if (!g) return '';
    if (g.kind === 'name') return nameText(g.parts, g.set);
    if (!multiline && !locale && g.full) return g.full;
    return addressText(g.set, g.parts, locale, multiline, g.labels);
  }

  /* ---------------- the form ---------------- */

  function T(k, fb) { var t = (W.efb_var && W.efb_var.text) || (W.ajax_object_efm && W.ajax_object_efm.text) || {}; return t[k] || fb; }
  function defOf(el) {
    var d = el && el.dataset ? el.dataset : {};
    return { n: d.naN === '1', nm: d.naNm || '', fmt: d.naFmt || '', rx: d.naRx || '', mn: d.naMn, mx: d.naMx, w: d.naW === '1', opt: d.naOpt === '1', ltr: el && el.getAttribute && el.getAttribute('dir') === 'ltr' };
  }
  /** The field's name for a sentence, isolated (FSI … PDI) so a Persian label keeps its order in an English message. */
  function labelOf(row, el) { return '\u2068' + ((row && row.name) || (el && el.getAttribute && el.getAttribute('aria-label')) || '') + '\u2069'; }
  /**
   * A part's value while the visitor fills the form (core-efb.js, after the type check). Returns {ok, value, msg}:
   * the value to keep (digits Latin, the national shape) or the message to show.
   */
  function check(el, row, value) {
    if (!row || !row.cmp_grp || !el || !el.dataset) return { ok: true, value: value };
    var d = el.dataset;
    if (d.namePart) {
      var v = String(value).replace(/\s+/g, ' ').trim();
      if (d.naStrict === '1' && v && !nameOk(v)) return { ok: false, value: v, msg: T('nmInvalidX', '%s can only have letters, spaces, hyphens, apostrophes and dots.').replace('%s', labelOf(row, el)) };
      return { ok: true, value: v };
    }
    if (!d.addrPart || el.tagName === 'SELECT') return { ok: true, value: value };
    if (row.type === 'cityList') { // a typed city (the list could not load)
      var c = String(value).trim();
      // Only a typed place keeps the digit rule (a name of the list, "قسم 15 مايو (15 Mayu)", comes from the select).
      // The message says which characters are not allowed (each isolated, FSI … PDI), or that it is too long.
      // \p{Nd}: any digit (۲ ٣ 2), as the server's '/\d/u'.
      var bad = (c.match(/[\x00-\x1F\x7F<>]|\p{Nd}/gu) || []).filter(function (x, i, l) { return l.indexOf(x) === i; })
        .map(function (x) { return /[\x00-\x1F\x7F]/.test(x) ? 'U+' + ('000' + x.charCodeAt(0).toString(16).toUpperCase()).slice(-4) : x; });
      if (bad.length) return { ok: false, value: c, msg: T('addrPlaceCharsX', '%1$s cannot have these characters: %2$s').replace('%1$s', labelOf(row, el)).replace('%2$s', bad.map(function (x) { return '\u2068' + x + '\u2069'; }).join(' ')) };
      return len(c) > 100 ? { ok: false, value: c, msg: T('addrPlaceLongX', '%s is too long. Use at most 100 characters.').replace('%s', labelOf(row, el)) } : { ok: true, value: c };
    }
    var r = checkValue(defOf(el), value);
    if (r.ok) {
      if (r.value !== el.value && (typeof document === 'undefined' || document.activeElement !== el)) el.value = r.value;
      return { ok: true, value: r.value };
    }
    return { ok: false, value: r.value, msg: (d.addrPart === 'postal' ? T('addrPostalX', 'Enter a valid postal code for %s.') : T('addrInvalidX', '%s is not valid for this address format.')).replace('%s', labelOf(row, el)) };
  }
  function scope(form_id) { return (typeof document !== 'undefined' && (document.querySelector('[data-formid="' + form_id + '"].body_efb') || document.getElementById('body_efb_' + form_id))) || document; }
  /** The part elements of a group: {part: element}. */
  function parts(form_id, grp) {
    var out = {};
    var root = typeof document !== 'undefined' ? (form_id ? scope(form_id) : document) : null;
    if (!root) return out;
    Array.prototype.forEach.call(root.querySelectorAll('[data-grp="' + String(grp).replace(/"/g, '') + '"]'), function (el) {
      var p = el.dataset.addrPart || el.dataset.namePart;
      if (p && !el.hidden && !(el.classList && el.classList.contains('d-none') && el.tagName === 'SELECT' && el.dataset.naManual)) out[p] = el;
    });
    return out;
  }
  /** Saudi "short address or full address": a part other than the short code is not required while a valid short code is there. */
  function notRequired(row, form_id) {
    if (!row || !row.cmp_grp || row.addr_scheme !== 'sa' || row.addr_part === 'short_code') return false;
    var root = typeof document !== 'undefined' ? scope(form_id) : null;
    if (!root || !root.querySelector('[data-grp="' + String(row.cmp_grp).replace(/"/g, '') + '"][data-na-mode="sa_short_or_full"]')) return false;
    var el = parts(form_id, row.cmp_grp).short_code;
    return !!(el && /^[A-Z]{4}\d{4}$/.test(normalize({ nm: 'su' }, el.value)));
  }
  /**
   * The city list of a province could not load (offline, the list service blocked): a text box takes its place so the
   * form is never stuck. Called by pro_els-efb.js. Returns true when it handled the select.
   */
  function cityFailed(select) {
    // Any address group's city: a cascading one, or the International format's (its list follows the chosen country).
    if (!select || !select.dataset || (select.dataset.cascade !== '1' && select.dataset.addrPart !== 'city') || typeof document === 'undefined') return false;
    var vid = select.dataset.vid, form_id = select.dataset.formid;
    select.classList.remove('is-loading');
    select.removeAttribute('aria-busy');
    if (document.getElementById(vid + '_')) return true;
    var box = document.createElement('input');
    box.type = 'text';
    box.id = vid + '_';
    box.className = select.className.replace(/\bform-select\b/, 'form-control input-efb');
    box.dataset.vid = vid;
    box.dataset.formid = form_id;
    box.dataset.grp = select.dataset.grp || '';
    box.dataset.addrPart = 'city';
    box.setAttribute('autocomplete', 'address-level2');
    box.setAttribute('dir', 'auto');
    box.setAttribute('aria-label', select.getAttribute('aria-label') || '');
    box.setAttribute('placeholder', T('addrCityManual', 'Type the city name'));
    if (select.getAttribute('aria-required')) box.setAttribute('aria-required', select.getAttribute('aria-required'));
    var db = select.getAttribute('aria-describedby'); if (db) box.setAttribute('aria-describedby', db);
    select.dataset.naManual = '1';
    select.disabled = true;
    select.classList.add('d-none');
    select.setAttribute('aria-hidden', 'true');
    select.parentNode.insertBefore(box, select.nextSibling);
    box.addEventListener('change', function () { if (typeof W.handle_change_event_efb_v4 === 'function') W.handle_change_event_efb_v4(box, form_id); });
    var lab = document.getElementById(vid + '_labG'); if (lab) lab.setAttribute('for', box.id);
    return true;
  }
  /** A later province's city list loaded into a select that cityFailed() had hidden: the list comes back, the box goes. */
  function cityRestored(select) {
    if (!select || !select.dataset || select.dataset.naManual !== '1' || typeof document === 'undefined') return false;
    var box = document.getElementById(select.dataset.vid + '_');
    if (box && box.tagName === 'INPUT' && box.dataset.addrPart === 'city') box.parentNode.removeChild(box);
    delete select.dataset.naManual;
    select.disabled = false;
    select.classList.remove('d-none');
    select.removeAttribute('aria-hidden');
    var lab = document.getElementById(select.dataset.vid + '_labG'); if (lab) lab.setAttribute('for', select.id);
    return true;
  }
  /**
   * F17 (needs_states): a fixed country's province list that the form does not hold (made by the server templates,
   * AutoPilot) is loaded on the page with the plugin's own list loader (pro_els-efb.js callFetchStatesPovEfb()); when it
   * cannot load, a text box takes its place (listFailed()), as for a city. The server checks such a province like the
   * other run-time lists (a place name).
   */
  function fixedStates(root) {
    if (typeof document === 'undefined') return 0;
    var n = 0;
    Array.prototype.forEach.call((root || document).querySelectorAll('select[data-addr-part="state"][data-country]'), function (sel) {
      if (sel.dataset.naStates) return;
      sel.dataset.naStates = '1';
      var real = Array.prototype.filter.call(sel.options, function (o) { return !o.disabled && o.value !== '' && o.id !== 'efbNotingSelected'; });
      if (real.length) return;
      n++;
      sel.dataset.naFill = '1';
      var cc = String(sel.dataset.country || ''), fid = sel.dataset.formid, vid = sel.dataset.vid;
      var go = function () {
        var list = W.valj_efb;
        var i = Array.isArray(list) ? list.findIndex(function (r) { return r && r.id_ === vid; }) : -1;
        if (i < 0 || typeof W.callFetchStatesPovEfb !== 'function') return listFailed(sel);
        W.callFetchStatesPovEfb(sel.id, cc, i, 'pubSelect').catch(function () { listFailed(sel); });
      };
      // The list loader works on the form's own rows (valj_efb), as fun_check_link_state_efb() does.
      if (typeof W.fun_valj_efb_run === 'function' && (Number(W.form_ID_emsFormBuilder) !== Number(fid) || !Array.isArray(W.valj_efb) || W.valj_efb.length < 1)) {
        Promise.resolve(W.fun_valj_efb_run(fid)).then(function (rows) { if (Array.isArray(rows)) W.valj_efb = rows; go(); }, function () { listFailed(sel); });
      } else go();
    });
    return n;
  }
  /** A list the page fills (a cascading city, a fixed country's province) could not load: a text box takes its place. */
  function listFailed(select) {
    if (!select || !select.dataset) return false;
    if (select.dataset.cascade === '1') return cityFailed(select);
    if (select.dataset.naFill !== '1' || typeof document === 'undefined') return false;
    var vid = select.dataset.vid, form_id = select.dataset.formid;
    select.classList.remove('is-loading');
    select.removeAttribute('aria-busy');
    if (document.getElementById(vid + '_')) return true;
    var box = document.createElement('input');
    box.type = 'text';
    box.id = vid + '_';
    box.className = select.className.replace(/\bform-select\b/, 'form-control input-efb');
    box.dataset.vid = vid;
    box.dataset.formid = form_id;
    box.dataset.grp = select.dataset.grp || '';
    box.dataset.addrPart = 'state';
    box.setAttribute('autocomplete', 'address-level1');
    box.setAttribute('dir', 'auto');
    box.setAttribute('aria-label', select.getAttribute('aria-label') || '');
    box.setAttribute('placeholder', select.getAttribute('aria-label') || '');
    if (select.getAttribute('aria-required')) box.setAttribute('aria-required', select.getAttribute('aria-required'));
    select.dataset.naManual = '1';
    select.disabled = true;
    select.classList.add('d-none');
    select.setAttribute('aria-hidden', 'true');
    select.parentNode.insertBefore(box, select.nextSibling);
    box.addEventListener('change', function () { if (typeof W.handle_change_event_efb_v4 === 'function') W.handle_change_event_efb_v4(box, form_id); });
    var lab = document.getElementById(vid + '_labG'); if (lab) lab.setAttribute('for', box.id);
    return true;
  }
  /** Before a city list loads: busy, and the list stays closed until the province is chosen. */
  function cityLoading(select, busy) {
    if (!select) return;
    if (busy) select.setAttribute('aria-busy', 'true'); else select.removeAttribute('aria-busy');
  }
  /*
   * The name of a place as a service writes it and as a list shows it, made comparable: lower case, Arabic / Persian
   * letter forms made one (ي ی ى, ك ک, ة ه, أ إ آ ٱ ا, ؤ و, ئ), no diacritics, tatweel or ZWNJ, no punctuation, and
   * without the generic words of an area ("Riyadh Region" / "منطقة الرياض", "Tehran Province" / "استان تهران",
   * "Dubai Emirate", "محافظة القاهرة", "شهر مشهد", "Governorate of Jeddah" are "riyadh", "ریاض", "tehran", "تهران",
   * "dubai", "قاهره", "مشهد", "jeddah"). The Arabic article is left out of each word ("المدينة" / "مدینه").
   */
  function placeKey(s) {
    var t = String(s == null ? '' : s);
    if (t.normalize) t = t.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').normalize('NFKC');
    return latin(t).toLowerCase()
      .replace(/[\u064b-\u0670\u06df\u0640]/g, '')
      .replace(/[يىیئ]/g, 'ی').replace(/[كک]/g, 'ک').replace(/ة/g, 'ه')
      .replace(/[أإآٱ]/g, 'ا').replace(/ؤ/g, 'و')
      .replace(/[\u200c\u200d]/g, ' ')
      .replace(/[\-\u2010-\u2015_.,;:'\u2018\u2019\u02bf\u02be`"()\[\]\/\\]/g, ' ').replace(/\s+/g, ' ').trim();
  }
  var GENERIC = ['region', 'province', 'governorate', 'emirate', 'state', 'city', 'county', 'district', 'municipality', 'of',
    'منطقة', 'استان', 'محافظة', 'إمارة', 'امارة', 'ولاية', 'مدينة', 'شهر', 'شهرستان', 'مركز', 'بخش'].map(placeKey);
  function placeCore(s) {
    var w = placeKey(s).split(' ').filter(function (x) { return x; });
    var keep = w.filter(function (x) { return GENERIC.indexOf(x) === -1; });
    // A name that is only a generic word ("مدینه", "City") stays itself: it is a name, not an empty match.
    return (keep.length ? keep : w).map(function (x) { return x.length > 3 && x.indexOf('ال') === 0 ? x.slice(2) : x; }).join(' ');
  }
  /** The names an option shows: its text, and each half of "native (English)". */
  function optionNames(o) {
    var t = String(o.textContent || o.value).trim(), out = [t, String(o.value)];
    var m = t.match(/^(.*)\(([^()]*)\)\s*$/);
    if (m) out.push(m[1], m[2]);
    return out.map(placeCore).filter(function (x, i, l) { return x && l.indexOf(x) === i; });
  }
  /**
   * Every word of $a is a word of $b, $a is at least half of $b's words, and the shorter of the two names is long
   * enough to mean something ("Alexandria" is not "Alexandria Port Police Office").
   */
  function holds(b, a) {
    if (Math.min(a.replace(/ /g, '').length, b.replace(/ /g, '').length) < 4) return false;
    var w = b.split(' '), x = a.split(' ');
    return x.length * 2 >= w.length && x.every(function (y) { return w.indexOf(y) !== -1; });
  }
  /** One option, or null when none or several fit (a district list where two entries share a name: never a guess). */
  function only(list, hits) {
    if (hits.length !== 1) return null;
    var mine = optionNames(hits[0]);
    var twin = list.some(function (o) { return o !== hits[0] && optionNames(o).some(function (n) { return mine.indexOf(n) !== -1; }); });
    return twin ? null : hits[0];
  }
  /*
   * ISO 3166-2 code of a province ("SA-03") → the code of the bundled list's entry ("MDM"): public/assets/json/
   * iso-3166-2-efb.json, made by bin/geo-iso3166-2.py from the bundled lists and Wikidata. Read once, only when a
   * service answer brings a code ("Use my location"); window.efb_na_iso may hold it already.
   */
  var ISO_URL = (function () {
    try { var c = typeof document !== 'undefined' && document.currentScript && document.currentScript.src; return c ? String(c).replace(/[?#].*$/, '').replace(/js\/[^\/]*$/, 'json/iso-3166-2-efb.json') : ''; } catch (e) { return ''; }
  })();
  var isoWait = null;
  function isoMap() {
    if (W.efb_na_iso && typeof W.efb_na_iso === 'object') return Promise.resolve(W.efb_na_iso.map || W.efb_na_iso);
    if (!isoWait) {
      isoWait = (ISO_URL && typeof fetch === 'function' ? fetch(ISO_URL, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : {}; }) : Promise.resolve({}))
        .then(function (j) { return (j && j.map) || {}; }, function () { return {}; });
    }
    return isoWait;
  }
  /**
   * The option of a select for a place name $v (and its ISO 3166-2 code, e.g. "SA-03", when the options carry codes in
   * data-iso): the code first (through the map to the bundled list's code, then as it is), then the one option whose
   * name (its text or one of its halves) equals $v, then the one option whose name holds every word of $v or whose
   * every word $v holds. Never a guess between several ("القاهرة" is in three district names of Cairo's list).
   */
  function optionMatch(sel, v, iso, map) {
    var list = Array.prototype.filter.call(sel.options, function (o) { return !o.disabled && o.id !== 'efbNotingSelected' && String(o.value) !== ''; });
    var m = /^([A-Za-z]{2})-([A-Za-z0-9]{1,3})$/.exec(String(iso || ''));
    if (m) {
      var cc = m[1].toLowerCase(), sub = m[2].toUpperCase(), own = map && map[cc] && map[cc][sub] ? String(map[cc][sub]).toLowerCase() : '';
      var tryCode = function (code) {
        for (var i = 0; i < list.length; i++) {
          var d = list[i].dataset || {};
          if (String(d.iso || '').toLowerCase() === code && (!d.isoc || String(d.isoc).toLowerCase() === cc)) return list[i];
        }
        return null;
      };
      var byCode = (own && tryCode(own)) || tryCode(sub.toLowerCase());
      if (byCode) return byCode;
    }
    var want = placeCore(v);
    if (!want) return null;
    var same = list.filter(function (o) { return optionNames(o).indexOf(want) !== -1; });
    if (same.length) return only(list, same);
    return only(list, list.filter(function (o) { return optionNames(o).some(function (n) { return holds(n, want) || holds(want, n); }); }));
  }
  function fire(el) { try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) { /* old browsers */ } }
  /**
   * Fill a group's parts ({part: value}); a select takes the option whose native or English name matches; the city of
   * a cascading list waits for the province's cities. Returns a Promise of the parts it filled. (AdnADR uses it.)
   */
  function fill(form_id, grp, map) {
    return (map && map.state_iso ? isoMap() : Promise.resolve({})).then(function (iso) { return fillNow(form_id, grp, map, iso); });
  }
  function realOptions(sel) { return Array.prototype.filter.call(sel.options, function (o) { return !o.disabled && o.id !== 'efbNotingSelected' && String(o.value) !== ''; }); }
  /**
   * Fill a group's parts. The promise gives the parts filled; when the province was filled and its city list loaded
   * but no city of it is the place (a list of districts, such as Cairo's), the array also says cityPick: true, so the
   * page can ask the visitor to choose the city.
   */
  function fillNow(form_id, grp, map, iso) {
    var els = parts(form_id, grp), done = [];
    var setText = function (p) { var el = els[p]; if (!el || el.tagName === 'SELECT' || map[p] == null || map[p] === '') return; el.value = String(map[p]); fire(el); done.push(p); };
    // state_iso (the province's ISO 3166-2 code) and city_alt (other names of the place, for a city list without it)
    // are hints of the address add-on, not parts.
    var setSel = function (p) {
      var el = els[p]; if (!el || el.tagName !== 'SELECT' || map[p] == null) return false;
      var names = [map[p]].concat(p === 'city' && Array.isArray(map.city_alt) ? map.city_alt : []), o = null;
      // The country of the province's ISO code ("SA-03" → data-iso "sa"): "السعودية" is not the list's name.
      var cm = p === 'country' ? /^([A-Za-z]{2})-[A-Za-z0-9]{1,3}$/.exec(String(map.state_iso || '')) : null;
      if (cm) o = realOptions(el).filter(function (x) { return String((x.dataset && x.dataset.iso) || '').toLowerCase() === cm[1].toLowerCase(); })[0] || null;
      for (var i = 0; i < names.length && !o; i++) o = optionMatch(el, names[i], p === 'state' ? map.state_iso : '', iso);
      if (!o) return false; el.value = o.value; o.selected = true; fire(el); done.push(p); return true;
    };
    Object.keys(map).forEach(function (p) { if (p !== 'city' && p !== 'state' && p !== 'country' && p !== 'state_iso' && p !== 'city_alt') setText(p); });
    var countrySet = setSel('country');
    return provinceList(form_id, grp, countrySet ? els.country : null, map.state).then(function () {
      els = parts(form_id, grp);
      var before = els.city && els.city.tagName === 'SELECT' ? els.city.innerHTML : '';
      var stateSet = setSel('state');
      if (!stateSet && els.state && els.state.tagName !== 'SELECT') setText('state');
      return new Promise(function (resolve) {
        var city = els.city;
        if (!city || map.city == null || map.city === '') return resolve(done);
        if (city.tagName !== 'SELECT') { setText('city'); return resolve(done); }
        var tries = 0, idle = 0;
        (function wait() {
          var c = parts(form_id, grp).city;
          if (c && c.tagName !== 'SELECT') { els.city = c; setText('city'); return resolve(done); }
          if (setSel('city') || !stateSet || ++tries > 40) return resolve(done);
          // The province's list is there (new options, not loading) and none of them is the place: the visitor chooses.
          var ready = c && c.innerHTML !== before && !c.disabled && c.getAttribute('aria-busy') !== 'true' && !c.classList.contains('is-loading') && realOptions(c).length > 0;
          if (ready && ++idle >= 2) { done.cityPick = true; return resolve(done); }
          setTimeout(wait, 150);
        })();
      });
    });
  }
  /**
   * The International format: the country just chosen loads its own province list (pro_els-efb.js
   * fun_check_link_state_efb). Resolves once the province select holds that country's provinces (data-isoc), or the
   * list became a text box, or after about 8 s; at once when no country was chosen or no province is to be filled.
   */
  function provinceList(form_id, grp, country, state) {
    var opt = country && country.tagName === 'SELECT' && country.selectedIndex >= 0 ? country.options[country.selectedIndex] : null;
    var cc = opt && opt.dataset ? String(opt.dataset.iso || '').toLowerCase() : '';
    if (!cc || state == null || state === '') return Promise.resolve();
    return new Promise(function (resolve) {
      var tries = 0;
      (function wait() {
        var el = parts(form_id, grp).state;
        if (!el || el.tagName !== 'SELECT' || ++tries > 55) return resolve();
        var list = realOptions(el);
        if (!el.disabled && !el.classList.contains('is-loading') && list.length && list.every(function (o) { return String((o.dataset && o.dataset.isoc) || '').toLowerCase() === cc; })) return resolve();
        setTimeout(wait, 150);
      })();
    });
  }

  /**
   * Phase 2 (AdnADR "Same as previous address"): the request key na_same {target group: source group} of the ticked
   * boxes (core-efb.js, beside the answers). The server copies only what it checked of the source group itself.
   */
  function addToRequest(data, form_id) {
    if (!data || typeof data !== 'object' || typeof document === 'undefined') return;
    var map = {}, n = 0;
    Array.prototype.forEach.call(scope(form_id).querySelectorAll('.efb-addr-same input[type="checkbox"][data-src]'), function (cb) {
      var box = cb.closest ? cb.closest('.efb-addr-same') : null;
      if (!cb.checked || cb.disabled || (box && box.hidden)) return;
      var t = String(cb.dataset.grp || ''), s = String(cb.dataset.src || '');
      // Review 2 S16: a target group that conditional logic hid (every part in a hidden wrapper) is not asked for.
      var tp = parts(form_id, t), tk = Object.keys(tp);
      if (tk.length && tk.every(function (p) { return !!(tp[p].closest && tp[p].closest('[aria-hidden="true"], [data-logic-hidden="1"], [data-logic-skipped="1"]')); })) return;
      if (/^[A-Za-z0-9_-]{1,40}$/.test(t) && /^[A-Za-z0-9_-]{1,40}$/.test(s)) { map[t] = s; n++; }
    });
    if (n) data.na_same = map;
  }

  /*
   * A list of places shows "native (English)" names ("خراسان رضوی (Razavi Khorasan)"), often wider than a select on a
   * phone, where the start of the name was cut (RTL, 375 px). The chosen name is fitted: the select's text is made up
   * to a fifth smaller, and a name still too long ends with "…" and keeps its whole text in the title.
   */
  var meter = null;
  function fitSelect(sel) {
    if (!sel || sel.tagName !== 'SELECT' || !sel.dataset || !sel.dataset.addrPart || typeof W.getComputedStyle !== 'function') return;
    if (sel.dataset.naFs === undefined) sel.dataset.naFs = sel.style.getPropertyValue('font-size') + '|' + sel.style.getPropertyPriority('font-size');
    var own = sel.dataset.naFs.split('|');
    if (own[0]) sel.style.setProperty('font-size', own[0], own[1]); else sel.style.removeProperty('font-size');
    if (sel.dataset.naTitle) { sel.removeAttribute('title'); delete sel.dataset.naTitle; }
    var o = sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null, text = o ? String(o.text || '') : '';
    var cs = W.getComputedStyle(sel), room = sel.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
    if (!text || !(room > 0)) return;
    try { meter = meter || document.createElement('canvas').getContext('2d'); } catch (e) { meter = null; }
    if (!meter) return;
    meter.font = cs.fontStyle + ' ' + cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
    var need = meter.measureText(text).width * 1.04 + 4; // the select draws mixed scripts a little wider than the canvas measures
    if (need <= room) return;
    var k = Math.max(0.8, room / need);
    sel.style.setProperty('font-size', (Math.floor(parseFloat(cs.fontSize) * k * 10) / 10) + 'px', 'important'); // the form's size rule is !important
    sel.style.textOverflow = 'ellipsis';
    if (room / need < 0.8 && !sel.getAttribute('title')) { sel.title = text; sel.dataset.naTitle = '1'; }
  }
  if (typeof document !== 'undefined' && document.addEventListener) {
    document.addEventListener('change', function (e) { var t = e.target; if (t && t.tagName === 'SELECT' && t.dataset && t.dataset.addrPart) fitSelect(t); }, true);
    var fitWait = 0;
    W.addEventListener && W.addEventListener('resize', function () {
      clearTimeout(fitWait);
      fitWait = setTimeout(function () { Array.prototype.forEach.call(document.querySelectorAll('select[data-addr-part]'), function (s) { if (s.style.fontSize || s.selectedIndex > 0) fitSelect(s); }); }, 200);
    });
  }

  var api = {
    version: 1,
    latinDigits: latin, normalize: normalize, checkValue: checkValue, nameOk: nameOk,
    sep: sep, nameText: nameText, addressText: addressText, groups: groups, groupText: groupText,
    check: check, notRequired: notRequired, cityFailed: cityFailed, cityRestored: cityRestored, listFailed: listFailed, fixedStates: fixedStates, cityLoading: cityLoading, parts: parts, fill: fill, addToRequest: addToRequest, fitSelect: fitSelect,
  };
  W.EFBNameAddr = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
