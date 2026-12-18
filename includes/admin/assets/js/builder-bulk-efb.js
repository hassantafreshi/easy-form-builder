/*!
 * Easy Form Builder - builder phase 2 (F15 §17, docs/feature-gaps/F15-builder-productivity.fa.md "Phase 2").
 *
 *  1  a note for the version the next save makes (rev_note of efbSaveMetaEfb);
 *  2  selecting several fields (Shift / Ctrl / Cmd + click, Shift+Space on a focused field, Ctrl+A, a "Select" mode
 *     for touch) and acting on them at once: delete, duplicate, move to a step, required on / off, width. Each action
 *     is one undo entry (EfbHistory batch) and is announced with efb:builder-mutate;
 *  3  the compact view: one line per field (type icon, label, required mark), remembered in this browser.
 *
 * The pure parts (row selection, removal, copies with new ids, moves, the logic references of a field, the copy
 * of a group of fields for "My fields") have no DOM and are exported for Node tests; in a page they are
 * window.EfbBulk. The rest runs only in the builder (admin-efb.js, val-efb.js, new-efb.js, productivity-efb.js).
 * Nothing typed by a person is written with innerHTML. No build step; ES2017.
 */
(function (root, factory) {
  var api = factory(root);
  if (typeof module === 'object' && module.exports) { module.exports = api; } else { root.EfbBulk = api; }
})(typeof self !== 'undefined' ? self : this, function (root) {
  'use strict';

  /* ================================================================== pure */

  var OPTION_TYPES = ['option', 'r_matrix'];
  var NOTE_MAX = 190;
  /** Types that are never a "field" of a selection. */
  var NOT_FIELD = ['form', 'step', 'option', 'r_matrix'];
  /** Types with no answer: required does not apply. */
  var NO_ANSWER = ['html', 'heading', 'link', 'divider', 'space', 'section', 'booking', 'steps', 'image', 'paragraph', 'hidden'];
  /** Keys never kept in a saved favourite (secrets and notification targets of this site). */
  var SECRET_KEY = /(secret|token|api_?key|apikey|chat_id|admin_phone|admin_numbers|password|passwd|webhook|smsnoti|^noti$|email_to)/i;
  /** Field types that belong to a payment form: never part of a favourite. */
  var PAY_TYPE = /^(stripe|paypal|persiaPay|payRadio|payCheckbox|paySelect|payMultiselect|chlRadio|chlCheckBox|prcfld|payment|pay_[a-z0-9_]+)$/;
  /** The fixed fields of a login / register form (admin-efb.js EFB_AUTH_FIELDS_EFB; the canvas has no delete for them). */
  var AUTH_FALLBACK = { login: ['emaillogin', 'passwordlogin'], register: ['usernameRegisterEFB', 'passwordRegisterEFB', 'emailRegisterEFB'] };
  /** The name / address group keys (name-address-builder-efb.js KEYS): a copy that is not a whole group drops them. */
  var NA_KEY = /^(cmp_grp|cmp_kind|cmp_role|name_[a-z_]+|addr_[a-z_]+)$/;
  /** {id}, {field:id} and {id.part}: the calc grammar (calc-efb.js ref) and the smart tags. Ids as the server allows them. */
  var REF_RE = /\{(field:)?([A-Za-z0-9_-]{1,40})(?:\.([A-Za-z0-9_-]{1,40}))?\}/g;
  /** Keys of a row that hold the id of another row (besides parent, group, rows_from, value, cmp_grp, addr_copy_from). */
  var ID_KEY = /(_field|_field_id|_target)$/;
  /** Keys of a logic rule that never hold a field id. */
  var RULE_SKIP = { id: 1, type: 1, operator: 1, logic: 1 };

  function isOpt(r) { return !!r && OPTION_TYPES.indexOf(r.type) !== -1; }
  /** A payment field: the fixed types, ttlprc, every gateway of the core payment registry (efb_var.pay: gateways and
   *  field_types, the catalogue's slugs too, so a gateway whose add-on is off counts) and any row with gateway keys. */
  function isPay(r) {
    if (!r || typeof r !== 'object') return false;
    var t = String(r.type || '');
    if (PAY_TYPE.test(t) || t === 'ttlprc') return true;
    var g = typeof globalThis !== 'undefined' ? globalThis : root;
    var p = g && g.efb_var && g.efb_var.pay;
    if (p && p.gateways && Object.prototype.hasOwnProperty.call(p.gateways, t)) return true;
    if (p && Array.isArray(p.field_types) && p.field_types.indexOf(t) !== -1) return true;
    return Object.keys(r).some(function (k) { return /^pgw_/.test(k); });
  }
  /** The ids a login / register form cannot lose. */
  function protectedIds(list) {
    var t = list && list[0] ? String(list[0].type || '') : '';
    var m = AUTH_FALLBACK;
    try { if (typeof EFB_AUTH_FIELDS_EFB === 'object' && EFB_AUTH_FIELDS_EFB) m = EFB_AUTH_FIELDS_EFB; } catch (e) { /* not the builder */ } // eslint-disable-line no-undef
    return Array.isArray(m[t]) ? m[t].slice() : [];
  }
  function stripNa(r) { Object.keys(r).forEach(function (k) { if (NA_KEY.test(k)) delete r[k]; }); return r; }
  function isField(r) { return !!r && typeof r === 'object' && NOT_FIELD.indexOf(r.type) === -1; }
  function clone(x) { return JSON.parse(JSON.stringify(x)); }
  function idOf(list, key) {
    key = String(key);
    for (var i = 1; i < list.length; i++) { var r = list[i]; if (isField(r) && (r.id_ === key || r.dataId === key)) return r.id_; }
    return null;
  }

  /** amount / step from the order of the rows (the builder's and efbBuilderApi's rule): options follow their field. */
  function renumber(list) {
    var n = 0, step = 1, byId = {};
    for (var i = 1; i < list.length; i++) {
      var r = list[i];
      if (!r || typeof r !== 'object' || isOpt(r)) continue;
      n += 1;
      r.amount = n;
      if (r.type === 'step') step = Number(r.step) || step; else r.step = step;
      if (r.id_ !== undefined) byId[r.id_] = r;
    }
    for (var j = 1; j < list.length; j++) {
      var o = list[j];
      if (o && isOpt(o) && byId[o.parent]) { o.amount = byId[o.parent].amount; o.step = byId[o.parent].step; }
    }
    return list;
  }

  /** The ids a field brings with it: a repeater group brings the fields inside it (F09, key group). */
  function withChildren(list, ids) {
    var set = {}, out = [];
    ids.forEach(function (k) { var id = idOf(list, k); if (id && !set[id]) { set[id] = 1; out.push(id); } });
    list.forEach(function (r, i) { if (i > 0 && isField(r) && r.group && set[r.group] && !set[r.id_]) { set[r.id_] = 1; out.push(r.id_); } });
    return out;
  }

  /** Removes fields (with their options and, for a group, the fields inside it). Row 0's e-mail target follows the
   *  single delete of the builder (obj_delete_row): another notifying e-mail field, or none. */
  function removeRows(list, ids) {
    list = clone(list);
    var drop = {};
    // The login / register fields stay (P2 review B5): the canvas has no delete for them and the save refuses without them.
    var fixed = protectedIds(list);
    var kept = [];
    withChildren(list, ids).forEach(function (id) { if (fixed.indexOf(id) !== -1) kept.push(id); else drop[id] = 1; });
    var out = list.filter(function (r, i) { return i === 0 || !(r && (drop[r.id_] || (r.parent && drop[r.parent]))); });
    out.forEach(function (r, i) { if (i > 0 && r && r.rows_from && drop[r.rows_from]) r.rows_from = ''; });
    var r0 = out[0] || {};
    if (r0.email_to && drop[r0.email_to]) {
      var other = out.find(function (r, i) { return i > 0 && r && r.type === 'email' && Number(r.noti) === 1; });
      r0.email_to = other ? other.id_ : '';
      r0.sendEmail = other ? 1 : 0;
    }
    if (r0.type === 'payment' && !out.some(function (r, i) { return i > 0 && r && PAY_TYPE.test(String(r.type)) && !/^(chl|pay(Radio|Checkbox|Select|Multiselect))/.test(r.type); })) {
      var had = list.some(function (r, i) { return i > 0 && r && drop[r.id_] && /^(stripe|paypal|persiaPay)$/.test(r.type); });
      if (had) r0.type = 'form';
    }
    return { list: renumber(out), removed: Object.keys(drop), kept: kept };
  }

  /** Copies of fields right after each one (options and group fields with new ids). nid() makes an id. */
  function duplicateRows(list, ids, nid, copyWord) {
    list = clone(list);
    var all = withChildren(list, ids);
    var top = all.filter(function (id) { var r = list.find(function (x) { return x && x.id_ === id; }); return r && !(r.group && all.indexOf(r.group) !== -1); });
    var made = [];
    top.forEach(function (id) {
      var i = list.findIndex(function (x, k) { return k > 0 && x && x.id_ === id && !isOpt(x); });
      if (i < 1) return;
      var src = list[i];
      var block = [src].concat(src.type === 'repeater' ? list.filter(function (x) { return isField(x) && x.group === src.id_; }) : []);
      var withOpts = [];
      block.forEach(function (b) { withOpts.push(b); list.forEach(function (o) { if (o && isOpt(o) && o.parent === b.id_) withOpts.push(o); }); });
      // One remap for the block: a calculation inside a copied group reads the copy's own fields (B2).
      var copies = copyRows(withOpts, nid, list, true).rows;
      copies.forEach(function (c) { if (!isOpt(c)) stripNa(c); }); // a copied part is a plain field, as the single duplicate makes it (B10)
      copies[0].name = (src.name || '') + (copyWord ? ' - ' + copyWord : '');
      var last = i;
      for (var k = i + 1; k < list.length; k++) { var x = list[k]; if (x && isField(x) && x.group === src.id_) last = k; else if (x && !isOpt(x)) break; }
      Array.prototype.splice.apply(list, [last + 1, 0].concat(copies));
      made.push(copies[0].id_);
    });
    return { list: renumber(list), ids: made };
  }

  /** Moves fields to the end of step `step` (1-based); a group moves with its fields. */
  function moveRows(list, ids, step) {
    list = clone(list);
    step = Number(step) || 1;
    var all = withChildren(list, ids);
    var set = {}; all.forEach(function (id) { set[id] = 1; });
    var moving = list.filter(function (r, i) { return i > 0 && isField(r) && set[r.id_]; });
    // A field of a repeater moved without its group leaves the group (P2 review B1): the group stays in its step.
    moving.forEach(function (r) {
      if (!r.group || set[r.group]) return;
      var g = list.find(function (x, i) { return i > 0 && x && x.id_ === r.group; });
      if (!g || Number(g.step) !== step) r.group = '';
    });
    var rest = list.filter(function (r, i) { return i === 0 || !(isField(r) && set[r.id_]); });
    var at = rest.findIndex(function (r, i) { return i > 0 && r && r.type === 'step' && Number(r.step) > step; });
    if (at === -1) {
      // after the last non-option row (options keep their place; their step follows the field)
      at = rest.length;
    }
    Array.prototype.splice.apply(rest, [at, 0].concat(moving));
    return renumber(rest);
  }

  function canRequire(r) { return isField(r) && NO_ANSWER.indexOf(r.type) === -1 && r.type !== 'repeater'; }

  /** Sets key = value on the fields (pred(row) false: left as it is). Returns the list and how many changed. */
  function setKey(list, ids, key, value, pred) {
    list = clone(list);
    var n = 0, set = {};
    ids.forEach(function (k) { var id = idOf(list, k); if (id) set[id] = 1; });
    list.forEach(function (r, i) {
      if (i === 0 || !isField(r) || !set[r.id_]) return;
      if (pred && !pred(r)) return;
      r[key] = value; n += 1;
    });
    return { list: list, changed: n };
  }

  /** Where the fields are used by the form's rules (Conditional Logic and its notification / confirmation / webhook
   *  rules, the older conditions, a calculation's {id}): [{kind, count}]. */
  var RULE_KEYS = ['logic_rules', 'notification_rules', 'confirmation_rules', 'webhook_rules', 'conditions', 'field_rules'];
  function refersTo(json, id) { return json.indexOf('"' + id + '"') !== -1 || json.indexOf('{' + id + '}') !== -1; }
  function logicRefs(list, ids) {
    var row0 = list && list[0] ? list[0] : {};
    var idset = withChildren(list, ids);
    var out = [];
    RULE_KEYS.forEach(function (k) {
      var v = row0[k];
      if (!Array.isArray(v) || !v.length) return;
      var c = v.filter(function (rule) { var j; try { j = JSON.stringify(rule); } catch (e) { return false; } return idset.some(function (id) { return refersTo(j, id); }); }).length;
      if (c) out.push({ kind: k, count: c });
    });
    var calc = 0;
    list.forEach(function (r, i) {
      if (i === 0 || !r || idset.indexOf(r.id_) !== -1) return;
      var f = typeof r.formula === 'string' ? r.formula : '';
      if (f && idset.some(function (id) { return f.indexOf(id) !== -1; })) calc += 1;
    });
    if (calc) out.push({ kind: 'calc', count: calc });
    return out;
  }

  /* ---- copies: the one id remap (P2 review B2, B3, B12-B15, B17) ---- */

  /** {id} / {field:id} / {id.part} in a text, through map (old id → new id); a part that is a copied id follows too. */
  function remapText(s, map) {
    return String(s).replace(REF_RE, function (m, f, id, part) {
      if (!map[id]) return m;
      return '{' + (f || '') + map[id] + (part !== undefined ? '.' + (map[part] || part) : '') + '}';
    });
  }
  /** The ids a text names with {…} (the id and a part that is an id). */
  function textRefs(s, isId) {
    var out = [];
    String(s).replace(REF_RE, function (m, f, id, part) { if (isId(id)) out.push(id); if (part !== undefined && isId(part)) out.push(part); return m; });
    return out;
  }
  /** Every field / option id a logic rule uses: string values that are an id, and {…} references inside strings
   *  (a "calculate" action's formula). isId(s) says whether s is an id of the form. */
  function ruleRefs(rule, isId) {
    var out = [];
    (function walk(v, k) {
      if (typeof v === 'string') { if (isId(v)) out.push(v); textRefs(v, isId).forEach(function (x) { out.push(x); }); return; }
      if (Array.isArray(v)) { v.forEach(function (x) { walk(x, k); }); return; }
      if (v && typeof v === 'object') Object.keys(v).forEach(function (key) { if (!RULE_SKIP[key]) walk(v[key], key); });
    })(rule, '');
    return out;
  }
  /** A copy of a rule with its ids (whole strings and {…} references) through map. */
  function remapRule(rule, map) {
    return (function walk(v) {
      if (typeof v === 'string') return map[v] ? map[v] : remapText(v, map);
      if (Array.isArray(v)) return v.map(walk);
      if (v && typeof v === 'object') { var o = {}; Object.keys(v).forEach(function (key) { o[key] = RULE_SKIP[key] ? v[key] : walk(v[key]); }); return o; }
      return v;
    })(rule);
  }
  /**
   * Copies of rows with new ids, every reference between them remapped: id_, dataId, id_op, parent, group, rows_from,
   * value (an id or a list of ids, or {…} smart tags), formula ({id}, {field:id}, {id.part}), the name / address group
   * key (cmp_grp: the id of the group's first part, so each copy is its own group) and addr_copy_from, and keys that end
   * in _field / _target. Each row gets its own id, so options that shared an id_ stay apart (B17).
   *   dest      the form the copies go into: a reference to a row outside the copies is kept when dest has that row
   *   keepGroup a group outside the copies is kept (a duplicate in the same form) instead of cleared (an insert)
   * Returns {rows, map}.
   */
  function copyRows(src, nid, dest, keepGroup) {
    var rows = clone(src), map = {}, own = [];
    rows.forEach(function (r, i) {
      own[i] = nid();
      if (r.id_ !== undefined && map[r.id_] === undefined) map[r.id_] = own[i];
      if (isOpt(r) && r.id_op !== undefined && map[r.id_op] === undefined) map[r.id_op] = own[i];
    });
    var have = {}, haveGrp = {};
    (dest || []).forEach(function (x, i) { if (i > 0 && x && x.id_ !== undefined) have[x.id_] = 1; if (i > 0 && x && x.cmp_grp) haveGrp[x.cmp_grp] = 1; });
    var grp = {};
    rows.forEach(function (r, i) { if (typeof r.cmp_grp === 'string' && r.cmp_grp && !grp[r.cmp_grp]) grp[r.cmp_grp] = map[r.cmp_grp] || own[i]; });
    var outside = function (v) { return have[v] ? v : ''; };
    rows.forEach(function (r, i) {
      r.id_ = own[i]; r.dataId = r.id_ + '-id';
      if (r.id_op !== undefined) r.id_op = r.id_;
      if (r.parent && map[r.parent]) r.parent = map[r.parent];
      if (r.group) r.group = map[r.group] || (keepGroup ? outside(r.group) : '');
      if (r.rows_from) r.rows_from = map[r.rows_from] || outside(r.rows_from);
      if (r.cmp_grp) r.cmp_grp = grp[r.cmp_grp];
      if (r.addr_copy_from) {
        var cf = grp[r.addr_copy_from] || map[r.addr_copy_from] || (haveGrp[r.addr_copy_from] ? r.addr_copy_from : '');
        if (cf) r.addr_copy_from = cf; else delete r.addr_copy_from;
      }
      if (typeof r.formula === 'string') r.formula = remapText(r.formula, map);
      if (typeof r.value === 'string') r.value = map[r.value] || remapText(r.value, map);
      else if (Array.isArray(r.value)) r.value = r.value.map(function (v) { return typeof v === 'string' && map[v] ? map[v] : v; });
      Object.keys(r).forEach(function (k) { if (ID_KEY.test(k) && typeof r[k] === 'string' && map[r[k]]) r[k] = map[r[k]]; });
    });
    return { rows: rows, map: map };
  }

  /**
   * A group of fields as a favourite ("My fields", F15 §17.2): the rows of the fields and their options (no form row,
   * no step), without secret-like keys, notification flags or payment fields, and the logic rules that only use these
   * fields. Returns {rows, rules, skipped}.
   */
  function favPack(list, ids) {
    var all = withChildren(list, ids);
    var set = {}; all.forEach(function (id) { set[id] = 1; });
    var skipped = [];
    var rows = [];
    list.forEach(function (r, i) {
      if (i === 0 || !r) return;
      var mine = (isField(r) && set[r.id_]) || (isOpt(r) && set[r.parent]);
      if (!mine) return;
      var owner = isOpt(r) ? list.find(function (x) { return x && x.id_ === r.parent; }) : r;
      if (owner && isPay(owner)) { if (!isOpt(r)) skipped.push(r.id_); return; }
      rows.push(scrub(clone(r)));
    });
    var keep = {}; rows.forEach(function (r) { keep[r.id_] = 1; if (r.id_op !== undefined) keep[r.id_op] = 1; });
    var known = {}; list.forEach(function (x, i) { if (i > 0 && x && x.type !== 'step' && x.id_ !== undefined) { known[x.id_] = 1; if (x.id_op !== undefined) known[x.id_op] = 1; } });
    var isId = function (s) { return Object.prototype.hasOwnProperty.call(known, s); };
    var rules = [];
    var lr = list[0] && Array.isArray(list[0].logic_rules) ? list[0].logic_rules : [];
    lr.forEach(function (rule) {
      if (!rule || typeof rule !== 'object') return;
      // A rule that shows, hides or jumps to a step belongs to the form it was made in.
      if (Array.isArray(rule.actions) && rule.actions.some(function (a) { return a && /_step$/.test(String(a.type)); })) return;
      // Its ids, any id syntax (AutoPilot's qty, unit_price), a calculate formula's {id} too (B14, B15).
      var found = ruleRefs(rule, isId);
      if (found.length && found.every(function (s) { return keep[s]; })) rules.push(clone(rule));
    });
    return { rows: rows, rules: rules, skipped: skipped };
  }
  function scrub(r) {
    Object.keys(r).forEach(function (k) { if (SECRET_KEY.test(k)) delete r[k]; });
    delete r.amount; delete r.step;
    return r;
  }

  /**
   * Puts a favourite into a form: new ids for every row (fields, options, group fields), parent / group /
   * rows_from / id_op remapped, its logic rules remapped and given new rule ids. Rows go at the end of `step`.
   * Returns {list, ids, map}.
   */
  function favInsert(list, fav, step, nid) {
    list = clone(list);
    var src = (fav && Array.isArray(fav.rows) ? fav.rows : []).filter(function (r) { return r && typeof r === 'object' && r.type && NOT_FIELD.slice(0, 2).indexOf(r.type) === -1; });
    // Payment fields never go in (a favourite saved before 1.0.1 may hold a gateway field or ttlprc), nor their options.
    var payIds = {}; src.forEach(function (r) { if (!isOpt(r) && isPay(r)) payIds[r.id_] = 1; });
    src = src.filter(function (r) { return !(isOpt(r) ? payIds[r.parent] : payIds[r.id_]); });
    var cp = copyRows(src.map(function (r) { return scrub(clone(r)); }), nid, list, false);
    var rows = cp.rows, map = cp.map;
    rows.forEach(function (r) { r.step = Number(step) || 1; });
    var fields = rows.filter(function (r) { return !isOpt(r); });
    var opts = rows.filter(isOpt);
    var stepNo = Number(step) || 1;
    var at = list.findIndex(function (r, i) { return i > 0 && r && r.type === 'step' && Number(r.step) > stepNo; });
    if (at === -1) at = list.length;
    Array.prototype.splice.apply(list, [at, 0].concat(fields));
    Array.prototype.push.apply(list, opts);
    var rules = (fav && Array.isArray(fav.rules) ? clone(fav.rules) : []).map(function (rule) {
      var nr = remapRule(rule, map);
      if (nr && typeof nr === 'object' && nr.id !== undefined) nr.id = 'r' + nid();
      return nr;
    });
    if (rules.length) {
      if (!Array.isArray(list[0].logic_rules)) list[0].logic_rules = [];
      Array.prototype.push.apply(list[0].logic_rules, rules);
    }
    return { list: renumber(list), ids: fields.map(function (r) { return r.id_; }), map: map, rules: rules.length };
  }

  /** The note sent with a save: the person's note, then the restore note, at most 190 characters. */
  function composeNote(userNote, autoNote) {
    var a = String(userNote || '').replace(/\s+/g, ' ').trim();
    var b = String(autoNote || '').trim();
    var s = a && b ? a + ' · ' + b : (a || b);
    return Array.from(s).slice(0, NOTE_MAX).join('');
  }

  var pure = {
    NOTE_MAX: NOTE_MAX, renumber: renumber, withChildren: withChildren, removeRows: removeRows, duplicateRows: duplicateRows,
    moveRows: moveRows, setKey: setKey, canRequire: canRequire, logicRefs: logicRefs, favPack: favPack, favInsert: favInsert,
    composeNote: composeNote, isField: isField, copyRows: copyRows, remapRule: remapRule, ruleRefs: ruleRefs, isPay: isPay, protectedIds: protectedIds,
  };
  if (typeof document === 'undefined' || typeof window === 'undefined') return pure;

  /* ================================================================== page */

  var W = window;
  function P() { return W.EfbProductivity || null; }
  /* efb_var.text holds esc_html__() output: decoded once here; this file writes text with DOM APIs only. */
  function dec(s) { return String(s).replace(/&#0*39;|&#x27;|&apos;/gi, "'").replace(/&quot;|&#0*34;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;|&#0*38;/g, '&'); }
  function T(k, d) { var v = W.efb_var && W.efb_var.text && W.efb_var.text[k]; return v ? dec(v) : d; }
  function el(tag, attrs, kids) { if (P()) return P().el(tag, attrs, kids); var e = document.createElement(tag); return e; }
  function rtl() { return P() ? P().rtl() : document.documentElement.dir === 'rtl'; }
  function num(n) { return P() ? P().num(n) : String(n); }
  function rows() { try { return typeof valj_efb !== 'undefined' && Array.isArray(valj_efb) ? valj_efb : null; } catch (e) { return null; } } // eslint-disable-line no-undef
  function builderOn() { return !!document.getElementById('dropZoneEFB') && !!document.getElementById('pCreatorEfb'); }
  function nid() { return Math.random().toString(36).substr(2, 9); }
  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { /* storage blocked */ } return null; }
  function uid() { return (W.efb_var && (W.efb_var.user_id || W.efb_var.uid)) || ''; }
  function say(msg) {
    var live = document.getElementById('efbBulkLive');
    if (!live) { live = el('div', { id: 'efbBulkLive', class: 'efb visually-hidden', role: 'status', 'aria-live': 'polite' }); document.body.appendChild(live); }
    live.textContent = '';
    setTimeout(function () { live.textContent = msg; }, 30);
  }
  function mutate(label, ids) {
    try { document.dispatchEvent(new CustomEvent('efb:builder-mutate', { detail: { label: label, source: 'bulk', ids: ids || [] } })); } catch (e) { /* old browsers */ }
    try { document.dispatchEvent(new CustomEvent('efb:form-changed', { detail: { source: 'user', action: 'bulk', ids: ids || [] } })); } catch (e) { /* old browsers */ }
  }

  /* ------------------------------------------------------------------ 1: version note */

  var note = '';
  var noteFor = null; // the form the note was written for (B6: it never goes to another form opened in the same page)
  function curForm() { try { return typeof form_ID_emsFormBuilder !== 'undefined' ? String(form_ID_emsFormBuilder) : ''; } catch (e) { return ''; } } // eslint-disable-line no-undef
  function wrapSaveMeta() {
    var orig = W.efbSaveMetaEfb;
    if (typeof orig !== 'function' || orig.efbBulk) return;
    var f = function () {
      var m = orig.apply(this, arguments) || {};
      if (note) m.rev_note = composeNote(note, m.rev_note);
      return m;
    };
    f.efbBulk = true;
    W.efbSaveMetaEfb = f;
  }
  /** The note the next save keeps with its version (AutoPilot may set it too); '' clears it. */
  W.efbSetVersionNoteEfb = function (text) { note = composeNote(text, ''); noteFor = curForm(); paintNoteBtn(); return note; };
  W.efbVersionNoteEfb = function () { return note; };
  document.addEventListener('efb:form-saved', function () { if (note) { note = ''; paintNoteBtn(); } });

  function paintNoteBtn() {
    var b = document.getElementById('efbNoteBtn');
    if (!b) return;
    var lab = note ? T('verNoteSet', 'Version note (added)') : T('verNote', 'Note for this version');
    b.setAttribute('aria-label', lab);
    b.title = note ? lab + ': ' + note : lab;
    b.classList.toggle('efb-bulk-has-note', !!note);
  }
  function openNote() {
    var p = P();
    if (!p) return;
    var id = 'efbVerNoteTa';
    var ta = el('textarea', { id: id, class: 'efb form-control efb-bulk-note', rows: '3', maxlength: String(NOTE_MAX), 'aria-describedby': 'efbVerNoteHelp efbVerNoteCount', dir: 'auto' });
    ta.value = note;
    var count = el('small', { id: 'efbVerNoteCount', class: 'efb text-muted efb-bulk-count', 'aria-live': 'polite' });
    var upd = function () { count.textContent = String(T('verNoteCount', '%1$s of %2$s characters')).replace('%1$s', num(Array.from(ta.value).length)).replace('%2$s', num(NOTE_MAX)); };
    ta.addEventListener('input', upd);
    upd();
    var body = el('div', null, [
      el('label', { for: id, class: 'efb form-label fw-bold', text: T('verNote', 'Note for this version') }),
      ta,
      el('div', { class: 'efb d-flex justify-content-between gap-2 mt-1' }, [el('small', { id: 'efbVerNoteHelp', class: 'efb text-muted', text: T('verNoteHelp', 'Optional. It is kept with the version your next save makes, and shown in Versions.') }), count]),
    ]);
    var dlg;
    var keep = function () { note = composeNote(ta.value, ''); noteFor = curForm(); paintNoteBtn(); };
    var foot = [
      el('button', { type: 'button', class: 'efb btn btn-outline-secondary efb-pd-btn', text: T('verNoteKeep', 'Keep for the next save'), onclick: function () { keep(); dlg.close(); if (note) say(T('verNoteKept', 'The note will be saved with the next version.')); } }),
      el('button', { type: 'button', class: 'efb btn btn-primary efb-pd-btn', text: T('verNoteSave', 'Save now with this note'), onclick: function () { keep(); dlg.close(); if (typeof saveFormEfb === 'function') saveFormEfb(1); /* eslint-disable-line no-undef */ } }),
    ];
    dlg = p.dialog({ id: 'efbVerNoteDlg', title: T('verNote', 'Note for this version'), body: body, foot: foot });
    setTimeout(function () { try { ta.focus(); } catch (e) { /* hidden */ } }, 40);
  }
  function mountNoteBtn() {
    if (document.getElementById('efbNoteBtn')) { paintNoteBtn(); return; }
    var save = document.getElementById('NavBtnEFB-0');
    if (!save || !save.parentNode) return;
    var li = el('li', { class: 'efb nav-item efb-bulk-note-li', id: 'efbNoteNav' }, [
      el('button', { type: 'button', class: 'efb btn nav-link efb-pd-nav efb-bulk-note-btn', id: 'efbNoteBtn', onclick: openNote }, [
        el('i', { class: 'efb bi-journal-text', 'aria-hidden': 'true' }), el('span', { class: 'efb efb-pd-nav-label', text: T('verNoteShort', 'Note') }), el('span', { class: 'efb efb-bulk-dot', 'aria-hidden': 'true' }),
      ]),
    ]);
    save.parentNode.insertBefore(li, save.nextSibling);
    paintNoteBtn();
  }

  /* ------------------------------------------------------------------ 3: compact view */

  function compactKey() { return 'efb_builder_compact' + (uid() ? '_' + uid() : ''); }
  function compactOn() { return store(compactKey()) === '1'; }
  function typeInfo(type) {
    var list = [];
    try { list = typeof fields_efb !== 'undefined' && Array.isArray(fields_efb) ? fields_efb : []; } catch (e) { list = []; } // eslint-disable-line no-undef
    var f = list.find(function (x) { return x && x.id === type; });
    return { icon: f && f.icon ? f.icon : 'bi-input-cursor-text', name: f && f.name ? f.name : type };
  }
  function cbtn(icon, what, name, fn) {
    var t = what + ': ' + name;
    return el('button', { type: 'button', class: 'efb btn btn-sm efb-cmp-btn', title: t, 'aria-label': t, onclick: function (e) { e.stopPropagation(); fn(); } }, [el('i', { class: 'efb ' + icon, 'aria-hidden': 'true' })]);
  }
  function paintCompact() {
    var dz = document.getElementById('dropZoneEFB');
    if (!dz) return;
    var on = compactOn();
    dz.classList.toggle('efb-builder-compact', on);
    var b = document.getElementById('efbCompactBtn');
    if (b) b.setAttribute('aria-pressed', on ? 'true' : 'false');
    if (!on) return;
    var list = rows() || [];
    dz.querySelectorAll('section.efbField[data-id]:not(.stepNo)').forEach(function (s) {
      var id = String(s.dataset.id || '').replace(/-id$/, '');
      var r = list.find(function (x) { return x && x.id_ === id && isField(x); });
      if (!r) return;
      var info = typeInfo(r.type);
      var label = String(r.name || r.value || '').replace(/\s+/g, ' ').trim() || info.name;
      var sig = r.type + '|' + label + '|' + (Number(r.required) === 1 ? 1 : 0) + '|' + String(list[0] && list[0].type);
      var row = s.querySelector(':scope > .efb-cmp-row');
      if (row && row.dataset.sig === sig) return;
      if (row) row.remove();
      row = el('div', { class: 'efb efb-cmp-row', 'data-sig': sig }, [
        el('i', { class: 'efb efb-cmp-ico ' + info.icon, 'aria-hidden': 'true' }),
        el('bdi', { class: 'efb efb-cmp-label', text: label }),
        Number(r.required) === 1 ? el('span', { class: 'efb efb-cmp-req', title: T('required', 'Required') }, [el('span', { 'aria-hidden': 'true', text: '*' }), el('span', { class: 'efb visually-hidden', text: T('required', 'Required') })]) : null,
        el('span', { class: 'efb efb-cmp-type', text: info.name }),
        el('span', { class: 'efb efb-cmp-acts' }, [
          cbtn('bi-gear-wide-connected', T('edit', 'Edit'), label, function () { if (typeof W.show_setting_window_efb === 'function') W.show_setting_window_efb(r.dataId); }),
          cbtn('bi-clipboard-plus', T('duplicate', 'Duplicate'), label, function () { if (typeof W.show_duplicate_fun === 'function') W.show_duplicate_fun(r.id_, r.name || ''); }),
          // A login / register form keeps its fixed fields: no delete, as on the canvas (B5).
          protectedIds(list).indexOf(r.id_) === -1 ? cbtn('bi-trash text-danger', T('delete', 'Delete'), label, function () { var l = rows() || []; if (typeof W.show_delete_window_efb === 'function') W.show_delete_window_efb(r.dataId, l.indexOf(r)); }) : null,
        ]),
      ]);
      s.insertBefore(row, s.firstChild);
    });
  }
  function toggleCompact() {
    store(compactKey(), compactOn() ? null : '1');
    paintCompact();
    say(compactOn() ? T('compactOn', 'Compact view on: one line per field.') : T('compactOff', 'Compact view off.'));
    if (typeof W.efbScheduleWorkspaceFitEfb === 'function') W.efbScheduleWorkspaceFitEfb();
  }

  /* ------------------------------------------------------------------ 2: selection */

  var sel = [];          // dataIds, in the order they were picked
  var anchor = null;     // the last field picked (Shift+click range)
  var selectMode = false;

  function sections() { var dz = document.getElementById('dropZoneEFB'); return dz ? Array.prototype.slice.call(dz.querySelectorAll('section.efbField[data-id]:not(.stepNo)')) : []; }
  function sectionOf(t) {
    var s = t && t.closest ? t.closest('#dropZoneEFB section.efbField[data-id]') : null;
    if (!s || s.classList.contains('stepNo')) return null;
    // the outer <section> of a field (a field draws a .showBtns section inside another with the same data-id)
    var outer = s.parentElement && s.parentElement.closest('#dropZoneEFB section.efbField[data-id="' + s.dataset.id + '"]');
    return outer || s;
  }
  function ids() { return sel.map(function (d) { return d.replace(/-id$/, ''); }); }
  function paintSel() {
    var set = {}; sel.forEach(function (d) { set[d] = 1; });
    var any = sel.length > 0;
    if (any) selText();
    sections().forEach(function (s) {
      var on = !!set[s.dataset.id];
      s.classList.toggle('efb-ms-sel', on);
      if (on) s.setAttribute('data-efb-ms', '1'); else s.removeAttribute('data-efb-ms');
      // The selected state for screen readers (B11): the section's name stays "Edit field: X", its description says "Selected".
      var d = (s.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (x) { return x && x !== 'efbMsSelTxt'; });
      if (on) d.push('efbMsSelTxt');
      if (d.length) s.setAttribute('aria-describedby', d.join(' ')); else s.removeAttribute('aria-describedby');
    });
    paintBar();
  }
  function selText() {
    if (document.getElementById('efbMsSelTxt')) return;
    document.body.appendChild(el('span', { id: 'efbMsSelTxt', class: 'efb visually-hidden', text: T('msSelected', 'Selected') }));
  }
  /** Drops picks whose field left the form (the canvas may still be drawing: the state decides). */
  function prune() {
    var have = {}; (rows() || []).forEach(function (r, i) { if (i > 0 && isField(r) && r.dataId) have[r.dataId] = 1; });
    sel = sel.filter(function (d) { return have[d]; });
  }
  /** The field open in the settings panel joins a selection that starts with a modifier click. */
  function seedFromActive() {
    if (sel.length) return;
    var a = 0;
    try { a = typeof activeEl_efb !== 'undefined' ? activeEl_efb : 0; } catch (e) { a = 0; } // eslint-disable-line no-undef
    if (a && sections().some(function (s) { return s.dataset.id === String(a); })) { sel.push(String(a)); anchor = String(a); }
  }
  function toggle(dataId, on) {
    var i = sel.indexOf(dataId);
    if (on === undefined) on = i === -1;
    if (on && i === -1) sel.push(dataId);
    if (!on && i !== -1) sel.splice(i, 1);
    anchor = dataId;
  }
  function clearSel(quiet) {
    if (!sel.length) return false;
    sel = []; anchor = null; paintSel();
    if (!quiet) say(T('msCleared', 'Selection cleared.'));
    return true;
  }
  function range(to) {
    var list = sections().map(function (s) { return s.dataset.id; });
    var a = list.indexOf(anchor), b = list.indexOf(to);
    if (a === -1 || b === -1) { toggle(to, true); return; }
    var lo = Math.min(a, b), hi = Math.max(a, b);
    for (var i = lo; i <= hi; i++) if (sel.indexOf(list[i]) === -1) sel.push(list[i]);
    anchor = to;
  }
  function announceCount() { say(sel.length ? label('msCount', '%s fields selected', sel.length, '%s field selected') : T('msCleared', 'Selection cleared.')); }
  function stepOfSection(s) { var r = (rows() || []).find(function (x) { return x && x.dataId === s.dataset.id; }); return r ? Number(r.step) || 1 : 1; }
  function selectAllInStep(step) {
    sel = sections().filter(function (s) { return stepOfSection(s) === step; }).map(function (s) { return s.dataset.id; });
    anchor = sel[sel.length - 1] || null;
    paintSel(); announceCount();
  }

  var lastTap = 0;
  function onPick(e) {
    if (!builderOn()) return;
    var s = sectionOf(e.target);
    if (!s) return;
    var mod = e.shiftKey || e.ctrlKey || e.metaKey;
    if (!mod && !selectMode) { if (sel.length && e.type === 'click') clearSel(true); return; }
    if (e.target.closest && e.target.closest('.btn-edit-holder, .BtnSideEfb, .efb-cmp-acts, [id^="dupElEFb-"], [id^="deleteElEFb-"]')) return;
    e.preventDefault();
    e.stopPropagation();
    if (e.stopImmediatePropagation) e.stopImmediatePropagation();
    // A tap in select mode: the touchend does the work (its preventDefault() stops the click that would follow; a
    // click that still comes right after is the same tap).
    if (e.type === 'touchend') lastTap = Date.now();
    else if (Date.now() - lastTap < 700) return;
    seedFromActive();
    if (typeof W.sideMenuEfb === 'function' && document.querySelector('#sideBoxEfb.show')) { try { W.sideMenuEfb(0); } catch (x) { /* closed */ } }
    if (typeof W.deactive_element_efb === 'function') { try { W.deactive_element_efb(); } catch (x) { /* nothing selected */ } }
    if (e.shiftKey && anchor) range(s.dataset.id); else toggle(s.dataset.id);
    paintSel(); announceCount();
  }

  function inText(t) { return !!(t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))); }
  function dialogOpen() { return !!document.querySelector('.efb-pd-back') || !!document.querySelector('.modal.show'); }
  function onKey(e) {
    if (!builderOn() || dialogOpen()) return;
    var t = e.target;
    var focused = sectionOf(t);
    var meta = e.ctrlKey || e.metaKey;
    if (e.code === 'Space' && e.shiftKey && !meta && focused && t === focused) {
      e.preventDefault(); e.stopImmediatePropagation();
      seedFromActive();
      toggle(focused.dataset.id); paintSel(); announceCount();
      return;
    }
    if (inText(t)) return;
    if (meta && !e.shiftKey && !e.altKey && e.code === 'KeyA' && (focused || sel.length)) {
      e.preventDefault(); e.stopImmediatePropagation();
      selectAllInStep(focused ? stepOfSection(focused) : stepOfSection(sections().find(function (s) { return s.dataset.id === sel[0]; }) || focused));
      return;
    }
    if (!sel.length) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); clearSel(); return; }
    if ((e.key === 'Delete' || e.key === 'Backspace') && !meta) { e.preventDefault(); e.stopImmediatePropagation(); askDelete(); return; }
    if (meta && !e.shiftKey && e.code === 'KeyD') { e.preventDefault(); e.stopImmediatePropagation(); act('dup'); }
  }

  /* ------------------------------------------------------------------ bulk actions */

  function steps() { var l = rows() || []; var n = Number(l[0] && l[0].steps) || 1; var out = []; for (var i = 1; i <= n; i++) { var r = l.find(function (x) { return x && x.type === 'step' && Number(x.step) === i; }); out.push({ n: i, name: r && r.name ? String(r.name) : '' }); } return out; }

  /** Runs a pure change on the form as one undo entry, redraws the canvas and names the change. */
  function apply(label, fn) {
    var l = rows();
    if (!l) return Promise.resolve(false);
    var run = function () {
      var res = fn(l);
      if (!res || !res.list) return Promise.resolve(false);
      valj_efb = res.list; // eslint-disable-line no-undef
      try { amount_el_efb = res.list.filter(function (r, i) { return i > 0 && r && !isOpt(r); }).length; } catch (e) { /* not the builder */ } // eslint-disable-line no-undef
      try { step_el_efb = Number(res.list[0].steps) || 1; } catch (e) { /* not the builder */ } // eslint-disable-line no-undef
      // The saved form type follows row 0, as the single delete and undo keep it (B9).
      try { if (res.list[0] && res.list[0].type) form_type_emsFormBuilder = res.list[0].type; } catch (e) { /* not the builder */ } // eslint-disable-line no-undef
      try { sessionStorage.setItem('valj_efb', JSON.stringify(res.list)); } catch (e) { /* storage blocked */ }
      if (typeof W.sideMenuEfb === 'function' && document.querySelector('#sideBoxEfb.show')) { try { W.sideMenuEfb(0); } catch (e) { /* closed */ } }
      try { activeEl_efb = 0; } catch (e) { /* not the builder */ } // eslint-disable-line no-undef
      var draw = W.efbBuilderApi && typeof W.efbBuilderApi.render === 'function' ? W.efbBuilderApi.render() : Promise.resolve(typeof editFormEfb === 'function' ? editFormEfb() : null); // eslint-disable-line no-undef
      return Promise.resolve(draw).catch(function () { return null; }).then(function () {
        if (typeof W.store_form_efb === 'function') { try { W.store_form_efb(); } catch (e) { /* autosave off */ } }
        mutate(label, res.ids || ids());
        return res;
      });
    };
    return typeof W.efbHistBatchEfb === 'function' ? W.efbHistBatchEfb(label, run) : run();
  }

  /* QA r7 B4: the form of a counted phrase for the real count n (admin-efb.js efb_n_efb(); efb_var.plural). */
  function N(k, n, one, d, k1) { return W.efb_n_efb ? dec(W.efb_n_efb(k, n, one, d, k1)) : (Number(n) === 1 ? (k1 ? T(k1, one) : one) : T(k, d)); }
  function label(k, d, n, one) { return String(N(k, n, one, d)).replace('%s', num(n)); }
  function refsText(refs) {
    if (!refs.length) return '';
    var n = refs.reduce(function (a, r) { return a + r.count; }, 0);
    return String(N('delRefsWarn', n, 'Careful: %s rule or calculation uses these fields. It stops working until you change it.', 'Careful: %s rules or calculations use these fields. They stop working until you change them.', 'delRefsWarn1')).replace('%s', num(n));
  }

  /** The warning of a delete question as markup (a number in a fixed sentence; nothing typed by a person). */
  function refsWarning(list) {
    var t = refsText(logicRefs(rows() || [], list || []));
    if (!t) return '';
    var d = document.createElement('p');
    d.className = 'efb alert alert-warning py-2 mt-2 mb-0 efb-bulk-refs';
    d.setAttribute('role', 'note');
    d.textContent = t;
    return d.outerHTML;
  }
  /** The fixed login / register fields among the picked ones (they stay), as a sentence; '' when none. */
  function keptText(list) {
    var fixed = protectedIds(rows() || []);
    var n = list.filter(function (id) { return fixed.indexOf(id) !== -1; }).length;
    return n ? label('msKeptAuth', '%s fields stay: a login or sign-up form needs them.', n, '%s field stays: a login or sign-up form needs it.') : '';
  }
  function askDelete() {
    var p = P();
    var all = ids();
    if (!p || !all.length) return;
    var fixed = protectedIds(rows() || []);
    var list = all.filter(function (id) { return fixed.indexOf(id) === -1; });
    var kept = keptText(all);
    if (!list.length) { say(kept); if (typeof W.alert_message_efb === 'function') W.alert_message_efb('', kept.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'), 5, 'info'); /* the toast is markup */ return; }
    var refs = logicRefs(rows() || [], list);
    var names = list.map(function (id) { var r = (rows() || []).find(function (x) { return x && x.id_ === id; }); return r ? (r.name || r.type) : id; });
    var body = el('div', null, [
      el('p', { class: 'efb mb-2', text: label('msDeleteQ', 'Delete %s fields? You can undo it.', list.length, 'Delete %s field? You can undo it.') }),
      el('ul', { class: 'efb efb-bulk-names' }, names.slice(0, 12).map(function (n) { return el('li', null, [el('bdi', { text: n })]); }).concat(names.length > 12 ? [el('li', { text: '…' })] : [])),
      refs.length ? el('p', { class: 'efb alert alert-warning py-2 mb-0 efb-bulk-refs', role: 'note', text: refsText(refs) }) : null,
      kept ? el('p', { class: 'efb alert alert-info py-2 mt-2 mb-0 efb-bulk-kept', role: 'note', text: kept }) : null,
    ]);
    var dlg;
    dlg = p.dialog({ id: 'efbBulkDelDlg', title: T('msDelete', 'Delete fields'), body: body, foot: [
      el('button', { type: 'button', class: 'efb btn btn-outline-secondary efb-pd-btn', 'data-pd': 'close', text: T('cancel', 'Cancel') }),
      el('button', { type: 'button', class: 'efb btn btn-danger efb-pd-btn', 'data-pd-focus': '1', id: 'efbBulkDelYes', text: T('delete', 'Delete'), onclick: function () { dlg.close(); act('del'); } }),
    ] });
  }

  function act(kind, arg) {
    var list = ids();
    if (!list.length) return Promise.resolve(false);
    var n = list.length;
    var out;
    if (kind === 'del') {
      out = apply(label('hBulkDel', 'Delete %s fields', n, 'Delete %s field'), function (l) {
        var r = removeRows(l, list);
        r.list.forEach(function () {});
        if (l.some(function (x) { return x && x.type === 'maps' && r.removed.indexOf(x.id_) !== -1; })) { var m = document.getElementById('maps'); if (m) m.draggable = true; var mb = document.getElementById('maps_b'); if (mb) mb.classList.remove('disabled'); }
        return { list: r.list, ids: r.removed };
      }).then(function () {
        var fixed = protectedIds(rows() || []);
        var gone = list.filter(function (id) { return fixed.indexOf(id) === -1; }).length;
        var kept = keptText(list);
        sel = []; paintSel(); say(label('msDeleted', '%s fields deleted.', gone, '%s field deleted.') + (kept ? ' ' + kept : ''));
      });
    } else if (kind === 'dup') {
      out = apply(label('hBulkDup', 'Duplicate %s fields', n, 'Duplicate %s field'), function (l) { return duplicateRows(l, list, nid, T('copy', 'copy')); })
        .then(function (res) { if (res && res.ids) { sel = res.ids.map(function (i) { return i + '-id'; }); paintSel(); } say(label('msDuplicated', '%s fields duplicated.', n, '%s field duplicated.')); });
    } else if (kind === 'move') {
      out = apply(String(N('hBulkMove', n, 'Move %1$s field to step %2$s', 'Move %1$s fields to step %2$s')).replace('%1$s', num(n)).replace('%2$s', num(arg)), function (l) { return { list: moveRows(l, list, arg) }; })
        .then(function () { paintSel(); say(String(N('msMoved', n, '%1$s field moved to step %2$s.', '%1$s fields moved to step %2$s.')).replace('%1$s', num(n)).replace('%2$s', num(arg))); });
    } else if (kind === 'req') {
      var on = arg ? 1 : 0;
      var skipped = 0;
      out = apply(label(on ? 'hBulkReq' : 'hBulkOpt', on ? 'Make %s fields required' : 'Make %s fields optional', n, on ? 'Make %s field required' : 'Make %s field optional'), function (l) {
        var r = setKey(l, list, 'required', on, canRequire);
        skipped = n - r.changed;
        return r;
      }).then(function () { paintSel(); say(label(on ? 'msRequired' : 'msOptional', on ? '%s fields are now required.' : '%s fields are now optional.', n - skipped, on ? '%s field is now required.' : '%s field is now optional.') + (skipped ? ' ' + label('msSkipped', '%s had nothing to fill in and were left as they were.', skipped, '%s had nothing to fill in and was left as it was.') : '')); });
    } else if (kind === 'width') {
      var w = String(arg);
      // In the Mobile view the width is the phone width (mobile_size), as the field's own control sets it (B8).
      var mob = false;
      try { mob = typeof currentViewEfb !== 'undefined' && currentViewEfb === 'mobile' && (typeof W.efbHasMobileProAccessEfb !== 'function' || W.efbHasMobileProAccessEfb()); } catch (e) { mob = false; } // eslint-disable-line no-undef
      out = apply(String(N('hBulkWidth', n, 'Set the width of %1$s field to %2$s', 'Set the width of %1$s fields to %2$s')).replace('%1$s', num(n)).replace('%2$s', w + '%'), function (l) { return setKey(l, list, mob ? 'mobile_size' : 'size', w); })
        .then(function () { paintSel(); say(String(mob ? T('msWidthMobile', 'Width on phones set to %s.') : T('msWidth', 'Width set to %s.')).replace('%s', w + '%')); });
    }
    return out || Promise.resolve(false);
  }

  var WIDTHS = ['25', '33', '50', '67', '75', '100'];
  function paintBar() {
    var bar = document.getElementById('efbBulkBar');
    if (!sel.length) { if (bar) bar.hidden = true; document.body.classList.remove('efb-ms-active'); return; }
    if (!bar) bar = mountBar();
    if (!bar) return;
    bar.hidden = false;
    document.body.classList.add('efb-ms-active');
    bar.querySelector('#efbBulkCount').textContent = label('msCount', '%s fields selected', sel.length, '%s field selected');
    var mv = bar.querySelector('#efbBulkMove');
    var st = steps();
    if (mv && mv.dataset.n !== String(st.length)) {
      while (mv.options.length > 1) mv.remove(1);
      st.forEach(function (s) { var o = document.createElement('option'); o.value = String(s.n); o.textContent = String(T('revStepN', 'Step %s')).replace('%s', num(s.n)) + (s.name ? ': ' + s.name : ''); mv.appendChild(o); });
      mv.dataset.n = String(st.length);
    }
    if (mv) mv.closest('.efb-bulk-ctl').hidden = st.length < 2;
    var fav = bar.querySelector('#efbBulkFav');
    if (fav) fav.hidden = typeof W.efbFavSaveSelectionEfb !== 'function' && typeof W.efbFavLockedEfb !== 'function';
  }
  function mountBar() {
    var host = document.querySelector('.body-dpz-efb');
    if (!host) return null;
    var mk = function (id, icon, text, cls, fn) {
      return el('button', { type: 'button', id: id, class: 'efb btn btn-sm efb-bulk-btn ' + (cls || 'btn-outline-secondary'), onclick: fn }, [el('i', { class: 'efb ' + icon, 'aria-hidden': 'true' }), el('span', { class: 'efb efb-bulk-txt', text: text })]);
    };
    var moveSel = el('select', { id: 'efbBulkMove', class: 'efb form-select form-select-sm efb-bulk-select', 'aria-label': T('msMoveTo', 'Move to step') }, [el('option', { value: '', text: T('msMoveTo', 'Move to step') })]);
    moveSel.addEventListener('change', function () { var v = moveSel.value; moveSel.value = ''; if (v) act('move', Number(v)); });
    var widthSel = el('select', { id: 'efbBulkWidth', class: 'efb form-select form-select-sm efb-bulk-select', 'aria-label': T('msWidthQ', 'Width') }, [el('option', { value: '', text: T('msWidthQ', 'Width') })].concat(WIDTHS.map(function (w) { return el('option', { value: w, text: w + '%' }); })));
    widthSel.addEventListener('change', function () { var v = widthSel.value; widthSel.value = ''; if (v) act('width', v); });
    var bar = el('div', { id: 'efbBulkBar', class: 'efb efb-bulk-bar', role: 'toolbar', 'aria-label': T('msBar', 'Actions for the selected fields'), dir: rtl() ? 'rtl' : 'ltr', hidden: true }, [
      el('strong', { id: 'efbBulkCount', class: 'efb efb-bulk-count' }),
      mk('efbBulkDup', 'bi-files', T('duplicate', 'Duplicate'), '', function () { act('dup'); }),
      el('span', { class: 'efb efb-bulk-ctl' }, [moveSel]),
      mk('efbBulkReq', 'bi-asterisk', T('msReq', 'Required'), '', function () { act('req', true); }),
      mk('efbBulkOpt', 'bi-dash-circle', T('msOpt', 'Optional'), '', function () { act('req', false); }),
      el('span', { class: 'efb efb-bulk-ctl' }, [widthSel]),
      mk('efbBulkFav', 'bi-star', T('favSave', 'Save to My fields'), '', function () {
        if (typeof W.efbFavSaveSelectionEfb === 'function') W.efbFavSaveSelectionEfb(ids());
        else if (typeof W.efbFavLockedEfb === 'function') W.efbFavLockedEfb(this);
      }),
      mk('efbBulkDel', 'bi-trash', T('delete', 'Delete'), 'btn-outline-danger', askDelete),
      el('button', { type: 'button', id: 'efbBulkClear', class: 'efb btn btn-sm btn-link efb-bulk-btn', 'aria-label': T('msClear', 'Clear the selection'), title: T('msClear', 'Clear the selection') + ' (Esc)', onclick: function () { clearSel(); } }, [el('i', { class: 'efb bi-x-lg', 'aria-hidden': 'true' })]),
    ]);
    host.appendChild(bar);
    return bar;
  }

  function mountViewBtns() {
    var vt = document.getElementById('viewToggleEfb');
    if (!vt || document.getElementById('efbCompactBtn')) return;
    var grp = el('div', { class: 'efb btn-group ms-2 efb-bulk-views', role: 'group', 'aria-label': T('builderView', 'Builder view') }, [
      el('button', { type: 'button', class: 'efb btn btn-sm btn-outline-primary efb-bulk-view', id: 'efbCompactBtn', 'aria-pressed': 'false', title: T('compactView', 'Compact view'), onclick: toggleCompact }, [el('i', { class: 'efb bi-list-ul', 'aria-hidden': 'true' }), el('span', { class: 'efb efb-bulk-txt', text: T('compactView', 'Compact view') })]),
      el('button', { type: 'button', class: 'efb btn btn-sm btn-outline-primary efb-bulk-view', id: 'efbSelectModeBtn', 'aria-pressed': 'false', title: T('selectMode', 'Select fields'), onclick: function () {
        selectMode = !selectMode;
        this.setAttribute('aria-pressed', selectMode ? 'true' : 'false');
        document.body.classList.toggle('efb-ms-mode', selectMode);
        if (!selectMode) clearSel(true);
        say(selectMode ? T('selectModeOn', 'Select mode on: tap fields to select them.') : T('selectModeOff', 'Select mode off.'));
      } }, [el('i', { class: 'efb bi-check2-square', 'aria-hidden': 'true' }), el('span', { class: 'efb efb-bulk-txt', text: T('selectMode', 'Select fields') })]),
    ]);
    vt.classList.add('flex-wrap', 'gap-1');
    vt.appendChild(grp);
    if (selectMode) { document.getElementById('efbSelectModeBtn').setAttribute('aria-pressed', 'true'); }
  }

  /* ------------------------------------------------------------------ 4: My fields (Pro: the add-on AdnFAV) */

  // The add-on defines efbFavOpenEfb() and efbFavSaveSelectionEfb(); without it the tab and the bar's star open the upgrade dialog.
  if (typeof W.efbFavLockedEfb !== 'function') {
    W.efbFavLockedEfb = function (opener) {
      if (typeof W.efb_upgrade_prompt_efb === 'function') W.efb_upgrade_prompt_efb({ feature: 'setting:favorite_fields', fallback: 'pro', origin: 'builder', opener: opener || null });
    };
  }
  function mountFavTab() {
    var cats = document.getElementById('listCatEfb');
    if (!cats || document.getElementById('efbFavTab')) return;
    var li = el('li', { class: 'efb efb-col-12 px-1 efb-fav-li' }, [
      el('button', { type: 'button', id: 'efbFavTab', class: 'efb nav-link cat fs-7 efb-fav-tab', onclick: function () {
        if (typeof W.efbFavOpenEfb === 'function') W.efbFavOpenEfb(this);
        else W.efbFavLockedEfb(this);
      } }, [el('i', { class: 'efb bi-star me-1', 'aria-hidden': 'true' }), el('span', { text: T('favTab', 'My fields') })]),
    ]);
    cats.appendChild(li);
  }

  /* ------------------------------------------------------------------ wiring */

  var obs = null, paintT = null;
  function repaint() { if (paintT) return; paintT = setTimeout(function () { paintT = null; prune(); paintSel(); paintCompact(); }, 60); }
  function onBuilt() {
    if (!builderOn()) return;
    wrapSaveMeta();
    if (note && noteFor !== null && noteFor !== curForm()) { note = ''; noteFor = null; }
    mountNoteBtn();
    mountViewBtns();
    mountFavTab();
    sel = []; anchor = null;
    paintSel(); paintCompact();
    var dz = document.getElementById('dropZoneEFB');
    if (obs) obs.disconnect();
    if (dz && typeof MutationObserver !== 'undefined') { obs = new MutationObserver(repaint); obs.observe(dz, { childList: true, subtree: false }); }
  }
  document.addEventListener('click', onPick, true);
  // A tap selects; a finger that moved (a scroll) does not.
  var touchAt = null;
  document.addEventListener('touchstart', function (e) {
    var t = e.touches && e.touches[0];
    touchAt = t ? { x: t.clientX, y: t.clientY } : null;
    // In select mode a field is not dragged: the canvas's touch-to-mouse bridge (jquery-dd-efb.js) would start a sort
    // that never gets its mouseup, because the tap ends here.
    if (selectMode && builderOn() && sectionOf(e.target) && !(e.target.closest && e.target.closest('.btn-edit-holder, .efb-cmp-acts'))) e.stopPropagation();
  }, { capture: true, passive: true });
  document.addEventListener('touchend', function (e) {
    if (!selectMode) return;
    var t = e.changedTouches && e.changedTouches[0];
    if (touchAt && t && (Math.abs(t.clientX - touchAt.x) > 10 || Math.abs(t.clientY - touchAt.y) > 10)) return;
    onPick(e);
  }, true);
  W.addEventListener('keydown', onKey, true);
  document.addEventListener('efb:canvas-rendered', repaint);
  document.addEventListener('efb:form-changed', function (e) { if (e.detail && e.detail.source !== 'bulk') repaint(); });
  // productivity-efb.js calls efbPdBuilderBuiltEfb() when the builder screen was (re)built.
  (function hook() {
    var prev = W.efbPdBuilderBuiltEfb;
    if (typeof prev === 'function' && !prev.efbBulk) {
      var f = function () { var r = prev.apply(this, arguments); try { onBuilt(); } catch (e) { /* the builder works without it */ } return r; };
      f.efbBulk = true;
      W.efbPdBuilderBuiltEfb = f;
    }
  })();
  if (builderOn()) setTimeout(onBuilt, 0);

  return Object.assign({}, pure, {
    select: function (list) { sel = (list || []).map(function (i) { return /-id$/.test(i) ? i : i + '-id'; }); paintSel(); return sel.slice(); },
    selection: function () { return ids(); }, clear: clearSel, act: act, askDelete: askDelete, toggleCompact: toggleCompact,
    compactOn: compactOn, setSelectMode: function (v) { selectMode = !!v; document.body.classList.toggle('efb-ms-mode', selectMode); var b = document.getElementById('efbSelectModeBtn'); if (b) b.setAttribute('aria-pressed', selectMode ? 'true' : 'false'); },
    openNote: openNote, onBuilt: onBuilt, steps: steps, refsWarning: refsWarning, refsText: refsText,
    /** One undo step for a change of the whole form: fn(list) returns {list, ids}; the canvas is drawn again. */
    commit: apply, nid: nid, say: say,
  });
});
