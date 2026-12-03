/**
 * P2-PAY-A (PAY00 §8.6, §25): the amount is the same in the browser, on the server and in the gateway's request, for
 * every combination of currency × discount code × tax × fee × number of priced items:
 *  - currencies EUR, USD, JPY (0 decimals), KWD (3), IDR (2) and IDR on a gateway that counts it without decimals
 *    (efb_currency_exponent, BUGS-FOUND 214: a fixed code's amount is converted to the gateway's decimals);
 *  - no code, 10 %, 12.5 %, a fixed amount per currency;
 *  - no tax, 9 % added, 7.125 % added, 20 % included;
 *  - no fee, a fixed fee + 2.9 %;
 *  - one or three priced items (a payCheckbox; a quantity field is not part of phase 2).
 * Browser = payment-core-efb.js quote(); server = Pricing::quote() with the checked code; stored = Service::create();
 * gateway = the amount the mock provider received. Also checked: total = subtotal − discount + tax + fee, and the
 * gateway lines of Pricing::lines() (items, tax, fee, discount) add up to the total.
 *
 * Run: node tests/test-pay-adjust-matrix.js
 */
'use strict';
const { execFileSync } = require('child_process');
const path = require('path');
const core = require(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-core-efb.js'));
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info ? '\n  ' + info : '')); } };

const CUR = [
  { cur: 'EUR', prices: ['19.99', '5.5', '0.35'], fee_fixed: '0.30' },
  { cur: 'USD', prices: ['9.99', '4.25', '0.5'], fee_fixed: '0.30' },
  { cur: 'JPY', prices: ['1999', '550', '35'], fee_fixed: '30' },
  { cur: 'KWD', prices: ['12.345', '0.5', '0.125'], fee_fixed: '0.100' },
  { cur: 'IDR', prices: ['150000', '25000', '1500'], fee_fixed: '2000' },
  { cur: 'IDR', prices: ['150000', '25000', '1500'], fee_fixed: '2000', idr0: true },
];
const COUPONS = ['', 'PCT10', 'PCT125', 'FIX'];
const TAX = [null, { rate: '9', mode: 'exclusive' }, { rate: '7.125', mode: 'exclusive' }, { rate: '20', mode: 'inclusive' }];
const cases = [];
for (const c of CUR) for (const coupon of COUPONS) for (const tax of TAX) for (const fee of [false, true]) for (const qty of [1, 3]) {
  cases.push(Object.assign({}, c, { coupon, tax, fee, qty }));
}
const out = JSON.parse(execFileSync('php', [path.join(__dirname, 'pay-adjust-matrix-cli.php')], { input: JSON.stringify({ cases }), maxBuffer: 64 * 1024 * 1024 }).toString('utf8'));

/** The browser's quote for a case, built from the same form and the coupon the server checked. */
function browser(c, coupon) {
  const form0 = { type: 'payment', getway: 'efbmock', currency: c.cur.toLowerCase(), pay_coupon: '1' };
  if (c.tax) { form0.pay_tax_rate = c.tax.rate; form0.pay_tax_mode = c.tax.mode; form0.pay_tax_label = 'VAT'; }
  if (c.fee) { form0.pay_fee_fixed = c.fee_fixed; form0.pay_fee_pct = '2.9'; form0.pay_fee_label = 'Service'; }
  const form = [form0, { type: 'step', id_: '1', step: 1 }, { id_: 'em', type: 'email', name: 'Email', step: 1 }, { id_: 'chk', type: 'payCheckbox', name: 'Items', step: 1 }];
  c.prices.forEach((p, i) => form.push({ id_: 'o' + i, parent: 'chk', type: 'option', value: 'Item ' + i, price: p }));
  form.push({ id_: 'pf', type: 'efbmock', name: 'Pay', step: 1 });
  const rows = [{ id_: 'em', type: 'email', value: 'payer@example.test' }];
  for (let i = 0; i < c.qty; i++) rows.push({ id_: 'chk', id_ob: 'o' + i, type: 'payCheckbox', value: 'Item ' + i });
  const ctx = { field_id: 'pf' };
  if (coupon && !coupon.error) ctx.coupon = coupon;
  if (c.idr0) ctx.exponents = { IDR: 0 };
  return core.quote(form, rows, ctx);
}
const keys = ['total_minor', 'subtotal_minor', 'discount_minor', 'tax_minor', 'tax_inclusive_minor', 'fee_minor'];
const bad = { parity: [], stored: [], gateway: [], sum: [], coupon: [], lines: [] };
let ok = 0;
cases.forEach((c, i) => {
  const r = out[i];
  const name = `${c.cur}${c.idr0 ? '(0 dec)' : ''} code=${c.coupon || '-'} tax=${c.tax ? c.tax.rate + c.tax.mode[0] : '-'} fee=${c.fee ? 'y' : '-'} qty=${c.qty}`;
  if (c.coupon && (!r.coupon || r.coupon.error)) { bad.coupon.push(name + ' ' + JSON.stringify(r.coupon)); return; }
  const b = browser(c, r.coupon), s = r.quote;
  const pick = (q) => JSON.stringify(q && q.ok !== false ? keys.map((k) => q[k]) : { error: q && q.error });
  if (pick(b) !== pick(s)) bad.parity.push(`${name}: browser ${pick(b)} server ${pick(s)}`);
  if (s.ok === false) { if (r.error === null) bad.stored.push(`${name}: quote refused (${s.error}) but create stored ${r.stored_minor}`); return; }
  ok++;
  if (r.stored_minor !== s.total_minor) bad.stored.push(`${name}: quote ${s.total_minor} stored ${r.stored_minor} (${r.error})`);
  if (r.gateway_minor !== s.total_minor) bad.gateway.push(`${name}: quote ${s.total_minor} gateway ${r.gateway_minor} (${r.gateway_value})`);
  if (s.total_minor !== s.subtotal_minor - s.discount_minor + s.tax_minor + s.fee_minor) bad.sum.push(`${name}: ${JSON.stringify(s)}`);
  if (r.lines !== 'ok') bad.lines.push(`${name}: ${r.lines}`);
});
t(`${cases.length} combinations: every discount code is accepted by the server`, bad.coupon.length === 0, bad.coupon.slice(0, 3).join('\n  '));
t(`browser = server on all ${cases.length} combinations (total, subtotal, discount, tax, included tax, fee)`, bad.parity.length === 0, bad.parity.slice(0, 3).join('\n  '));
t(`server quote = the payment stored by create (${ok} payable combinations)`, bad.stored.length === 0, bad.stored.slice(0, 3).join('\n  '));
t('server quote = the amount in the gateway\'s request (mock provider)', bad.gateway.length === 0, bad.gateway.slice(0, 3).join('\n  '));
t('total = subtotal − discount + tax + fee (an included tax is only shown)', bad.sum.length === 0, bad.sum.slice(0, 3).join('\n  '));
t('the gateway lines (Pricing::lines()) add up to the total; without a discount the flat list (items + tax + fee) too', bad.lines.length === 0, bad.lines.slice(0, 3).join('\n  '));

// Spot values worked by hand.
const find = (o) => { const i = cases.findIndex((c) => Object.keys(o).every((k) => JSON.stringify(c[k]) === JSON.stringify(o[k]))); return out[i].quote; };
let q = find({ cur: 'EUR', coupon: 'PCT10', tax: TAX[1], fee: true, qty: 1 });
// 19.99 − 2.00 (10 %, half up) = 17.99; tax 9 % = 1.62; fee 0.30 + 2.9 % of 19.61 = 0.30 + 0.57 = 0.87; total 20.48.
t('EUR 19.99, 10 % off, 9 % tax, fee 0.30 + 2.9 %: 17.99 + 1.62 + 0.87 = 20.48', [q.discount_minor, q.tax_minor, q.fee_minor, q.total_minor].join() === '200,162,87,2048', JSON.stringify(q));
q = find({ cur: 'JPY', coupon: 'FIX', tax: TAX[3], fee: false, qty: 3 });
// 1999 + 550 + 35 = 2584 − 500 = 2084; 20 % included = 2084 × 20 / 120 = 347.33 → 347 (shown only).
t('JPY 2584 − ¥500, 20 % included: total 2084, included tax 347, nothing added', [q.subtotal_minor, q.total_minor, q.tax_inclusive_minor, q.tax_minor].join() === '2584,2084,347,0', JSON.stringify(q));
q = find({ cur: 'KWD', coupon: 'PCT125', tax: TAX[2], fee: false, qty: 1 });
// 12.345 KWD = 12345; 12.5 % = 1543.125 → 1543; base 10802; 7.125 % = 769.64 → 770; total 11572.
t('KWD 12.345, 12.5 % off, 7.125 % tax: 10.802 + 0.770 = 11.572', [q.discount_minor, q.tax_minor, q.total_minor].join() === '1543,770,11572', JSON.stringify(q));
q = find({ cur: 'IDR', idr0: true, coupon: 'FIX', tax: null, fee: false, qty: 1 });
t('IDR on a gateway without decimals: 150000 − 20000 = 130000 (the code\'s amount converted, not 2000000)', [q.subtotal_minor, q.discount_minor, q.total_minor].join() === '150000,20000,130000', JSON.stringify(q));
q = find({ cur: 'IDR', coupon: 'FIX', tax: null, fee: false, qty: 1 });
t('IDR with 2 decimals: 15000000 − 2000000 = 13000000', [q.subtotal_minor, q.discount_minor, q.total_minor].join() === '15000000,2000000,13000000', JSON.stringify(q));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
