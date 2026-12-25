/**
 * The texts an owner writes (labels, help texts, choices, yes / no texts, form names) are shown in the builder,
 * its settings panel, its dialogs and the forms list exactly as written, quotes and "<" included: they stay text,
 * never a tag, an attribute or a part of a handler. Runs the builder's own scripts in node (no browser, no site).
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const JS = path.join(__dirname, '../includes/admin/assets/js/');
let ok = 0, bad = 0;
const check = (n, c, more) => { if (c) { ok++; console.log('  [PASS] ' + n); } else { bad++; console.log('  [FAIL] ' + n + (more ? ' :: ' + more : '')); } };

// ---- the scripts, with a stand-in for the page that answers everything with "nothing there"
const nothing = () => new Proxy(function () {}, { get: (t, k) => (k === Symbol.toPrimitive ? () => '' : k === Symbol.iterator ? function* () {} : k === 'length' ? 0 : k === 'forEach' ? () => {} : nothing()), set: () => true, apply: () => nothing(), construct: () => nothing() });
const text = new Proxy({}, { get: (t, k) => (k === 'delete' ? 'Delete' : k === 'ausdup_' ? 'Duplicate %s?' : String(k)) });
const ctx = { console: { log() {}, warn() {}, error() {}, info() {}, table() {} }, setTimeout: () => 0, setInterval: () => 0, clearTimeout() {}, clearInterval() {}, URL, URLSearchParams, Intl, navigator: { userAgent: '' }, location: { search: '', href: 'http://x.test/', origin: 'http://x.test' },
  sessionStorage: { getItem: () => null, setItem() {}, removeItem() {} }, localStorage: { getItem: () => null, setItem() {}, removeItem() {} }, jQuery: nothing(), $: nothing(), MutationObserver: function () { return { observe() {}, disconnect() {} }; },
  document: { readyState: 'loading', addEventListener() {}, removeEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], getElementsByClassName: () => [], createElement: () => nothing(), body: nothing(), head: nothing(), documentElement: nothing() },
  efb_var: { text, images: { head: 'http://x.test/h.png' }, rtl: 0, language: 'en', wp_lan: 'en_US', addons: {}, setting: {}, pro: 1 }, addEventListener() {}, removeEventListener() {} };
ctx.window = ctx; ctx.self = ctx; ctx.globalThis = ctx; ctx.ajax_object_efm = { messages_state: [], response_state: [], ajax_value: [] };
vm.createContext(ctx);
for (const f of ['new-efb.js', 'pro_els-efb.js', 'val-efb.js', 'admin-efb.js', 'list_form-efb.js']) {
  try { vm.runInContext(fs.readFileSync(JS + f, 'utf8').replace('const show_modal_efb =', 'var show_modal_efb ='), ctx, { filename: f }); } catch (e) { check(f + ' loads', false, e.message); }
}
const run = (code) => { try { return vm.runInContext(code, ctx); } catch (e) { return 'ERROR ' + e.message; } };

// ---- a small reader of the markup: every tag's name and attributes, entities decoded once, as a page does
const dec = (s) => s.replace(/&(#\d+|#x[\da-f]+|quot|lt|gt|amp|apos);/gi, (m, k) => (k[0] === '#' ? String.fromCharCode(/x/i.test(k[1]) ? parseInt(k.slice(2), 16) : +k.slice(1)) : { quot: '"', lt: '<', gt: '>', amp: '&', apos: "'" }[k.toLowerCase()]));
function tags(html) {
  const out = []; const re = /<([a-z][\w-]*)((?:\s+|[^\s"'>=]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s"'>]+))?|["'=])*)\s*>/gi; let m;
  while ((m = re.exec(html))) { const a = {}; const r = /([^\s"'>=/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s"'>]+)))?/g; let n; while ((n = r.exec(m[2]))) a[n[1].toLowerCase()] = dec(n[2] !== undefined ? n[2] : n[3] !== undefined ? n[3] : n[4] || ''); out.push({ name: m[1].toLowerCase(), a }); }
  return out;
}
const T = 'Size "XL" & it\'s <x-bad> x-bad=1';
const clean = (html) => !tags(html).some((t) => t.name === 'x-bad' || 'x-bad' in t.a || Object.keys(t.a).some((k) => /^on/.test(k) && /x-bad|XL/.test(t.a[k])));
const has = (html, attr, v) => tags(html).some((t) => t.a[attr] === v);
const shown = (html, v) => dec(html.replace(/<[^>]*>/g, '')).includes(v);
ctx.T = T;
const row = { id_: 'f1', dataId: 'f1-id', type: 'yesNo', name: T, message: T, button_1_text: T, button_2_text: 'No', placeholder: T, value: '', classes: '', el_text_color: 'a', el_height: 'b', button_color: 'c', corner: 'd', required: 0, step: 1, amount: 2, pholder_chl_value: T, message_align: 'x', label_text_size: 'x' };
const R0 = () => ({ type: 'form', formName: T, steps: 1, thank_you_message: {} });
const opt = { id_: 'o1', id_op: 'o1', parent: 'f1', type: 'option', value: T, sub_value: T, src: 'https://ok.example/a.png', price: '1' };
ctx.R = [{ type: 'form', formName: T, steps: 1, thank_you_message: {}, currency: 'USD' }, { type: 'step', id_: '1', step: 1, name: 'S' }, row, opt];
run('valj_efb = R; form_type_emsFormBuilder = "form"');

console.log('== Fields');
let h = run('yesNi_el_pro_efb(false, ["", "", "", ""], "f1", 2)');
check('yes / no: the text stays text', clean(h), String(h).slice(0, 160));
check('yes / no: it is shown and sent as written', has(h, 'data-value', T) && has(h, 'value', T) && shown(h, T));
check('yes / no: the click still answers with that text', tags(h).some((t) => /yesNoGetEFB\(this\.dataset\.value/.test(t.a.onclick || '')));
h = run('fun_imgRadio_efb("o1", R[3].src, R[3])');
check('a picture choice: title and description stay text', clean(h) && shown(h, T) && has(h, 'src', 'https://ok.example/a.png'), String(h).slice(0, 160));
for (const [t, n] of [['select', 'a list'], ['radio', 'a choice'], ['chlRadio', 'a choice with a box']]) {
  h = run('add_new_option_view_select("o1", T, "o1", "' + t + '", "f1")');
  check(n + ' in the form: the choice stays text', clean(h) && has(h, 'value', T) && shown(h, T), String(h).slice(0, 160));
}
h = run('addNewElement("text", "f1", true, true)');
check('a field: label, help and placeholder stay text', clean(h) && shown(h, T) && has(h, 'placeholder', T), String(h).slice(0, 200));

ctx.F = [R0(), { type: 'step', id_: '1', step: 1, name: 'S' }, { id_: 'f2', type: 'dadfile', name: 'File', file: 'customize', value: 'customize', file_ctype: 'pdf, jpg" x-bad="1', icon: 'bi-x', icon_color: 'a', button_color: 'b', required: 0 }];
run('valj_efb = F'); h = run('ui_dadfile_efb(2, true)');
check('a drag and drop field: the file types stay text', clean(h) && has(h, 'accept', 'pdf, jpg" x-bad="1'), String(h).slice(0, 200));
run('F[2].file_ctype = "pdf, jpg"'); h = run('ui_dadfile_efb(2, true)');
check('a drag and drop field: ordinary file types are as before', has(h, 'accept', 'pdf, jpg') && shown(h, 'pdf, jpg'), String(h).slice(0, 200));
run('valj_efb = R');

console.log('== Settings and dialogs');
h = run('add_option_edit_admin_efb("1", "f1", "radio", "o1", "radio", "o1", T, "c", true, "", "payment", "o1", "")');
check('the settings of a choice', clean(h) && has(h, 'value', T), String(h).slice(0, 160));
ctx.B = 'o1\'"x-bad=1';
h = run('add_option_edit_admin_efb("1", "f1", "radio", B, "radio", B, "V", "c", true, "", "payment", B, "")');
check('a choice whose id holds a quote can still be edited and deleted', clean(h) && has(h, 'data-id', ctx.B) && tags(h).some((t) => /^delete_option_efb\(this\.dataset\.id\)$/.test(t.a.onclick || '')), String(h).slice(0, 160));
h = run('textEls("f1", "On", "text", T, "on", "f1-id")');
check('the texts of a switch', clean(h) && has(h, 'value', T));
run('var M = []; show_modal_efb = (b) => { M.push(b); return false; }; state_modal_show_efb = () => {}; window.scrollTo = () => {};');
for (const [n, c] of [['duplicate a form', 'emsFormBuilder_duplicate(5, "form", T)'], ['delete a form', 'emsFormBuilder_delete(5, "form", T)'], ['duplicate a field', 'show_duplicate_fun("f1", T)'], ['delete a field', 'show_delete_window_efb("f1-id", 2)']]) {
  run('M.length = 0'); const e = run(c); h = String(run('M[0] || ""'));
  check('the question "' + n + '" names it as written', h !== '' && clean(h) && shown(h, T), h.slice(-300) || String(e));
}
run('M.length = 0; emsFormBuilder_delete(0, "message", [{ checked: true, track: "AB12" }, { checked: true, track: "CD34" }])');
h = String(run('M[0] || ""'));
check('the question for several entries still lists them on lines of their own', shown(h, 'AB12') && /<\/?br/.test(h) && !/&lt;\/?br/.test(h), h.slice(-300));

console.log('== The helper');
check('entities already in a stored text are not encoded twice', run('efb_esc_efb("A &amp; B &#39;c&#39; & D")') === 'A &amp; B &#39;c&#39; &amp; D');
check('simple emphasis in a help text is kept where it was allowed', run('efb_esc_efb("<b>x</b> <i onclick=1>", 1)') === '<b>x</b> &#60;i onclick=1&#62;');
check('empty values stay empty', run('efb_esc_efb(null) + efb_esc_efb(undefined) + efb_esc_efb("")') === '' && run('efb_esc_efb(0)') === '0');

console.log('== Forms list');
const list = fs.readFileSync(JS + 'list_form-efb.js', 'utf8');
const names = list.match(/data-formname="\$\{[^"]*\}"/g) || [];
check('the forms list writes a form name through the helper', names.length === 2 && names.every((s) => s.includes('efb_esc_efb(')), names.join(' '));

console.log('== Handlers');
for (const f of ['admin-efb.js', 'val-efb.js', 'pro_els-efb.js', 'new-efb.js', 'list_form-efb.js']) {
  // (the add-ons page's buttons carry the plugin's own add-on codes, not a written text)
  const hit = (fs.readFileSync(JS + f, 'utf8').match(/\son\w+="[^"\n]*'\$\{[^}]*\.(?:name|value|message|button_\d_text|form_name|id_op)\}/gi) || []).filter((x) => !/AddOns/i.test(x));
  check(f + ': no written text inside a handler', hit.length === 0, hit.join(' | ').slice(0, 200));
}
console.log(`\n${ok} passed, ${bad} failed`);
process.exit(bad ? 1 : 0);
