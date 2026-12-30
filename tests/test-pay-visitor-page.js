/**
 * The payment field on the visitor's page (Chromium; core's real payment-core-efb.js, payment-runtime-efb.js and
 * payment-field-efb.css; efb_pay_fields_skipped_efb() taken out of core-efb.js; the server's answers come from the test):
 *  1 while a Conditional Logic rule hides the payment field the form's own Submit is there (also with steps), and only then.
 *
 * Run: node tests/test-pay-visitor-page.js   (EFB_CHROMIUM picks a browser build)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const core = require('../public/assets/js/payment-core-efb.js');

let passed = 0, failed = 0;
const t = (name, got, want) => { const a = JSON.stringify(got), b = JSON.stringify(want); if (a === b) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + ': expected ' + b + ', got ' + a); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const JS = (rel) => fs.readFileSync(path.join(__dirname, '..', rel), 'utf8');
/** One top-level function out of core-efb.js. */
const fn = (name) => { const s = JS('public/assets/js/core-efb.js'); const i = s.search(new RegExp('^(async )?function ' + name + '\\(', 'm')); return i < 0 ? '' : s.slice(i, s.indexOf('\n}', i) + 2); };
const ORIGIN = 'https://site.example';

(async () => {
  const browser = await launch();
  /** A page with one payment form (id 9). steps: the payment field is on the last of them. */
  const open = async ({ steps = 1, form, fields = '', extra = '' }) => {
    const page = await browser.newPage();
    page.calls = [];
    await page.route('**/*', async (route) => {
      const u = route.request().url();
      if (!/wp-json/.test(u)) return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"></head><body></body></html>' });
      page.calls.push({ route: u.split('/payments/')[1], body: JSON.parse(route.request().postData() || 'null') });
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(page.answer || { state: 'pending' }) });
    });
    await page.goto(ORIGIN + '/');
    const pf = form.find((x) => x.type === 'gwa');
    const r = core.resolve(pf, form[0], { methods: [['card', 'Card']], logos: [] });
    const html = core.html(r, core.texts(pf, 'en_US', { btn: 'Pay %amount%', secure: 's', summary: 'S', methods: 'M', pending: 'P', success: 'OK', fail: 'F', redirect: 'R', test: 'T', amount: 'A', other: 'O', total: 'Total' }), { gateway: 'gwa', field_id: 'pf', form_id: 9 });
    await page.evaluate(({ html, form, steps, fields }) => {
      let h = '';
      for (let i = 1; i <= steps; i++) h += `<fieldset data-step="step-${i}-efb"${i > 1 ? ' class="d-none"' : ''}>` + (i === 1 ? fields : '') + (i === steps ? `<div id="pf" aria-hidden="false">${html}</div>` : '') + '</fieldset>';
      document.body.innerHTML = `<style>.d-none{display:none!important}</style><div id="body_efb_9" data-currentstep="1" data-steps="${steps}">${h}` + (steps > 1 ? '<button id="next_efb" type="button">Next</button>' : '<button id="btn_send_efb" type="button">Submit</button>') + '</div>';
      window.valj_efb_new = [{ id: 9, form_structer: form }];
      window.get_structure_by_form_id_efb = () => form;
      window.sendBack_emsFormBuilder_pub = [];
      window.logicState = {};
      window.EFBConditionalLogic = { getState: () => window.logicState };
      window.efb_pay_vars = { rest: location.origin + '/wp-json/Emsfb/v1/payments/', locale: 'en_US', gateways: { gwa: { label: 'GWA', mode: 'test', flows: ['redirect'], min_minor: {}, max_minor: {}, currencies: [] } }, text: { noAmount: 'There is nothing to pay yet.', noScript: 'Cannot pay', fail: 'Failed', tryAgain: 'Try again', returnedCancel: 'You came back', checking: 'Checking' } };
    }, { html, form, steps, fields });
    await page.addStyleTag({ content: JS('public/assets/css/payment-field-efb.css') });
    await page.addScriptTag({ content: JS('public/assets/js/payment-core-efb.js') });
    await page.addScriptTag({ content: fn('efb_pay_fields_skipped_efb') + '\n' + extra });
    await page.addScriptTag({ content: JS('public/assets/js/payment-runtime-efb.js') });
    await page.waitForFunction(() => document.querySelector('.efb-pf')._efbPay === true);
    page.on('dialog', (d) => d.dismiss());
    return page;
  };
  const seen = (page, sel) => page.evaluate((s) => { const n = document.querySelector(s); return !!(n && n.offsetWidth && n.offsetHeight); }, sel);
  /** What the logic add-on does after a rule ran: its state, aria-hidden and d-none on the field. */
  const rule = async (page, state, hide) => { await page.evaluate(({ state, hide }) => { window.logicState = state; const w = document.getElementById('pf'); w.setAttribute('aria-hidden', hide ? 'true' : 'false'); w.classList.toggle('d-none', hide); }, { state, hide }); await page.waitForTimeout(60); };

  /* 1: a rule hides the payment field */
  const form = [{ type: 'payment', currency: 'EUR', steps: 1 }, { id_: 'pf', type: 'gwa', name: 'Pay', step: 1, pf_fixed: '10' }];
  let page = await open({ form });
  t('1: with the payment field Pay is the only button', [await seen(page, '[data-pf-pay]'), await seen(page, '#btn_send_efb')], [true, false]);
  await rule(page, { hidden_fields: ['pf'], ignored_fields: ['pf'] }, true);
  t('1: a rule hides it: Submit is there', [await seen(page, '[data-pf-pay]'), await seen(page, '#btn_send_efb')], [false, true]);
  t('1: … and the form is sent as an ordinary entry', await page.evaluate(() => efb_pay_fields_skipped_efb(9)), true);
  await rule(page, { hidden_fields: [], ignored_fields: [] }, false);
  t('1: shown again: Pay, no Submit', [await seen(page, '[data-pf-pay]'), await seen(page, '#btn_send_efb'), await page.evaluate(() => efb_pay_fields_skipped_efb(9))], [true, false, false]);
  await rule(page, { hidden_fields: [], ignored_fields: ['pf'], disabled_fields: ['pf'] }, false);
  t('1: only disabled by a rule: still a payment', await page.evaluate(() => efb_pay_fields_skipped_efb(9)), false);
  await page.close();

  const form2 = [{ type: 'payment', currency: 'EUR', steps: 2 }, { id_: 'pf', type: 'gwa', name: 'Pay', step: 2, pf_fixed: '10' }];
  page = await open({ form: form2, steps: 2 });
  t('1: two steps, on the first: Next', await seen(page, '#next_efb'), true);
  const step = (n) => page.evaluate((n) => { const b = document.getElementById('body_efb_9'); b.querySelectorAll('fieldset').forEach((f, i) => f.classList.toggle('d-none', i + 1 !== n)); b.dataset.currentstep = String(n); }, n).then(() => page.waitForTimeout(60));
  await step(2);
  t('1: on the last one Pay takes the place of Submit', [await seen(page, '[data-pf-pay]'), await seen(page, '#next_efb')], [true, false]);
  await rule(page, { hidden_fields: ['pf'], ignored_fields: ['pf'] }, true);
  t('1: hidden there: Submit is back', await seen(page, '#next_efb'), true);
  await page.close();

  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
