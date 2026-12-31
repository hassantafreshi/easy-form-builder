/**
 * The payment field on the visitor's page (Chromium; core's real payment-core-efb.js, payment-runtime-efb.js and
 * payment-field-efb.css; efb_pay_fields_skipped_efb() taken out of core-efb.js; the server's answers come from the test):
 *  1 while a Conditional Logic rule hides the payment field the form's own Submit is there (also with steps), and only then;
 *  2 the answers come back after a cancelled or failed payment: kept in this tab for that payment only, without passwords,
 *    files and signatures; Pay still pays the stored order until the visitor changes an answer; gone once it is paid;
 *  3 a saved multiple select, and a priced choice the owner ticked beforehand, are in the order;
 *  4 Pay with a total of 0: what is missing is said at its field first, then why nothing can be paid;
 *  5 what is chosen now is what is paid: a price the owner changed meanwhile is shown and can be paid at once, and answers
 *    changed while an earlier payment was waiting are an order of their own (the earlier one is named to the server).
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
  const open = async ({ steps = 1, form, fields = '', extra = '', back = null, query = '' }) => {
    const page = back || await browser.newPage();
    page.calls = [];
    if (back) await page.unroute('**/*');
    await page.route('**/*', async (route) => {
      const u = route.request().url();
      if (!/wp-json/.test(u)) return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"></head><body></body></html>' });
      const name = u.split('/payments/')[1].split('?')[0];
      page.calls.push({ route: name, body: JSON.parse(route.request().postData() || 'null') });
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify((page.answers || {})[name] || { state: 'pending' }) });
    });
    await page.goto(ORIGIN + '/' + query);
    const pf = form.find((x) => x.type === 'gwa');
    const r = core.resolve(pf, form[0], { methods: [['card', 'Card']], logos: [] });
    const html = core.html(r, core.texts(pf, 'en_US', { btn: 'Pay %amount%', secure: 's', summary: 'S', methods: 'M', pending: 'P', success: 'OK', fail: 'F', redirect: 'R', test: 'T', amount: 'A', other: 'O', total: 'Total' }), { id: 'pf', gateway: 'gwa', form_id: '9', label: 'Pay', test: true });
    await page.evaluate(({ html, form, steps, fields }) => {
      let h = '';
      for (let i = 1; i <= steps; i++) h += `<fieldset data-step="step-${i}-efb"${i > 1 ? ' class="d-none"' : ''}>` + (i === 1 ? fields : '') + (i === steps ? `<div id="pf" aria-hidden="false">${html}</div>` : '') + '</fieldset>';
      document.body.innerHTML = `<style>.d-none{display:none!important}</style><div id="body_efb_9" data-currentstep="1" data-steps="${steps}">${h}` + (steps > 1 ? '<button id="next_efb" type="button">Next</button>' : '<button id="btn_send_efb" type="button">Submit</button>') + '</div>';
      window.valj_efb_new = [{ id: 9, form_structer: form }];
      window.get_structure_by_form_id_efb = () => form;
      window.sendBack_emsFormBuilder_pub = [];
      window.logicState = {};
      window.EFBConditionalLogic = { getState: () => window.logicState };
      window.efb_pay_vars = { rest: location.origin + '/wp-json/Emsfb/v1/payments/', locale: 'en_US', gateways: { gwa: { label: 'GWA', mode: 'test', flows: ['redirect'], min_minor: {}, max_minor: {}, currencies: [] } }, text: { noAmount: 'There is nothing to pay yet.', noScript: 'Cannot pay', fail: 'Failed', tryAgain: 'Try again', askNow: 'Check again', notPaid: 'I have not paid, start again', returnedCancel: 'You came back', checking: 'Checking' } };
    }, { html, form, steps, fields });
    await page.addStyleTag({ content: JS('public/assets/css/payment-field-efb.css') });
    await page.addScriptTag({ content: JS('public/assets/js/payment-core-efb.js') });
    await page.addScriptTag({ content: fn('efb_pay_fields_skipped_efb') + fn('efb_ascii_digits_efb') + '\n' + fn('efb_zero_why_efb') + '\n' + extra });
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

  /* 2: the answers come back */
  const uid = 'C'.repeat(22), sig = 'b'.repeat(32), order = { uid, sig, gateway: 'gwa', status: 'pending', next: { type: 'redirect', url: ORIGIN + '/provider' }, test_mode: true, total_minor: 1000, currency: 'EUR' };
  const form3 = [form[0], { id_: 'em', type: 'email', name: 'E-mail', step: 1 }, { id_: 'x', type: 'payCheckbox', name: 'Extras', step: 1 }, { id_: 'x1', type: 'option', parent: 'x', value: 'Towel', price: '2' }, form[1]];
  const fields = '<input id="em_" type="email" value=""><input id="x1" type="checkbox" value="Towel" checked>';
  // core-efb.js's own parts, and the page's change handler as far as it matters here.
  const parts = ['efb_draft_rows_efb', 'efb_skipped_names_efb', 'efb_f11_text_efb', 'remove_sendback_rows_by_field_id_efb', 'efb_undo_defaults_efb', 'efb_field_off_efb', 'efb_get_by_id_in_form_efb', 'efb_form_body_efb', 'efb_css_escape_efb'].map(fn).join('\n') + `
    const EFB_DRAFT_NOT_SAVED = ${JS('public/assets/js/core-efb.js').match(/const EFB_DRAFT_NOT_SAVED = (\[[\s\S]*?\]);/)[1]};
    window.efb_sendback_for_storage_efb = (r) => JSON.stringify(r);
    window.handle_change_event_efb_v4 = async (el, fid) => { if (el.type === 'checkbox' && !el.checked) sendBack_emsFormBuilder_pub = sendBack_emsFormBuilder_pub.filter((r) => r.id_ob !== el.id); };
    window.applied = []; window.efb_apply_saved_rows_efb = async (fid, rows) => { rows.forEach((r) => { applied.push(r.id_ + '=' + r.value); const n = document.getElementById(r.id_ob); if (n && n.type !== 'checkbox') n.value = r.value; }); return []; };
    window.efb_draft_banner_efb = (fid, text) => { window.banner = text; };
    document.getElementById('btn_send_efb').addEventListener('click', () => window.EFBPay.submit({ sid: 'sid1', id: 9 }, 9));`;
  page = await open({ form: form3, fields, extra: parts });
  page.answers = { create: { success: true, data: { success: true, pay: order } } };
  await page.evaluate(() => {
    const r = (id_, type, value, o) => sendBack_emsFormBuilder_pub.push(Object.assign({ id_, id_ob: id_ + '_', type, value, name: id_, form_id: 9 }, o));
    window.efb_mask_row_sensitive_efb = undefined;
    r('em', 'email', 'a@b.test'); r('pw', 'password', 'secret-1'); r('ph', 'image/png', '@file@', { name: 'Photo', url: 'https://site.example/x.png' }); r('sg', 'esign', 'data:image/png;base64,AAAA', { name: 'Signature' }); r('g', 'prcfld', '3.50', { price: '3.50' });
    r('em', 'email', 'other form', { form_id: 8 });
  });
  await Promise.all([page.waitForURL(ORIGIN + '/provider'), page.click('[data-pf-pay]')]);
  const keptRaw = await page.evaluate(() => sessionStorage.getItem('efb_pay_answers') || '');
  const kept = keptRaw ? JSON.parse(keptRaw) : { rows: [] };
  t('2: kept for this payment: the answers of this form, the typed price among them', [kept.uid, kept.rows.map((r) => r.id_ + '=' + r.value)], [uid, ['em=a@b.test', 'g=3.50']]);
  t('2: never a password, a file or a signature, not anywhere in the browser', [/secret-1|x\.png|base64/.test(keptRaw), await page.evaluate(() => /secret-1|base64/.test(JSON.stringify(Object.assign({}, localStorage))))], [false, false]);

  const again = { efb_pay: uid, efb_ps: sig, efb_pc: '1' };
  const st = { state: 'failed', form_id: 9, field_id: 'pf', can_retry: true, total_minor: 1350, currency: 'EUR', message: 'Not completed' };
  const comeBack = async (state, over) => {
    page.answers = { status: Object.assign({}, st, { state }, over), create: { success: true, data: { success: true, pay: order } }, retry: { success: true, data: { success: true, pay: Object.assign({}, order, { uid: 'R'.repeat(22) }) } } };
    // The page starts with the owner's defaults: "Towel" ticked, which the visitor had taken away.
    await open({ back: page, query: '?' + new URLSearchParams(again), form: form3, fields, extra: parts + "sendBack_emsFormBuilder_pub.push({id_:'x',id_ob:'x1',type:'payCheckbox',value:'Towel',price:'2',form_id:9});" });
    await page.waitForTimeout(500);
  };
  await comeBack('failed');
  t('2: a failed payment: the answers are back in the form', [await page.evaluate(() => applied), await page.inputValue('#em_')], [['em=a@b.test', 'g=3.50'], 'a@b.test']);
  t('2: … a default he had taken away stays away', [await page.isChecked('#x1'), await page.evaluate(() => sendBack_emsFormBuilder_pub.length)], [false, 0]);
  t('2: … and what cannot be kept is named', await page.evaluate(() => /pw.*Photo.*Signature|Photo.*Signature/.test(window.banner || '')), true);
  await Promise.all([page.waitForURL(ORIGIN + '/provider'), page.click('[data-pf-pay]')]);
  t('2: Pay without a change pays the stored order, no second one', page.calls.filter((c) => c.route !== 'status').map((c) => c.route), ['retry']);
  t('2: … and the kept answers follow the new attempt', await page.evaluate(() => { const k = JSON.parse(sessionStorage.getItem('efb_pay_answers')); return [k.uid[0], k.rows.length]; }), ['R', 2]);

  again.efb_pay = 'R'.repeat(22);
  await comeBack('failed');
  await page.click('#em_'); await page.keyboard.type('x');
  await Promise.all([page.waitForURL(ORIGIN + '/provider'), page.click('[data-pf-pay]')]);
  const sent = page.calls.filter((c) => c.route !== 'status');
  t('2: after a change the form is sent, with the earlier payment named so that the server closes it', [sent.map((c) => c.route), sent[0].body.pay.prev && sent[0].body.pay.prev.uid], [['create'], 'R'.repeat(22)]);

  again.efb_pay = 'Z'.repeat(22);
  await comeBack('failed');
  t('2: another payment gets no answers of this one', await page.evaluate(() => applied), []);
  again.efb_pay = uid;
  await comeBack('paid', { track: 'T1' });
  t('2: paid: nothing filled in, nothing kept', await page.evaluate(() => [applied, sessionStorage.getItem('efb_pay_answers')]), [[], null]);
  await page.close();

  /* 3: a saved multiple select, and choices ticked beforehand */
  page = await open({ form, extra: ['efb_restore_multiselect_efb', 'remove_sendback_rows_by_field_id_efb'].map(fn).join('\n') + `
    window.efb_sendback_for_storage_efb = (r) => JSON.stringify(r); window.sessionPub_emsFormBuilder = 's';
    document.body.insertAdjacentHTML('beforeend', '<div class="efblist inplist payefb" data-vid="d"></div>');
    window.get_structure_by_form_id_efb = () => [{ type: 'payment' }, { id_: 'd', type: 'payMultiselect', name: 'Days', amount: 1 }, { id_: 'o1', parent: 'd', type: 'option', value: 'Tue', price: '4' }, { id_: 'o2', parent: 'd', type: 'option', value: 'Wed', price: '6.5' }];
    window.ms_set_efb = (box, ids) => { window.shown = ids; }; window.fun_sendBack_emsFormBuilder = (o) => sendBack_emsFormBuilder_pub.push(o); window.fun_total_pay_efb = () => { window.totals = (window.totals || 0) + 1; };` });
  const ms = (row) => page.evaluate((row) => { const ok = efb_restore_multiselect_efb(Object.assign({ id_: 'd', type: 'payMultiselect', form_id: 9 }, row), 9); return [ok, window.shown, sendBack_emsFormBuilder_pub.map((r) => [r.value, r.price, r.ids])]; }, row);
  t('3: a saved multiple select is back with the prices the form has now', await ms({ value: 'Tue@efb!Wed@efb!', ids: 'o1,o2', price: 0.01 }), [true, ['o1', 'o2'], [['Tue@efb!Wed@efb!', 10.5, 'o1,o2']]]);
  t('3: … once, also when it is put back twice', (await ms({ value: 'Tue@efb!Wed@efb!', ids: 'o1,o2' }))[2].length, 1);
  t('3: a choice the form no longer has: said, nothing half filled in', (await ms({ value: 'Tue@efb!Fri@efb!' }))[0], false);
  t('3: a priced choice ticked beforehand goes through the change handler when the page starts, like every default', /if \(el\.checked\) handle_change_event_efb_v4\(el, form_id\);\s*else fun_total_pay_efb\(form_id\)/.test(JS('public/assets/js/core-efb.js')), true);
  await page.close();

  /* 4: Pay with a total of 0 */
  const form4 = [form[0], { id_: 'r', type: 'payRadio', name: 'Entry', step: 1, required: '1' }, { id_: 'r0', type: 'option', parent: 'r', value: 'Child', price: '0' }, { id_: 'r1', type: 'option', parent: 'r', value: 'Adult', price: '9' }, { id_: 'pf', type: 'gwa', name: 'Pay', step: 1 }];
  page = await open({ form: form4, fields: '<div id="r"><input type="radio" id="r0"><input type="radio" id="r1"></div>', extra: 'window.formOk = false; window.checked = 0; async function fun_validation_efb_v4() { window.checked++; return window.formOk; }' });
  const press = async (ok) => { await page.evaluate((v) => { window.formOk = v; }, ok); await page.click('[data-pf-pay]'); await page.waitForTimeout(150); return page.evaluate(() => [window.checked, document.querySelector('[data-pf-status]').textContent]); };
  const choose = (id, value, price) => page.evaluate(([id, value, price]) => { window.sendBack_emsFormBuilder_pub = id ? [{ id_: 'r', id_ob: id, type: 'payRadio', name: 'Entry', value, price, form_id: 9 }] : []; window.EFBPay.refresh(9); }, [id, value, price]);
  t('4: something required is missing: said at the fields, not "choose an amount"', await press(false), [1, '']);
  t('4: nothing missing, nothing chosen: choose an amount', (await press(true))[1], 'There is nothing to pay yet.');
  await choose('r0', 'Child', '0');
  await page.waitForTimeout(400);
  const look = () => page.evaluate(() => [window.EFBPay.free(9), document.querySelector('[data-pf-pay]').offsetHeight > 0, document.querySelector('[data-pf-total]').textContent, document.querySelector('[data-pf-status]').textContent]);
  t('4: a free choice: an ordinary form (no Pay), the total reads 0, nothing asked for any more', (await look()).map((x) => typeof x === 'string' ? x.replace(/[^0-9.]/g, '') : x), [true, false, '0.00', '']);
  await choose('r1', 'Adult', '9'); await page.waitForTimeout(400);
  t('4: … Pay is back as soon as there is a total', (await look()).slice(0, 2), [false, true]);
  t('4: … and the sentence gone', await page.evaluate(() => document.querySelector('[data-pf-status]').textContent), '');
  t('4: nothing was sent for a total of 0', page.calls.length, 0);
  await page.close();

  /* 5: what is chosen now is what is paid */
  const radios = '<div id="r"><input type="radio" name="r" id="r0"><input type="radio" name="r" id="r1"></div>', sends = "document.getElementById('btn_send_efb').addEventListener('click', () => window.EFBPay.submit({ sid: 'sid1', id: 9 }, 9));";
  page = await open({ form: form4, fields: radios, extra: sends });
  const amount = () => page.evaluate(() => [...document.querySelectorAll('[data-pf-total],[data-pf-pay]')].map((n) => n.textContent.replace(/[^0-9.]/g, '')));
  const pay = async (a) => { page.answers = { create: { success: true, data: a } }; page.calls.length = 0; await page.click('[data-pf-pay]'); await page.waitForTimeout(250); return page.calls.map((c) => [c.route, c.body.pay.expected_minor]); };
  const dearer = (code, total_minor) => ({ success: false, code, m: 'Now ' + total_minor, total_minor, currency: 'EUR' });
  await choose('r0', 'Child', '0'); await page.waitForTimeout(400);
  t('5: the server says a free choice costs something now: said here', await page.evaluate((d) => [window.EFBPay.free(9), window.EFBPay.refused(d, 9), window.EFBPay.free(9), document.querySelector('[data-pf-status]').textContent], dearer('pay_needed', 1200)), [true, true, false, 'Now 1200']);
  t('5: … the total and Pay read that price', await amount(), ['12.00', '12.00']);
  t('5: … and Pay agrees to it', await pay(dearer('quote_changed', 1300)), [['create', 1200]]);
  t('5: dearer once more: shown', await amount(), ['13.00', '13.00']);
  t('5: … and the next Pay agrees to the new price, not to the one of this page', await pay(dearer('quote_changed', 1300)), [['create', 1300]]);
  await choose('r1', 'Adult', '9'); await page.waitForTimeout(400);
  t('5: another choice has its own price', await amount(), ['9.00', '9.00']);
  page.answers = { status: Object.assign({}, st, { state: 'pending', total_minor: 2500 }) };
  await open({ back: page, query: '?' + new URLSearchParams({ efb_pay: again.efb_pay, efb_ps: sig }), form: form4, fields: radios, extra: sends });
  await page.waitForTimeout(400);
  await page.click('#r1'); await choose('r1', 'Adult', '9');
  page.answers.status = Object.assign({}, st, { state: 'failed', total_minor: 2500 });
  page.answers.retry = { success: true, data: { success: true, state: page.answers.status } };
  await page.evaluate(() => [...document.querySelectorAll('.efb-pf button')].filter((b) => b.offsetHeight && /start again/i.test(b.textContent)).pop().click());
  await page.waitForTimeout(1500);
  t('5: chosen anew while an earlier payment was waiting: once that is over, the price of the choice', await amount(), ['9.00', '9.00']);
  t('5: … no "Try again" for the earlier order', await page.evaluate(() => [...document.querySelectorAll('.efb-pf button')].filter((b) => b.offsetHeight && /try again/i.test(b.textContent)).length), 0);
  page.answers.create = { success: true, data: { success: true, pay: order } }; page.calls.length = 0;
  await Promise.all([page.waitForURL(ORIGIN + '/provider'), page.click('[data-pf-pay]')]);
  t('5: … Pay sends the form as it is now and names the earlier payment', page.calls.filter((c) => c.route !== 'status').map((c) => [c.route, c.body.pay.expected_minor, c.body.pay.prev && c.body.pay.prev.uid]), [['create', 900, again.efb_pay]]);
  await page.close();

  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
