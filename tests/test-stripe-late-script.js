/**
 * Release 4.4.0: the script of the older Stripe card field moved to the Stripe add-on. A page stored before the update
 * (a cache) still asks for it at its old address, and its Pay Now button did nothing and said nothing. core-efb.js then
 * loads it from the add-on; when that is not there either, the visitor reads that the page has to be refreshed.
 *
 * Run: node tests/test-stripe-late-script.js
 */
const fs = require('fs');
const vm = require('vm');
const src = fs.readFileSync(__dirname + '/../public/assets/js/core-efb.js', 'utf8');
let passed = 0, failed = 0;
const t = (name, got, want = true) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name}${ok ? '' : ': ' + JSON.stringify(got)}`); };

t('a Stripe form whose script is missing asks for it', /getway == "stripe"[^\n]*else efb_stripe_late_efb\(form_id\)/.test(src));
const fn = (src.match(/^function efb_stripe_late_efb\([\s\S]*?^}/m) || [''])[0];
t('the function is there', fn !== '');
const run = (address, loads) => {
  const box = { attr: {}, style: { display: 'none' }, textContent: '', setAttribute(k, v) { this.attr[k] = v; } };
  const added = [], started = [];
  const old = address ? { src: address } : null;
  const ctx = {
    document: { querySelector: (q) => /^script/.test(q) ? (old && /\/public\/assets\/js\/stripe_pay-efb\.js/.test(old.src) ? old : null) : box, createElement: () => ({}), head: { appendChild: (s) => added.push(s) } },
    efb_var: { text: { somethingWentWrongPleaseRefresh: 'Please refresh the page' } },
  };
  vm.createContext(ctx);
  vm.runInContext(fn + ';efb_stripe_late_efb(5);efb_stripe_late_efb(5);', ctx);
  added.forEach((s) => { if (loads) { ctx.post_api_stripe_apay_efb = (id) => started.push(id); s.onload(); } else s.onerror(); });
  return { urls: added.map((s) => s.src), started, box };
};
if (fn) {
  const old = 'https://a.test/wp-content/plugins/easy-form-builder//public/assets/js/stripe_pay-efb.js?ver=1';
  let r = run(old, true);
  t('it is loaded once, from the add-on', r.urls, ['https://a.test/wp-content/plugins/easy-form-builder/vendor/stripe/assets/js/stripe_pay-efb.js?ver=1']);
  t('then the card field starts', r.started, [5]);
  t('and nothing is said', r.box.textContent, '');
  r = run(old, false);
  t('not there: the visitor is told to refresh the page, also a screen reader', [r.box.textContent, r.box.style.display, r.box.attr.role], ['Please refresh the page', 'block', 'alert']);
  r = run('https://a.test/wp-content/plugins/easy-form-builder/vendor/stripe/assets/js/stripe_pay-efb.js', false);
  t('a page of this version is left alone', [r.urls, r.box.textContent], [[], '']);
}
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
