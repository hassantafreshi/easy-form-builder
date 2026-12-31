/**
 * The builder says what a visitor could not fill (form-check-efb.js, the twin of Emsfb\Form_Heal::reach_patch()), copies and
 * deletes a field with its choices, reads an emptied limit as "no limit", takes file types however they are written, and
 * keeps the text of a choice. A Multiple Select with the maximum 0 takes every choice (bootstrap-select.min-efb.js).
 *
 * Run: node tests/test-form-check-builder.js
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm'), { execFileSync } = require('child_process');
const ROOT = path.join(__dirname, '..'), JS = path.join(ROOT, 'includes', 'admin', 'assets', 'js');
let pass = 0, fail = 0;
const t = (n, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + n); } else { fail++; console.log('[FAIL] ' + n + (d === undefined ? '' : ' ' + JSON.stringify(d).slice(0, 500))); } };
const read = (f) => fs.readFileSync(path.join(JS, f), 'utf8');
global.EfbRules = require(path.join(ROOT, 'public', 'assets', 'js', 'field-rules-efb.js'));
global.EFBSmart = require(path.join(ROOT, 'public', 'assets', 'js', 'smart-tags-efb.js'));
const C = require(path.join(JS, 'form-check-efb.js'));
const { reach } = JSON.parse(execFileSync('php', [path.join(__dirname, 'test-form-heal.php'), '--steps']).toString('utf8'));

/* 1. the same findings as the page and the submit */
Object.keys(reach).forEach((k) => {
  const { rows, patch } = reach[k], codes = C.problems(rows).map((p) => p.code), f = patch[2] || {}, r0 = patch[0] || {};
  const want = [];
  if (r0.thank_you === 'msg') want.push('redirect');
  if (f.required === 0) want.push(codes.indexOf('nochoice') !== -1 ? 'nochoice' : 'closed');
  if (f.minSelect !== undefined) want.push('min');
  t('same as PHP: ' + k, JSON.stringify(codes.filter((c) => c !== 'emptychoice')) === JSON.stringify(want), { codes, patch });
});
const min = C.problems(reach['min above max'].rows)[0];
t('the minimum note names the number that counts', C.sentence(min) === 'At most 2 can be chosen here, so a higher minimum counts as 2.', C.sentence(min));
const codes = (...r) => C.problems([{}].concat(r)).map((p) => p.code).join();
t('a required map that takes no place, days the wrong way round', codes({ type: 'maps', id_: 'm', required: 1, mark: 0 }) === 'mapshow' && codes({ type: 'maps', id_: 'm', required: 1, mark: '2' }) === '' && codes({ type: 'maps', id_: 'm', mark: 0 }) === ''
  && codes({ type: 'date', id_: 'd', milen: '2027-03-01', mlen: '2027-02-01' }) === 'dates' && codes({ type: 'date', id_: 'd', milen: '1', mlen: '2027-02-01' }) === '');
t('a state or city list without a choice, unless a list above fills it', codes({ type: 'cityList', id_: 'c' }) === 'nochoice' && codes({ type: 'cityList', id_: 'c', cmp_grp: 'g' }) === '' && codes({ type: 'conturyList', id_: 'l' }, { type: 'stateProvince', id_: 's' }, { type: 'cityList', id_: 'c' }) === '');
t('an optional list without a choice, and a choice without a text, are named too', JSON.stringify(C.problems([{}, { type: 'radio', id_: 'a', required: 0, name: 'A' }, { type: 'select', id_: 'b', name: 'B' }, { type: 'option', parent: 'b', value: '' }, { type: 'option', parent: 'b', value: 'x' }]).map((p) => p.id + ':' + p.code)) === '["a:nochoice","b:emptychoice"]');
t('a disabled field with a parameter of the address is said', codes({ type: 'text', id_: 'a', disabled: 1, prefill_key: 'k' }) === 'keyoff' && codes({ type: 'text', id_: 'a', readonly: '1', prefill_key: 'k' }) === '' && C.savedNote([{}, { type: 'text', id_: 'a', disabled: '1', prefill_key: 'k' }]).includes('is not filled from the page address'));
const note = C.savedNote([{}, { type: 'radio', id_: 'a"b', name: '<img src=x onerror=alert(1)>', required: 1 }]);
t('the note of the "Saved" dialog: the field as a button, its name as text only', /data-id="a&quot;b"/.test(note) && note.indexOf('<img') === -1 && note.indexOf('&lt;img') !== -1, note);
global.efb_var = { text: { chkNoChoice: 'd&#039;abord &amp; plus', chkSaved: 'ذخیره شد' } };
t('the translated phrases are used, decoded once', C.savedNote(reach['no choices'].rows).includes('d&#39;abord &amp; plus') && C.savedNote(reach['no choices'].rows).includes('ذخیره شد') && C.sentence({ code: 'nochoice' }) === "d'abord & plus");
delete global.efb_var;
t('nothing to say: no note; a hidden required field is said at its switch, not after each save', C.savedNote(reach.open.rows) === '' && C.savedNote(reach.hidden.rows) === '');
const rule = (type, target, more) => Object.assign({ enabled: true, conditions: { items: [{ field_id: 'k' }] }, actions: [{ type, target }] }, more), priced = (rules, ...r) => C.problems([{ type: 'payment', logic_rules: rules }].concat(r)).map((p) => p.code + ':' + p.id).join();
const fee = { type: 'prcfld', id_: 'fee', name: 'Fee', hidden: 1, value: '20' }, sum = { type: 'calc', id_: 'sum', hidden: '1', calc_as_price: '1' };
t('a hidden price in a form with rules is said (it is not counted there)', priced([rule('show_field', 'other')], fee, sum) === 'hiddenprice:fee,hiddenprice:sum' && C.savedNote([{ type: 'payment', logic_rules: [rule('show_field', 'other')] }, fee]).includes('disable it instead') && !C.savedNote([{ type: 'payment', logic_rules: [rule('show_field', 'other')] }, sum]).includes('disable'));
t('... not without a rule, with a rule that is off, one that shows it, in an ordinary form, or for a calculation that is no price', [priced([], fee), priced([rule('show_field', 'x', { enabled: false })], fee), priced([rule('show_field', 'fee')], fee), priced([rule('show_field', 'x')], { ...fee, hidden: 0 }), priced([rule('show_field', 'x')], { ...sum, calc_as_price: '0', required: 1 }),
  C.problems([{ type: 'form', logic_rules: [rule('show_field', 'x')] }, fee]).length].join('|') === '|||||0');
t('odd rows do no harm', C.problems(null).length === 0 && C.problems([{ logic_rules: 'x', conditions: 1 }, null, 'a', { type: 'option' }, { type: 'radio', id_: 'z', value: {} }]).length === 1);

/* 2. the settings panel's handlers, run as they stand */
const admin = read('admin-efb.js');
const between = (from, to) => { const a = admin.indexOf(from); if (a < 0) throw new Error('not found: ' + from); return admin.slice(a, admin.indexOf(to, a)); };
const handler = (from, to, el, row) => {
  const alerts = [], box = { valj_efb: [{}, row], indx: 1, el: Object.assign({ dataset: {}, setAttribute() {} }, el), document: { getElementById: () => null, querySelector: () => null }, efb_var: { text: { newOption: 'New option' } }, efb_esc_efb: String, alert_message_efb: (...a) => alerts.push(a), c: '' };
  vm.runInNewContext(between('const efb_opt_at_efb', 'let change_el_edit_Efb') + ' (function(){ switch (0) { default: ' + between(from, to).replace(/^case[^:]*:/, '') + ' } })()', box);
  return { row: box.valj_efb[1], el: box.el, alerts };
};
const max = (v) => handler('case "selectMultiSelectMaxEl":', 'case "selectMultiSelectMinEl":', { value: v }, { id_: 'f' });
const mn = (v) => handler('case "selectMultiSelectMinEl":', 'case "qtyPlcEl":', { value: v }, { id_: 'f' });
t('an emptied or negative limit is 0 and the box shows it', ['', '-3', 'x'].every((v) => max(v).row.maxSelect === 0 && max(v).el.value === 0 && mn(v).row.minSelect === 0) && max('4').row.maxSelect === 4 && mn('2').row.minSelect === 2);
const types = (v) => handler("case'fileCustomizeTypleEl':", 'case "btnColorEl":', { value: v }, { id_: 'f', file_ctype: 'old' });
t('file types as people write them', ['jpg, .PDF , docx', '.jpg;pdf docx', '*.JPG،pdf; docx,', 'jpg pdf docx jpg'].every((v) => types(v).row.file_ctype === 'jpg, pdf, docx'), types('*.JPG،pdf; docx,').row);
t('what is no file type is still refused and changes nothing', ['jpg, p<b>', 'image/png', 'php%00', 'tar.gz'].every((v) => types(v).row.file_ctype === 'old' && types(v).alerts.length === 1));
const opt = (v, was) => handler("case 'EditOption':", "case 'ElvalueOptions':", { value: v, dataset: { id: 'o1', tag: 'multiselect' } }, { id_: 'o1', id_op: 'o1', value: was }).row.value;
t('an emptied choice gets its text back', opt('  ', 'Red') === 'Red' && opt('', '') === 'New option' && opt('Blue', 'Red') === 'Blue');

const nameBox = (v, was) => { const r = { valj_efb: [{ formName: was }], el: { value: v }, sanitize_text_efb: (x) => x, efb_var: { text: { form: 'Form' } } }; vm.runInNewContext(between('const efb_opt_at_efb', 'let change_el_edit_Efb') + ' (function(){ switch (0) { default: ' + between('case "formNameEl":', 'case "trackingCodeEl":').replace(/^case[^:]*:/, '') + ' } })()', r); return r.valj_efb[0].formName + '|' + r.el.value; };
t('an emptied form name gets the former one back', nameBox(' ', 'My form') === 'My form|My form' && nameBox('', '') === 'Form|Form' && nameBox('0', 'A') === '0|0');

/* 3. copy and delete with the choices, whatever the type */
const dup = between('function  fun_confirm_dup_emsFormBuilder(', 'colors_from_template');
t('a copy takes the choices of every type', /if\(valj_efb\.some\(x => x && x\.parent == id\)\)/.test(dup) && !/el_options/.test(dup));
const del = { valj_efb: [{}, { id_: '1', type: 'step' }, { id_: 'm', dataId: 'm-id', type: 'table_matrix' }, { id_: 'r1', parent: 'm', type: 'r_matrix' }, { id_: 'x', dataId: 'x-id', type: 'text' }], step_el_efb: 1, obj_resort_row() {}, fun_el_select_in_efb: () => false, fun_el_check_radio_in_efb: () => false };
vm.runInNewContext(between('const obj_delete_row', 'const obj_delete_the_option').replace(/const (obj_delete)/g, 'var $1') + ';obj_delete_row("m-id", false, 1);', del);
t('a deleted Matrix takes its rows along', JSON.stringify(del.valj_efb.map((r) => r.id_)) === JSON.stringify([undefined, '1', 'x']), del.valj_efb);
t('no selector with a bare "#id" (a query or a style rule): an id may begin with a digit', !/#\$\{parentId\}/.test(admin));
t('a Matrix has its Add button in the heading', /<label for="optionListefb" class="efb  ">\$\{efb_var\.text\.options\}\s*<button type="button" id="addOption" onclick="add_r_matrix_edit_pro_efb/.test(read('val-efb.js')));
t('the maximum 0 is no limit in the list itself', /const max = Number\(l\.dataset\.no\);[^\n]*\n\s*if \(!\(max > 0\) \|\| s\.length <= max\) \{/.test(read('bootstrap-select.min-efb.js')));
t('both builder pages load the checks', ['create', 'panel'].every((f) => fs.readFileSync(path.join(ROOT, 'includes', 'admin', 'class-Emsfb-' + f + '.php'), 'utf8').includes('form-check-efb.js')));
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
