/**
 * QA r20 M1 (found by a real submit): the entry of an older Persia Pay payment opened EMPTY (no answers, no payment), on
 * the Entries screen and the visitor's Confirmation Code page. The paid submit drops a repeated row and saved what was
 * left with a gap in its numbers, so the entry was stored as {"0":…,"2":…} and every reader in the browser wants a list.
 *  1. efbParseJson() reads such a stored entry as the list of its rows, in order; settings and other objects stay objects;
 *  2. the viewer shows its answers and the paid amount;
 *  3. the paid submit stores a list.
 * Run: node tests/test-pay-entry-list-r20.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const ROOT = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n   expected ' + JSON.stringify(want) + '\n   got      ' + JSON.stringify(got))); };
const src = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/new-efb.js'), 'utf8');
const i = src.indexOf('function efbParseJson(');
const fn = src.slice(i, src.indexOf('function efbNormalizeJson(', i));
const parse = vm.runInNewContext('(() => {' + fn + '; return (s, p) => { const v = efbParseJson(s, p); return JSON.parse(JSON.stringify(v)); }; })()', { JSON, Array, Object, Number });

// As stored by the paid submit of an older Persia Pay form (r20 test site).
const rows = [
  { form_id: '60', amount: '2', id_: 't9', name: 'Email', type: 'email', value: 'payer@example.test' },
  { type: 'w_link', value: 'http://site.test/', amount: -1 },
  { id_: 'payment', name: 'payment', amount: 0, total: 125000, type: 'payment', paymentGateway: 'persiaPay', paymentmethod: 'card', paymentIntent: 'A0001314167', paymentcurrency: 'IRR' },
  { id_: 'ly', type: 'option_payment', value: 'Child', id_op: 'ly', amount: '4', price: '125000', name: 'Ticket' },
];
const gap = JSON.stringify({ 0: rows[0], 2: rows[1], 3: rows[2], 10: rows[3] });
t('1 a stored entry with gaps is the list of its rows, in order', parse(gap), rows);
t('1 the older storage (every quote escaped once more) too', parse(gap.replace(/"/g, '\\"')), rows);
t('1 a list stays as it is', parse(JSON.stringify(rows)), rows);
t('1 the settings stay an object', parse('{"emailSupporter":"a@b.test","0":{"x":1}}'), { 0: { x: 1 }, emailSupporter: 'a@b.test' });
t('1 an empty object stays an object', parse('{}'), {});
t('1 numbered texts stay an object (not rows)', parse('{"0":"a","1":"b"}'), { 0: 'a', 1: 'b' });
t('1 preserveEncoding gives the text back unchanged', parse(gap, true), gap);

const text = new Proxy({}, { get: (o, k) => String(k) });
const el = () => ({ style: {}, classList: { add() {}, remove() {}, contains: () => false }, setAttribute() {}, appendChild() {}, addEventListener() {}, dataset: {} });
const ctx = { window: { addEventListener() {}, location: { href: '' }, matchMedia: () => ({ matches: false, addEventListener() {} }) }, document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], createElement: el, body: el(), head: el(), documentElement: el(), readyState: 'complete' },
  console, setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0, navigator: { userAgent: '' }, localStorage: { getItem: () => null, setItem() {} }, sessionStorage: { getItem: () => null, setItem() {} },
  efb_var: { text, wp_lan: 'en_US', language: 'en_US', images: {}, rtl: 0 }, lan_name_emsFormBuilder: 'en-US', Intl, jQuery: () => ({ on() {}, ready() {} }), stock_state_efb: false,
  efbOrderOf: (x) => { const n = Number(x && x.amount); return Number.isFinite(n) ? n : 0; }, text_nr_efb: (v) => v, replaceContentMessageEfb: (v) => v };
ctx.globalThis = ctx;
vm.createContext(ctx);
vm.runInContext(fn, ctx);
vm.runInContext(fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/response-viewer-efb.js'), 'utf8'), ctx);
ctx.STORED = gap;
let html = '';
try { html = vm.runInContext('fun_emsFormBuilder_show_messages(efbParseJson(STORED), "admin", "", "T1", "2026-12-24 03:12:48")', ctx); } catch (e) { html = 'ERR ' + e.message; }
t('2 the viewer shows the answer, the choice and the paid amount', [html.includes('payer@example.test'), html.includes('Child'), /125,000/.test(html)], [true, true, true]);

const pub = fs.readFileSync(path.join(ROOT, 'includes/class-Emsfb-public.php'), 'utf8');
t('3 the paid submit stores a list', /\$filtered = array_unique\(array_merge\(\$validated_items, \$saved_payment_content\), SORT_REGULAR\);\s*\$filtered = array_values\(\$filtered\);/.test(pub), true);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
