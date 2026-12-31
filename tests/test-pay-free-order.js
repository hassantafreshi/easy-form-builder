/**
 * An order whose total is 0 is a free order, not a payment: Pricing::quote with zero, and its twin in
 * payment-core-efb.js (the page's button), say the same for every case; and what is never let through as free names its field.
 *
 * Run: node tests/test-pay-free-order.js
 */
'use strict';
const { php, js, norm } = require('./pay-parity-lib.js');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info ? ': ' + info : '')); } };
const opt = (id, parent, value, price) => ({ id_: id, parent, type: 'option', value, price });
const base = (row0) => [Object.assign({ type: 'payment', currency: 'eur', getway: 'efbmock' }, row0 || {}), { id_: '1', type: 'step' }];
const pf = (x) => Object.assign({ id_: 'pf', type: 'efbmock', name: 'Pay' }, x || {});
const radio = (x) => [Object.assign({ id_: 'rad', type: 'payRadio', name: 'Ticket', required: '1' }, x || {}), opt('r0', 'rad', 'Free ticket', '0'), opt('r1', 'rad', 'Adult', '25')];
const extras = (x) => [Object.assign({ id_: 'chk', type: 'payCheckbox', name: 'Extras' }, x || {}), opt('c1', 'chk', 'Lunch', '9.99'), opt('c0', 'chk', 'Water', '0')];
const multi = [{ id_: 'mul', type: 'payMultiselect', name: 'Add-ons' }, opt('m0', 'mul', 'Bag', '0'), opt('m1', 'mul', 'Shirt', '12')];
const price = (x) => [Object.assign({ id_: 'amt', type: 'prcfld', name: 'Your price' }, x || {})];
const R0 = { id_: 'rad', id_ob: 'r0', type: 'payRadio', value: 'Free ticket', price: '0' }, R1 = { id_: 'rad', id_ob: 'r1', type: 'payRadio', value: 'Adult', price: '0' };
const all = { code: 'ALL', kind: 'percent', pct: 10000 }, half = { code: 'HALF', kind: 'percent', pct: 5000 }, fixed = { code: 'FIX', kind: 'fixed', amount_minor: 3000 };
const qty = [{ id_: 'qty', type: 'number', name: 'Nights' }], sum = (x) => [Object.assign({ id_: 'cal', type: 'calc', calc_as_price: '1', name: 'Sum', formula: '{qty}*10' }, x || {})];
const rep = () => [{ id_: 'rep', type: 'repeater', name: 'People' }, { id_: 'n', type: 'number', name: 'Nights', group: 'rep' }];
const rule = (type, value) => ({ logic: '1', logic_rules: [{ id: 'r', enabled: true, conditions: { items: [{ field_id: 'q' }] }, actions: [{ type, target: 'amt', value }] }] });
const F = (...parts) => base(parts[0] && !Array.isArray(parts[0]) && !parts[0].id_ ? parts.shift() : null).concat(...parts, [pf()]);
// name, form, rows, ctx, wanted (0 = free, a number = that total, 'code' or 'code@field' = refused)
const C = [
  ['a free choice', F(radio()), [R0], {}, 0],
  ['a priced choice', F(radio()), [R1], {}, 2500],
  ['its price in the request is not read', F(radio()), [Object.assign({}, R1, { price: '0', value: 'Free ticket' })], {}, 2500],
  ['a required choice without an answer', F(radio()), [], {}, 'no_amount@rad'],
  ['two answers for one choice (free, then priced)', F(radio()), [R0, R1], {}, 'invalid_selection@rad'],
  ['the "Other" answer of a priced choice has no price', F(radio()), [{ id_: 'rad', id_ob: 'rad_oth', type: 'payRadio', value: 'Something' }], {}, 'invalid_selection@rad'],
  ['optional extras, nothing chosen', F(extras()), [], {}, 0],
  ['optional extras, one that is free', F(extras()), [{ id_: 'chk', id_ob: 'c0', type: 'payCheckbox', value: 'Water' }], {}, 0],
  ['optional extras, a free and a priced one', F(extras()), [{ id_: 'chk', id_ob: 'c0', type: 'payCheckbox', value: 'Water' }, { id_: 'chk', id_ob: 'c1', type: 'payCheckbox', value: 'Lunch' }], {}, 999],
  ['a list, a free answer', F(multi), [{ id_: 'mul', type: 'payMultiselect', value: 'Bag@efb!' }], {}, 0],
  ['a list, one answer that is not in it', F(multi), [{ id_: 'mul', type: 'payMultiselect', value: 'Bag@efb!Shirts@efb!' }], {}, 'invalid_selection@mul'],
  ['a price the visitor may leave empty', F(price()), [], {}, 0],
  ['... or answers with 0', F(price()), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 0],
  ['a required price without an answer', F(price({ required: '1' })), [], {}, 'no_amount@amt'],
  ['a required price of 0', F(price({ required: true })), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 'no_amount@amt'],
  ['a required price of ۰', F(price({ required: 1 })), [{ id_: 'amt', type: 'prcfld', value: '۰' }], {}, 'no_amount@amt'],
  ['a required price of 0 beside a free choice', F(radio(), price({ required: 1 })), [R0, { id_: 'amt', type: 'prcfld', value: '0' }], {}, 'no_amount@amt'],
  ['a required price in a field a rule hides', F(radio(), price({ required: 1 })), [R0], { skip: ['amt'] }, 0],
  ['a price below the field\'s minimum', F(price({ milen: '5' })), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 'pwyw_out_of_range@amt'],
  ['a negative price', F(price()), [{ id_: 'amt', type: 'prcfld', value: '-3' }], {}, 'invalid_selection@amt'],
  ['a price that is not a number', F(price()), [{ id_: 'amt', type: 'prcfld', value: 'none' }], {}, 'invalid_selection@amt'],
  ['the owner\'s price in a closed field is part of the order', F(price({ disabled: '1', value: '12' })), [], {}, 'invalid_selection@amt'],
  ['... also in a hidden one', F(radio(), price({ hidden: '1', value: '12' })), [R0], {}, 'invalid_selection@amt'],
  ['the owner\'s closed price of 0', F(price({ disabled: '1', value: '0', required: '1' })), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 0],
  ['the owner\'s closed, priced choice', F(radio({ disabled: '1', value: 'r1' })), [], {}, 'invalid_selection@rad'],
  ['a price a rule works out as 0', F(rule('calculate'), price({ required: '1' })), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 0],
  ['... and nobody can work out here', F(rule('calculate'), price()), [{ id_: 'amt', type: 'prcfld', value: '0' }], { no_rules: true }, 'price_not_computable@amt'],
  ['a required price a rule left empty', F(rule('set_value'), price({ required: '1' })), [], {}, 'no_amount@amt'],
  ['a calculation nobody can work out here', F([{ id_: 'cal', type: 'calc', calc_as_price: '1', name: 'Sum' }]), [], { no_calc: true }, 'price_not_computable@cal'],
  ['a price of 0.001 is not 0', F(price()), [{ id_: 'amt', type: 'prcfld', value: '0.001' }], {}, 'no_amount@amt'],
  ['... nor ۰٫۴ where the currency has no decimals', F({ currency: 'JPY' }, price()), [{ id_: 'amt', type: 'prcfld', value: '0.4' }], {}, 'no_amount@amt'],
  ['... nor a choice of 0.4', F({ currency: 'JPY' }, [{ id_: 'rad', type: 'payRadio', name: 'T' }, opt('r0', 'rad', 'Adult', '0.4')]), [R0], {}, 'no_amount@rad'],
  ['... beside a real price it is what it was', F(radio(), price()), [R1, { id_: 'amt', type: 'prcfld', value: '0.001' }], {}, 2500],
  ['a calculation whose number is not filled in names it', F(qty, sum()), [], {}, 'no_amount@qty'],
  ['... also through another calculation', F(qty, [{ id_: 'two', type: 'calc', formula: '{qty}*2' }], sum({ formula: '{two} + {q2.count}' })), [], {}, 'no_amount@qty'],
  ['... also written {field:id}', F(qty, sum({ formula: '{field:qty}*10' })), [], {}, 'no_amount@qty'],
  ['... also in the rows of a repeater', F(rep(), sum({ formula: '{rep.n}*10' })), [], {}, 'no_amount@n'],
  ['... not when a rule hides that number', F(radio(), qty, sum()), [R0], { skip: ['qty', 'cal'] }, 0],
  ['a price a rule works out from a number that is not filled in', F(rule('calculate', '{qty}*10'), qty, price()), [{ id_: 'amt', type: 'prcfld', value: '0' }], {}, 'no_amount@qty'],
  ['... and from one that is', F(rule('calculate', '{qty}*10'), qty, price()), [{ id_: 'amt', type: 'prcfld', value: '0' }, { id_: 'qty', type: 'number', value: '0' }], {}, 0],
  ['a code that covers everything', F(radio()), [R1], { coupon: all }, 0],
  ['a fixed code above the order', F(radio()), [R1], { coupon: fixed }, 0],
  ['a code that covers half', F(radio()), [R1], { coupon: half }, 1250],
  ['a code that covers all but the form\'s fee', F({ pay_fee_fixed: '2' }, radio()), [R1], { coupon: all }, 200],
  ['nothing priced: no fee', F({ pay_fee_fixed: '2' }, radio()), [R0], {}, 0],
  ['nothing priced: the code is not used', F(radio()), [R0], { coupon: all }, 0],
  ['below the provider\'s minimum', F(radio()), [R1], { coupon: half, supports: { min_minor: { EUR: 2000 } } }, 'below_min'],
  ['0 is not below the provider\'s minimum', F(radio()), [R0], { supports: { min_minor: { EUR: 2000 } } }, 0],
  ['the field\'s own fixed amount', base().concat(radio(), [pf({ pf_fixed: '3' })]), [R0], {}, 300],
  ['a donation without an amount', base().concat(radio(), [pf({ pf_amount: 'donation', pf_other: '1' })]), [R0], {}, 'no_amount@pf'],
  ['a donation with its suggested amount and a code for all of it', base().concat([pf({ pf_amount: 'donation', pf_presets: '5,10', pf_default: '5' })]), [], { coupon: all }, 0],
  ['a donation of 0', base().concat([pf({ pf_amount: 'donation', pf_other: '1' })]), [{ id_: 'pf', value: '0' }], {}, 'pwyw_out_of_range@pf'],
  ['a form with nothing that has a price', base().concat([{ id_: 'q', type: 'text' }], [pf()]), [], {}, 'no_amount'],
  ['a form without a currency', [{ type: 'payment', currency: '' }].concat(radio(), [pf()]), [R0], {}, 'currency_unsupported'],
];
const cases = C.map((c) => ({ op: 'quote', form: c[1], rows: c[2], ctx: Object.assign({ field_id: 'pf', zero: true }, c[3]) }));
const plain = cases.map((c) => Object.assign({}, c, { ctx: Object.assign({}, c.ctx, { zero: false }) }));
const got = php(cases.concat(plain));
const say = (q) => q.ok ? q.total_minor : q.error + (q.field_id ? '@' + q.field_id : '');
C.forEach((c, i) => t(c[0] + ' → ' + (c[4] === 0 ? 'free' : c[4]), say(got[i]) === c[4], 'got ' + say(got[i])));
// The page (its button): the quote and efb_zero_why_efb() of core-efb.js. It says what the server says for every order an
// honest visitor can make; what only a changed request or a page without an add-on can send, the server alone refuses.
const SERVER = ['two answers for one choice (free, then priced)', 'the "Other" answer of a priced choice has no price', 'a list, one answer that is not in it',
  'the owner\'s price in a closed field is part of the order', '... also in a hidden one', 'the owner\'s closed, priced choice', '... and nobody can work out here', 'a calculation nobody can work out here', 'a price a rule works out from a number that is not filled in'];
const src = require('fs').readFileSync(require('path').join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
const fn = (name) => { const i = src.indexOf('\nfunction ' + name + '('); if (i < 0) throw new Error(name); return src.slice(i, src.indexOf('\n}', i) + 2); };
let hidden = [];
const why = new Function('window', fn('efb_ascii_digits_efb') + fn('efb_zero_why_efb') + '\nreturn efb_zero_why_efb;')({ EFBConditionalLogic: { getState: () => ({ hidden_fields: hidden }) } });
const page = (c) => { const q = js(c); hidden = c.ctx.skip || []; const w = q.ok && q.total_minor === 0 && why(9, c.form, c.rows); return w && (w[1] || !q.items.length) ? { ok: false, error: w[0], field_id: w[1] || undefined } : q; };
const off = C.filter((c, i) => (say(page(cases[i])) === c[4]) === SERVER.includes(c[0]));
t('the page says the same as the server, and leaves only the ' + SERVER.length + ' changed requests to it', !off.length, off.map((c) => c[0]).join(', '));
t('... which it would send as free, so the server is asked and refuses', C.every((c, i) => !SERVER.includes(c[0]) || (page(cases[i]).ok && !got[i].ok)));
const off2 = plain.filter((c, i) => norm(js(c)) !== norm(got[C.length + i]));
t('the quote itself is the same on both sides when 0 is not asked about', !off2.length, JSON.stringify(off2.map((c) => [js(c), got[C.length + plain.indexOf(c)]])));
t('without the question a total of 0 stays "no amount" (payments/create never starts one)', plain.every((c, i) => C[i][4] !== 0 || !got[C.length + i].ok), '');
const used = got[C.findIndex((c) => c[0] === 'a code that covers everything')], not = got[C.findIndex((c) => c[0] === 'nothing priced: the code is not used')];
t('the free order says which code covered what; an order that was free anyway uses none', used.coupon.code === 'ALL' && used.discount_minor === 2500 && not.coupon === null);
const rf = F(rep(), sum({ formula: '{rep.n}*10' })), answer = [{ id_: 'n_r0', type: 'number', value: '0' }]; // (the page's id of a field in a row)
t('a number in the row of a repeater that says 0 is an answer', String(why(9, rf, [])) === 'no_amount,n' && String(why(9, rf, answer)) !== 'no_amount,n');
// The older payment fields (their pages have no payment-core-efb.js): the form's own Submit when nothing is to be paid.
const older = (rows, row0, type) => {
  const form = base(row0).concat(radio(), [{ id_: 'old', type: type || 'stripe' }]);
  return new Function('window', 'get_structure_by_form_id_efb', 'sendBack_emsFormBuilder_pub', fn('efb_ascii_digits_efb') + fn('efb_zero_why_efb') + fn('efb_order_free_efb') + '\nreturn efb_order_free_efb(9);')({}, () => form, rows);
};
const P1 = Object.assign({}, R1, { price: '25' });
t('an older Stripe, PayPal or Persia Pay field: a free choice is sent without a payment', ['stripe', 'paypal', 'persiaPay'].every((x) => older([R0], null, x)));
t('... not a priced one, no answer to a required choice, a subscription, a paid order, a form without such a field',
  !older([P1]) && !older([]) && !older([R0], { paymentmethod: 'month' }) && !older([R0, { id_: 'payment', type: 'payment' }]) && !older([R0], null, 'text') && older([R0, Object.assign({ form_id: 8 }, P1)]));
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
