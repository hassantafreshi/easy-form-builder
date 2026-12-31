/**
 * QA round 7 C1 (G1-3 follow-up): a "once per e-mail" discount code refused for the e-mail typed so far
 * (coupon_email_used) is checked again when the visitor changes the e-mail, so the red message never stays stale:
 *  - typing a new address re-checks the code once the typing pauses (debounced), with the address in the box, not
 *    the one the form stored at the last blur; the code is applied and the message says so;
 *  - focus stays in the e-mail field (nothing jumps);
 *  - no request for an address that is not complete yet, none for the same address twice, and none while a code
 *    the visitor never applied sits in the box;
 *  - the route's rate limit is respected: a 429 answer shows the server's own sentence (never a stale refusal).
 * Runs core's payment-core-efb.js + payment-runtime-efb.js in Chromium at 375 px, en and fa (RTL). No network.
 *
 * Run: node tests/test-pay-coupon-email-recheck.js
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

function markup() {
  const php = `
define('ABSPATH', '/');
function __($s, $d = null) { return $s; } function add_action() {} function apply_filters($h, $v) { return $v; }
require '${ROOT}/includes/payments/class-Emsfb-payment-money.php';
require '${ROOT}/includes/payments/payment-field-functions-efb.php';
$row = array('id_' => 'pf', 'type' => 'efbmock', 'name' => 'Pay', 'pgw_map_email' => 'eml');
$r = \\Emsfb\\Payments\\Field::resolve($row, array('button_color' => 'btn-darkb'), array('methods' => array(), 'logos' => array()));
echo \\Emsfb\\Payments\\Field::html($r, \\Emsfb\\Payments\\Field::texts($row, 'en_US', array('btn' => 'Pay %amount%', 'secure' => 'Secure', 'summary' => 'Summary', 'methods' => 'Methods', 'test' => 'Test', 'total' => 'Total', 'amount' => 'Amount', 'other' => 'Other amount')), array('id' => 'pf', 'gateway' => 'efbmock', 'form_id' => '7', 'label' => 'Pay', 'test' => false, 'coupon' => array('label' => 'Discount code', 'apply' => 'Apply', 'remove' => 'Remove')));`;
  return execFileSync('php', ['-r', php]).toString();
}

const USED = 'This code has already been used with your e-mail address.';
function page(lang) {
  const asset = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8');
  const form = [{ type: 'payment', currency: 'EUR', getway: 'efbmock', steps: 1 }, { type: 'step', id_: '1', step: 1 },
    { id_: 'eml', type: 'email', name: 'Email', step: 1 },
    { id_: 'rad', type: 'payRadio', name: 'Plan', step: 1 }, { id_: 'ro1', parent: 'rad', type: 'option', value: 'Adult', price: '25' },
    { id_: 'pf', type: 'efbmock', name: 'Pay', step: 1, pgw_map_email: 'eml' }];
  const rtl = lang === 'fa';
  return `<!doctype html><html lang="${rtl ? 'fa' : 'en'}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<style>${asset('public/assets/css/payment-field-efb.css')}</style><style>body{margin:0;padding:16px;font-family:sans-serif}</style></head><body>
<div id="body_efb_7"><fieldset data-step="step-1-efb"><div id="eml"><input type="email" id="eml_" data-id="eml-el" dir="auto"></div>
<div id="rad"><div id="rad_options" role="radiogroup"><label><input type="radio" name="rad" id="ro1" value="Adult" checked> Adult</label></div></div>
${markup()}</fieldset></div>
<script>var valj_efb_new=[{id:7,form_structer:${JSON.stringify(form)}}];
var sendBack_emsFormBuilder_pub=[{id_:'rad',id_ob:'ro1',type:'payRadio',form_id:7,value:'Adult'}];
var efb_pay_vars={rest:'/',locale:'${rtl ? 'fa_IR' : 'en_US'}',gateways:{efbmock:{label:'Test',mode:'test',flows:['redirect'],min_minor:{},max_minor:{},currencies:[]}},text:{noScript:'Not now',cpnChecking:'Checking the code…',cpnApplied:'Code %1$s applied: %2$s off.'}};
window.T_={calls:[],limit:false};
// The form's own answer capture: the stored row follows the e-mail only on change (blur), as on the real page.
document.getElementById('eml_').addEventListener('change',function(e){var r=sendBack_emsFormBuilder_pub.find(function(x){return x.id_==='eml';});if(!r){r={id_:'eml',type:'email',form_id:7};sendBack_emsFormBuilder_pub.push(r);}r.value=e.target.value;});
async function efb_fetch_public_request_efb(url, opt){var b=JSON.parse(opt.body);T_.calls.push(b.email);
  if(T_.limit) return {json:async()=>({ok:false,code:'efb_rate_limited',m:'Too many tries. Please wait a minute.'})};
  if(/^used@/.test(b.email)) return {json:async()=>({ok:false,code:'coupon_email_used',m:${JSON.stringify(USED)}})};
  return {json:async()=>({ok:true,coupon:{code:'ONEPER',kind:'pct',pct:1000},per_email:true})};}
</script>
<script>${asset('public/assets/js/payment-core-efb.js')}</script>
<script>${asset('public/assets/js/payment-runtime-efb.js')}</script></body></html>`;
}

const read = (p) => p.evaluate(() => {
  const m = document.querySelector('[data-pf-coupon-msg]'), inp = document.querySelector('[data-pf-coupon]'), a = document.activeElement;
  return { msg: m ? m.textContent : '', cls: m ? m.className : '', invalid: inp ? inp.getAttribute('aria-invalid') : null, calls: T_.calls.slice(), focus: a ? a.id : '', scrollX: document.documentElement.scrollWidth - window.innerWidth };
});

(async () => {
  const browser = await launch();
  const ctx = await browser.newContext({ viewport: { width: 375, height: 800 } });
  const p = await ctx.newPage();
  const errs = [];
  p.on('pageerror', (e) => errs.push(String(e)));
  for (const lang of ['en', 'fa']) {
    await p.setContent(page(lang));
    await p.waitForTimeout(150);
    // A code typed but never applied: changing the e-mail sends nothing.
    await p.fill('[data-pf-coupon]', 'ONEPER');
    await p.fill('#eml_', 'first@example.com');
    await p.waitForTimeout(1300);
    let s = await read(p);
    t(`${lang}: a code never applied is not checked when the e-mail changes`, s.calls.length === 0, s.calls);
    // The used address, then Apply: refused.
    await p.fill('#eml_', 'used@example.com'); await p.dispatchEvent('#eml_', 'change');
    await p.click('[data-pf-coupon-apply]');
    await p.waitForTimeout(300);
    s = await read(p);
    t(`${lang}: Apply with the used address is refused inline`, s.msg === USED && s.invalid === 'true', s);
    const n0 = s.calls.length;
    // The visitor types another address (no blur): the code is checked again after a short pause.
    await p.focus('#eml_');
    await p.fill('#eml_', 'oth');
    await p.waitForTimeout(1300);
    s = await read(p);
    t(`${lang}: no request for an address that is not complete`, s.calls.length === n0, s.calls);
    await p.fill('#eml_', 'other@example.com');
    await p.waitForTimeout(250);
    s = await read(p);
    t(`${lang}: debounced: nothing sent while the visitor may still be typing`, s.calls.length === n0, s.calls);
    await p.waitForTimeout(1200);
    s = await read(p);
    t(`${lang}: the code is checked again with the new address from the box`, s.calls.length === n0 + 1 && s.calls[n0] === 'other@example.com', s.calls);
    t(`${lang}: the stale refusal is gone and the code is applied`, s.msg !== USED && /ONEPER applied/.test(s.msg) && s.invalid === null, s);
    t(`${lang}: focus stays in the e-mail field`, s.focus === 'eml_', s.focus);
    t(`${lang}: no sideways scroll at 375 px`, s.scrollX <= 0, s.scrollX);
    // The same address again (blur): no second request.
    await p.dispatchEvent('#eml_', 'change');
    await p.waitForTimeout(1200);
    s = await read(p);
    t(`${lang}: the same address is not checked twice`, s.calls.length === n0 + 1, s.calls);
  }
  // Rate limit: a refusal, then the route answers 429: the server's sentence, not the stale refusal.
  await p.setContent(page('en'));
  await p.waitForTimeout(150);
  await p.fill('#eml_', 'used@example.com'); await p.dispatchEvent('#eml_', 'change');
  await p.fill('[data-pf-coupon]', 'ONEPER');
  await p.click('[data-pf-coupon-apply]');
  await p.waitForTimeout(300);
  await p.evaluate(() => { T_.limit = true; });
  await p.fill('#eml_', 'new@example.com');
  await p.waitForTimeout(1400);
  let s = await read(p);
  t('rate limited: the visitor reads the server\'s wait sentence, not the stale refusal', s.msg === 'Too many tries. Please wait a minute.', s);
  // A code that leaves less than the smallest amount (25.00 - 10 % with a limit of 23.00): said at the code at once, the order shown without it.
  const total = () => p.evaluate(() => document.querySelector('[data-pf-total]').textContent);
  for (const [min, want, said] of [[2300, '€25.00', 'ONEPER: At least €23.00.'], [2250, '€22.50', 'ONEPER applied'], [2600, '', 'ONEPER applied']]) {
    await p.setContent(page('en'));
    await p.evaluate((m) => { efb_pay_vars.gateways.efbmock.min_minor = { EUR: m }; efb_pay_vars.text.min = 'At least %s.'; }, min);
    await p.fill('[data-pf-coupon]', 'ONEPER');
    await p.click('[data-pf-coupon-apply]');
    await p.waitForTimeout(300);
    s = await read(p);
    t(`a smallest amount of ${min / 100}: total "${want}", "${said}"`, (await total()) === want && s.msg.includes(said) && (s.invalid === 'true') === (min === 2300), [await total(), s]);
  }
  t('no script errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
