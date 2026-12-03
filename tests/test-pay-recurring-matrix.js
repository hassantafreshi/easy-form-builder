/**
 * P2-PAY-B (PAY00 §26.3): a recurring payment costs the same in the browser, on the server, in the stored payment and in
 * the gateway's request, today and at every renewal, for every combination of
 *  - currency EUR, JPY (0 decimals), KWD (3) × interval month, year × number of payments until canceled or 6;
 *  - no trial or a 14-day trial (first payment 0, or the setup fee alone) × no setup fee or one;
 *  - no code, 10 % or a fixed amount, on the first payment only or on every payment;
 *  - no tax or 9 % added (every payment) × no fee or a fixed + 2.9 % fee (first payment only).
 * Browser = payment-core-efb.js quote(); server = Pricing::quote() with the checked code; stored = Service::create()
 * (amount, kind subscription, the stored quote's renewal, interval, count, trial); gateway = what the mock provider got
 * (the first payment and the subscription's first and renewal amounts). A refusal (a code on a trial with nothing to
 * pay today: coupon_trial) must be the same in the browser and on the server, and nothing is stored.
 * The real gateways' requests for the same quotes: tests/test-addon-recurring.php (its matrix).
 *
 * Run: node tests/test-pay-recurring-matrix.js
 */
'use strict';
const { execFileSync } = require('child_process');
const path = require('path');
const core = require(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-core-efb.js'));
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info ? '\n  ' + info : '')); } };

const CUR = [
  { cur: 'EUR', price: '19.99', setup: '25', fee_fixed: '0.30' },
  { cur: 'JPY', price: '1999', setup: '3000', fee_fixed: '30' },
  { cur: 'KWD', price: '12.345', setup: '2.5', fee_fixed: '0.100' },
];
const cases = [];
for (const c of CUR) for (const interval of ['month', 'year']) for (const count of [0, 6]) for (const trial of [0, 14]) for (const setup of [false, true])
  for (const coupon of ['', 'PCT10', 'FIX']) for (const every of (coupon ? [false, true] : [false])) for (const tax of [false, true]) for (const fee of [false, true]) {
    cases.push({ cur: c.cur, price: c.price, fee_fixed: c.fee_fixed, interval, count, trial, setup: setup ? c.setup : '', coupon, every, tax, fee });
  }
const out = JSON.parse(execFileSync('php', [path.join(__dirname, 'pay-recurring-matrix-cli.php')], { input: JSON.stringify({ cases }), maxBuffer: 64 * 1024 * 1024 }).toString('utf8'));
const supports = { recurring: 'native' };

function browser(c, coupon) {
  const form0 = { type: 'payment', getway: 'efbmock', currency: c.cur.toLowerCase(), paymentmethod: c.interval, pay_coupon: '1' };
  if (c.count) form0.pay_recur_count = String(c.count);
  if (c.trial) form0.pay_trial_days = String(c.trial);
  if (c.setup !== '') form0.pay_setup_fee = c.setup;
  if (c.every) form0.pay_recur_coupon = 'all';
  if (c.tax) { form0.pay_tax_rate = '9'; form0.pay_tax_label = 'VAT'; }
  if (c.fee) { form0.pay_fee_fixed = c.fee_fixed; form0.pay_fee_pct = '2.9'; form0.pay_fee_label = 'Service'; }
  const form = [form0, { type: 'step', id_: '1', step: 1 }, { id_: 'em', type: 'email', name: 'Email', step: 1 }, { id_: 'rad', type: 'payRadio', name: 'Plan', step: 1 },
    { id_: 'o1', parent: 'rad', type: 'option', value: 'Plan A', price: c.price }, { id_: 'pf', type: 'efbmock', name: 'Pay', step: 1 }];
  const rows = [{ id_: 'em', type: 'email', value: 'payer@example.test' }, { id_: 'rad', id_ob: 'o1', type: 'payRadio', value: 'Plan A' }];
  const ctx = { field_id: 'pf', supports };
  if (coupon && !coupon.error) ctx.coupon = coupon;
  return core.quote(form, rows, ctx);
}
const KEYS = ['total_minor', 'subtotal_minor', 'discount_minor', 'tax_minor', 'fee_minor'];
const RKEYS = ['interval', 'count', 'trial_days', 'coupon_mode', 'setup_fee_minor', 'period_subtotal_minor', 'renewal_minor', 'renewal_discount_minor', 'renewal_tax_minor', 'first_period_minor'];
const pick = (q) => JSON.stringify(q && q.ok !== false ? [KEYS.map((k) => q[k]), q.recurring ? RKEYS.map((k) => q.recurring[k]) : null] : { error: q && q.error });
const bad = { coupon: [], parity: [], refused: [], stored: [], gateway: [], sum: [] };
let payable = 0, refused = 0;
cases.forEach((c, i) => {
  const r = out[i];
  const name = `${c.cur} ${c.interval} count=${c.count || '∞'} trial=${c.trial} setup=${c.setup || '-'} code=${c.coupon || '-'}${c.every ? '(every)' : ''} tax=${c.tax ? 'y' : '-'} fee=${c.fee ? 'y' : '-'}`;
  if (c.coupon && (!r.coupon || r.coupon.error)) { bad.coupon.push(name + ' ' + JSON.stringify(r.coupon)); return; }
  const b = browser(c, r.coupon), s = r.quote;
  if (pick(b) !== pick(s)) bad.parity.push(`${name}: browser ${pick(b)} server ${pick(s)}`);
  if (s.ok === false) { refused++; if (r.stored !== null) bad.refused.push(`${name}: quote refused (${s.error}) but create stored ${JSON.stringify(r.stored)}`); return; }
  payable++;
  const R = s.recurring;
  const want = { amount_minor: s.total_minor, kind: 'subscription', renewal_minor: R.renewal_minor, interval: c.interval, count: c.count, trial_days: c.trial };
  if (JSON.stringify(r.stored) !== JSON.stringify(want)) bad.stored.push(`${name}: want ${JSON.stringify(want)} stored ${JSON.stringify(r.stored)} (${r.error})`);
  const gw = { payment_minor: s.total_minor, first_minor: s.total_minor, renewal_minor: R.renewal_minor, interval: c.interval, count: c.count, trial_days: c.trial };
  if (JSON.stringify(r.gateway) !== JSON.stringify(gw)) bad.gateway.push(`${name}: want ${JSON.stringify(gw)} gateway ${JSON.stringify(r.gateway)}`);
  // today = (trial ? 0 : one period) + setup − discount + tax + fee; a renewal = one period − its discount + its tax (no fee).
  if (s.total_minor !== s.subtotal_minor - s.discount_minor + s.tax_minor + s.fee_minor || s.subtotal_minor !== (c.trial ? 0 : R.period_subtotal_minor) + R.setup_fee_minor
    || R.renewal_minor !== R.period_subtotal_minor - R.renewal_discount_minor + R.renewal_tax_minor || R.first_period_minor !== (c.trial ? 0 : R.renewal_minor)) bad.sum.push(`${name}: ${JSON.stringify(s)}`);
});
t(`${cases.length} combinations: every discount code is accepted by the server`, bad.coupon.length === 0, bad.coupon.slice(0, 3).join('\n  '));
t(`browser = server on all ${cases.length} combinations (today: total, subtotal, discount, tax, fee; every renewal: interval, count, trial, code mode, setup fee, period, renewal, its discount and tax)`, bad.parity.length === 0, bad.parity.slice(0, 3).join('\n  '));
t(`a refused quote (${refused}: a code on a trial with nothing to pay today) stores nothing`, bad.refused.length === 0, bad.refused.slice(0, 3).join('\n  '));
t(`server quote = the subscription payment stored by create (${payable} payable combinations: amount, kind, renewal, interval, count, trial)`, bad.stored.length === 0, bad.stored.slice(0, 3).join('\n  '));
t('server quote = the gateway\'s request (mock provider: the first payment, the subscription\'s first and renewal amounts, interval, count, trial)', bad.gateway.length === 0, bad.gateway.slice(0, 3).join('\n  '));
t('today = (trial ? 0 : one period) + setup fee − discount + tax + fee; every renewal = one period − its discount + its tax, no fee', bad.sum.length === 0, bad.sum.slice(0, 3).join('\n  '));

// Spot values worked by hand.
const find = (o) => { const i = cases.findIndex((c) => Object.keys(o).every((k) => JSON.stringify(c[k]) === JSON.stringify(o[k]))); return out[i].quote; };
let q = find({ cur: 'EUR', interval: 'month', count: 0, trial: 0, setup: '25', coupon: 'PCT10', every: false, tax: true, fee: true });
// today: 19.99 + 25 = 44.99 − 4.50 (10 %) = 40.49; tax 9 % = 3.64; fee 0.30 + 2.9 % × 44.13 = 0.30 + 1.28 = 1.58 → 45.71. Renewal: 19.99 + 1.80 = 21.79.
t('EUR 19.99/month + 25 setup, 10 % first, 9 % tax, fee: today 45.71, then 21.79 a month', [q.discount_minor, q.tax_minor, q.fee_minor, q.total_minor, q.recurring.renewal_minor].join() === '450,364,158,4571,2179', JSON.stringify(q));
q = find({ cur: 'JPY', interval: 'year', count: 6, trial: 14, setup: '', coupon: '', every: false, tax: false, fee: false });
t('JPY 1999/year, 14-day trial: today 0, then ¥1999 a year, 6 payments', [q.total_minor, q.recurring.renewal_minor, q.recurring.count, q.recurring.first_period_minor].join() === '0,1999,6,0', JSON.stringify(q));
q = find({ cur: 'KWD', interval: 'month', count: 0, trial: 0, setup: '', coupon: 'FIX', every: true, tax: true, fee: false });
// 12.345 − 1.500 = 10.845; 9 % = 0.976 (976.05) → 11.821 today and every month.
t('KWD 12.345/month, 1.500 off every payment, 9 % tax: 11.821 today and every month', [q.total_minor, q.recurring.renewal_minor, q.recurring.renewal_discount_minor].join() === '11821,11821,1500', JSON.stringify(q));
const trialCode = cases.findIndex((c) => c.trial && c.setup === '' && c.coupon && !c.every);
t('a code on the first payment of a trial with nothing to pay today is refused the same way (coupon_trial)', out[trialCode].quote.error === 'coupon_trial' && browser(cases[trialCode], out[trialCode].coupon).error === 'coupon_trial' && out[trialCode].stored === null, JSON.stringify(out[trialCode]));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
