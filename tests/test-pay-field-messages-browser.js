/**
 * PAY00 error scenarios in the browser (Chromium; core's real payment-core-efb.js and
 * payment-runtime-efb.js, the texts from Frontend::runtime_texts(); the server answers are routed by
 * the test). The form's fields have the markup the form renderer gives them (label with its star
 * slot, input, the message slot <id>_-message).
 *  1 the fields the payment needs are marked required on the page (star + aria-required), for the
 *    chosen method too (Oney needs the mobile and the country, the card does not);
 *  2 a required payer field left empty → the message AT that field (role alert, aria-live, the input
 *    aria-invalid + aria-describedby, focus), no payments/create request; typing clears it;
 *  3 a value in the wrong format (e-mail, phone with the country code, a country the method does not
 *    take, a character the provider refuses such as "+") → its own message at the field, no request;
 *    everything right → one create request;
 *  4 the server's field answer (payer_invalid with field_id) is shown at that field too;
 *  5 the provider's refusal (insufficient funds), EFB's rate limit and a network failure each have
 *    their own words, never "cannot take payments"; the same for a request that ended without an answer (it died, an
 *    empty or unreadable answer, WordPress' own error): try again in a moment, never "not charged";
 *  6 back from the provider's cancel link (efb_pc=1) while still open → "You left the payment page
 *    before paying …" and Try again;
 *  7 right to left (Arabic): the message is drawn in the field's slot, the page has no horizontal
 *    scroll at 375 px.
 *  8 QA r21: the page is loaded again while the payment is still open: the field says so again (the
 *    visitor saw an empty form and could pay twice), until it is paid, failed or a new attempt starts.
 *  9 QA r21: the same on a form with a choice of gateways: the other gateway takes no second payment meanwhile.
 * 10 the first answer about a returned payment is lost (no connection, 429, an error page): the reference stays, the
 *    form takes no other payment, the visitor reads why, the page asks again by itself and has a button for it; an
 *    order the site does not know, and a site that never answers, leave nobody stuck.
 * 11 the summary shows the amount of the payment that is waiting or failed, not the empty form's.
 * 12 left for the provider and back without its answer (Back, a page loaded again): the payment is asked for first,
 *    and an open one is never called "not charged".
 * 18 the page holds a payment that failed while a newer one of the same entry is open: it follows that one;
 * 13 the answer to Pay itself is lost: the same attempt again.
 * 14 "I have not paid, start again": closed, paid, under way, cannot be closed (a second press); the focus.
 * 15 Try again, or the form sent again, while the earlier payment may still be paid.
 * 16 a payment that finishes on the page: the buttons after a minute, the adapter's end, a reload.
 * 17 a form drawn later (a pop-up), also without session storage.
 *
 * Run: node tests/test-pay-field-messages-browser.js   (EFB_CHROMIUM picks a browser build)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const core = require('../public/assets/js/payment-core-efb.js');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };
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
const ORIGIN = 'https://site.example';
// The texts the page gets from the server (the real phrases of Frontend).
const TEXT = JSON.parse(execFileSync('php', ['-r', "define('ABSPATH', getcwd() . '/tests/'); $passed = 0; $failed = 0; require 'tests/pay-test-db.php'; efb_pay_env(); echo json_encode(array_merge(\\Emsfb\\Payments\\Frontend::default_texts('%s'), \\Emsfb\\Payments\\Frontend::runtime_texts()));"], { cwd: path.join(__dirname, '..') }).toString());

const form = [
  { type: 'payment', currency: 'EUR', steps: 1, email_to: '' },
  { id_: 'em', type: 'email', name: 'Email' },
  { id_: 'mo', type: 'mobile', name: 'Mobile' },
  { id_: 'co', type: 'conturyList', name: 'Country' },
  { id_: 'cfr', parent: 'co', type: 'option', value: 'France', id_op: 'FR' },
  { id_: 'cde', parent: 'co', type: 'option', value: 'Germany', id_op: 'DE' },
  { id_: 'pf', type: 'gwa', name: 'Pay', pf_fixed: '150', pgw_map_email: 'em', pgw_map_phone: 'mo', pgw_map_country: 'co' }
];
const requires = core.cleanSchema([
  { key: 'pgw_map_email', type: 'field', label: 'Payer e-mail', required: true, format: 'email', reject: '+' },
  { key: 'pgw_map_phone', type: 'field', label: 'Mobile number', required_for: ['oney'], format: 'phone_e164' },
  { key: 'pgw_map_country', type: 'field', label: 'Country', required_for: ['oney'], format: 'country', countries: ['FR'] }
]).map((d) => ({ key: d.key, label: d.label, required: d.required && !d.required_for.length, required_for: d.required_for, visitor_message: d.visitor_message, format: d.format, countries: d.countries, invalid_message: d.invalid_message, reject: d.reject }));
const fieldHtml = (id, name, input) => `<div class="efb row" id="${id}"><label for="${id}_" id="${id}_labG"><span id="${id}_lab">${name}</span><span class="efb mx-1 text-danger" id="${id}_req" role="none"></span></label>${input}<small id="${id}_-message" class="efb py-1 fs-7 tx ttiptext px-2" style="display:none"> ! </small></div>`;

async function setup(page, query, dir, two, later) {
  await page.goto(ORIGIN + '/' + (query || ''));
  const r = core.resolve(form[6], form[0], { methods: [['card', 'Card'], ['oney', 'Oney 3x']], logos: [] });
  const html = core.html(r, core.texts(form[6], 'en_US', Object.assign({}, TEXT, { btn: 'Pay %amount%' })), { id: 'pf', gateway: 'gwa', form_id: '9', label: 'Pay', test: true });
  const fields = fieldHtml('em', 'Email', '<input type="email" data-id="em-el" id="em_" aria-required="false" aria-describedby="em-des">')
    + fieldHtml('mo', 'Mobile', '<input type="tel" data-id="mo-el" id="mo_" aria-required="false" dir="ltr">')
    + fieldHtml('co', 'Country', '<select data-id="co-el" id="co_options"><option value="">-</option><option value="France">France</option><option value="Germany">Germany</option></select>');
  // Two gateways: the markup of Frontend::render() and chooser(), the second one chosen when the page opens.
  const box = (id, on) => `<div class="efb efb-pf-gwbox" data-pf-gwbox="${id}" data-formid="9"${on ? '' : ' hidden'}>${core.html(r, core.texts(form[6], 'en_US', Object.assign({}, TEXT, { btn: 'Pay %amount%' })), { id, gateway: 'gwa', form_id: '9', label: 'Pay', test: true })}</div>`;
  const pay = !two ? html : '<fieldset class="efb efb-pf-choose" data-pf-choose data-formid="9"><legend>Choose how to pay</legend>' + ['p2', 'pf'].map((id, i) => `<label class="efb efb-pf-gw"><input type="radio" name="efb_pf_gw_9" value="${id}" data-pf-gw-choice${i ? '' : ' checked'}><span>${id}</span></label>`).join('') + '</fieldset>' + box('p2', true) + box('pf', false);
  const rows = two ? form.concat([Object.assign({}, form[6], { id_: 'p2' })]) : form;
  await page.evaluate(({ html, fields, form, requires, TEXT, dir }) => {
    if (dir) document.documentElement.setAttribute('dir', dir);
    document.body.innerHTML = '<div id="body_efb_9"><fieldset data-step="0">' + fields + html + '</fieldset><button id="btn_send_efb" type="button">Send</button></div>';
    window.valj_efb_new = [{ id: 9, form_structer: form }];
    window.sendBack_emsFormBuilder_pub = [];
    // What the form's own change handlers do: the value goes to the rows sent with the form.
    document.getElementById('body_efb_9').addEventListener('input', (e) => window.efbSet(e.target));
    document.getElementById('body_efb_9').addEventListener('change', (e) => window.efbSet(e.target));
    window.efbSet = (el) => {
      const id = (el.id || '').replace(/_(options)?$/, '');
      if (!['em', 'mo', 'co'].includes(id)) return;
      window.sendBack_emsFormBuilder_pub = window.sendBack_emsFormBuilder_pub.filter((x) => x.id_ !== id);
      if (el.value !== '') window.sendBack_emsFormBuilder_pub.push({ id_: id, name: id, type: id === 'em' ? 'email' : (id === 'co' ? 'conturyList' : 'mobile'), value: el.value, form_id: 9 });
    };
    window.efb_pay_vars = { rest: location.origin + '/wp-json/Emsfb/v1/payments/', locale: 'en_US', gateways: { gwa: { label: 'GWA', mode: 'test', flows: ['redirect'], min_minor: {}, max_minor: {}, currencies: [], method_limits: {}, requires, messages: {} } }, text: TEXT };
    document.getElementById('btn_send_efb').addEventListener('click', () => { window.EFBPay.submit({ sid: 'sid1', id: 9 }, 9); });
  }, { html: pay, fields, form: rows, requires, TEXT, dir });
  if (later) await page.evaluate(() => { window.kept = document.getElementById('body_efb_9'); window.kept.remove(); });
  await page.addScriptTag({ content: JS('public/assets/js/payment-core-efb.js') });
  await page.addScriptTag({ content: JS('public/assets/js/payment-runtime-efb.js') });
  if (!later) await page.waitForFunction(() => document.querySelector('.efb-pf')._efbPay === true);
}
const reset = (page) => page.evaluate(() => { const el = document.querySelector('.efb-pf'); el._attempt = null; el._last = null; el._retryable = false; const b = el.querySelector('[data-pf-pay]'); b.disabled = false; b.removeAttribute('aria-busy'); });
const fill = async (page, sel, v) => { if (sel.indexOf('select') !== -1 || sel === '#co_options') await page.selectOption(sel, v); else await page.fill(sel, v); };
const slot = (page, id) => page.evaluate((id) => { const s = document.getElementById(id + '_-message'); const i = document.getElementById(id + '_') || document.getElementById(id + '_options'); return { text: s.textContent, shown: s.style.display === 'block', role: s.getAttribute('role'), live: s.getAttribute('aria-live'), invalid: i.getAttribute('aria-invalid'), described: (i.getAttribute('aria-describedby') || '').split(' ').indexOf(id + '_-message') !== -1, focus: document.activeElement === i }; }, id);

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  const calls = [];
  let answer = null; let statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 }; let abort = false; let lost = null; let left = 0; let byUid = {}; let next = { type: 'none' }; let died = null;
  await page.route('**/*', async (route) => {
    const u = route.request().url();
    if (u.indexOf(ORIGIN + '/?') === 0 || u === ORIGIN + '/') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head><body></body></html>' });
    const m = u.match(/\/wp-json\/Emsfb\/v1\/payments\/(create|retry|status)/);
    if (!m) return route.fulfill({ status: 404, body: '' });
    const body = route.request().postData();
    calls.push({ route: m[1], url: u, body: body ? JSON.parse(body) : null });
    if (m[1] === 'status' && byUid[new URL(u).searchParams.get('p')]) return route.fulfill({ contentType: 'application/json', body: JSON.stringify(byUid[new URL(u).searchParams.get('p')]) });
    if (m[1] === 'status' && lost && left-- > 0) return lost === 'abort' ? route.abort('internetdisconnected') : route.fulfill(lost);
    if (m[1] === 'status') return route.fulfill(Object.assign(statusAnswer.state === 'unknown' ? { status: 404 } : {}, { contentType: 'application/json', body: JSON.stringify(statusAnswer) }));
    if (abort) return route.abort('internetdisconnected');
    if (died) return route.fulfill(died);
    if (answer) return route.fulfill({ status: answer.status || 200, contentType: 'application/json', body: JSON.stringify(answer.body) });
    const pay = { uid: 'Caaaaaaaaaaaaaaaaaaaaa', sig: 'b'.repeat(32), gateway: 'gwa', status: 'pending', next, test_mode: true, total_minor: 15000, currency: 'EUR', poll_until: Math.floor(Date.now() / 1000) + 2 };
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data: { success: true, pay } }) });
  });
  await setup(page);
  const creates = () => calls.filter((c) => c.route === 'create').length;

  // 1: marks
  const marks = () => page.evaluate(() => ['em', 'mo', 'co'].map((id) => document.getElementById(id + '_req').textContent + '|' + (document.getElementById(id + '_') || document.getElementById(id + '_options')).getAttribute('aria-required')).join(' '));
  t('1: the payer e-mail (every payment) is marked required on the page; mobile and country not for the card', (await marks()) === '*|true |false |false', await marks());
  await page.click('[data-pf-method="oney"]');
  t('1: Oney chosen → the mobile and the country are marked too (star with "Needed for the payment", aria-required)', (await marks()) === '*|true *|true *|true' && (await page.getAttribute('#mo_req', 'title')) === TEXT.neededForPay, await marks());
  await page.click('[data-pf-method="card"]');

  // 2: empty
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  let s = await slot(page, 'em');
  t('2: e-mail empty → the message at the e-mail field ("Please fill in "Email" …"), shown', s.shown && s.text === 'Please fill in "Email": it is needed for the payment.', s);
  t('2: ...role alert, aria-live assertive, the input aria-invalid and described by the message, focused', s.role === 'alert' && s.live === 'assertive' && s.invalid === 'true' && s.described && s.focus, s);
  t('2: ...the input keeps its own aria-describedby too', (await page.getAttribute('#em_', 'aria-describedby')).split(' ').indexOf('em-des') !== -1);
  t('2: ...no payments/create request', creates() === 0);
  await page.type('#em_', 'a');
  s = await slot(page, 'em');
  t('2: typing in the field clears its message and aria-invalid', !s.shown && s.text === '' && s.invalid === null, s);

  // 3: formats
  await page.fill('#em_', 'ana@example');
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  s = await slot(page, 'em');
  t('3: e-mail without a domain → "Please enter a valid e-mail address in "Email"." at the field, no request', s.text === 'Please enter a valid e-mail address in "Email".' && s.focus && creates() === 0, s);
  // A character the provider refuses in the value (schema "reject", e.g. "+" in an Oney e-mail).
  await page.fill('#em_', 'ana+shop@example.test');
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  s = await slot(page, 'em');
  t('3: a "+" the provider refuses in the e-mail → "This payment method does not accept + in "Email" …" at the field, no request', s.text === 'This payment method does not accept + in "Email". Please enter it without +, or choose another payment method.' && s.focus && creates() === 0, s);
  await page.fill('#em_', 'ana@example.test');
  await page.click('[data-pf-method="oney"]');
  await page.fill('#mo_', '06 12 34 56 78');
  await page.selectOption('#co_options', 'France');
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  s = await slot(page, 'mo');
  t('3: Oney: a mobile number without the country code → its message at the mobile field, no request', s.text === 'Please enter the phone number in "Mobile" with its country code, starting with + (for example +33 6 12 34 56 78).' && s.focus && creates() === 0, s);
  await page.fill('#mo_', '+33 6 12 34 56 78');
  await page.selectOption('#co_options', 'Germany');
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  s = await slot(page, 'co');
  t('3: Oney: a country the method does not take → its message at the country field, no request', /not available for the country in "Country"/.test(s.text) && s.invalid === 'true' && creates() === 0, s);
  t('3: ...the same words in the payment field\'s status line (for a field on another step)', /not available for the country/.test(await page.textContent('[data-pf-status]')));
  await page.selectOption('#co_options', 'France');
  await page.click('[data-pf-pay]');
  await page.waitForFunction(() => /Checking|Waiting|checking/i.test(document.querySelector('[data-pf-status]').textContent) || document.querySelector('[data-pf-pay]').disabled, null, { timeout: 3000 }).catch(() => {});
  await page.waitForTimeout(200);
  t('3: everything right → exactly one payments/create request with the chosen method', creates() === 1 && calls.find((c) => c.route === 'create').body.pay.method === 'oney');

  // 4: server field answer
  await reset(page);
  answer = { body: { success: true, data: { success: false, code: 'payer_invalid', field_id: 'mo', m: 'Please enter a valid phone number in "Mobile".' } } };
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(400);
  s = await slot(page, 'mo');
  t('4: the server\'s payer_invalid (field_id mo) → the message at the mobile field, focused', s.text === 'Please enter a valid phone number in "Mobile".' && s.invalid === 'true' && s.focus, s);

  // 5: refusals
  await reset(page);
  answer = { body: { success: true, data: { success: false, code: 'insufficient_funds', m: 'The payment was declined because there were not enough funds. You have not been charged. Please use another card or payment method.' } } };
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(400);
  t('5: provider declined (insufficient funds) → its specific words, not "cannot take payments"', /not enough funds/.test(await page.textContent('[data-pf-status]')));
  await reset(page);
  answer = { status: 429, body: { success: false, data: { code: 'efb_rate_limited' } } };
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(400);
  t('5: EFB\'s rate limit without a text → "Too many payment attempts …"', (await page.textContent('[data-pf-status]')).indexOf(TEXT.rateLimited) !== -1, await page.textContent('[data-pf-status]'));
  await reset(page);
  answer = null; abort = true;
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(500);
  t('5: the site not reachable → "We could not reach the site … You will not be charged twice.", never "not charged"', (await page.textContent('[data-pf-status]')).indexOf(TEXT.network) !== -1 && !/not (been )?charged/i.test(TEXT.network), await page.textContent('[data-pf-status]'));
  abort = false;
  const moment = 'Something went wrong. Please try again in a moment.';
  const dead = { 'an empty answer': { status: 200, contentType: 'application/json', body: '' }, 'an empty error': { status: 500, contentType: 'text/html', body: '' }, 'the word null': { status: 200, contentType: 'application/json', body: 'null' },
    'a server\'s error page': { status: 502, contentType: 'text/html', body: '<html><body>Bad Gateway</body></html>' }, 'WordPress\' own error': { status: 500, contentType: 'application/json', body: JSON.stringify({ code: 'internal_server_error', message: '<p>There has been a critical error on this website.</p>', data: { status: 500 } }) } };
  for (const what of Object.keys(dead)) {
    const said = [];
    for (const last of [null, { uid: 'Caaaaaaaaaaaaaaaaaaaaa', sig: 'b'.repeat(32) }]) { // Pay, Try again
      await reset(page);
      died = dead[what];
      if (last) await page.evaluate((l) => { const el = document.querySelector('.efb-pf'); el._last = l; return window.EFBPay.retry('9'); }, last);
      else { await page.click('[data-pf-pay]'); await page.waitForTimeout(300); }
      said.push(await page.textContent('[data-pf-status]'));
      died = null;
    }
    t('5: ' + what + ', at Pay and at Try again → "try again in a moment"', said.every((x) => x === moment), said);
  }
  died = dead['an empty answer'];
  const older = await page.evaluate(async (l) => { const T = window.efb_pay_vars.text, was = T.tryLater; delete T.tryLater; const el = document.querySelector('.efb-pf'); el._last = l; await window.EFBPay.retry(el); T.tryLater = was; return el.querySelector('[data-pf-status]').textContent; }, { uid: 'Caaaaaaaaaaaaaaaaaaaaa', sig: 'b'.repeat(32) });
  died = null;
  t('5: ...a page a cache kept from before the update (its texts lack this one) is not left without words', older === TEXT.noScript, older);
  await reset(page);
  await page.screenshot({ path: path.join(process.env.EFB_TEST_OUT || require('os').tmpdir(), 'pay-field-messages-ltr.png') });

  // 6: back from the provider's cancel link
  calls.length = 0;
  await setup(page, '?efb_pay=Caaaaaaaaaaaaaaaaaaaaa&efb_ps=' + 'b'.repeat(32) + '&efb_pc=1');
  await page.waitForFunction(() => !!document.querySelector('.efb-pf-retry'), null, { timeout: 5000 }).catch(() => {});
  t('6: back through the cancel link, still open → "You left the payment page before paying …" with Try again; the address cleaned', (await page.textContent('[data-pf-status]')).indexOf(TEXT.returnedCancel) !== -1 && await page.isVisible('.efb-pf-retry') && !/efb_pc/.test(await page.evaluate(() => location.href)), await page.textContent('[data-pf-status]'));

  // 7: right to left at 375 px
  await page.setViewportSize({ width: 375, height: 800 });
  await setup(page, '', 'rtl');
  await page.click('[data-pf-pay]');
  await page.waitForTimeout(150);
  s = await slot(page, 'em');
  const rtl = await page.evaluate(() => ({ dir: getComputedStyle(document.getElementById('em_-message')).direction, fit: document.documentElement.scrollWidth <= window.innerWidth + 1 }));
  t('7: RTL at 375 px: the message in the field\'s slot (right to left), no horizontal scroll', s.shown && s.role === 'alert' && rtl.dir === 'rtl' && rtl.fit, Object.assign({}, s, rtl));
  await page.screenshot({ path: path.join(process.env.EFB_TEST_OUT || require('os').tmpdir(), 'pay-field-messages-rtl-375.png') });

  // 8: loaded again while the payment is still open
  await page.setViewportSize({ width: 1280, height: 800 });
  const RET = '?efb_pay=Caaaaaaaaaaaaaaaaaaaaa&efb_ps=' + 'b'.repeat(32);
  const asked = () => calls.filter((c) => c.route === 'status').length;
  const again = async (q) => { calls.length = 0; await setup(page, q || ''); await page.waitForTimeout(700); return page.textContent('[data-pf-status]'); };
  let txt = await again(RET);
  t('8: back from the provider, still open: "We are waiting … please do not pay again … If you have not paid, you can start again"', txt.indexOf(TEXT.notSure) !== -1, txt);
  txt = await again();
  t('8: the page loaded again: the same words, the state is asked again', txt.indexOf(TEXT.notSure) !== -1 && asked() > 0, [txt, asked()]);
  t('8: Pay cannot be pressed a second time while the payment is being confirmed', await page.isDisabled('[data-pf-pay]'));
  txt = await again('?other=1');
  t('8: another page (address) of the site in this tab says nothing', txt === '' && asked() === 0, [txt, asked()]);
  statusAnswer = { state: 'paid', form_id: 9, message: 'Paid, thank you.' };
  txt = await again();
  t('8: paid in the meantime: said after the reload, once', txt.indexOf('Paid, thank you.') !== -1, txt);
  txt = await again();
  t('8: ...a later load is a fresh form', txt === '' && asked() === 0, [txt, asked()]);
  statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await again(RET);
  statusAnswer = { state: 'failed', form_id: 9, can_retry: true, message: 'Declined.' };
  txt = await again();
  t('8: failed in the meantime: said with "Try again"; a later load is a fresh form', txt.indexOf('Declined.') !== -1 && await page.isVisible('.efb-pf-retry') && await page.isEnabled('[data-pf-pay]') && await again() === '' && await page.isEnabled('[data-pf-pay]'), txt);
  statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await again(RET + '&efb_pc=1');
  txt = await again();
  t('8: left through the cancel link: a later load is a fresh form', txt === '' && asked() === 0, [txt, asked()]);
  await again(RET);
  await page.evaluate(() => { document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); const n = Date.now; Date.now = () => n() + 25 * 3600 * 1000; /* the wait ends */ });
  await page.waitForSelector('[data-pf-pay]:not(:disabled)', { timeout: 15000 });
  await page.click('[data-pf-pay]'); await page.waitForTimeout(500);
  t('8: a new attempt was started: a later load does not bring the old one back', creates() === 1 && await again() === '', creates());

  // 9: two gateways; the payment that is being confirmed was made with 'pf'
  const two = async (q) => { calls.length = 0; await setup(page, q || '', '', true); await page.waitForTimeout(700); return page.evaluate(() => ({
    shown: [...document.querySelectorAll('[data-pf-gwbox]')].filter((b) => !b.hidden).map((b) => b.getAttribute('data-pf-gwbox')).join(), text: (document.querySelector('[data-pf-gwbox]:not([hidden]) [data-pf-status]') || {}).textContent || '',
    on: [...document.querySelectorAll('[data-pf-pay]')].filter((b) => !b.disabled).length, radios: [...document.querySelectorAll('[data-pf-gw-choice]')].filter((r) => !r.matches(':disabled')).length })); };
  statusAnswer = { state: 'pending', form_id: 9, field_id: 'pf', poll_until: 0 };
  for (const q of [RET, '']) {
    const w = await two(q);
    t(`9: ${q ? 'back from the provider' : 'loaded again'}: the waiting text stays in view, no gateway offers a payment`, w.shown === 'pf' && w.text.indexOf(TEXT.notSure) !== -1 && w.on === 0 && w.radios === 0, w);
  }
  await page.evaluate(() => { document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); document.getElementById('btn_send_efb').click(); });
  await page.waitForTimeout(300);
  t('9: the form sent some other way (its own Send) starts no second payment either, and says why', creates() === 0 && (await page.textContent('[data-pf-gwbox="pf"] [data-pf-status]')).indexOf(TEXT.notSure) !== -1, creates());
  statusAnswer = { state: 'failed', form_id: 9, field_id: 'pf', can_retry: true, message: 'Declined.' };
  let w = await two();
  t('9: failed: "Try again", and the other gateway can be chosen and paid with again', w.on === 2 && w.radios === 2 && w.text.indexOf('Declined.') !== -1, w);
  await page.check('[data-pf-gw-choice][value="p2"]');
  t('9: ...its box and Pay', await page.isVisible('[data-pf-gwbox="p2"] [data-pf-pay]') && await page.isEnabled('[data-pf-gwbox="p2"] [data-pf-pay]'));
  statusAnswer = { state: 'pending', form_id: 9, field_id: 'pf', poll_until: 0 };
  await two(RET);
  statusAnswer = { state: 'failed', form_id: 9, field_id: 'pf', can_retry: true, message: 'Declined.' };
  await page.waitForSelector('.efb-pf-retry', { timeout: 15000 });
  t('9: refused while the page waits: every gateway is offered again', (await page.evaluate(() => document.querySelectorAll('[data-pf-pay]:disabled, [data-pf-gw-choice]:disabled').length)) === 0);

  // 10: the first answer after the return is lost
  const look = () => page.evaluate(() => ({ url: location.search, text: (document.querySelector('[data-pf-gwbox]:not([hidden]) [data-pf-status], .efb-pf [data-pf-status]') || {}).textContent || '', pay: [...document.querySelectorAll('[data-pf-pay]')].filter((b) => !b.disabled).length,
    ask: [...document.querySelectorAll('[data-pf-ask] button')].filter((b) => b.offsetParent).map((b) => b.textContent) }));
  const ANSWERS = [['no connection', 'abort'], ['429', { status: 429, headers: { 'Retry-After': '3' }, contentType: 'application/json', body: '{"state":"unknown","retry_after":30}' }], ['an error page', { status: 500, contentType: 'text/html', body: '<h1>error</h1>' }], ['the REST address blocked', { status: 404, contentType: 'application/json', body: '{"code":"rest_no_route","message":"-"}' }]];
  for (const [name, how] of ANSWERS) {
    lost = how; left = 1; statusAnswer = { state: 'paid', form_id: 9, message: 'Paid, thank you.' }; calls.length = 0;
    const from = Date.now();
    await setup(page, RET); await page.waitForTimeout(600);
    w = await look(); const noAmount = (await page.textContent('[data-pf-total]')) === '' || await page.textContent('[data-pf-total]');
    t(`10: ${name}: no payment can be started, the visitor reads that it is checked again, the reference stays in the address`, w.pay === 0 && w.text === TEXT.noAnswer && w.ask.join() === TEXT.askNow && /efb_pay=/.test(w.url), w);
    await page.evaluate(() => { document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); document.getElementById('btn_send_efb').click(); });
    await page.waitForTimeout(200);
    t(`10: ${name}: the form's own Send starts none either`, creates() === 0, creates());
    await page.waitForFunction(() => /Paid, thank you/.test(document.querySelector('[data-pf-status]').textContent), null, { timeout: 8000 }).catch(() => {});
    w = await look();
    t(`10: ${name}: it asks again by itself and shows the result; the reference leaves the address only now`, asked() === 2 && w.text === 'Paid, thank you.' && w.ask.length === 0 && !/efb_pay/.test(w.url), [asked(), w]);
    if (name === 'no connection') t('10: the summary names no amount while the amount is not known', true === noAmount, noAmount);
    if (name === '429') t('10: 429: not before the time the site asked for', Date.now() - from >= 3000, Date.now() - from);
  }
  // the button, focus, a reload, the end of the wait
  lost = { status: 503, contentType: 'text/html', body: 'x' }; left = 99; calls.length = 0;
  await setup(page, RET); await page.waitForSelector('[data-pf-ask] button', { timeout: 3000 }).catch(() => {});
  let n10 = asked();
  await page.focus('[data-pf-ask] button').catch(() => {}); await page.keyboard.press('Enter'); await page.waitForTimeout(300);
  t('10: "Check again" with the keyboard asks at once and keeps the focus', asked() === n10 + 1 && await page.evaluate(() => !!document.activeElement.closest('[data-pf-ask]')), [n10, asked()]);
  t('10: the message is announced once, not at every question', await page.evaluate(async () => { let c = 0; new MutationObserver((l) => { c += l.length; }).observe(document.querySelector('[data-pf-status]'), { childList: true, characterData: true, subtree: true }); await new Promise((r) => setTimeout(r, 4500)); return c; }) === 0);
  await setup(page, RET); await page.waitForTimeout(500); w = await look();
  t('10: the page loaded again: still held, still asked', w.pay === 0 && w.text === TEXT.noAnswer, w);
  await setup(page, ''); await page.waitForTimeout(500); w = await look();
  t('10: Back to the form\'s own address in this tab: held as well', w.pay === 0 && w.text === TEXT.noAnswer, w);
  await page.evaluate(() => { const n = Date.now; Date.now = () => n() + 70 * 1000; });
  await page.click('[data-pf-ask] button').catch(() => {}); await page.waitForTimeout(400); w = await look();
  t('10: no answer for a minute: a second button gives the form back to who has not paid', w.ask.length === 2 && w.ask[1] === TEXT.notPaid && w.pay === 0, w);
  answer = { status: 500, body: null };
  await page.focus('[data-pf-ask] button:nth-of-type(2)'); await page.keyboard.press('Enter'); await page.waitForTimeout(300); const first = await look();
  await page.keyboard.press('Enter'); await page.waitForTimeout(300); w = await look(); answer = null;
  t('10: ...the site does not answer that either: a second press does it: Pay is back, no word about "not charged", no reference left', first.pay === 0 && first.text === TEXT.unsure && w.pay === 1 && w.text === TEXT.goOn && w.ask.length === 0 && !/efb_pay/.test(w.url) && await page.evaluate(() => sessionStorage.getItem('efb_pay_open')) === null, w);
  t('10: ...the focus goes to the message at the payment field, not to the page', await page.evaluate(() => document.activeElement.hasAttribute('data-pf-status')));
  left = 0; statusAnswer = { state: 'paid', form_id: 9, message: 'Paid, thank you.' };
  await page.waitForFunction(() => /Paid, thank you/.test(document.querySelector('[data-pf-status]').textContent), null, { timeout: 8000 }).catch(() => {});
  t('10: ...and a payment that turns out to be paid is still shown', (await look()).text === 'Paid, thank you.');
  // an order the site does not know; failed and cancelled after a lost answer
  lost = null; statusAnswer = { state: 'unknown' };
  await setup(page, RET); await page.waitForTimeout(600); w = await look();
  t('10: an order the site does not know: said (do not pay twice, ask the owner), the form can be used', w.text === TEXT.noPayment && w.pay === 1 && !/efb_pay/.test(w.url), w);
  lost = 'abort'; left = 1; statusAnswer = { state: 'failed', form_id: 9, can_retry: true, message: 'Declined.' };
  await setup(page, RET); await page.waitForSelector('.efb-pf-retry', { timeout: 6000 }).catch(() => {}); w = await look();
  t('10: failed after a lost answer: its reason, "Try again", Pay is back', /^Declined\./.test(w.text) && w.pay === 1 && w.ask.length === 0, w);
  left = 1; statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await setup(page, RET + '&efb_pc=1'); await page.waitForTimeout(500);
  t('10: cancelled, answer lost: nothing about "not charged" before the site has said so', (await look()).text === TEXT.noAnswer, await look());
  await page.waitForSelector('.efb-pf-retry', { timeout: 6000 }).catch(() => {}); w = await look();
  t('10: ...then "You left the payment page …" with Try again', w.text.indexOf(TEXT.returnedCancel) === 0 && w.pay === 1, w);
  lost = 'abort'; left = 1; statusAnswer = { state: 'pending', form_id: 9, field_id: 'pf', poll_until: 0 };
  calls.length = 0; await setup(page, RET, '', true); await page.waitForTimeout(500);
  w = await page.evaluate(() => ({ on: [...document.querySelectorAll('[data-pf-pay]')].filter((b) => !b.disabled).length, radios: [...document.querySelectorAll('[data-pf-gw-choice]')].filter((r) => !r.matches(':disabled')).length }));
  t('10: two gateways: neither can be chosen or paid with while the answer is missing', w.on === 0 && w.radios === 0, w);
  await page.waitForFunction((x) => (document.querySelector('[data-pf-gwbox="pf"] [data-pf-status]').textContent || '').indexOf(x) !== -1, TEXT.notSure, { timeout: 6000 }).catch(() => {});
  t('10: ...the answer says pending: the box of the chosen gateway waits, the other one is quiet', await page.isVisible('[data-pf-gwbox="pf"]') && (await page.textContent('[data-pf-gwbox="p2"] [data-pf-status]')) === '' && (await page.$$('[data-pf-ask]')).length === 1 && await page.isVisible('[data-pf-gwbox="pf"] [data-pf-ask]'));
  await page.setViewportSize({ width: 375, height: 800 });
  lost = 'abort'; left = 99; await setup(page, RET, 'rtl'); await page.waitForTimeout(500);
  await page.evaluate(() => { const n = Date.now; Date.now = () => n() + 70 * 1000; }); await page.click('[data-pf-ask] button').catch(() => {}); await page.waitForTimeout(400);
  t('10: RTL at 375 px: message and both buttons fit', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1 && [...document.querySelectorAll('[data-pf-ask] button')].length === 2 && [...document.querySelectorAll('[data-pf-ask] button')].every((b) => { const r = b.getBoundingClientRect(); return r.left >= 0 && r.right <= window.innerWidth; })));
  await page.setViewportSize({ width: 1280, height: 800 });
  lost = null;

  // 11: the amount of the stored payment, on a form whose own total is something else
  const total = () => page.textContent('[data-pf-total]');
  for (const st of ['pending', 'failed']) {
    statusAnswer = { state: st, form_id: 9, can_retry: st === 'failed', message: 'x', total_minor: 2700, currency: 'EUR', poll_until: 0 };
    await setup(page, RET); await page.waitForTimeout(600);
    t(`11: ${st}: the summary shows the amount of this payment (27.00), not what the empty form adds up to`, /27\.00/.test(await total()) && (await page.evaluate(() => document.querySelector('[data-pf-lines]').children.length)) === 0, await total());
  }
  await page.evaluate(() => sessionStorage.clear());

  // 12: sent to the provider, and the visitor goes Back
  next = { type: 'redirect', url: ORIGIN + '/?bank=1' }; statusAnswer = { state: 'paid', form_id: 9, message: 'Paid, thank you.' };
  const leave = async () => { await setup(page, ''); await page.evaluate(() => { document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); }); await page.click('[data-pf-pay]'); await page.waitForURL(/bank=1/, { timeout: 5000 }); };
  await leave(); txt = await again('');
  t('12: paid at the provider, Back to the form: the payment is shown, not an empty form to pay again', txt === 'Paid, thank you.' && creates() === 0, txt);
  statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await leave(); txt = await again(''); w = await look();
  t('12: Back while the site says open: nobody said that nothing was paid: held, "do not pay again if you have paid", both buttons at once', txt === TEXT.notSure && w.pay === 0 && w.ask.join() === [TEXT.askNow, TEXT.notPaid].join(), [txt, w]);
  txt = await again(''); w = await look();
  t('12: ...the same after a reload', txt === TEXT.notSure && w.pay === 0 && w.ask.length === 2, [txt, w]);
  next = { type: 'none' };

  // 14: "I have not paid, start again": the server asks the provider (payments/retry {close: 1})
  const press = async () => { await page.focus('[data-pf-ask] button:nth-of-type(2)'); await page.keyboard.press('Enter'); await page.waitForTimeout(350); return look(); };
  const retries = () => calls.filter((c) => c.route === 'retry').map((c) => c.body);
  const reply = (d) => { answer = { body: { success: true, data: d } }; };
  const ends = { form_id: 9, can_retry: true, poll_until: 0 };
  const focus = () => page.evaluate(() => { const a = document.activeElement; return a.hasAttribute('data-pf-status') ? 'message' : (a.closest('[data-pf-ask]') ? 'buttons' : a.tagName); });
  await again(RET);
  reply({ success: true, closed: true, state: Object.assign({ state: 'failed', message: 'The payment was cancelled.' }, ends) });
  w = await press();
  t('14: closed at the provider: said, Try again and Pay, one request that names the payment', w.text.indexOf('The payment was cancelled.') === 0 && w.pay === 1 && w.ask.length === 0 && await page.isVisible('.efb-pf-retry') && retries().length === 1 && retries()[0].close === 1 && retries()[0].sure === 0 && retries()[0].uid === 'Caaaaaaaaaaaaaaaaaaaaa', [w, retries()]);
  t('14: ...the focus is at the message', await focus() === 'message', await focus());
  await again(RET);
  reply({ success: false, code: 'pay_paid', m: 'Paid.', state: { state: 'paid', form_id: 9, message: 'Paid, thank you.' } });
  w = await press();
  t('14: he had paid: the result, no way to pay again from here', w.text === 'Paid, thank you.' && w.ask.length === 0 && !(await page.$('.efb-pf-retry')), w);
  await again(RET);
  reply({ success: false, code: 'pay_wait', m: 'We are waiting.', sure: false, busy: true, state: { state: 'pending', form_id: 9 } });
  w = await press();
  t('14: the money is under way: said, held, no second step', w.text === 'We are waiting.' && w.pay === 0 && w.ask.join() === TEXT.askNow && await focus() === 'message', [w, await focus()]);
  await again(RET);
  reply({ success: false, code: 'pay_wait', m: 'Press again.', sure: true, state: { state: 'pending', form_id: 9 } });
  w = await press(); let f14 = await focus();
  t('14: it cannot be closed: said, still held, the button stays under the finger', w.text === 'Press again.' && w.pay === 0 && w.ask.length === 2 && f14 === 'buttons', [w, f14]);
  await page.waitForTimeout(3500);
  t('14: ...and stays said while the page asks on', (await look()).text === 'Press again.');
  reply({ success: true, closed: false, state: { state: 'pending', form_id: 9, poll_until: 0 } });
  w = await press();
  t('14: the second press: free, with Try again, never "not charged"', retries()[1].sure === 1 && w.text.indexOf(TEXT.goOn) === 0 && w.pay === 1 && !/not (been )?charged/i.test(w.text), [w, retries()]);
  answer = null; await page.click('.efb-pf-retry'); await page.waitForTimeout(300);
  t('14: ...Try again says so to the server', retries()[2].sure === 1 && !retries()[2].close, retries());

  // 15: Try again, and the form sent again, when the server says no
  statusAnswer = Object.assign({ state: 'failed', message: 'Declined.', total_minor: 2700, currency: 'EUR' }, ends);
  await again(RET);
  reply({ success: false, code: 'pay_wait', m: 'Press again.', sure: true, state: { state: 'pending', form_id: 9 } });
  statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await page.click('.efb-pf-retry'); await page.waitForTimeout(400); w = await look();
  t('15: Try again, the earlier one may still be paid: held with the buttons', w.text === 'Press again.' && w.pay === 0 && w.ask.length === 2, w);
  statusAnswer = Object.assign({ state: 'failed', message: 'Declined.' }, ends);
  await again(RET); answer = null;
  await page.focus('#em_'); await page.keyboard.type('b@example.test'); await page.evaluate(() => window.efbSet(document.getElementById('em_')));
  await page.click('[data-pf-pay]'); await page.waitForTimeout(400);
  const sent = calls.filter((c) => c.route === 'create').map((c) => c.body.pay.prev);
  t('15: the form was changed after the failure: Pay sends the form and names the earlier payment', retries().length === 0 && sent.length === 1 && sent[0].uid === 'Caaaaaaaaaaaaaaaaaaaaa' && sent[0].sig === 'b'.repeat(32), [retries(), sent]);

  // 16: a payment that finishes on the page (an adapter that asks)
  statusAnswer = { state: 'pending', form_id: 9, poll_until: Math.floor(Date.now() / 1000) + 900 };
  const onPage = async () => { calls.length = 0; await setup(page, ''); await page.evaluate(() => { window.ended = []; window.EFBPay.registerAdapter('gwa', { mount: (c) => { c.poll().then((x) => window.ended.push(x)); } }); document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); }); await page.click('[data-pf-pay]'); await page.waitForTimeout(500); };
  await onPage(); w = await look();
  t('16: the page waits, no way to pay again offered yet', w.text === TEXT.pending && w.ask.length === 0 && w.pay === 0, w);
  await page.evaluate(() => { const n = Date.now; Date.now = () => n() + 70 * 1000; }); await page.waitForTimeout(3500); w = await look();
  t('16: ...after a minute the two buttons', w.ask.length === 2 && w.text === TEXT.notSure, w);
  reply({ success: true, closed: true, state: Object.assign({ state: 'failed', message: 'The payment was cancelled.' }, ends) });
  await press();
  t('16: ...closed: the adapter is told that it is over', (await page.evaluate(() => window.ended)).join() === 'true');
  answer = null; await onPage(); txt = await again(''); w = await look();
  t('16: loaded again meanwhile: held, not "you left before paying"', txt === TEXT.notSure && w.pay === 0, [txt, w]);

  // 17: a form that is drawn later (a pop-up), also without session storage
  for (const blocked of [false, true]) {
    await page.evaluate(() => sessionStorage.clear());
    lost = 'abort'; left = 1; statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
    const p2 = await browser.newPage();
    await p2.route('**/*', async (route) => {
      const u = route.request().url();
      if (/payments\/status/.test(u)) return left-- > 0 ? route.abort('internetdisconnected') : route.fulfill({ contentType: 'application/json', body: JSON.stringify(statusAnswer) });
      return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"></head><body></body></html>' });
    });
    if (blocked) await p2.addInitScript(() => { Object.defineProperty(window, 'sessionStorage', { get() { throw new Error('blocked'); } }); });
    left = 99;
    await setup(p2, RET, '', false, true); await p2.waitForTimeout(300);
    await p2.evaluate(() => { document.body.appendChild(window.kept); }); await p2.waitForTimeout(900);
    const l1 = await p2.evaluate(() => ({ text: document.querySelector('[data-pf-status]').textContent, ask: document.querySelectorAll('[data-pf-ask] button').length, off: document.querySelector('[data-pf-pay]').disabled }));
    left = 0; await p2.click('[data-pf-ask] button').catch(() => {}); await p2.waitForTimeout(500);
    const l2 = await p2.evaluate(() => ({ text: document.querySelector('[data-pf-status]').textContent, ask: document.querySelectorAll('[data-pf-ask] button').length, off: document.querySelector('[data-pf-pay]').disabled }));
    t(`17: the form is drawn while the answer is missing${blocked ? ' (no session storage)' : ''}: held, said, with its button; then the answer`, l1.text === TEXT.noAnswer && l1.ask === 1 && l1.off && l2.text === TEXT.notSure && l2.ask === 2 && l2.off, [l1, l2]);
    // drawn after the answer
    await setup(p2, RET, '', false, true); await p2.waitForTimeout(500);
    await p2.evaluate(() => { document.body.appendChild(window.kept); }); await p2.waitForTimeout(1200);
    const l3 = await p2.evaluate(() => ({ text: document.querySelector('[data-pf-status]').textContent, ask: document.querySelectorAll('[data-pf-ask] button').length }));
    t(`17: ...drawn after the answer${blocked ? ' (no session storage)' : ''}: the same`, l3.text === TEXT.notSure && l3.ask === 2, l3);
    await p2.close();
  }
  lost = null; left = 0;

  // 18: the page holds a payment that failed; another one of the same entry (its answer was lost, a second tab) is open
  const NEW = { uid: 'Daaaaaaaaaaaaaaaaaaaaa', sig: 'd'.repeat(32) };
  const old = async () => { byUid = {}; await page.evaluate(() => sessionStorage.clear()); statusAnswer = Object.assign({ state: 'failed', message: 'Declined. You have not been charged.', total_minor: 2700, currency: 'EUR' }, ends); await again(RET); byUid = { [NEW.uid]: { state: 'pending', form_id: 9, poll_until: 0 } }; };
  const waits = (more) => reply(Object.assign({ success: false, code: 'pay_wait', m: 'Press again.', sure: true, busy: false, ref: NEW, state: { state: 'pending', form_id: 9, poll_until: 0 } }, more));
  const isHeld = (x, n) => x.pay === 0 && x.ask.length === n && !/not (been )?charged/i.test(x.text);
  await old(); waits();
  await page.click('.efb-pf-retry'); await page.waitForTimeout(500); w = await look();
  t('18: Try again: held with the way on, no "not charged"', w.text === 'Press again.' && isHeld(w, 2) && !(await page.$('.efb-pf-retry')), w);
  t('18: ...the page asks about the open one', calls.filter((c) => c.route === 'status').pop().url.indexOf(NEW.uid) !== -1);
  reply({ success: true, closed: false, state: { state: 'pending', form_id: 9, poll_until: 0 } });
  w = await press(); const r18 = retries().pop();
  t('18: ...the next press is the second step, for the open one: free', r18.uid === NEW.uid && r18.sig === NEW.sig && r18.sure === 1 && w.pay === 1 && await page.isVisible('.efb-pf-retry'), [r18, w]);
  await old(); waits();
  await page.click('.efb-pf-retry'); await page.waitForTimeout(300); answer = null; txt = await again(''); w = await look();
  t('18: ...loaded again: still held, about the open one', isHeld(w, 2) && calls.some((c) => c.route === 'status' && c.url.indexOf(NEW.uid) !== -1), [txt, w]);
  await old(); waits({ sure: false, busy: true, m: 'We are waiting.' });
  await page.click('.efb-pf-retry'); await page.waitForTimeout(500); w = await look();
  t('18: the newer one is under way: held, no second step', w.text === 'We are waiting.' && isHeld(w, 1), w);
  await old(); waits({ sure: false });
  await page.click('.efb-pf-retry'); await page.waitForTimeout(500); w = await look();
  t('18: a second tab opens it at this moment: held, both buttons', isHeld(w, 2), w);
  w = await press();
  t('18: ..."I have not paid" is not the second step yet', retries().pop().sure === 0 && isHeld(w, 2), [retries().pop(), w]);
  await press();
  t('18: ...also when it is pressed again', retries().pop().sure === 0, retries().pop());
  byUid[NEW.uid] = { state: 'paid', form_id: 9, message: 'Paid, thank you.' }; await page.waitForTimeout(4000);
  t('18: ...paid in the other tab: shown here by itself', (await look()).text === 'Paid, thank you.', await look());
  byUid = { [NEW.uid]: { state: 'pending', form_id: 9, poll_until: 0 } }; statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await again(RET); waits(); w = await press();
  t('18: "I have not paid" answered about another open one: the page follows that one', isHeld(w, 2) && w.text === 'Press again.', w);
  await press();
  t('18: ...and its next press is about it', retries().pop().uid === NEW.uid && retries().pop().sure === 1, retries().pop());
  // 19: the newer one is being opened at the provider: "wait a moment" until it is open; "sure" about one attempt is not said about another
  byUid = {}; await old();
  const opening = { state: 'pending', form_id: 9, poll_until: Math.floor(Date.now() / 1000) + 900, opening: true, message: 'Please wait a moment.' };
  byUid = { [NEW.uid]: opening }; waits({ sure: false, m: 'Please wait a moment.', state: opening });
  await page.click('.efb-pf-retry'); await page.waitForTimeout(500); w = await look();
  t('19: being prepared: said, held', w.text === 'Please wait a moment.' && isHeld(w, 2), w);
  await page.waitForTimeout(3500);
  t('19: ...and stays said while it lasts', (await look()).text === 'Please wait a moment.', await look());
  byUid = { [NEW.uid]: Object.assign({}, opening, { opening: undefined }) }; await page.waitForTimeout(5000); w = await look();
  t('19: ...open now: the usual sentence, the way on', w.text === TEXT.notSure && isHeld(w, 2), w);
  byUid = { [NEW.uid]: opening }; txt = await again(''); w = await look();
  t('19: loaded again while it is being prepared: the same sentence', w.text === 'Please wait a moment.' && isHeld(w, 2), [txt, w]);
  byUid = {}; await page.evaluate(() => sessionStorage.clear()); statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 };
  await again(RET + '&efb_pc=1'); waits({ sure: false, state: Object.assign({ state: 'failed', message: 'Declined.' }, ends) });
  await page.click('.efb-pf-retry'); await page.waitForTimeout(500); await page.click('.efb-pf-retry'); await page.waitForTimeout(300);
  const pair = retries().slice(-2);
  t('19: back by the cancel link: sure about that payment, not about the next one', pair[0].sure === 1 && pair[1].uid === NEW.uid && pair[1].sure === 0, pair);
  // the answer to Try again is lost
  await old(); answer = null; abort = true; await page.click('.efb-pf-retry'); await page.waitForTimeout(400); abort = false; w = await look();
  t('18: the answer to Try again is lost: said without "not charged", Pay stays and shows the amount of this payment', w.text.indexOf(TEXT.network) === 0 && !/not (been )?charged/i.test(w.text) && w.pay === 1 && /27\.00/.test(await total()), [w, await total()]);
  byUid = {}; statusAnswer = { state: 'pending', form_id: 9, poll_until: 0 }; await page.evaluate(() => sessionStorage.clear());

  // 13: the answer to Pay itself is lost: nothing has been charged; Pay again is the same attempt, never a second one
  await setup(page, ''); await page.evaluate(() => { document.getElementById('em_').value = 'a@example.test'; window.efbSet(document.getElementById('em_')); });
  calls.length = 0; abort = true; await page.click('[data-pf-pay]'); await page.waitForTimeout(400); abort = false; await page.click('[data-pf-pay]'); await page.waitForTimeout(400);
  const keys = calls.filter((c) => c.route === 'create').map((c) => c.body.pay.attempt_key);
  t('13: the answer to Pay is lost: pressed again it is the same attempt', keys.length === 2 && keys[0] === keys[1], keys);

  await browser.close();
  console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
