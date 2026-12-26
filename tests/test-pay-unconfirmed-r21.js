/**
 * QA r21 (decision 23): the older PayPal field after the visitor approved the payment. The file of the add-on runs in a
 * VM; the site's answers to the capture are given in turn ("lost": the request fails).
 *  - a lost or unclear answer is asked again, up to five times with growing pauses, for the same order;
 *  - still unclear: the page's phrase for a payment that may have been taken, never "Error" or "Capture failed";
 *  - refused: the reason, asked once; paid: the payment row is added once;
 *  - core's notice (noti_message_efb) leaves what is in the box, PayPal's button too, as it is.
 *
 * Run: node tests/test-pay-unconfirmed-r21.js   (needs vendor/paypal, or EFB_VENDORES_DIR)
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const dir = [path.join(__dirname, '..', 'vendor/paypal'), process.env.EFB_VENDORES_DIR ? process.env.EFB_VENDORES_DIR + '/paypal' : ''].find((d) => d && fs.existsSync(d + '/assets/js/paypal_efb.js'));
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + l + (ok || d === undefined ? '' : ' ' + JSON.stringify(d))); };
const PENDING = 'MAY-HAVE-BEEN-CHARGED';

async function approve(answers) {
  const out = { asked: [], notices: [], paid: 0, waits: [] }; let buttons = null;
  const el = () => ({ classList: { add() {}, remove() {}, contains() { return false; } }, appendChild() {}, setAttribute() {}, remove() {} });
  const quiet = { log() {}, warn() {}, error() {} };
  const ctx = { console: quiet, setTimeout: (f, ms) => { out.waits.push(ms); f(); }, URL, Headers: class {}, navigator: { onLine: true }, valj_efb: [{ steps: 1 }],
    document: { createElement: el, head: el(), getElementById: el, querySelector: el, addEventListener() {} },
    efb_var: { rest_url: '/', text: { error: 'Error' } }, efb_request_health: { payment_pending_message: PENDING }, noti_message_efb: (m) => out.notices.push(m),
    paypal: { Buttons(o) { buttons = o; return { render() {} }; } },
    fetch: async (u, o) => { out.asked.push(JSON.parse(o.body).orderID); const a = answers[Math.min(out.asked.length, answers.length) - 1]; if (a === 'lost') throw new TypeError('Failed to fetch'); return { ok: true, json: async () => ({ success: true, data: a }) }; } };
  ctx.window = ctx; vm.createContext(ctx); vm.runInContext(fs.readFileSync(dir + '/assets/js/paypal_efb.js', 'utf8'), ctx);
  ctx.fun_add_payout_efb = () => { out.paid++; };
  await ctx.fun_paypal_btn_efb('ORDER1', 10); await buttons.onApprove({ orderID: 'ORDER1' }, {});
  return out;
}

(async () => {
  if (!dir) console.log('[SKIP] the PayPal add-on is not here (vendor/paypal)');
  else {
    const unclear = { success: false, code: 'pay_uncertain', m: 'x' };
    let r = await approve([{ success: true }]); check('paid at once: one row, asked once', r.paid === 1 && r.asked.length === 1 && !r.notices.length, r);
    r = await approve(['lost', { success: true }]); check('the first answer is lost: asked again for the same order, then paid once', r.paid === 1 && r.asked.join() === 'ORDER1,ORDER1' && !r.notices.length, r);
    r = await approve([unclear, 'lost', { success: true }]); check('unclear twice, then paid: one row', r.paid === 1 && r.asked.length === 3 && !r.notices.length, r);
    r = await approve(['lost']); check('never an answer: asked five times with growing pauses, then "may have been charged"', r.paid === 0 && r.asked.length === 5 && r.waits.every((w, i) => !i || w > r.waits[i - 1]) && r.notices.join() === PENDING, r);
    r = await approve([unclear]); check('always unclear: the same phrase', r.paid === 0 && r.asked.length === 5 && r.notices.join() === PENDING, r);
    r = await approve(['lost', { success: false, m: 'PAYPAL-DOWN' }]); check('lost, then PayPal cannot be asked: still "may have been charged"', r.paid === 0 && r.notices.join() === PENDING, r);
    r = await approve(['lost', 'lost', 'lost', { success: true }]); check('silent for ten seconds, then paid: one row', r.paid === 1 && r.asked.length === 4 && !r.notices.length, r);
    r = await approve([{ success: false, m: 'DECLINED' }]); check('declined: its reason, asked once', r.paid === 0 && r.asked.length === 1 && r.notices.join() === 'DECLINED', r);
  }
  if (dir) { // the order could not be made (nothing is charged yet): a friendly sentence, never the browser's technical one
    const all = {}, el = (i) => (all[i] = all[i] || { innerHTML: '', classList: { add() {}, remove() {}, contains() { return false; } }, setAttribute() {}, appendChild() {}, remove() {} });
    const ctx = { console: { log() {}, warn() {}, error() {} }, setTimeout: (f) => f(), URL, Headers: class {}, navigator: { onLine: true }, document: { createElement: el, head: el('h'), getElementById: el, querySelector: el, addEventListener() {} },
      efb_var: { rest_url: '/', text: { error: 'Error', payNow: 'Pay', paymentNotStartedNoCharge: 'NOTHING-CHARGED' } }, fetch: async () => { throw new TypeError('Failed to fetch'); } };
    ctx.window = ctx; vm.createContext(ctx); vm.runInContext(fs.readFileSync(dir + '/assets/js/paypal_efb.js', 'utf8'), ctx);
    ctx.post_api_paypal_efb({ id: 1 }, 10); for (let i = 0; i < 9; i++) await new Promise((r) => setImmediate(r));
    check('no answer when the order is made: "nothing was charged", no technical text', /NOTHING-CHARGED/.test(el('afterPayefb').innerHTML) && !/Failed to fetch/.test(el('afterPayefb').innerHTML), el('afterPayefb').innerHTML);
  }
  const src = fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/js/new-efb.js'), 'utf8'), fn = src.match(/\nfunction noti_message_efb\([\s\S]*?\n}\n/)[0];
  const box = { html: '<b>button</b>', insertAdjacentHTML(p, h) { this.added = [p, h]; }, get innerHTML() { return this.html; }, set innerHTML(v) { this.rewritten = true; } };
  const c = { document: { getElementById: (i) => (i === 'beforePay' ? box : null) }, efb_var: { rtl: 0 } }; vm.createContext(c); vm.runInContext(fn + ';noti_message_efb("Hello","danger","beforePay")', c);
  check('core notice: added to the box, what is in it is not made anew', !box.rewritten && box.added && box.added[0] === 'beforeend' && box.added[1].includes('Hello'), box);
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
