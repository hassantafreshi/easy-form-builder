/**
 * Two forms on one page: the forms' data printed once more (a theme draws the second form after the footer scripts) is
 * read again, and the field rows in use always belong to the form in use.
 *
 *   node tests/test-two-forms-data.js
 */
'use strict';
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
let pass = 0, fail = 0;
const t = (label, ok, detail) => { ok ? pass++ : fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || detail === undefined ? '' : '\n       ' + JSON.stringify(detail))); };
const cut = (from, to) => { const a = src.indexOf(from), b = src.indexOf(to, a); if (a < 0 || b < 0) throw new Error('not found: ' + from); return src.slice(a, b); };

const w = { console };
vm.createContext(w);
vm.runInContext(`let valj_efb = [], valj_efb_new = [], form_ID_emsFormBuilder = 0, g_timeout_efb = 100; const calPLenEfb = () => 1; const efbParseJson = (s) => JSON.parse(s);
${cut('function efb_hydrate_forms_efb()', '/* Resolves true once the data is there')}
${cut('get_structure_by_form_id_efb=(form_id)=>{', 'infer_form_id_by_field_efb=')}`, w);
const form = (id, names) => ({ id, form_structer: JSON.stringify([{ type: 'form', steps: 1 }, ...names.map((n) => ({ id_: n, type: 'text', name: n }))]) });
const data = (...forms) => ({ ajax_value: '@vf', ajax_value_forms: forms, text: {} });
const run = (js) => vm.runInContext(js, w);

t('no data yet: it says so', run('efb_hydrate_forms_efb()') === false);
w.ajax_object_efm = data(form(1, ['a']));
t('the data of one form is read', run('efb_hydrate_forms_efb()') === true && run('valj_efb_new.length') === 1);
t('... its first list is the text of the last form, never the placeholder', run('JSON.parse(ajax_object_efm.ajax_value)[1].id_') === 'a');
const first = run('valj_efb_new[0]');
t('read twice, the same rows stay', run('efb_hydrate_forms_efb()') === true && run('valj_efb_new[0]') === first);

w.ajax_object_efm = data(form(1, ['a']), form(2, ['b', 'c']));
run('efb_hydrate_forms_efb()');
t('the data printed again with a second form: both forms are there', run('valj_efb_new.map((f) => f.id + ":" + f.form_structer.length).join()') === '1:2,2:3', run('valj_efb_new.map((f) => f.id + ":" + f.form_structer.length).join()'));
let last = null; try { last = run('JSON.parse(ajax_object_efm.ajax_value)[1].id_'); } catch (e) { last = e.message; }
t('... and the last form\'s text again instead of the placeholder', last === 'b', last);
let rows = null; try { rows = run('get_structure_by_form_id_efb(2).length'); } catch (e) { rows = e.message; }
t('... the second form\'s rows are found', rows === 3, rows);
run('get_structure_by_form_id_efb(1)');
t('the rows in use belong to the form in use', run('form_ID_emsFormBuilder') === 1 && run('valj_efb.map((r) => r.id_).join()') === ',a', run('valj_efb.map((r) => r.id_).join()'));
try { run('get_structure_by_form_id_efb(2)'); } catch (e) { /* counted below */ }
t('... and change with it', run('valj_efb.map((r) => r.id_).join()') === ',b,c', run('valj_efb.map((r) => r.id_).join()'));

run('valj_efb_new = [{ id: 9, form_structer: [{ type: "form" }] }]');
w.ajax_object_efm = data(form(3, ['d']));
run('efb_hydrate_forms_efb()');
t('a list another script set (the builder\'s preview) is left alone', run('valj_efb_new[0].id') === 9);
run('valj_efb = "mine"; get_structure_by_form_id_efb(9)');
t('one form: the list in use is not touched', run('valj_efb') === 'mine');
run('valj_efb = []; get_structure_by_form_id_efb(9)');
t('... unless it is still empty (an answer that comes before the form is set up)', run('valj_efb.length') === 1);
const answer = cut('async function response_fill_form_efb(', 'funTnxEfb(res.data.track');
t('the confirmation takes its texts from the form that was answered', /get_structure_by_form_id_efb\(form_id\)/.test(answer));

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
