/**
 * QA r9 A4 (critic C1; decisions 22 and 23), the browser side. The older Persia Pay field sends ZarinPal a Toman (IRT)
 * form's numbers as rials, a tenth of the price shown.
 *  - Builder: the field's settings say so with an example from the form (a choice's Toman price and what ZarinPal
 *    takes), announced (role=status), in the phrase's own direction, with one button that switches the saved form to
 *    the new ZarinPal field keeping Toman (after a confirmation; REST migrate with keep_toman; then the builder reloads).
 *    No button for a form never saved; nothing on an IRR form.
 *  - Visitor: the pay box of such a form shows the amount ZarinPal takes, in rials and in Toman in brackets.
 * Run: EFB_ADDONS_REPO=/path/to/vendores-efb node tests/test-persiapay-irt-tenth-r9.js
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
const visitorJs = fs.readFileSync(path.join(addons, 'persiapay/persia_pay-efb.js'), 'utf8');
const coreJs = fs.readFileSync(path.join(__dirname, '..', 'public/assets/js/payment-core-efb.js'), 'utf8');
const L = {
  wOptMin: '%1$s accepts payments from %2$s. The choice "%3$s" costs %4$s.',
  wLegacyToman: 'This older field charges rials, a tenth of the Toman price shown: %1$s is charged as %2$s. The new ZarinPal field charges the prices shown.',
  wLegacyTomanBtn: 'Switch to the new ZarinPal field', wLegacyTomanAsk: 'Switch this form?',
};
function draw(cur, prices, opts) {
  opts = opts || {};
  const rows = [{ type: 'payment', currency: cur, persiaPay: 'zarinPal' }, { id_: 'rad', type: 'payRadio', name: 'Plan' }];
  prices.forEach((p, i) => rows.push({ id_: 'o' + i, type: 'option', parent: 'rad', value: ['Adult', 'Child'][i], price: p }));
  rows.push({ id_: 'pp', type: 'persiaPay', name: 'Pay' });
  const calls = { fetch: [], reload: 0, confirm: 0 };
  const ctx = { valj_efb: rows, iconMarginGlobal: 'ms-2', form_ID_emsFormBuilder: opts.fid === undefined ? 12 : opts.fid, _efb_nonce_: 'n0nce',
    efb_var: { text: { currency: 'Currency', paymentGateway: 'Payment gateway' }, rtl: 1, language: 'fa_IR', legacy_gw: { moves: { rest: 'https://site.test/wp-json/Emsfb/v1/payments/legacy-migration' } },
      pay: { gateways: { zarinpalgate: { label: 'ZarinPal', supports: { min_minor: { IRR: 499900, IRT: 50000 } } } }, labels: Object.assign({}, L, opts.labels || {}), locale: 'en', text: { toman: '%s Toman' } } },
    confirm: () => { calls.confirm++; return opts.confirm !== false; },
    fetch: (u, o) => { calls.fetch.push([u, JSON.parse(o.body), o.headers['X-WP-Nonce']]); return Promise.resolve({ json: () => Promise.resolve({ ok: true }) }); },
    location: { reload: () => { calls.reload++; } } };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(coreJs, ctx);
  vm.runInContext(pp + '\nout = window.efbFieldPanels.persiaPay(2, "efbIdset", {dataset:{tag:"persiaPay"}});', ctx);
  return { html: ctx.out, ctx, calls };
}
const box = (html) => { const m = /<div[^>]*efb-pp-toman[\s\S]*?<\/div>/.exec(html); return m ? m[0] : ''; };

(async () => {
  let d = draw('irt', ['250000', '125000']);
  const w = box(d.html);
  t('IRT: the old field\'s settings warn that it charges a tenth', w !== '', d.html);
  t('the example is the cheapest choice: 125,000 Toman shown, IRR 125,000 (12,500 Toman) charged', /125,000 Toman/.test(w) && /IRR\s?125,000/.test(w) && /12,500 Toman/.test(w), w);
  t('announced (role=status); an English phrase reads left to right; the amounts are isolated (<bdi>)', /role="status"/.test(w) && /dir="ltr"/.test(w) && (w.match(/<bdi>/g) || []).length === 2, w);
  t('one button: switch to the new ZarinPal field (a real <button>)', /<button type="button"[^>]*efb-pp-toman-btn[^>]*>Switch to the new ZarinPal field<\/button>/.test(w), w);
  const fa = draw('irt', ['125000'], { labels: { wLegacyToman: 'این فیلد قدیمی ریال می‌گیرد: %1$s به‌صورت %2$s پرداخت می‌شود.' } });
  t('a Persian phrase reads right to left', /dir="rtl"/.test(box(fa.html)), box(fa.html));
  // The click: confirmation, then the move with keep_toman, then the builder reloads.
  const btn = { disabled: false, attrs: { 'data-id': '12' }, getAttribute(k) { return this.attrs[k]; }, setAttribute(k, v) { this.attrs[k] = v; }, removeAttribute(k) { delete this.attrs[k]; }, parentNode: { querySelector: () => ({ textContent: '' }) } };
  d.ctx.efbPpTomanSwitch(btn);
  await new Promise((r) => setTimeout(r, 20));
  t('the click asks first, then sends form 12 with keep_toman to .../migrate with the REST nonce', d.calls.confirm === 1 && d.calls.fetch.length === 1 && /\/legacy-migration\/migrate$/.test(d.calls.fetch[0][0]) && d.calls.fetch[0][1].form_id === 12 && d.calls.fetch[0][1].keep_toman === true && d.calls.fetch[0][2] === 'n0nce', d.calls);
  t('... and reloads the builder when it is done', d.calls.reload === 1, d.calls);
  const no = draw('irt', ['125000'], { confirm: false });
  no.ctx.efbPpTomanSwitch(Object.assign({}, btn, { disabled: false }));
  t('Cancel in the confirmation changes nothing (no request)', no.calls.fetch.length === 0, no.calls);
  t('a form never saved: the warning without the button', box(draw('irt', ['125000'], { fid: 0 }).html) !== '' && !/efb-pp-toman-btn/.test(draw('irt', ['125000'], { fid: 0 }).html));
  t('IRR: no such warning', box(draw('irr', ['250000']).html) === '');

  // Visitor: the pay box of an IRT form.
  const el = { innerHTML: '' };
  const vctx = { location: { search: '' }, URLSearchParams, localStorage: { getItem: () => null }, efb_pay_vars: { locale: 'en', text: { toman: '%s Toman' } },
    document: { getElementById: () => null, querySelectorAll: (s) => (s === '.efb-pp-charged' ? [el] : []) } };
  vctx.window = vctx;
  vm.createContext(vctx);
  vm.runInContext(coreJs, vctx);
  vm.runInContext(visitorJs, vctx);
  vm.runInContext('fun_total_pay_persiaPay_efn(125000)', vctx);
  t('visitor, IRT: the pay box shows what ZarinPal takes: IRR 125,000 (12,500 Toman)', /IRR\s?125,000/.test(el.innerHTML) && /12,500 Toman/.test(el.innerHTML), el.innerHTML);
  // The visitor page of the older field may load without the payment core, with WordPress's locale name (fa_IR).
  for (const wl of ['fa_IR', 'en_US']) {
    const e2 = { innerHTML: '' }, errs = [];
    const c2 = { location: { search: '' }, URLSearchParams, Intl, efb_var: { wp_lan: wl },
      document: { getElementById: () => null, querySelectorAll: (s) => (s === '.efb-pp-charged' ? [e2] : []) } };
    c2.window = c2;
    vm.createContext(c2);
    vm.runInContext(visitorJs, c2);
    try { vm.runInContext('fun_total_pay_persiaPay_efn(125000)', c2); } catch (e) { errs.push(String(e)); }
    t('visitor without the payment core, locale ' + wl + ': no error, the rial amount and the Toman in brackets', !errs.length && /125|۱۲۵/.test(e2.innerHTML) && /(IRR|ریال|﷼)/.test(e2.innerHTML) && /\(.*(12|۱۲).*\)/.test(e2.innerHTML), errs.concat(e2.innerHTML));
  }
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
