/**
 * AutoPilot B7 (browser): the total shown counts a price field whose value a logic rule wrote.
 *
 * The Conditional Logic runtime replaces the price field's row with {id_, type:'prcfld', value}
 * (no `price` key), and fun_total_pay_efb() summed only `price`, so "3 guests x $5" showed $0.
 * Lifts fun_total_pay_efb() from new-efb.js and runs it with stubs.
 *
 * Run: node tests/test-ap-b7-total-display.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const src = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/new-efb.js'), 'utf8');
const s = src.indexOf('function efb_isolate_sign_efb('); // the total's helper, right before fun_total_pay_efb()
const e = src.indexOf('\nfun_currency_no_convert_efb', s);
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d) : '')); } };

function total(rows) {
  const label = { innerHTML: '', classList: { contains: () => false } };
  const run = new Function('rows', 'label', `
    let valj_efb = [{ currency: 'USD', getway: 'stripe' }];
    let form_ID_emsFormBuilder = 1;
    const sendBack_emsFormBuilder_pub = rows;
    const lan_name_emsFormBuilder = 'en-US';
    const document = { getElementById: () => null, querySelectorAll: () => [label] };
    const setTimeout = (fn) => fn();
    let updateTotal_efb;
    ${src.slice(s, e)}
    fun_total_pay_efb(1);
    return label.innerHTML;`);
  return run(rows, label);
}
check('runtime row without price: 3 guests x $5 shows $15.00', total([{ id_: 'g', type: 'number', value: '3' }, { id_: 't', type: 'prcfld', value: '15.00' }]) === '$15.00', total([{ id_: 't', type: 'prcfld', value: '15.00' }]));
check('a typed price row (with price) counts once', total([{ id_: 't', type: 'prcfld', value: '12', price: '12' }]) === '$12.00');
check('options keep counting by price', total([{ id_: 'o', type: 'payRadio', value: 'Fish', price: '7' }, { id_: 't', type: 'prcfld', value: '15' }]) === '$22.00');
check('an empty computed value adds nothing', total([{ id_: 't', type: 'prcfld', value: '' }]) === '$0.00');
/* Two payment forms on one page: each total counts its own form's rows, in its own currency, in its own box. */
const two = (rows, calls) => new Function('rows', 'calls', `
    const forms = { 1: [{ currency: 'USD' }], 2: [{ currency: 'EUR' }] }, box = (n) => ({ innerHTML: '-', classList: { contains: () => false } }), boxes = { 1: [box()], 2: [box()] }, late = [];
    let valj_efb = forms[1], form_ID_emsFormBuilder = 1;
    const get_structure_by_form_id_efb = (id) => { valj_efb = forms[id]; form_ID_emsFormBuilder = id; return forms[id]; };
    const efb_row_belongs_to_form_efb = (r, id) => Number(r.form_id) === Number(id);
    const sendBack_emsFormBuilder_pub = rows, lan_name_emsFormBuilder = 'en-US';
    const document = { getElementById: (id) => id === 'body_efb_1' || id === 'body_efb_2', querySelectorAll: (q) => { const m = /body_efb_(\\d)/.exec(q); return m ? boxes[m[1]] : boxes[1].concat(boxes[2]); } };
    const setTimeout = (fn) => late.push(fn), clearTimeout = () => {};
    let updateTotal_efb;
    ${src.slice(s, e)}
    calls.forEach((id) => fun_total_pay_efb(id));
    const now = [boxes[1][0].innerHTML, boxes[2][0].innerHTML];
    boxes[1][0].innerHTML = boxes[2][0].innerHTML = '-'; late.forEach((fn) => fn());
    return JSON.stringify([now, [boxes[1][0].innerHTML, boxes[2][0].innerHTML], form_ID_emsFormBuilder]);`)(rows, calls);
const R2 = [{ id_: 'a', form_id: 1, type: 'payRadio', price: '10' }, { id_: 'b', form_id: 2, type: 'payRadio', price: '15' }];
check('two forms on one page: 10 and 15, not 25 twice, at once and in the later write', two(R2, [1, 2]) === '[["$10.00","€15.00"],["$10.00","€15.00"],2]', two(R2, [1, 2]));
check('a choice in the first form leaves the total of the second alone', two(R2, [1]) === '[["$10.00","-"],["$10.00","-"],1]', two(R2, [1]));
console.log(`\n========================================\nRESULTS: ${pass} passed, ${fail} failed\n========================================`);
process.exit(fail ? 1 : 0);
