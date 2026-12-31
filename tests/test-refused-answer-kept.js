/**
 * The server refuses a form at one field. The page forgot that field's answer while its stars, its drawing or its list still
 * showed it: "Previous", "Send" then asked for what was there, or left it out. What the page shows it keeps; only a box
 * that is emptied with the refusal has no answer any more.
 *
 *   node tests/test-refused-answer-kept.js
 */
'use strict';
const fs = require('fs'), vm = require('vm'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
let pass = 0, fail = 0;
const t = (label, ok, detail) => { ok ? pass++ : fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || detail === undefined ? '' : '\n       ' + JSON.stringify(detail))); };
const fn = (name) => { const a = src.search(new RegExp('^(async )?function ' + name + '\\(', 'm')); return a < 0 ? '' : src.slice(a, src.indexOf('\n}', a) + 2); };
const line = src.split('\n').find((l) => /^    if \(!.*remove_sendback_rows_by_field_id_efb\(res\.data\.field_id, form_id\);/.test(l));
const w = { console, localStorage: { setItem() {} }, efb_sendback_for_storage_efb: () => '[]', window: { EFBCalendar: { get: (id) => (id === 'dt' ? {} : null) } } };
w.EFBCalendar = w.window.EFBCalendar;
vm.createContext(w);
vm.runInContext(`let sendBack_emsFormBuilder_pub = [], valj_efb_new = [];
const boxes = {}; const efb_get_by_id_in_form_efb = (fid, id) => boxes[fid + '|' + id] || null;
${fn('efb_rows_efb')}\n${fn('efb_refused_shown_efb')}\n${fn('remove_sendback_rows_by_field_id_efb')}
function refuse(type, code, o = {}) {
  const id = o.id || 'x1', of = o.of || id;
  for (const k in boxes) delete boxes[k];
  boxes['7|' + id + (o.box || '_')] = o.none ? null : { disabled: !!o.disabled };
  valj_efb_new = [{ id: 7, form_structer: [{ type: 'form' }, { id_: of, type }] }];
  sendBack_emsFormBuilder_pub = [{ id_: id, id_ob: 'a', form_id: 7 }, { id_: id, id_ob: 'b', form_id: 7 }, { id_: id, form_id: 8 }, { id_: 'other', form_id: 7 }];
  const res = { data: { field_id: id, code } }, form_id = 7;
${line}
  if (sendBack_emsFormBuilder_pub.filter((r) => r.form_id === 8 || r.id_ === 'other').length !== 2) return 'another answer went too';
  return sendBack_emsFormBuilder_pub.length - 2;
}`, w);
const refuse = (...a) => { w.a = a; return vm.runInContext('refuse(...a)', w); };
t('a Matrix with an open row keeps the rows that are answered', refuse('table_matrix', undefined, { box: '_options' }) === 2);
const shown = ['rating', 'pointr5', 'pointr10', 'switch', 'esign', 'maps', 'range', 'color', 'blanks', 'multiselect', 'ranking', 'text', 'radio', 'terms'];
t('so does every field that still shows its answer', shown.every((y) => refuse(y) === 2), shown.filter((y) => refuse(y) !== 2));
t('yes / no, whose box has another name', refuse('yesNo', undefined, { box: '_yn' }) === 2);
t('a field rule or a code to verify: the answer stays', refuse('text', 'efb_field_unique') === 2 && refuse('email', 'efb_verify_required') === 2);
t('a field of a repeater row', refuse('rating', undefined, { id: 'x1_r2', of: 'x1' }) === 2);
t('ticks and lists that are cleared with the refusal have no answer', refuse('radio', 'efb_choice_full', { box: '_options' }) === 0 && refuse('select', 'efb_choice_invalid', { box: '_options' }) === 0);
t('a ranking and a multiselect are not cleared', refuse('ranking', 'efb_choice_ranking', { box: '_options' }) === 2 && refuse('multiselect', 'efb_choice_max', { box: '_options' }) === 2);
t('a calendar is emptied; a plain date box is not', refuse('advdate', 'efb_date_full', { id: 'dt' }) === 0 && refuse('date', 'efb_date_min') === 2);
t('a file the server does not take is not sent again; a list with one too many stays', refuse('file', 'efb_file_not_attached') === 0 && refuse('file') === 0 && refuse('dadfile', 'efb_file_max_files') === 2);
t('what a visitor cannot change does not hold him up: a hidden value, a field that is not here or is switched off', refuse('hiddenField') === 0 && refuse('text', undefined, { none: true }) === 0 && refuse('text', undefined, { disabled: true }) === 0 && refuse('text', undefined, { id: 'gone', of: 'x1' }) === 0);
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
