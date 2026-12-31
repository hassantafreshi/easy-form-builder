/**
 * QA r20 M1: the entry (Entries screen and the visitor's Confirmation Code page) shows the paid amount of every stored
 * payment row in its own currency, with the text the e-mail has (Payments\Money::format()). It printed Number(total)
 * in the first row's currency: "$NaN" without a total, dollars when another row came first, no Toman phrase, "ر.إ."
 * for the rial in Arabic, IQD without its three decimals. Rows: tests/pay-row-shapes-r20.json (shared with the mail's test).
 * Run: node tests/test-pay-row-viewer-r20.js   (needs php with intl for the parity part; --table prints the amounts)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const cp = require('child_process');
const ROOT = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n   expected ' + JSON.stringify(want) + '\n   got      ' + JSON.stringify(got))); };
const cases = JSON.parse(fs.readFileSync(path.join(__dirname, 'pay-row-shapes-r20.json'), 'utf8'));
const src = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/response-viewer-efb.js'), 'utf8');

/** The viewer with a small page around it. */
function viewer(loc) {
  const el = () => ({ style: {}, classList: { add() {}, remove() {}, contains: () => false }, setAttribute() {}, appendChild() {}, addEventListener() {}, dataset: {} });
  const text = new Proxy({}, { get: (o, k) => (k === 'payUnknown' ? 'Unknown' : (k === 'payToman' ? '%s Toman' : String(k))) });
  const win = { addEventListener() {}, location: { href: '' }, matchMedia: () => ({ matches: false, addEventListener() {} }) };
  const ctx = { window: win, document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], createElement: el, body: el(), head: el(), documentElement: el(), readyState: 'complete' },
    console, setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0, navigator: { userAgent: '' }, localStorage: { getItem: () => null, setItem() {} }, sessionStorage: { getItem: () => null, setItem() {} },
    efb_var: { text, wp_lan: loc, language: loc, images: {}, rtl: 0 }, lan_name_emsFormBuilder: loc.replace('_', '-'), Intl, jQuery: () => ({ on() {}, ready() {} }), stock_state_efb: false,
    efbOrderOf: (i) => { const n = Number(i && i.amount); return Number.isFinite(n) ? n : 0; }, text_nr_efb: (v) => v, replaceContentMessageEfb: (v) => v };
  ctx.globalThis = ctx;
  vm.createContext(ctx);
  vm.runInContext(src, ctx);
  viewer.ctx = ctx;
  return (rows) => vm.runInContext('fun_emsFormBuilder_show_messages(ROWS, "admin", "", "T1", "2026-12-24 03:12:48")', Object.assign(ctx, { ROWS: JSON.parse(JSON.stringify(rows)) }));
}
const plain = (h) => h.replace(/<[^>]+>/g, '').trim();
const cell = (h, cls) => { const m = h.match(new RegExp(cls + '">([\\s\\S]*?)</span>')); return m ? plain(m[1]) : '(none)'; };
const entry = (row) => [
  { id_: 'h', type: 'text', name: 'Source', value: 'web', amount: 0 }, // a row at the payment row's place (a hidden field)
  { id_: 'a', type: 'text', name: 'Name', value: 'Sara', amount: 1 },
  { id_: 'p', type: 'prcfld', name: 'Ticket', value: '7', price: '7', amount: 2 },
  Object.assign({ id_: 'payment', type: 'payment', name: 'payment', amount: 0 }, row),
  { id_: 'w_link', type: 'w_link', value: 'https://site.test/p/', amount: -1 },
];

const locs = ['en_US', 'fa_IR', 'ar'];
const got = {};
for (const loc of locs) { const show = viewer(loc); got[loc] = cases.map((c) => { try { return show(entry(c.row)); } catch (e) { return 'ERR ' + e.message; } }); }
if (process.argv.includes('--table')) { cases.forEach((c, i) => locs.forEach((l) => console.log(`| ${c.name} | ${l} | ${cell(got[l][i], 'efb-msg-payment-amount')} |`))); process.exit(0); }

const php = `define('ABSPATH','/');function __($s){return $s;}function get_locale(){return '';}
require $argv[1].'/includes/payments/class-Emsfb-payment-row.php';
$o=array();foreach(json_decode(file_get_contents($argv[1].'/tests/pay-row-shapes-r20.json'),true) as $c) foreach(array('en_US','fa_IR','ar') as $l) $o[$l][]=\\Emsfb\\Payment_Row::label($c['row'],$l);
echo json_encode($o);`;
const r = fs.existsSync(path.join(ROOT, 'includes/payments/class-Emsfb-payment-row.php')) ? cp.spawnSync('php', ['-r', php, '--', ROOT], { encoding: 'utf8' }) : { stdout: '' };
let mail = {};
try { mail = JSON.parse(r.stdout); } catch (e) { t('PHP gives the mail\'s texts', String(r.stderr || r.stdout || 'no Payment_Row').slice(0, 300), ''); }
// ICU versions differ in spaces and invisible marks (PHP isolates the sign; the viewer wraps the amount in <bdi>).
const norm = (s) => String(s).replace(/[\u200E\u200F\u061C\u2066-\u2069]/g, '').replace(/[\u00A0\u202F]/g, ' ');
cases.forEach((c, i) => locs.forEach((l) => t(`${c.name}, ${l}: as in the mail`, norm(cell(got[l][i], 'efb-msg-payment-amount')), norm((mail[l] || [])[i]))));

const at = (n) => cases.findIndex((c) => c.name.indexOf(n) === 0);
const en = got.en_US;
t('PayPal 25.50 USD', cell(en[at('PayPal 25.50 USD')], 'efb-msg-payment-amount'), '$25.50');
t('a price and the total of a EUR payment are in EUR', [cell(en[at('mollie 12.50 EUR')], 'efb-msg-price-tag'), cell(en[at('mollie 12.50 EUR')], 'efb-msg-total-amount')], ['€7.00', '€7.00']);
t('an unknown amount never reads 0 or NaN', cell(en[at('PayPal with no amount')], 'efb-msg-payment-amount'), 'Unknown');
t('no "undefined", NaN or error anywhere', locs.some((l) => got[l].some((h) => /undefined|NaN|^ERR/.test(plain(h)))), false);
// Persian: "ریال" keeps its own direction (FSI … PDI, as Money::isolate_sign()): without it the unit was read before the number.
const pp = cases.findIndex((c) => c.name.indexOf('Persia Pay') === 0);
t('fa: the unit is isolated in the amount and the prices, as in the mail', [cell(got.fa_IR[pp], 'efb-msg-payment-amount'), cell(got.fa_IR[pp], 'efb-msg-price-tag')].map((x) => /^\u200E\u2068ریال\u2069/.test(x)), [true, true]);
t('en: no invisible marks are added', /[\u2066-\u2069]/.test(cell(en[pp], 'efb-msg-payment-amount')), false);
const cx = viewer.ctx;
t('the CSV of the entry stays without them', vm.runInContext('csvEscape_EFB("\u200E\u2068ریال\u2069 ۱۲")', cx), '\u200Eریال ۱۲');
// "502229******5995" read "5995******502229" on a right-to-left page; the stored date's parts changed places too.
const card = viewer('fa_IR')(entry({ paymentGateway: 'persiaPay', total: 125000, paymentcurrency: 'IRR', paymentCard: '502229******5995', refId: '411452096', paymentCreated: '2026/12/24 at 7:38' }));
t('fa: the card number and the date keep their own order', ['502229******5995', '2026/12/24 at 7:38'].map((x) => card.includes('<bdi>' + x + '</bdi>')), [true, true]);
t('markup in an amount is not shown as markup', /<img/.test(viewer('en_US')(entry({ paymentGateway: 'x', paymentAmount: '<img src=x>', total: '<img src=x>', paymentcurrency: '<img src=x>', pay_uid: 'u', pay_tax: '<img src=x>' }))), false);
t('an entry without a payment keeps the dollar', cell(viewer('en_US')([{ id_: 'p', type: 'prcfld', name: 'Ticket', value: '7', price: '7', amount: 2 }]), 'efb-msg-price-tag'), '$7.00');
const free = viewer('en_US')(entry({ status: 'free', paymentAmount: '0.00', paymentcurrency: 'EUR', pay_coupon: 'ALL', pay_discount: '7.00', pay_subtotal: '7.00' }));
t('an order that cost nothing: 0, "Nothing to pay" and what covered it; no gateway, id, date or price sum beside it',
  [cell(free, 'efb-msg-payment-amount'), cell(free, 'efb-msg-payment-st'), /\(ALL\)/.test(plain(free)), /efb-msg-payment-(gw|id)"|efb-msg-total-amount|undefined/.test(free)], ['€0.00', 'Nothing to pay', true, false]);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
