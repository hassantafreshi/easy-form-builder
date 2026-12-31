/**
 * BUG-04 a (BUGS-FOUND row 120), the page: a price field with its own "disabled" (read-only) setting that a logic
 * rule computes is sent with the answers and counted in the total. Before, the Conditional Logic runtime treated
 * every disabled field as ignored: syncResultData() removed the computed row and the total showed nothing for it.
 * A field a rule hides, or disables (disable_field), is still left out. The server half:
 * php tests/test-bug04-readonly-price.php.
 *
 * Loads the real runtime with a window stub. Add-on source: EFB_LOGIC_PUBLIC_JS (a file), vendor/logic, or
 * EFB_VENDORES_DIR/logic.
 *
 * Run: node tests/test-bug04-readonly-price.js
 */
'use strict';
const fs = require('fs');
const path = require('path');

const file = [process.env.EFB_LOGIC_PUBLIC_JS || '', path.join(__dirname, '../vendor/logic/logic/assets/public/js/conditional-logic-efb.js'), (process.env.EFB_VENDORES_DIR ? process.env.EFB_VENDORES_DIR + '/logic/logic/assets/public/js/conditional-logic-efb.js' : require('path').join(__dirname, '..', 'vendor', 'logic/logic/assets/public/js/conditional-logic-efb.js'))].find(f => f && fs.existsSync(f));
if (!file) { console.log('[SKIP] the Conditional Logic add-on source was not found'); process.exit(0); }

let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d) : '')); } };

global.window = global;
global.document = { getElementById: () => null, querySelector: () => null, querySelectorAll: () => [] };
global.sendBack_emsFormBuilder_pub = [];
global.fun_total_pay_efb = () => {};

const cond = (field_id, compare, value) => ({ type: 'condition', source: 'field', field_id, compare, value: value === undefined ? '' : value });
const structure = [
  { id_: 'form', type: 'form', steps: 1, logic_rules: [
    { id: 'calc', enabled: true, priority: 1, conditions: { type: 'group', operator: 'AND', items: [cond('guests', 'is_not_empty')] },
      actions: [{ type: 'calculate', target: 'total', value: '{guests} * 5', decimals: 2 }] },
    { id: 'hide', enabled: true, priority: 2, conditions: { type: 'group', operator: 'AND', items: [cond('guests', 'gt', '10')] },
      actions: [{ type: 'hide_field', target: 'total' }] },
    { id: 'dis', enabled: true, priority: 3, conditions: { type: 'group', operator: 'AND', items: [cond('guests', 'is', '7')] },
      actions: [{ type: 'disable_field', target: 'total' }] },
  ] },
  { id_: 's1', type: 'step', step: '1', name: 'Step 1' },
  { id_: 'guests', type: 'number', name: 'Guests', step: '1', amount: 1 },
  { id_: 'total', type: 'prcfld', name: 'Total', step: '1', amount: 2, disabled: 1, required: 1 },
];
global.valj_efb_new = [{ id: 5, form_structer: structure }];

const runtime = require(file);
const setAnswer = (id, value) => {
  const rows = sendBack_emsFormBuilder_pub;
  const i = rows.findIndex(r => r.id_ === id);
  const row = { id_: id, type: structure.find(f => f.id_ === id).type, value: String(value), form_id: 5 };
  if (i === -1) rows.push(row); else rows[i] = row;
};
const totalRow = () => sendBack_emsFormBuilder_pub.find(r => r.id_ === 'total');

const r = runtime.evaluateDefinition(structure, [{ id_: 'guests', type: 'number', value: '3' }], { query: {}, user: { logged_in: false, roles: [] }, current_step: 1 });
check('evaluation: the read-only total is not ignored', r.ignored_fields.indexOf('total') === -1, r.ignored_fields);
check('evaluation: it is read-only, and stays disabled on the page', (r.read_only_fields || []).indexOf('total') !== -1 && r.disabled_fields.indexOf('total') !== -1, r);
check('evaluation: never required of the visitor', r.required_fields.indexOf('total') === -1 && r.optional_fields.indexOf('total') !== -1);

runtime.init(5);
setAnswer('guests', 3);
runtime.evaluate(5);
check('3 guests: the runtime sends total = 15 for the read-only field (it removed it before)', totalRow() && Number(totalRow().value) === 15, totalRow());
check('the page check passes without the visitor typing in the read-only field', runtime.validate(5).valid === true, runtime.validate(5));

setAnswer('guests', 11);
runtime.evaluate(5);
check('11 guests: a rule hides it, its row goes (not charged)', !totalRow(), totalRow());

setAnswer('guests', 7);
runtime.evaluate(5);
check('7 guests: disable_field (a rule) still leaves it out', !totalRow(), totalRow());

setAnswer('guests', 4);
runtime.evaluate(5);
check('4 guests: back to 20', totalRow() && Number(totalRow().value) === 20, totalRow());

/* R25 (P2 review): the visitor empties "guests", so the rule no longer writes the read-only total. Before the fix
 * the row from the earlier evaluation stayed in the answers (set_values is a diff), and core refused the submit. */
const delAnswer = (id) => { const i = sendBack_emsFormBuilder_pub.findIndex(r => r.id_ === id); if (i !== -1) sendBack_emsFormBuilder_pub.splice(i, 1); };
delAnswer('guests');
runtime.evaluate(5);
check('R25 guests emptied: the read-only total no rule writes any more leaves the answers', !totalRow(), totalRow());
setAnswer('guests', 2);
runtime.evaluate(5);
check('R25 guests 2 again: the rule writes 10', totalRow() && Number(totalRow().value) === 10, totalRow());
runtime.evaluate(5);
check('R25 a second evaluation with nothing changed keeps the written 10 (equal value, empty diff)', totalRow() && Number(totalRow().value) === 10, totalRow());

// What the owner put into a disabled field is an answer while no rule writes there, and it is back after one did.
const own = JSON.parse(JSON.stringify(structure)); own.find((f) => f.id_ === 'total').value = '20';
valj_efb_new.push({ id: 6, form_structer: own });
const row6 = (id, value) => ({ id_: id, type: own.find((f) => f.id_ === id).type, value, form_id: 6 }), total6 = () => (sendBack_emsFormBuilder_pub.filter((x) => x.id_ === 'total').map((x) => Number(x.value))).join();
sendBack_emsFormBuilder_pub.splice(0, 99, row6('total', '20'));
runtime.init(6); runtime.evaluate(6);
check("the owner's 20 in a disabled price is sent", total6() === '20', total6());
sendBack_emsFormBuilder_pub.push(row6('guests', '3')); runtime.evaluate(6);
check('... 15 while the rule writes there', total6() === '15', total6());
sendBack_emsFormBuilder_pub.splice(sendBack_emsFormBuilder_pub.findIndex((x) => x.id_ === 'guests'), 1); runtime.evaluate(6); runtime.evaluate(6);
check('... and 20 again when it no longer does', total6() === '20', total6());

console.log(`\n========================================\nRESULTS: ${pass} passed, ${fail} failed\n========================================`);
process.exit(fail ? 1 : 0);
