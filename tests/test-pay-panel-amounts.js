/**
 * QA of every field type, "numbers" (money-03): amounts and percentages of the payment field's panel.
 *
 * Tax "21%", a fixed amount "12,50", a fee "0,30" and "2,9%" were dropped without a word, together with the good values from
 * before. Now they are read as a person writes them; what is no such number is said at the box and the old value stays; only
 * an emptied box (or a tax / fee of 0) takes the value away. Typed key by key in Chromium with the shipped scripts.
 *
 * Run: node tests/test-pay-panel-amounts.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const JS = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');

(async () => {
  const browser = await L.launch();
  const p = await browser.newPage();
  const errs = [];
  p.on('pageerror', (e) => errs.push(e.message));
  await p.goto('about:blank');
  await p.evaluate(() => {
    window.efb_var = { text: { mskFormat_: 'The %1$s field is not in the correct format (example: %2$s).', mxcplen: 'At most NN' }, pay: { gateways: { gwa: { label: 'GWA', mode: 'test', configured: { test: true }, currencies: [], logos: [], methods: [['card', 'Card']], recurring: { intervals: ['charge', 'month'], count: 'efb', trial: true, setup_fee: true } } }, text: { btn: 'Pay %amount%' }, labels: {}, locale: 'en_US', mobile: true } };
    window.valj_efb = [{ type: 'payment', currency: 'USD', paymentmethod: 'month', pay_tax_rate: '20', pay_fee_fixed: '0.30', pay_fee_pct: '2.9', pay_setup_fee: '5', pay_trial_days: '14' }, { id_: 'em1', type: 'email', name: 'Mail' }, { id_: 'pf', type: 'gwa', name: 'Pay', pf_amount: 'donation', pf_fixed: '10', pf_min: '5', pf_max: '500', pf_default: '20', pf_presets: '5,10,20' }];
  });
  for (const f of ['public/assets/js/inline-efb.js', 'public/assets/js/payment-core-efb.js', 'includes/admin/assets/js/payment-field-efb.js']) await p.addScriptTag({ content: JS(f) });
  await p.evaluate(() => { document.body.innerHTML = window.efbPayPanelEfb(2); document.querySelectorAll('details').forEach((d) => { d.open = true; }); });
  const key = async (k, v) => {
    const b = p.locator(`[data-efb-pf="${k}"]`);
    if (!(await b.count())) return null;
    await b.click(); await p.keyboard.press('Control+A'); await p.keyboard.press('Delete'); if (v) await p.keyboard.type(v); await p.keyboard.press('Tab');
    return p.evaluate(([k]) => { const e = document.querySelector(`[data-efb-pf="${k}"]`), n = k.replace('0:', ''), er = document.getElementById(e.id + 'Err'); return { box: e.value, kept: (k === n ? valj_efb[2] : valj_efb[0])[n], bad: e.getAttribute('aria-invalid') === 'true' && e.classList.contains('border-danger'), msg: er ? er.textContent : '', tied: !er || e.getAttribute('aria-describedby') === er.id }; }, [k]);
  };
  const good = async (k, v, w) => { const r = await key(k, v); check(`${k} "${v}" is kept as ${w}`, r && r.box === w && r.kept === w && !r.bad && r.msg === '', r); };
  const bad = async (k, v, old, re) => { const r = await key(k, v); check(`${k} "${v}": said at the box, ${old} stays`, r && r.kept === old && r.bad && r.tied && re.test(r.msg), r); };
  await good('0:pay_tax_rate', '21%', '21');
  await good('0:pay_tax_rate', '۹٫۵٪', '9.5');
  await good('0:pay_fee_pct', '2,9%', '2.9');
  await good('0:pay_fee_fixed', '0,30', '0.30');
  await good('pf_fixed', '12,50', '12.50');
  await good('pf_fixed', '€ 1.250,50', '1250.50');
  await good('pf_min', '2,5', '2.5');
  await good('pf_max', "1'500", '1500');
  await good('pf_default', '۱۲٫۵', '12.5');
  await good('0:pay_setup_fee', '9,90', '9.90');
  await good('pf_presets', '5, 12,50, 20', '5,12.50,20');
  await good('pf_presets', '5,10,20', '5,10,20');
  await good('pf_presets', '12,50; 25', '12.50,25');
  await bad('pf_presets', '5, ten, 20', '12.50,25', /not in the correct format/);
  await bad('pf_fixed', '1,500', '1250.50', /example: 1500\.00 \/ 1\.50/);
  await bad('pf_fixed', '1.500', '1250.50', /example: 1500\.00 \/ 1\.50/);
  await p.evaluate(() => { valj_efb[0].currency = 'JPY'; });
  await good('pf_fixed', '1,500', '1500');
  await good('pf_presets', '1,500, 2,000', '1500,2000');
  await bad('pf_fixed', '12.50', '1500', /example: 1250\)/);
  await p.evaluate(() => { valj_efb[0].currency = 'KWD'; });
  await good('pf_fixed', '1.250', '1.250');
  await bad('pf_fixed', '1,250', '1.250', /example: 1250\.000 \/ 1\.250/);
  await p.evaluate(() => { valj_efb[0].currency = 'USD'; });
  await good('pf_fixed', '1.250,50', '1250.50');
  await good('pf_presets', '12,50; 25', '12.50,25');
  await bad('pf_fixed', 'about 12', '1250.50', /not in the correct format/);
  await bad('0:pay_tax_rate', '200', '9.5', /At most 100/);
  await bad('0:pay_fee_pct', '21', '2.9', /At most 20/);
  await good('0:pay_fee_pct', '3', '3');
  await bad('0:pay_trial_days', '900', '14', /At most 365/);
  let h = await key('mobile_pf_hide', 'summary, logo');
  check('hide on phones: a word that is none of the parts is said, the others are kept', h && h.kept === 'summary' && h.bad && h.tied && /example: summary, logos/.test(h.msg), h);
  h = await key('mobile_pf_hide', 'Summary، logos');
  check('hide on phones: right words, a Persian comma too', h && h.kept === 'summary,logos' && !h.bad && h.msg === '', h);
  let r = await key('0:pay_tax_rate', '');
  check('an emptied box takes the tax away', r.kept === undefined && r.box === '' && !r.bad, r);
  r = await key('0:pay_fee_fixed', '0');
  check('a fee of 0 is no fee', r.kept === undefined && r.box === '' && !r.bad, r);
  check('no script error', errs.length === 0, errs);
  await browser.close();
  done();
})();
