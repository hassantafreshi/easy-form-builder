/**
 * A paid list of several choices with the owner's default: the page's start puts the default into the answers with its price,
 * so the total the visitor reads is the amount the server asks for (the start of core-efb.js, on a small stand-in page).
 *
 * Run: node tests/test-paid-list-default.js
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const src = fs.readFileSync(path.join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
const loop = src.match(/  for \(let msEl of root\.querySelectorAll[\s\S]*?\n  }\n/)[0];
let pass = 0, fail = 0;
const t = (l, a, b) => { const ok = JSON.stringify(a) === JSON.stringify(b); ok ? pass++ : fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + l + (ok ? '' : ` ${JSON.stringify(a)}`)); };
const start = (kind, cls, select) => {
  const form = [{ type: kind }, { id_: 'l', name: 'Extras', type: cls ? 'payMultiselect' : 'multiselect' }, { id_: 'a', parent: 'l', type: 'option', value: 'Tea & cake', price: '20' }, { id_: 'b', parent: 'l', type: 'option', value: 'Bus', price: '4.5' }, { id_: 'c', parent: 'l', type: 'option', value: 'Free' }];
  const box = { dataset: { vid: 'l', select }, closest: () => ({ dataset: { formid: '9' } }), classList: { contains: (c) => c === cls } };
  const s = { rows: [], totals: [], root: { querySelectorAll: () => [box] }, efb_var: { text: { selectOption: 'Choose' } }, sessionPub_emsFormBuilder: 's', get_row_sendback_by_id_efb_v4: () => -1, get_structure_by_form_id_efb: () => form, ms_value_efb: () => 'Tea &amp; cake@efb!', fun_sendBack_emsFormBuilder: (o) => s.rows.push(o), fun_total_pay_efb: (f) => s.totals.push(f) };
  vm.runInNewContext(loop, s);
  return [s.rows.length, s.rows[0] && s.rows[0].price, s.rows[0] && s.rows[0].ids, s.totals.length];
};
t('one default choice: its price and its id, the total is counted', start('payment', 'payefb', 'a @efb!'), [1, 20, 'a', 1]);
t('two of them', start('payment', 'payefb', 'a @efb!b @efb!'), [1, 24.5, 'a,b', 1]);
t('a choice without a price', start('payment', 'payefb', 'c @efb!'), [1, 0, 'c', 0]);
t('a list that is not paid: as before', start('form', '', 'a @efb!'), [1, undefined, undefined, 0]);
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
