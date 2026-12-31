#!/usr/bin/env node
/**
 * The rules of a form run after every stored answer (efb_logic_after_store_efb() of core-efb.js): a switch, stars, a scale, a
 * multiple select, a signature and a calculation change no box, so the change handler never saw them and a rule that reads
 * one waited for the visitor's next answer. A calculation that a rule feeds and reads does not go round for ever.
 *
 * Run: node tests/test-logic-after-store.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const read = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const src = read('public/assets/js/core-efb.js');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); if (ok) passed++; else failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n  got:  ' + JSON.stringify(got) + '\n  want: ' + JSON.stringify(want))); };
const i = src.indexOf('\nfunction efb_logic_after_store_efb('), code = i < 0 ? 'function efb_logic_after_store_efb() {}' : src.slice(i, src.indexOf('\n}', i) + 2);
const make = (runtime, form) => new Function('window', 'get_structure_by_form_id_efb', code + '\nreturn efb_logic_after_store_efb;')({ EFBConditionalLogic: runtime }, () => form);
const runs = []; const L = { hasActiveRules: (rows) => !!rows[0].logic_rules, evaluateDebounced: (id, ms) => runs.push([id, ms > 0]) };
let f = make(L, [{ logic_rules: [{}] }]);
f(7, 'switch');
t('an answer of a form with rules: they run', runs.splice(0), [[7, true]]);
make(L, [{}])(7, 'switch'); make(undefined, [{ logic_rules: [{}] }])(7, 'switch'); make({ evaluate() {} }, [{ logic_rules: [{}] }])(7, 'switch');
t('no rules, no add-on or an older one: nothing', runs.splice(0), []);
for (let n = 0; n < 50; n++) f(7, 'calc');
t('a calculation that feeds itself through a rule stops', runs.splice(0).length, 10);
f(8, 'calc'); f(7, 'number'); f(7, 'calc');
t('another form, or the next answer: the rules run again', runs.splice(0), [[8, true], [7, true], [7, true]]);
t('called where an answer is stored, also by the multiple select and an emptied signature', [
  /async function fun_sendBack_emsFormBuilder\([\s\S]*?efb_logic_after_store_efb\([\s\S]*?\n}/.test(src),
  read('includes/admin/assets/js/bootstrap-select.min-efb.js').includes('efb_logic_after_store_efb('), read('includes/admin/assets/js/pro_els-efb.js').includes('efb_logic_after_store_efb(')], [true, true, true]);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
