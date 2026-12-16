/**
 * QA round 6 G1-6: the fee note of the builder's payment field. Before, a red note in the Amount section told the
 * owner to "use the optional 'cover the fee' setting", which does not exist. Now there is one note, about the fee
 * settings that do exist (Fixed fee, Fee %): it sits right under them, is a neutral note (a warning icon, not red
 * error text), shows only when a fee is set on a form in an EEA / UK currency, and names no other option.
 * Runs core's payment-core-efb.js and payment-field-efb.js in Chromium. No network.
 *
 * Run: node tests/test-pay-fee-note.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }

const ROOT = path.join(__dirname, '..');
const JS = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) {
      const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell');
      if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe });
    }
    throw e;
  }
}

(async () => {
  const browser = await launch();
  const bp = await browser.newPage();
  await bp.goto('about:blank');
  const render = (cur, f0) => bp.evaluate(([cur, f0]) => {
    window.efb_var = { pay: { gateways: { gwa: { label: 'GWA', mode: 'test', configured: { test: true }, currencies: [], logos: [], methods: [['card', 'Card']] } }, text: { btn: 'Pay %amount%' }, labels: {}, locale: 'en_US', mobile: false } };
    window.valj_efb = [Object.assign({ type: 'payment', currency: cur }, f0), { id_: 'em1', type: 'email', name: 'Mail' }, { id_: 'pf', type: 'gwa', name: 'Pay' }];
    document.body.innerHTML = window.efbPayPanelEfb(2);
    const all = document.body.textContent;
    const fee = document.getElementById('efbPfFeeEuEl');
    const pct = document.getElementById('efbPfFeePctEl');
    const lab = document.getElementById('efbPfFeeLabelEl');
    const follows = (a, b) => !!(a && b && (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING));
    return {
      cover: /cover the fee/i.test(all),
      red: [...document.querySelectorAll('.text-danger')].map((e) => e.textContent).filter((x) => /fee/i.test(x)),
      fee: fee ? { hidden: fee.hidden, role: fee.getAttribute('role'), danger: fee.classList.contains('text-danger'), icon: !!fee.querySelector('i[aria-hidden="true"]'), text: fee.textContent.trim(), afterInputs: follows(pct, fee) && follows(lab, fee), nextIsHelp: /^Order: the discount/.test(fee.nextElementSibling ? fee.nextElementSibling.textContent : '') } : null,
      notes: [...document.querySelectorAll('[role=note]')].filter((e) => /fee/i.test(e.textContent)).length,
    };
  }, [cur, f0 || {}]);
  await bp.evaluate(() => { window.efb_var = { pay: { gateways: { gwa: {} } } }; });
  await bp.addScriptTag({ content: JS('public/assets/js/payment-core-efb.js') });
  await bp.addScriptTag({ content: JS('includes/admin/assets/js/payment-field-efb.js') });

  const eurNone = await render('EUR');
  t('1 no text names a "cover the fee" setting (it does not exist)', eurNone.cover === false, eurNone.cover);
  t('1 no red (error) text about fees', eurNone.red.length === 0, eurNone.red);
  t('1 one fee note, about the fee settings that exist; hidden while no fee is set', !!eurNone.fee && eurNone.notes === 1 && eurNone.fee.hidden === true, eurNone);
  const eurFee = await render('EUR', { pay_fee_pct: '2' });
  t('2 with a fee on a EUR form: the note shows, right under the fee inputs (before the order help)', eurFee.fee && eurFee.fee.hidden === false && eurFee.fee.afterInputs === true && eurFee.fee.nextIsHelp === true, eurFee.fee);
  t('2 a neutral note: role=note, a warning icon (hidden from screen readers), not text-danger', eurFee.fee && eurFee.fee.role === 'note' && eurFee.fee.icon === true && eurFee.fee.danger === false, eurFee.fee);
  t('2 it says what the rule is and to use a fee only where allowed', eurFee.fee && /EU and the UK/.test(eurFee.fee.text) && /only where your local rules allow/.test(eurFee.fee.text), eurFee.fee && eurFee.fee.text);
  const gbp = await render('GBP', { pay_fee_fixed: '1' });
  t('3 GBP (the UK) with a fee: the note shows', gbp.fee && gbp.fee.hidden === false);
  const usd = await render('USD', { pay_fee_fixed: '1' });
  t('3 USD: no EU note', usd.fee === null && usd.notes === 0, usd);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
