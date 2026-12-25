/**
 * QA r21 O2 (decision 22): the payment box of an entry (the owner's Entries screen, its print, and the visitor's
 * Confirmation Code page: one viewer) showed stored names ("paypalcheckout · paypal") and "Status / Paid" in English
 * on a Persian site. The viewer now shows the names of the server's list (Emsfb\Payment_Row::names_map(), given to it
 * as efb_pay_names_efb): the gateway and the method as the add-on calls them, the status in the page's language.
 * Here: the viewer's box against Emsfb\Payment_Row::names() for the same rows in en, fa and ar (PHP and JS the same),
 * names are text (a label with markup is not run), a page without the list shows what is stored (as before), and the
 * boxes of the 29 stored row shapes (tests/pay-row-shapes-r20.json) that are not gateway rows do not change.
 * Run: node tests/test-pay-row-names-r21.js   (needs php)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const cp = require('child_process');
const ROOT = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n   expected ' + JSON.stringify(want) + '\n   got      ' + JSON.stringify(got))); };
const src = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/response-viewer-efb.js'), 'utf8');
const shapes = JSON.parse(fs.readFileSync(path.join(__dirname, 'pay-row-shapes-r20.json'), 'utf8'));

/** The viewer with a small page around it; `names` is what the server put in efb_pay_names_efb (undefined: nothing). */
function viewer(loc, names) {
  const el = () => ({ style: {}, classList: { add() {}, remove() {}, contains: () => false }, setAttribute() {}, appendChild() {}, addEventListener() {}, dataset: {} });
  const text = new Proxy({}, { get: (o, k) => (k === 'payUnknown' ? 'Unknown' : (k === 'payToman' ? '%s Toman' : String(k))) });
  const win = { addEventListener() {}, location: { href: '' }, matchMedia: () => ({ matches: false, addEventListener() {} }) };
  if (names !== undefined) win.efb_pay_names_efb = names;
  const ctx = { window: win, document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], createElement: el, body: el(), head: el(), documentElement: el(), readyState: 'complete' },
    console, setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0, navigator: { userAgent: '' }, localStorage: { getItem: () => null, setItem() {} }, sessionStorage: { getItem: () => null, setItem() {} },
    efb_var: { text, wp_lan: loc, language: loc, images: {}, rtl: 0 }, lan_name_emsFormBuilder: loc.replace('_', '-'), Intl, jQuery: () => ({ on() {}, ready() {} }), stock_state_efb: false,
    efbOrderOf: (i) => { const n = Number(i && i.amount); return Number.isFinite(n) ? n : 0; }, text_nr_efb: (v) => v, replaceContentMessageEfb: (v) => v };
  ctx.globalThis = ctx;
  vm.createContext(ctx);
  vm.runInContext(src, ctx);
  return (row) => vm.runInContext('fun_emsFormBuilder_show_messages(ROWS, "admin", "", "T1", "2026-12-24 03:12:48")', Object.assign(ctx, { ROWS: JSON.parse(JSON.stringify([
    { id_: 'a', type: 'text', name: 'Name', value: 'Sara', amount: 1 }, Object.assign({ id_: 'payment', type: 'payment', name: 'payment', amount: 0 }, row), { id_: 'w_link', type: 'w_link', value: 'https://site.test/p/', amount: -1 }])) }));
}
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
const unesc = (s) => String(s).replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&');
const box = (h) => { const m = h.match(/<div class="efb efb-msg-payment"[\s\S]*?<\/div><\/div>/); return m ? m[0] : ''; };
const cell = (h, cls) => { const m = h.match(new RegExp('class="[^"]*' + cls + '[^"]*"[^>]*>([\\s\\S]*?)</span>')); return m ? m[1].replace(/<[^>]+>/g, '').trim() : '(none)'; };
const label = (h, cls) => { const m = h.match(new RegExp('<span class="efb-msg-payment-label">([^<]*)</span><span class="[^"]*' + cls)); return m ? m[1] : (h.match(new RegExp('<span class="efb-msg-payment-label">([^<]*)</span><span class="efb-msg-payment-val"><span class="[^"]*' + cls)) || [])[1] || '(none)'; };

const php = (loc) => { const r = cp.spawnSync('php', [path.join(__dirname, 'test-pay-row-names-r21.php'), '--json', loc], { encoding: 'utf8' }); try { return JSON.parse(r.stdout); } catch (e) { return { err: String(r.stderr || r.stdout).slice(0, 300) }; } };
for (const loc of ['en_US', 'fa_IR', 'ar']) {
  const P = php(loc);
  if (!P.map) { t(`${loc}: PHP gives the list and the names`, P.err || 'no Payment_Row::names()', ''); continue; }
  const show = viewer(loc, P.map);
  for (const [name, row] of Object.entries(P.rows)) {
    const h = box(show(row)), n = P.names[name];
    t(`${loc}, ${name}: gateway and method as in PHP`, unesc(cell(h, 'efb-msg-payment-gw')), n.gateway + (n.method ? ' · ' + n.method : ''));
    t(`${loc}, ${name}: status as in PHP`, unesc(cell(h, 'efb-msg-payment-st')), n.status);
  }
  const h = box(show(P.rows['paypal, paid']));
  t(`${loc}: the labels of the two lines are the list's`, [label(h, 'efb-msg-payment-gw'), label(h, 'efb-msg-payment-st')], [P.map.p, P.map.t]);
  const mk = box(show(P.rows['a gateway named with markup']));
  t(`${loc}: a name with markup is shown as text, not run`, [/<b>|<i>/.test(mk), cell(mk, 'efb-msg-payment-gw')], [false, esc('<b>Pay & Go</b>') + ' · ' + esc('<i>Card</i>')]);
}
const P = php('en_US');
if (P.map) {
  // a page without the list (an older page in a cache): what is stored, as before
  const bare = viewer('en_US', undefined);
  t('no list: the stored names', [cell(box(bare(P.rows['stripe, card, paid'])), 'efb-msg-payment-gw'), cell(box(bare(P.rows['stripe, card, paid'])), 'efb-msg-payment-st')], ['stripecheckout · card', 'paid']);
  t('no list: a method that repeats the gateway is not shown twice', cell(box(bare(P.rows['paypal, paid'])), 'efb-msg-payment-gw'), 'paypalcheckout');
  t('no list: the labels', [label(box(bare(P.rows['paypal, paid'])), 'efb-msg-payment-gw'), label(box(bare(P.rows['paypal, paid'])), 'efb-msg-payment-st')], ['payment', 'Status']);
  t('no gateway kept: an empty line, never "undefined"', /undefined|NaN|\[object/.test(box(bare(P.rows['no gateway, no status'])) + box(viewer('en_US', P.map)(P.rows['values that are not text']))), false);
  for (const junk of [null, 7, 'x', [], { g: 7, m: 'x', s: [], t: {}, p: 9 }, { g: { paypalcheckout: { a: 1 } }, m: { paypalcheckout: 'x' }, s: { paid: 5 } }]) {
    const hh = box(viewer('en_US', junk)(P.rows['paypal, paid']));
    t(`a list that is not a list (${JSON.stringify(junk)}): the stored names`, [cell(hh, 'efb-msg-payment-gw'), cell(hh, 'efb-msg-payment-st')], ['paypalcheckout', 'paid']);
  }
  // the 29 stored shapes: gateway rows get their names, every other box is the same with and without the list
  const withList = viewer('fa_IR', php('fa_IR').map), without = viewer('fa_IR', undefined);
  let same = 0, named = 0; const diff = [];
  for (const c of shapes) {
    const a = box(withList(c.row)), b = box(without(c.row));
    if (c.row.pay_uid) { if (cell(a, 'efb-msg-payment-gw') !== '(none)' && !/undefined/.test(a)) named++; else diff.push(c.name); }
    else if (a === b && a !== '') same++; else diff.push(c.name);
  }
  t('29 stored shapes: gateway rows are named, the other boxes do not change', [same + named, diff], [shapes.length, []]);
  t('29 stored shapes: the amount is the same with the list', shapes.map((c) => cell(box(withList(c.row)), 'efb-msg-payment-amount')), shapes.map((c) => cell(box(without(c.row)), 'efb-msg-payment-amount')));
}
// the server hands the list to the viewer: before its script, on the admin screens and on the visitor's page
const boot = fs.readFileSync(path.join(ROOT, 'includes/payments/payments-efb.php'), 'utf8');
t('payments-efb.php gives the viewer the list (admin and page), with markup-safe JSON', [/wp_add_inline_script\( 'efb-response-viewer-js', 'window\.efb_pay_names_efb=' \. wp_json_encode\( \\Emsfb\\Payment_Row::names_map\(\), JSON_HEX_TAG \| JSON_HEX_AMP/.test(boot), /add_action\( 'admin_enqueue_scripts', \$efb_pay_names, 99 \)/.test(boot), /add_action\( 'wp_print_footer_scripts', \$efb_pay_names, 1 \)/.test(boot)], [true, true, true]);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
