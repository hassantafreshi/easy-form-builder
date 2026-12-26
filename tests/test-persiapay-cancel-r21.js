/**
 * QA r21 (decision 22), older Persia Pay field: the visitor cancels at ZarinPal, which sends the Authority back with
 * Status=NOK. The form is filled in again and nothing else: no payment row, the form does not send itself (it did, and
 * the visitor read ZarinPal's refusal in place of "Your payment has not been completed"). With Status=OK it goes on as before.
 * The add-on's real file and core's real restore (new-efb.js, fun_offline_Efb) run together in a VM.
 *
 * Run: node tests/test-persiapay-cancel-r21.js   (needs vendor/persiapay, or EFB_VENDORES_DIR)
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const dir = [path.join(__dirname, '..', 'vendor/persiapay'), process.env.EFB_VENDORES_DIR ? process.env.EFB_VENDORES_DIR + '/persiapay' : ''].find((d) => d && fs.existsSync(d + '/persia_pay-efb.js'));
if (!dir) { console.log('[SKIP] the Persia Pay add-on is not here (vendor/persiapay)'); process.exit(0); }
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + l + (ok || d === undefined ? '' : ' ' + JSON.stringify(d))); };
const AU = 'A'.padEnd(36, '1');

async function back(status, rows, more = {}) {
  const els = {}, el = (id) => (els[id] = els[id] || { id, value: '', innerHTML: '', off: false, dataset: {}, classList: { add() {}, remove(c) { if (c === 'disabled') els[id].sendOn = true; }, contains() { return false; } }, setAttribute() {}, removeAttribute() {}, getContext: () => ({ drawImage() {} }), querySelector: (q) => (q === '[data-pp-ask]' ? el('ask') : null), insertAdjacentHTML() {} });
  const store = (m) => ({ getItem: (k) => (k in m ? m[k] : null), setItem: (k, v) => { m[k] = String(v); }, removeItem: (k) => { delete m[k]; }, hasOwnProperty: (k) => k in m });
  const out = { sent: 0, notices: [], said: [], els, on: {}, went: [], tab: more.tab || { id: '5', payId: 'T1' } };
  const ctx = { console: { log() {}, warn() {}, error() {} }, URL, URLSearchParams, addEventListener(n, f) { out.on[n] = f; }, removeEventListener() {}, setTimeout: (f) => f(), clearTimeout() {}, location: { search: status === null ? '' : '?Authority=' + AU + (status ? '&Status=' + status : '') + (more.search || ''), href: more.href || 'https://example.com/pay', replace: (u) => out.went.push(u) },
    history: { replaceState() {}, pushState() {} }, localStorage: store({ sendback: JSON.stringify(rows) }), sessionStorage: store(out.tab),
    document: { createElement: () => el('new'), head: { appendChild() {} }, body: { appendChild() {} }, documentElement: { lang: 'en' }, getElementById: (id) => (/^missing/.test(id) ? null : el(id)), querySelector: () => null, querySelectorAll: () => [], addEventListener(n, f) { out.on[n] = f; } },
    efb_var: { text: {}, language: 'en' }, lan_name_emsFormBuilder: 'en', sanitize_text_efb: (s) => s, efb_esc_efb: (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'), state_efb: 'run', sendBack_emsFormBuilder_pub: [], fun_disabled_all_pay_efb() {}, change_url_back_persia_pay_efb() {}, fun_total_pay_efb() {},
    valj_efb: [{ type: 'payment', getway: 'persiaPay', steps: 1, captcha: false }], check_form_payment_filled_efb: () => { out.sent++; }, noti_message_efb: (m) => out.notices.push(m), ...more };
  ctx.window = ctx; vm.createContext(ctx);
  const core = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/new-efb.js'), 'utf8');
  vm.runInContext(core.match(/\nasync function fun_offline_Efb\(\) {[\s\S]*?\n}\n/)[0], ctx);
  vm.runInContext(fs.readFileSync(dir + '/persia_pay-efb.js', 'utf8'), ctx);
  for (let i = 0; i < 60; i++) { const h = els.afterPayefb && els.afterPayefb.innerHTML; if (h && h !== out.said[out.said.length - 1]) out.said.push(h); if (more.fetch) await new Promise((g) => setImmediate(g)); else await null; }
  out.rows = ctx.sendBack_emsFormBuilder_pub; return out;
}

(async () => {
  const email = { id_: 'em', id_ob: 'em_', type: 'email', value: 'v@example.test', form_id: 5 };
  let r = await back('NOK', [email]);
  check('cancelled: the form is filled in again', r.els.em_ && r.els.em_.value === 'v@example.test', r.rows);
  check('cancelled: no payment row, the form does not send itself', r.sent === 0 && !r.rows.some((x) => x.type === 'persiapay'), { sent: r.sent, rows: r.rows });
  check('cancelled: "Your payment has not been completed" is said once', r.notices.length === 1 && /has not been completed/.test(r.notices[0]), r.notices);
  r = await back('OK', [email]);
  check('paid: the payment row with the Authority, the form goes on', r.sent === 1 && r.rows.filter((x) => x.type === 'persiapay' && x.authority === AU).length === 1, { sent: r.sent, rows: r.rows });
  r = await back('', [email]);
  check('an Authority without a Status: nothing is sent', r.sent === 0, r.sent);
  // Decision 23: one answer without its field on the new page keeps neither the others nor the paid visitor's way on back.
  const gone = { id_: 'gone', id_ob: 'missing_', type: 'text', value: 'x', form_id: 5 };
  r = await back('OK', [gone, email]);
  check('paid, an answer whose field is not on the page: the others are back, the form goes on', r.sent === 1 && r.els.em_ && r.els.em_.value === 'v@example.test', { sent: r.sent });
  // A repeating group gets its rows back before the answers are filled in.
  const row = { id_: 'nm_r3', id_ob: 'nm_r3_', type: 'text', value: 'Second', form_id: 5 };
  r = await back('OK', [row, email], { EFBRepeater: { restore: (fid, rows) => rows.map((x) => (fid === 5 && x.id_ === 'nm_r3' ? { ...x, id_: 'nm_r1', id_ob: 'nm_r1_' } : x)) } });
  check('paid, a repeating group: the answers go into the rows of the new page', r.sent === 1 && r.els.nm_r1_ && r.els.nm_r1_.value === 'Second' && !r.rows.some((x) => x.id_ === 'nm_r3'), r.rows);
  // What is restored is shown as it was typed: line breaks, the slider's number, text and never markup, an embedded picture only.
  const f = (type, id, value, x) => ({ id_: id, id_ob: id + '_', type, value, form_id: 5, ...x }), px = 'data:image/png;base64,iVBORw0KGgo=';
  const draw = async (v) => { let src = null; await back('NOK', [f('esign', 'sg', v)], { Image: class { set src(x) { src = x; } } }); return src; };
  r = await back('NOK', [f('textarea', 'ta', 'one@n#two & 3 < 4 <b>x</b>'), f('range', 'sl', '70'), f('document', 'dc', '@file@', { url: 'https://example.com/a/<i>cv</i>.pdf', _ord: 'T1' })]);
  check('a multi-line answer has its line breaks back, as text', r.els.ta_.value === 'one\ntwo & 3 < 4 <b>x</b>' && !r.els.ta_.innerHTML, r.els.ta_);
  check('the number beside a slider is the kept one', r.els.sl_.value === '70' && (r.els.sl_rv || {}).textContent === '70', r.els.sl_rv);
  check('the name of an attached document is text', /: i&gt;\.pdf$/.test(r.els['dc_-message'].innerHTML), r.els['dc_-message']);
  check('a signature is drawn from an embedded picture only', (await draw(px)) === px && (await draw('https://example.com/x.png')) === null);
  // The server does not answer where nothing else knows the order: the visitor reads that it is being checked, and it is asked again.
  const net = (answers, x) => { const asked = [], waits = []; return { asked, waits, more: { tab: {}, search: '&efb_pp=' + 'k'.repeat(32), AbortController, fetch: async () => { const a = answers.shift(); asked.push(1); if (!a) throw new TypeError('Failed to fetch'); return { status: a.http || 200, headers: { get: () => a.wait || null }, json: async () => ({ data: a }) }; }, setTimeout: (g, ms) => { if (ms !== 8000) { waits.push(ms); setImmediate(g); } return 1; }, ...x } }; };
  const open = { state: 'open', id: 'T9', form: 5, rows: [email] };
  let w = net([null, null, null, null, null, open]);
  r = await back('OK', [], w.more);
  check('no answer for a while, then the order: the form goes on by itself', w.asked.length === 6 && r.sent === 1 && r.els.em_.value === 'v@example.test' && !r.notices.length, { asked: w.asked.length, sent: r.sent, notices: r.notices });
  check('... with growing pauses', w.waits.filter((x) => x >= 2000).every((x, i, a) => !i || x > a[i - 1]) && w.waits.filter((x) => x >= 2000).length > 1, w.waits);
  check('... and it said that the payment is being checked, with a button to ask now', r.said.some((x) => /do not pay again: we will check again/i.test(x) && /<button[^>]*>Check again/.test(x)) && /Success payment/.test(r.said.pop()), r.said);
  w = net([{ http: 429, wait: '40' }, open]); r = await back('OK', [], w.more);
  check('too many look-ups: the pause the server asks for', w.asked.length === 2 && w.waits.includes(40000) && r.sent === 1, w.waits);
  w = net([{ state: 'none' }]); r = await back('OK', [], w.more);
  check('an order the server does not know: said once, not asked again', w.asked.length === 1 && r.sent === 0 && r.notices.length === 1, { asked: w.asked.length, notices: r.notices });
  // A file that must be attached again: said after a reload too.
  const cv = { id_: 'cv', id_ob: 'cv_', type: 'file', value: '@file@', url: 'https://example.com/u/cv.pdf', form_id: 5 };
  r = await back('OK', [email, cv]); const says = (x) => /attach it again/.test((x.els['cv_-message'] || {}).innerHTML || '');
  const first = says(r); if (r.on.pagehide) r.on.pagehide();
  const t2 = r.tab; await back(null, [], { tab: t2 }); r = await back('OK', [], { tab: t2 });
  check('a file to attach again: said on the first page and after a reload', first && says(r) && !r.rows.some((x) => x.id_ === 'cv'), { first, rows: r.rows });
  // Paid, not stored yet, and the page is loaded again: it opens as the bank opened it.
  r = await back('OK', [email]);
  const tab = r.tab, load = (more) => back(null, [], { tab, ...more });
  const say = (d) => { if (r.on['efb:submit-result']) r.on['efb:submit-result']({ detail: { form_id: 5, ok: false, code: '', field_id: '', ...d } }); };
  let g = await load();
  check('paid, loaded again: back to the paid page of this order', g.went.length === 1 && g.went[0] === 'https://example.com/pay?Authority=' + AU + '&Status=OK', g.went);
  g = await load({ href: 'https://example.com/other' });
  check('another page of this tab: left alone', g.went.length === 0, g.went);
  await load(); g = await load();
  check('a site that takes the words out of the address: two tries, no endless loading', g.went.length === 0, g.went);
  r = await back('OK', [email], { tab }); say({ field_id: 'em' }); say({}); say({});
  g = await load();
  check('two refused sends: still paid', g.went.length === 1, g.went);
  r = await back('OK', [email], { tab }); say({}); g = await load();
  check('the third refused send: the pay button is there again', g.went.length === 0, g.went);
  r = await back('OK', [email], { tab }); say({ ok: true }); g = await load();
  check('stored: the page opens as new, nothing of the visitor is kept', g.went.length === 0 && !tab.efb_ppay_rows && !tab.efb_ppay_back, tab);
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
