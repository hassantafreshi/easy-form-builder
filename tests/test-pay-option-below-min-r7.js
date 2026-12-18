/**
 * QA round 7 C7 (G1-4, decision 22). A payment form whose choice has a price below the gateway's minimum (ZarinPal:
 * 500 toman, 4,999 rials) was reported ready: the owner learned it only when a visitor who picked that choice was
 * refused at Pay. The save-time checks (Field::warnings() and its twin efbPayCoreEfb.warnings()) now warn once per
 * gateway field, naming the cheapest such choice and its price; the builder and the save answer word it.
 * The old Persia Pay builder panel said "تومان" for every form while the old field charges rials: it now names the
 * form's real currency (ریال for IRR, تومان for IRT).
 *
 * Run: node tests/test-pay-option-below-min-r7.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const P = require('./pay-parity-lib.js');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

const infos = { zarinpal: { currencies: ['IRR', 'IRT'], min_minor: { IRR: 499900, IRT: 50000 }, max_minor: { IRR: 200000000000, IRT: 20000000000 }, ready: true, mode: 'live', methods: [], field_schema: [] } };
const form = (cur, prices, extra) => [
  { type: 'payment', currency: cur },
  { id_: 'rad', type: 'payRadio', name: 'Plan' },
  ...prices.map((p, i) => ({ id_: 'o' + i, type: 'option', parent: 'rad', value: ['Small', 'Large', 'Gift'][i], price: p })),
  Object.assign({ id_: 'zp', type: 'zarinpal' }, extra || {}),
];
const cases = [
  { op: 'warnings', form: form('IRT', ['300', '450000']), infos },
  { op: 'warnings', form: form('IRT', ['600', '450000']), infos },
  { op: 'warnings', form: form('IRR', ['4000', '3000', '90000']), infos },
  { op: 'warnings', form: form('IRT', ['0', '450000']), infos },
];
const ph = P.php(cases);
const js = cases.map(P.js);
const lim = (ws) => ws.filter((w) => w.code === 'pay_amount_limit');

let w = lim(ph[0]);
t('IRT, a choice of 300 toman (minimum 500): one warning, level warning', w.length === 1 && w[0].level === 'warning' && w[0].what === 'option' && w[0].limit === 'min', ph[0]);
t('the warning names the choice and its price, and the minimum', w[0] && w[0].label === 'Small' && w[0].amount_minor === 30000 && w[0].limit_minor === 50000 && w[0].field_id === 'zp', w[0]);
t('IRT, every choice at 500 toman or more: no warning', lim(ph[1]).length === 0, ph[1]);
w = lim(ph[2]);
t('IRR, two choices below 4,999 rials: one warning, the cheapest (3,000)', w.length === 1 && w[0].amount_minor === 300000 && w[0].label === 'Large', w);
t('a free choice (price 0) is not a payment: no warning', lim(ph[3]).length === 0, ph[3]);
t('PHP and JS give the same warnings (twins)', cases.every((c, i) => P.norm(ph[i]) === P.norm(js[i])), cases.map((c, i) => [P.norm(ph[i]), P.norm(js[i])]).filter((x) => x[0] !== x[1]));

/* the owner's words */
const words = execFileSync('php', ['-r', `define('ABSPATH', '/'); require '${__dirname}/pay-test-db.php'; foreach (array('money', 'gateway', 'registry') as $f) require_once '${__dirname}/../includes/payments/class-Emsfb-payment-' . $f . '.php'; require_once '${__dirname}/../includes/payments/payment-field-functions-efb.php';
  echo \\Emsfb\\Payments\\Registry::warning_text(array('code' => 'pay_amount_limit', 'what' => 'option', 'limit' => 'min', 'label' => 'Small', 'amount_minor' => 30000, 'limit_minor' => 50000, 'currency' => 'IRT', 'gateway' => 'zarinpal'), array('label' => 'ZarinPal'));`], { encoding: 'utf8' });
t('PHP words it: the gateway, its minimum, the choice and its price', /ZarinPal/.test(words) && /500 Toman/.test(words) && /Small/.test(words) && /300 Toman/.test(words), words);
const pf = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'payment-field-efb.js'), 'utf8');
const fe = fs.readFileSync(path.join(__dirname, '..', 'includes', 'payments', 'class-Emsfb-payment-frontend.php'), 'utf8');
t('the builder words it too (wOptMin, a phrase with a translator comment)', /w\.what === 'option'[^\n]*wOptMin/.test(pf) && /translators:[^\n]*\n\s*'wOptMin' => __\(/.test(fe));

/* the old Persia Pay panel */
const addons = process.env.EFB_ADDONS_REPO || path.dirname(fs.realpathSync(path.join(__dirname, '..', 'vendor/stripe')));
const L = require('./payout-panels-lib.js');
const val = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/val-efb.js'), 'utf8');
const pp = fs.readFileSync(path.join(addons, 'persiapay/assets/js/persiapay-builder-efb.js'), 'utf8');
const panel = (cur) => L.norm(L.addonPanel(val, pp, 'persiaPay', { currency: cur, persiaPay: 'zarinPal' }, 'fa_IR'));
t('Persia Pay panel, an IRR form: "ریال", not "تومان"', /: ریال</.test(panel('irr')) && !/تومان/.test(panel('irr')), panel('irr').slice(0, 260));
t('Persia Pay panel, an IRT form: "تومان"', /: تومان</.test(panel('irt')), panel('irt').slice(0, 260));
t('Persia Pay panel, no currency saved (the old field charges rials): "ریال"', /: ریال</.test(panel(undefined)), panel(undefined).slice(0, 260));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
