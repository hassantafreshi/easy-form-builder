/**
 * A payment form can only be sent with a payment, so an owner is told when saving that a visitor's total can be 0: a
 * choice that costs nothing (a warning, with its name), or only optional priced fields (a note). Nothing is said when an
 * amount is sure, or when a rule can hide the payment field (the form is then sent as an ordinary one). Field::warnings() and its twin efbPayCoreEfb.warnings() say the same.
 *
 * Run: node tests/test-pay-zero-total.js
 */
'use strict';
const { execFileSync } = require('child_process');
const P = require('./pay-parity-lib.js');
let passed = 0, failed = 0;
const t = (name, got, want) => { const a = JSON.stringify(got), b = JSON.stringify(want); if (a === b) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + ': expected ' + b + ', got ' + a); } };
const infos = { gwa: { currencies: [], min_minor: {}, max_minor: {}, ready: true, mode: 'live', methods: [], field_schema: [] } };
const radio = (prices, required) => [{ id_: 'r', type: 'payRadio', name: 'Entry', required }, ...prices.map((p, i) => ({ id_: 'o' + i, type: 'option', parent: 'r', value: ['Child', 'Adult', 'Group'][i], price: p }))];
const form = (rows, pf) => [{ type: 'payment', currency: 'EUR' }, ...rows, Object.assign({ id_: 'pf', type: 'gwa' }, pf || {})];
const ruled = (action, rule, on) => { const f = form(radio(['0', '9.5'], '1')); f[0].logic = on || '1'; f[0].logic_rules = [null, Object.assign({ enabled: true, actions: [action] }, rule || {})]; return f; };
const L = [
  ['a free choice in a required field', form(radio(['0', '9.5'], '1')), ['warning', 'Child']],
  ['a free choice in an optional field', form(radio(['12', '0.00'], '')), ['warning', 'Adult']],
  ['… written with Persian digits', form(radio(['۰', '9.5'], '1')), ['warning', 'Child']],
  ['a free choice, but another required priced field', form([...radio(['0', '9.5'], '1'), { id_: 's', type: 'paySelect', required: true }, { id_: 's1', type: 'option', parent: 's', value: 'Seat', price: '4' }]), null],
  ['a free choice and a fixed amount', form(radio(['0', '9.5'], '1'), { pf_fixed: '2' }), null],
  ['a free choice and a donation', form(radio(['0', '9.5'], '1'), { pf_amount: 'donation' }), null],
  ['every choice has a price, required', form(radio(['5', '9.5'], '1')), null],
  ['every priced field is optional', form(radio(['5', '9.5'], '')), ['info', '']],
  ['only an optional price field', form([{ id_: 'g', type: 'prcfld' }]), ['info', '']],
  ['a required price field', form([{ id_: 'g', type: 'prcfld', required: 1, milen: '5' }]), null],
  ['a calculated amount', form([...radio(['0', '9.5'], '1'), { id_: 'c', type: 'calc', calc_as_price: '1' }]), null],
  ['no priced field at all', form([{ id_: 'x', type: 'text' }]), null],
  ['a free choice of an ordinary list is no price', form([{ id_: 'l', type: 'select' }, { id_: 'l1', type: 'option', parent: 'l', value: 'A', price: '0' }]), null],
  ['two payment fields: said once', [...form(radio(['0', '9.5'], '1')), { id_: 'pf2', type: 'gwa' }], ['warning', 'Child']],
  ['a rule hides the payment field: a total of 0 can be sent', ruled({ type: 'hide_field', target: 'pf' }), null],
  ['a rule hides its step', ruled({ type: 'hide_step', target: '2' }), null],
  ['a rule about another field', ruled({ type: 'hide_field', target: 'r' }), ['warning', 'Child']],
  ['that rule switched off', ruled({ type: 'hide_field', target: 'pf' }, { enabled: false }), ['warning', 'Child']],
  ['rules switched off for the form', ruled({ type: 'hide_field', target: 'pf' }, {}, '0'), ['warning', 'Child']],
  ['odd rules', ruled(null, { actions: 'x' }), ['warning', 'Child']],
  ['odd rows', form([null, 5, { type: 'option', parent: ['r'], price: [0] }, { id_: ['z'], type: 'payRadio' }]), null],
];
const cases = L.map((x) => ({ op: 'warnings', form: x[1], infos }));
const ph = P.php(cases), js = cases.map(P.js);
L.forEach((x, i) => { const w = ph[i].filter((y) => y.code === 'pay_zero_total'); t(x[0], w.length ? [w[0].level, w[0].label].concat(w.length > 1 ? w.length : []) : null, x[2]); });
t('PHP and JS say the same (twins)', cases.map((c, i) => [i, P.norm(ph[i]) === P.norm(js[i])]).filter((x) => !x[1]), []);
const words = execFileSync('php', ['-r', `define('ABSPATH', '/'); require '${__dirname}/pay-test-db.php'; foreach (array('money', 'gateway', 'registry') as $f) require_once '${__dirname}/../includes/payments/class-Emsfb-payment-' . $f . '.php'; require_once '${__dirname}/../includes/payments/payment-field-functions-efb.php';
  foreach (array('<b>Free</b>', '') as $l) echo \\Emsfb\\Payments\\Registry::warning_text(array('code' => 'pay_zero_total', 'label' => $l), array('label' => 'GW')), "\\n";`]).toString();
t('worded: the choice by its name, as text', [/^The choice "[^<]*Free[^<]*" costs nothing/.test(words), /\nEvery priced field/.test(words)], [true, true]);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
