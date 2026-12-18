/**
 * QA round 8 C1 (G1-4, decision 22). The settings panel of the older Persia Pay field (add-ons
 * persiapay/assets/js/persiapay-builder-efb.js) warns when a priced choice is below the field's minimum, as the new
 * ZarinPal field's panel does. The minimum is not written in the script: it is the ZarinPal gateway's IRR minimum
 * (efb_var.pay.gateways.zarinpalgate.supports.min_minor.IRR, from zarinPalEFB::MIN_AMOUNT). The words are core's
 * wOptMin phrase. Without the payment framework (no efb_var.pay) the panel is drawn as before.
 *
 * Run: EFB_ADDONS_REPO=/path/to/vendores-efb node tests/test-persiapay-old-panel-min-r8.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
let addons = process.env.EFB_ADDONS_REPO;
if (!addons) { try { addons = path.dirname(fs.realpathSync(path.join(__dirname, '..', 'vendor/stripe'))); } catch (e) { addons = ''; } }
const ppFile = path.join(addons, 'persiapay/assets/js/persiapay-builder-efb.js');
if (!addons || !fs.existsSync(ppFile)) { console.log('[SKIP] needs the add-ons in vendor/ (persiapay)'); process.exit(0); }
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

const pp = fs.readFileSync(ppFile, 'utf8');
const coreJs = fs.readFileSync(path.join(__dirname, '..', 'public/assets/js/payment-core-efb.js'), 'utf8');
const WOPT = '%1$s accepts payments from %2$s. The choice "%3$s" costs %4$s: a visitor who chooses only it cannot pay. Raise its price or choose another gateway.';

function draw(cur, prices, opts) {
  opts = opts || {};
  const rows = [{ type: 'payment', currency: cur, persiaPay: 'zarinPal' }, { id_: 'rad', type: 'payRadio', name: 'Plan' }];
  prices.forEach((p, i) => rows.push({ id_: 'o' + i, type: 'option', parent: 'rad', value: ['Small', 'Large <b>', 'Gift'][i], price: p }));
  rows.push({ id_: 'pp', type: 'persiaPay', name: 'Pay' });
  const ctx = { valj_efb: rows, iconMarginGlobal: 'ms-2', efb_var: { text: { currency: 'Currency', paymentGateway: 'Payment gateway' }, rtl: 1, language: 'fa_IR' } };
  if (!opts.noPay) ctx.efb_var.pay = { gateways: { zarinpalgate: { label: 'ZarinPal', supports: { min_minor: { IRR: 499900, IRT: 50000 } } } }, labels: { wOptMin: opts.phrase || WOPT }, locale: 'en' };
  ctx.window = ctx;
  vm.createContext(ctx);
  if (!opts.noPay) vm.runInContext(coreJs, ctx);
  vm.runInContext(pp + '\nout = window.efbFieldPanels.persiaPay(2, "efbIdset", {dataset:{tag:"persiaPay"}});', ctx);
  return ctx.out;
}
const warn = (html) => { const m = /<div[^>]*efb-pp-min[^>]*>([\s\S]*?)<\/div>/.exec(html); return m ? m[0] : ''; };

let h = draw('irr', ['3000', '90000']);
t('IRR, a choice of 3,000: the panel shows a warning', warn(h) !== '', h);
t('the warning names ZarinPal, the minimum 4,999, the choice and its price', /ZarinPal/.test(warn(h)) && /4,999/.test(warn(h)) && /Small/.test(warn(h)) && /3,000/.test(warn(h)), warn(h));
t('it is announced (role=status); an English phrase reads left to right even on fa_IR', /role="status"/.test(warn(h)) && /dir="ltr"/.test(warn(h)), warn(h));
t('the names and amounts put into it are isolated (<bdi>)', (warn(h).match(/<bdi>/g) || []).length === 4, warn(h));
const fa = draw('irr', ['3000'], { phrase: '%1$s از %2$s پرداخت می‌پذیرد. گزینهٔ «%3$s» %4$s است.' });
t('a Persian phrase reads right to left', /dir="rtl"/.test(warn(fa)) && /<bdi>Small<\/bdi>/.test(warn(fa)), warn(fa));
h = draw('irr', ['90000', '2000']);
t('the choice name is escaped (no markup from a choice name)', /Large &lt;b&gt;/.test(warn(h)) && !/Large <b>/.test(warn(h)), warn(h));
t('IRR, every choice at 4,999 or more: no warning', warn(draw('irr', ['4999', '90000'])) === '');
t('a free choice (0) is not a payment: no warning', warn(draw('irr', ['0', '90000'])) === '');
t('IRT, a choice of 600: warned (the old field refuses under 4,999 of the form\'s units)', /600/.test(warn(draw('irt', ['600']))), warn(draw('irt', ['600'])));
const before = draw('irr', ['90000'], { noPay: true });
t('without the payment framework the panel is drawn as before (no warning, no error)', typeof before === 'string' && before.indexOf('paymentPersianPayEl') !== -1 && warn(before) === '');
t('the minimum is not written in the script (it comes from the gateway)', !/4999|499900/.test(pp));

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
