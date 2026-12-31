/**
 * QA round 6 G1-2: pressing Pay with nothing chosen never wipes the form. The page's own quote says "no amount"
 * (and no logic rule computes a price the page cannot see): the field's status line says "There is nothing to pay
 * yet. Please choose an amount.", focus goes to the first choice (or the first suggested amount of a donation),
 * and no payments/create request is sent. A refusal the visitor can fix (no_amount, invalid_selection, coupon_*,
 * payer_*, quote_changed, below_min / above_max, …) is shown beside Pay with the button enabled again and the
 * form kept; only a final state (e.g. gateway_error) goes to the form's result view (response_fill_form_efb).
 * An amount from a calculation without a result is said the same way, at Pay with the calculation's name.
 * Runs core's payment-core-efb.js + payment-runtime-efb.js and the field CSS in Chromium at 375 px, English
 * (left to right) and Persian (right to left). No network.
 *
 * Run: node tests/test-pay-nothing-chosen.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }

const ROOT = path.join(__dirname, '..');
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

/** Core's Field::html() for the mock gateway's field (the markup the page really gets). */
function markup(donation) {
  const php = `
define('ABSPATH', '/');
function __($s, $d = null) { return $s; } function add_action() {} function apply_filters($h, $v) { return $v; }
require '${ROOT}/includes/payments/class-Emsfb-payment-money.php';
require '${ROOT}/includes/payments/payment-field-functions-efb.php';
$row = array('id_' => 'pf', 'type' => 'efbmock', 'name' => 'Pay'${donation ? ", 'pf_amount' => 'donation', 'pf_presets' => '10,20', 'pf_other' => '1'" : ''});
$r = \\Emsfb\\Payments\\Field::resolve($row, array('button_color' => 'btn-darkb'), array('methods' => array(), 'logos' => array()));
echo \\Emsfb\\Payments\\Field::html($r, \\Emsfb\\Payments\\Field::texts($row, 'en_US', array('btn' => 'Pay %amount%', 'secure' => 'Secure', 'summary' => 'Summary', 'methods' => 'Methods', 'test' => 'Test', 'total' => 'Total', 'amount' => 'Amount', 'other' => 'Other amount')), array('id' => 'pf', 'gateway' => 'efbmock', 'form_id' => '7', 'label' => 'Pay', 'test' => false));`;
  return execFileSync('php', ['-r', php]).toString();
}

const NOAMT = 'There is nothing to pay yet. Please choose an amount.';
function page(opts) {
  const asset = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8');
  const form = [{ type: 'payment', currency: 'EUR', getway: 'efbmock', steps: 1 }, { type: 'step', id_: '1', step: 1 },
    { id_: 'rad', type: 'payRadio', name: 'Plan', step: 1, required: '1' }, { id_: 'ro1', parent: 'rad', type: 'option', value: 'Adult', price: '25' },
    { id_: 'ro2', parent: 'rad', type: 'option', value: 'Child', price: '12.5' },
    { id_: 'pf', type: 'efbmock', name: 'Pay', step: 1, pf_amount: opts.donation ? 'donation' : '', pf_presets: opts.donation ? '10,20' : '', pf_other: opts.donation ? '1' : '' }];
  if (opts.logic) form[0].logic_rules = [{ id: 'r1', enabled: true, conditions: { items: [{ field: 'rad' }] }, actions: [{ type: 'calculate', target: 'prc' }] }], form.push({ id_: 'prc', type: 'prcfld', name: 'Price', step: 1 });
  if (opts.calc) form.splice(2, 3, { id_: 'tot', type: 'calc', name: 'Total', step: 1, calc_as_price: '1', formula: '100/{n}' });
  const rtl = opts.lang === 'fa';
  return `<!doctype html><html lang="${rtl ? 'fa' : 'en'}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>${asset('public/assets/css/payment-field-efb.css')}</style><style>body{margin:0;padding:16px;font-family:sans-serif}</style></head><body>
<div id="body_efb_7"><fieldset data-step="step-1-efb"><div id="rad"><div id="rad_options" role="radiogroup"><small id="rad_-message" style="display:none"></small>
<label><input type="radio" name="rad" id="ro1" value="Adult"> Adult</label> <label><input type="radio" name="rad" id="ro2" value="Child"> Child</label></div></div>
${opts.calc ? `<div id="tot"${opts.calc === 'hidden' ? ' class="d-none" style="display:none"' : ''}><span id="tot_labG">Total</span><output id="tot_out"></output></div>` : ''}${markup(!!opts.donation)}<button type="button" id="btn_send_efb" style="display:none">Send</button></fieldset><div id="efb-final-step">final</div></div>
<script>var valj_efb_new=[{id:7,form_structer:${JSON.stringify(form)}}];var sendBack_emsFormBuilder_pub=${JSON.stringify(opts.rows || [])};
${opts.calc ? "var efb_var={text:{calcErr:'No result from these answers.'}};window.EFBCalc={evaluateForm:function(){return {tot:{ok:false,value:''}};}};" : ''}
var efb_pay_vars={rest:'/',locale:'${rtl ? 'fa_IR' : 'en_US'}',gateways:{efbmock:{label:'Test',mode:'test',flows:['redirect'],min_minor:{},max_minor:{},currencies:[]}},text:{noAmount:${JSON.stringify(NOAMT)},noScript:'Not now'}};
window.T_={sent:0,filled:[],steps:[]};window.T_answer=${JSON.stringify(opts.answer || null)};
function fun_sendBack_emsFormBuilder(r){sendBack_emsFormBuilder_pub.push(r);}
function response_fill_form_efb(res, fid){T_.filled.push(res.data.m);document.getElementById('body_efb_7').innerHTML='<h3>Error</h3>';}
function efb_go_to_step_direct(fid, n){T_.steps.push(n);}
async function efb_fetch_public_request_efb(url, opt){T_.sent++;return {json:async()=>({success:true,data:T_answer})};}
document.getElementById('btn_send_efb').addEventListener('click',function(){EFBPay.submit({sid:'s'},'7');});</script>
<script>${asset('public/assets/js/payment-core-efb.js')}</script>
<script>${asset('public/assets/js/payment-runtime-efb.js')}</script></body></html>`;
}

const read = (p) => p.evaluate(() => {
  const pf = document.querySelector('.efb-pf'), st = pf && pf.querySelector('[data-pf-status]'), btn = pf && pf.querySelector('[data-pf-pay]'), a = document.activeElement;
  return { kept: !!pf, status: st ? st.textContent : '', role: st ? st.getAttribute('role') : '', kind: st ? st.className : '', disabled: btn ? btn.disabled : null,
    focus: a ? (a.id || a.getAttribute('data-pf-preset') || '') : '', sent: T_.sent, filled: T_.filled, scrollX: document.documentElement.scrollWidth - window.innerWidth,
    near: !!(st && btn && Math.abs(st.getBoundingClientRect().top - btn.getBoundingClientRect().bottom) < 120) };
});

(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 800 } });
  const p = await ctx.newPage();
  await ctx.route('**/*', (r) => r.abort());
  const errs = [];
  p.on('pageerror', (e) => errs.push(String(e)));
  for (const lang of ['en', 'fa']) {
    await p.setContent(page({ lang }));
    await p.waitForTimeout(150);
    await p.click('[data-pf-pay]');
    await p.waitForTimeout(300);
    let s = await read(p);
    t(`${lang} 375: Pay with nothing chosen keeps the form (no result view)`, s.kept && s.filled.length === 0, s);
    t(`${lang} 375: no payments/create request is sent`, s.sent === 0, s.sent);
    t(`${lang} 375: the status line beside Pay says there is nothing to pay yet (role=status, error style)`, s.status === NOAMT && s.role === 'status' && /error/.test(s.kind) && s.near, s);
    t(`${lang} 375: focus on the first choice`, s.focus === 'ro1', s.focus);
    t(`${lang} 375: no sideways scroll`, s.scrollX <= 0, s.scrollX);
  }
  // A donation with no amount chosen: the first suggested amount gets the focus.
  await p.setContent(page({ lang: 'en', donation: true }));
  await p.waitForTimeout(150);
  await p.click('[data-pf-pay]');
  await p.waitForTimeout(300);
  let s = await read(p);
  t('donation, nothing chosen: message, focus on the first suggested amount, nothing sent', s.status === NOAMT && s.focus === '10' && s.sent === 0, s);
  // A logic rule computes a price the page cannot see: the server decides (the request is sent).
  await p.setContent(page({ lang: 'en', logic: true, answer: { success: false, code: 'gateway_error', m: 'Could not start' } }));
  await p.waitForTimeout(150);
  await p.click('[data-pf-pay]');
  await p.waitForTimeout(400);
  s = await read(p);
  t('a price computed by a logic rule: Pay is sent to the server (the page does not decide)', s.sent === 1, s);
  t('a final refusal (gateway_error) still goes to the result view', s.filled.length === 1, s.filled);
  // QA "numbers", money-18: a calculation used as the amount without a result (÷ 0): said at Pay with its name, the focus on it.
  for (const lang of ['en', 'fa']) {
    await p.setContent(page({ lang, calc: 'shown' }));
    await p.waitForTimeout(150);
    await p.click('[data-pf-pay]');
    await p.waitForTimeout(300);
    s = await read(p);
    t(`${lang} 375: an amount that cannot be calculated: the sentence, the focus on the calculation, nothing sent`, s.kept && s.sent === 0 && s.status === 'Total: No result from these answers.' && s.focus === 'tot_out' && s.scrollX <= 0, s);
  }
  await p.setContent(page({ lang: 'en', calc: 'hidden', answer: { success: false, code: 'no_amount', m: 'Nothing' } }));
  await p.waitForTimeout(150);
  await p.click('[data-pf-pay]');
  await p.waitForTimeout(400);
  s = await read(p);
  t('a calculation a rule hides does not stop the click (the server leaves it out)', s.sent === 1, s);
  // Refusals the visitor can fix: shown beside Pay, button enabled, form kept.
  for (const code of ['no_amount', 'invalid_selection', 'coupon_expired', 'payer_missing', 'quote_changed', 'below_min', 'pwyw_out_of_range']) {
    await p.setContent(page({ lang: 'fa', rows: [{ id_: 'rad', id_ob: 'ro1', type: 'payRadio', form_id: 7, value: 'Adult' }], answer: { success: false, code, m: 'Fix: ' + code } }));
    await p.waitForTimeout(150);
    await p.click('[data-pf-pay]');
    await p.waitForTimeout(400);
    s = await read(p);
    t(`server answers ${code}: the form is kept, the sentence is beside Pay, Pay can be pressed again`, s.sent === 1 && s.kept && s.filled.length === 0 && s.status === 'Fix: ' + code && s.disabled === false, s);
  }
  t('no script errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
