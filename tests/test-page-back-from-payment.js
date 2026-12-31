/**
 * Two forms on one page: the visitor filled in the first and paid (or cancelled) with the second at the provider. The page
 * that comes back is a new one: the first form was empty. Its answers come back like after the browser's Back; the form that
 * paid gets its own from the payment script (payment-runtime-efb.js); another address or a return nobody started: nothing.
 *
 * Run: node tests/test-page-back-from-payment.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/choices-efb.js'];
const opt = (id, parent, value) => ({ id_: id, type: 'option', parent, value });
const UID = 'AbCdEfGhIjKlMnOpQrStUv', RET = 'efb_pay=' + UID + '&efb_ps=' + 'a'.repeat(32) + '&efb_pc=1';
(async () => {
  const b = await L.launch();
  const { ctx, page } = await L.open(b, { 71: { row0: { type: 'form' }, fields: [{ id_: 'nm', type: 'text', name: 'Name' }, { id_: 'pw', type: 'password', name: 'Password' }, { id_: 'cb', type: 'checkbox', name: 'Drinks' }, opt('cb1', 'cb', 'Water'), opt('cb2', 'cb', 'Milk')] },
    72: { row0: { type: 'payment' }, fields: [{ id_: 'n2', type: 'text', name: 'Payer' }] } }, { scripts: S,
    route: (rt, u) => { if (u.pathname !== '/other') return false; rt.fulfill({ status: 200, contentType: 'text/html', body: '<p>provider</p>' }); return true; } });
  const home = page.url(), join = (q) => home + (home.includes('?') ? '&' : '?') + q;
  const ready = async () => { await page.waitForFunction(() => typeof valj_efb_new !== 'undefined' && document.querySelector('.emsFormBuilder_v[data-efb-init="1"]')); await page.waitForTimeout(1000); };
  const fill = async (uid) => { await page.fill('#nm_', 'Mary'); await page.fill('#pw_', 'Secret-pass-1'); await page.check('#cb2'); await page.fill('#n2_', 'Paula'); await page.keyboard.press('Tab'); await page.waitForTimeout(300); await page.evaluate((u) => { if (u) sessionStorage.setItem('efb_pay_72', u); else sessionStorage.removeItem('efb_pay_72'); }, uid); await page.goto('http://site.test/other'); };
  const now = () => page.evaluate(() => ({ nm: document.getElementById('nm_').value, cb: document.getElementById('cb2').checked, pw: document.getElementById('pw_').value, n2: document.getElementById('n2_').value, rows: sendBack_emsFormBuilder_pub.filter((r) => r && r.id_).map((r) => r.form_id + ':' + r.id_ + '=' + r.value).sort() }));
  await fill(UID);
  await page.goto(join(RET)); await ready();
  let r = await now();
  check('back from the provider: the first form has its answers, shown and known; the password is named, not kept', r.nm === 'Mary' && r.cb && r.pw === '' && JSON.stringify(r.rows) === JSON.stringify(['71:cb=Milk', '71:nm=Mary']), r);
  check('the password is asked for by name', await page.evaluate(() => /fill in again: Password/.test(document.body.innerText)));
  check('the form that paid is left to the payment script', r.n2 === '', r.n2);
  await page.goto(home); await ready();
  check('the page opened anew: empty', (await now()).nm === '');
  await fill(UID);
  await page.goto(join('x=1&' + RET)); await ready();
  check('another address: empty', (await now()).nm === '');
  await page.goto(home); await ready();
  await fill(UID);
  await page.goto(join('efb_pay=' + UID)); await ready();
  check('without the payment\'s signature it is no return: empty', (await now()).nm === '');
  await ctx.close(); await b.close(); done();
})();
