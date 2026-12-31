/**
 * QA of every field type: an amount as a person types it, on the page (typedAmount() in payment-core-efb.js) and on the
 * server (Money::typed()): one answer for the same table in English, German and Persian, and for boxes that ask.
 * Then the donation's own box in the shipped page script: "12,50" is sent as 12.50, "1.250" gets a sentence with both ways to
 * write it and no payment starts.
 *
 * Run: node tests/test-pay-typed-amounts.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const JS = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
(async () => {
  const table = JSON.parse(execFileSync('php', [path.join(__dirname, 'test-pay-typed-amounts.php'), '--table'], { encoding: 'utf8' }));
  const browser = await L.launch(), p = await browser.newPage(), errs = [];
  p.on('pageerror', (e) => errs.push(e.message));
  const S = ['public/assets/js/inline-efb.js', 'public/assets/js/payment-core-efb.js'];
  for (const lang of ['en', 'de', 'fa']) {
    await p.setContent(`<!doctype html><html lang="${lang}"><body class="efb"></body></html>`);
    await p.evaluate(() => { delete window.EFBInline; delete window.efbPayCoreEfb; });
    for (const f of S) await p.addScriptTag({ content: JS(f) });
    const bad = await p.evaluate(([rows, lang]) => rows.filter((r) => r[2] === lang || (r[2] === 'ask' && lang === 'en')).map((r) => {
      const C = window.efbPayCoreEfb, got = C.typedAmount(r[1], r[0], null, r[2] === 'ask'), num = (x) => (x === null || x === '' ? x : C.fromDecimal(x, r[0]));
      const ex = got === null ? C.amountExample(r[1], r[0]) : '';
      // A sign the page puts before a number ("-5") is refused on both sides; the page says so when it is paid.
      return num(got) === num(r[3]) && (got !== null || r[4].indexOf('(example: ' + ex + ')') !== -1) ? null : [r, got, ex];
    }).filter(Boolean), [table, lang]);
    check(`${lang}: page and server read every amount the same (${table.filter((r) => r[2] === lang).length} rows)`, bad.length === 0, bad.slice(0, 5));
  }

  for (const [lang, typed, want, label] of [['en', '12,50', '12.50', '€12.50'], ['en', '1,250', '1250', '€1,250.00'], ['de', '1.250', '1250', '1.250,00'], ['fa', '۱۲٫۵', '12.5', '۱۲٫۵۰'], ['en', '1.250', null, '1250.00 / 1.25'], ['en', 'abc', null, '1250.00']]) {
    await p.goto('about:blank');
    await p.setContent(`<!doctype html><html lang="${lang}" dir="${lang === 'fa' ? 'rtl' : 'ltr'}"><body class="efb"></body></html>`);
    for (const f of S) await p.addScriptTag({ content: JS(f) });
    await p.evaluate((lang) => {
      window.sendBack_emsFormBuilder_pub = [];
      window.fun_sendBack_emsFormBuilder = (o) => window.sendBack_emsFormBuilder_pub.push(o);
      window.valj_efb_new = [{ id: 5, form_structer: [{ type: 'payment', currency: 'EUR', steps: 1 }, { id_: 'pf', type: 'gwa', name: 'Pay', pf_amount: 'donation', pf_other: '1' }] }];
      window.efb_pay_vars = { locale: { en: 'en_US', de: 'de_DE', fa: 'fa_IR' }[lang], gateways: { gwa: {} }, text: { format: 'The %1$s field is not in the correct format (example: %2$s).', invalidAmt: 'Please choose a valid amount.' } };
      window.sent = 0;
      document.body.innerHTML = '<div id="body_efb_5"><div class="efb efb-pf" data-pf="pf" data-formid="5" data-gw="gwa"><div data-pf-el="amount"><label class="efb-pf-other"><span class="efb-pf-other-t">Other amount</span><input type="text" data-pf-other></label></div><button type="button" data-pf-pay><bdi data-pf-amount></bdi></button><div data-pf-status tabindex="-1"></div></div><button id="btn_send_efb" onclick="window.sent++"></button></div>';
    }, lang);
    await p.addScriptTag({ content: JS('public/assets/js/payment-runtime-efb.js') });
    await p.waitForTimeout(300);
    await p.click('[data-pf-other]');
    await p.keyboard.type(typed);
    await p.waitForTimeout(150);
    const shown = await p.evaluate(() => document.querySelector('[data-pf-amount]').textContent);
    await p.click('[data-pf-pay]');
    await p.waitForTimeout(150);
    const r = await p.evaluate(() => ({ v: (sendBack_emsFormBuilder_pub[0] || {}).value, st: document.querySelector('[data-pf-status]').textContent, sent: window.sent, box: document.querySelector('[data-pf-other]').value, at: document.activeElement.hasAttribute('data-pf-other') }));
    if (want) check(`${lang} donation "${typed}": the button says ${label}, ${want} is sent`, shown.includes(label) && r.v === want && r.sent === 1 && r.st === '' && r.box === typed, { shown, r });
    else check(`${lang} donation "${typed}": the sentence with an example, the box keeps the text, nothing is sent`, shown === '' && r.sent === 0 && r.st.includes(label) && r.st.includes('Other amount') && r.box === typed && r.at, { shown, r });
  }
  check('no script error', errs.length === 0, errs);
  await browser.close();
  done();
})();
