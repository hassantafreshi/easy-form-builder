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
const clean = (html) => !tags(html).some((t) => t.name === 'x-bad' || Object.keys(t.a).some((k) => k.includes('x-bad') || /^on/.test(k) && /x-bad|XL/.test(t.a[k])));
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
check('a drag and drop field: the file types stay text', clean(h) && has(h, 'accept', '.pdf,.jpgxbad1'), String(h).slice(0, 200));
run('F[2].file_ctype = "pdf, jpg"'); h = run('ui_dadfile_efb(2, true)');
// the preview has no visitor's form list: the drop area must work with the builder's own
{ const on = {}, h6 = {}; const el = () => ({ classList: { add() {}, remove() {} }, hasAttribute: () => true, setAttribute() {}, addEventListener: (k, f) => { on[k] = f; }, querySelector: (q) => (q === 'h6' ? h6 : el()) });
  ctx.TXT = ctx.efb_var.text; const was = ctx.document.getElementById; ctx.document.getElementById = el; const r = run('valj_efb = F; efb_var.text = Object.assign({}, { dragAndDropA: "Drop", customize: "file" }); create_dadfile_efb("f2", 2, 0)'); if (on.dragleave) on.dragleave();
  check('the preview\'s drop area answers a dragged file', !/^ERROR/.test(String(r)) && h6.textContent === 'Drop file', r + ' ' + h6.textContent); ctx.document.getElementById = was; run('efb_var.text = TXT'); }
check('a drag and drop field: ordinary file types are as before', has(h, 'accept', '.pdf,.jpg') && shown(h, 'pdf, jpg'), String(h).slice(0, 200));
run('valj_efb = R');

console.log('== Settings and dialogs');
h = run('add_option_edit_admin_efb("1", "f1", "radio", "o1", "radio", "o1", T, "c", true, "", "payment", "o1", "")');
check('the settings of a choice', clean(h) && has(h, 'value', T), String(h).slice(0, 160));
ctx.B = 'o1\'"x-bad=1';
h = run('add_option_edit_admin_efb("1", "f1", "radio", B, "radio", B, "V", "c", true, "", "payment", B, "")');
check('a choice whose id holds a quote can still be edited and deleted', clean(h) && has(h, 'data-id', ctx.B) && tags(h).some((t) => /^delete_option_efb\(this\.dataset\.id, this\.dataset\.parent\)$/.test(t.a.onclick || '')), String(h).slice(0, 160));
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

console.log('== The settings panels, every key a form may hold');
// the page's few elements the panels need; what is written into the panel is kept
const box = () => { const e = { dataset: { id: '', tag: '' }, id: '', html: '', childNodes: [], children: [], classList: { contains: () => false, add() {}, remove() {}, toggle() {} }, style: {}, setAttribute() {}, getAttribute: () => '', addEventListener() {}, querySelectorAll: () => [], querySelector: () => null }; Object.defineProperty(e, 'innerHTML', { get: () => e.html, set: (v) => { e.html = v; } }); return e; };
const side = box(), any = box();
const get0 = ctx.document.getElementById;
ctx.document.getElementById = (id) => (id === 'sideMenuConEfb' ? side : any);
// (the design keys are plain names when a form is read, see tests/test-form-row-attributes.php; "x" + the text for the rest)
const plain = /(?:color|align|size|height|style|icon|position|corner)$|^(?:type|id_|dataId|parent|step|steps|amount|currency|loading_type|classes)$/;
const spoil = (r) => { for (const k of Object.keys(r)) if (!plain.test(k)) { if (typeof r[k] === 'string') r[k] = T; else if (k === 'thank_you_message') for (const q of Object.keys(r[k])) if (q !== 'icon') r[k][q] = T; } return r; };
run('var ROW0 = efb_new_form_row0_efb(); sideMenuEfb = () => {}; var bootstrap_icons = ["bi-x"]');
const form0 = () => spoil(Object.assign(JSON.parse(JSON.stringify(ctx.ROW0)), { type: 'form', formName: 'F', email: 'a', email_to: 'a', thank_you: 'msg', rePage: 'x', prv_days: '3', prv_ip: '', prv_id_field: 'x', loadingType: 'dots', loading_type: 'dots', loading_color: '#abb8c3', noti_type: 'x', email_sub: 'x' }));
const base = { step: 1, amount: 3, required: 1, name: 'N', message: 'M', placeholder: 'P', value: '', classes: '', customRequiredMsg: 'C', elementId: 'text', cmp_grp: 'g', cmp_kind: 'name', mlen: '5', milen: '1', price: '1', href: 'https://x.test/', country: 'x', statePov: 'x', on: 'On', off: 'Off', button_1_text: 'Y', button_2_text: 'N', button_single_text: 'G', pholder_chl_value: 'x', file: 'allformat', file_ctype: 'pdf', max_fsize: '8', rec_facing: 'user', record_quality: 'low', max_duration: '10', minSelect: '0', maxSelect: '2', mask_custom: 'x', mask_preset: 'custom', num_prefix: '', num_suffix: '', el_height: 'h', el_text_size: 'fs-6', label_text_size: 'fs-6', message_text_size: 'fs-7', label_position: 'beside', label_align: 'x', message_align: 'y', label_text_color: 'text-dark', message_text_color: 'text-dark', el_text_color: 'text-dark', el_border_color: 'border-d', button_color: 'btn-primary', icon_color: 'text-dark', icon: 'bi-x', corner: 'efb-square', size: '100', op_style: '1' };
const panel = (rows, id, tag) => { ctx.P = rows; side.html = ''; ctx.document.querySelector = (q) => (/^\[data-id=/.test(q) ? Object.assign(box(), { id: rows[2] ? rows[2].id_ : '', dataset: { id, tag } }) : null); let e, m; for (let i = 0; i < 20; i++) { e = run('valj_efb = P; show_setting_window_efb("' + id + '")'); if (!(m = /^ERROR (\w+) is not defined/.exec(e))) break; ctx[m[1]] = () => ''; } /* (helpers of other files) */ return side.html.length > 2000 ? side.html : 'EMPTY ' + e; };
const step1 = { type: 'step', id_: '1', step: 1, name: 'S' };
h = panel([form0(), step1], 'formSet', 'formSet');
check('the form settings', !/^EMPTY/.test(h) && clean(h), h.slice(0, 200));
for (const t of ['text', 'email', 'textarea', 'number', 'range', 'switch', 'date', 'dadfile', 'esign', 'yesNo', 'radio', 'select', 'multiselect', 'heading', 'link', 'maps', 'rating', 'mobile', 'stateProvince', 'table_matrix']) {
  h = panel([form0(), step1, Object.assign(spoil(Object.assign({}, base)), { type: t, id_: 'f1', dataId: 'f1-id' }), Object.assign({}, opt, { type: t === 'table_matrix' ? 'r_matrix' : 'option' })], 'f1-id', t);
  check('the settings of a field: ' + t, !/^EMPTY/.test(h) && clean(h), h.slice(0, 200));
  if (t === 'text') check('the text for an empty required field is shown whole', tags(h).some((x) => x.a.id === 'customRequiredMsgEl' && x.a.value === T));
}
const ff = form0(); ff.thank_you = 'rdrct';
check('the page after sending is still the chosen one', tags(panel([ff, step1], 'formSet', 'formSet')).some((x) => x.name === 'option' && x.a.value === 'rdrct' && 'selected' in x.a));

console.log('== The form in the builder');
ctx.document.querySelector = () => null;
for (const [v, n] of [[T, 'a kind of field is a plain name'], ['email', 'an ordinary kind is as before']]) {
  ctx.P = [Object.assign(JSON.parse(JSON.stringify(ctx.ROW0)), { type: 'form' }), Object.assign({ classes: '', icon: 'x', icon_color: 'x' }, step1), Object.assign({}, base, { type: 'text', id_: 'f1', dataId: 'f1-id', elementId: v })];
  h = run('valj_efb = P; addNewElement(P[2].elementId, "f1", true, false)');
  check(n, clean(h) && tags(h).some((x) => x.a['data-id'] === 'f1-id' && (v === T || (x.a['data-tag'] === v && x.a.class.split(/\s+/).includes(v)))), String(h).slice(0, 200));
}
ctx.document.getElementById = get0;
run('valj_efb = R');

console.log('== Lists, sections and hidden fields');
for (const f of ['layout-builder-efb.js', 'choices-builder-efb.js', 'smart-tags-builder-efb.js']) { try { vm.runInContext(fs.readFileSync(JS + f, 'utf8'), ctx, { filename: f }); } catch (e) { check(f + ' loads', false, e.message); } }
const S = 'Size &lt;5 & B'; // as the server stores "Size <5 & B"
for (const [n, c] of [['a ranking', 'efbRankingEl(P[2], {})'], ['a hidden field', 'efbHiddenCanvas(P[2])'], ['a section', 'efbLayoutSectionMarkup(P[2], 0, true)'], ['a PDF', 'efbLayoutPdfMarkup(P[2], 0, true)']]) {
  ctx.P = [ctx.ROW0, step1, { id_: 'f1', type: 'x', name: S, message: S, value: '' }, { id_: 'o1', id_op: 'o1', type: 'option', parent: 'f1', value: S }];
  h = run('valj_efb = P; ' + c); check(n + ': a stored "<" reads "<"', shown(h, 'Size <5 & B') && !shown(h, '&lt;'), String(h).slice(0, 200));
  ctx.P[2].name = ctx.P[2].message = ctx.P[3].value = T; h = run('valj_efb = P; ' + c); check(n + ': the text stays text', clean(h) && shown(h, T), String(h).slice(0, 200));
}
const inForm = { innerHTML: '', value: '', dataset: { op: 'o1', id: 'o1' } }; ctx.CSS = { escape: (v) => v };
ctx.document.querySelector = () => null;
ctx.document.getElementById = (i) => (i === 'f1_options' ? { options: [inForm] } : any); ctx.setTimeout = (f) => { f(); return 0; };
ctx.P = [ctx.ROW0, step1, { id_: 'f1', dataId: 'f1-id', type: 'select' }, { id_: 'o1', id_op: 'o1', type: 'option', parent: 'f1', value: 'One' }];
ctx.IN = Object.assign(box(), { id: 'EditOption', value: "Uno & it's", dataset: { id: 'o1', tag: 'select', parent: 'f1' }, hasAttribute: () => true });
h = run('valj_efb = P; change_el_edit_Efb(IN)');
check('a changed choice of a list shows in the form at once', inForm.value === "Uno & it's" && dec(inForm.innerHTML) === "Uno & it's" && ctx.P[3].value === "Uno & it's", inForm.innerHTML + ' ' + h);
ctx.setTimeout = () => 0; ctx.document.querySelector = () => null; ctx.document.getElementById = get0;
run('valj_efb = R');

console.log('== The helper');
check('entities already in a stored text are not encoded twice', run('efb_esc_efb("A &amp; B &#39;c&#39; & D")') === 'A &amp; B &#39;c&#39; &amp; D');
check('simple emphasis in a help text is kept where it was allowed', run('efb_esc_efb("<b>x</b> <i onclick=1>", 1)') === '<b>x</b> &#60;i onclick=1&#62;');
check('empty values stay empty', run('efb_esc_efb(null) + efb_esc_efb(undefined) + efb_esc_efb("")') === '' && run('efb_esc_efb(0)') === '0');

console.log('== Forms list');
const list = fs.readFileSync(JS + 'list_form-efb.js', 'utf8');
const names = list.match(/data-formname="\$\{[^"]*\}"/g) || [];
check('the forms list writes a form name through the helper', names.length === 2 && names.every((s) => s.includes('efb_esc_efb(')), names.join(' '));

console.log('== Handlers');
for (const f of ['admin-efb.js', 'val-efb.js', 'pro_els-efb.js', 'new-efb.js', 'list_form-efb.js', 'name-address-builder-efb.js']) {
  // (the add-ons page's buttons carry the plugin's own add-on codes, not a written text)
  const hit = (fs.readFileSync(JS + f, 'utf8').match(/\son\w+="[^"\n]*'\$\{[^}]*\.(?:name|value|message|button_\d_text|form_name|id_op|cmp_grp|customRequiredMsg)\)?\}/gi) || []).filter((x) => !/AddOns/i.test(x));
  check(f + ': no written text inside a handler', hit.length === 0, hit.join(' | ').slice(0, 200));
}
console.log(`\n${ok} passed, ${bad} failed`);
process.exit(bad ? 1 : 0);
