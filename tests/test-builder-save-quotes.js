/**
 * The builder's Save sends the form as it is: a form whose texts hold straight quotes or a backslash (an imported form, a
 * form made by the assistant) can be saved, and its texts reach the server unchanged. A structure kept with one more
 * layer of escaped quotes is still sent readable.
 *
 * Run: node tests/test-builder-save-quotes.js
 */
'use strict';
const { openBuilder, makeChecker } = require('./ap-builder-harness');

(async () => {
  const c = makeChecker();
  const sent = [];
  const h = await openBuilder({
    builder: true,
    ajax: (body) => {
      if (!/action=(add|update)_form_Emsfb/.test(body)) return undefined;
      sent.push(new URLSearchParams(body).get('value'));
      return { success: true, r: 'updated', value: '[EMS_Form_Builder id=5]' };
    },
  });
  const save = async (stored) => {
    await h.page.evaluate((v) => {
      sessionStorage.setItem('valj_efb', v);
      state_check_ws_p = 0;
      form_ID_emsFormBuilder = 5;
      _efb_autosave_in_progress = true;
      return actionSendData_emsFormBuilder(0);
    }, stored);
    await h.page.waitForTimeout(600);
    try { return JSON.parse(sent.splice(0)[0]); } catch (e) { return null; }
  };
  const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
  const form = (n) => [{ type: 'form', steps: 1, formName: n }, { type: 'step', step: '1', id_: '1', name: 'One' }, { type: 'text', id_: 'a1', name: n, step: '1', amount: 3 }];
  for (const [what, name] of [['ordinary texts', "Owner's form"], ['straight double quotes', 'Your "full" name'], ['a backslash and a quote', 'C:\\dir\\ "x"'], ['curly quotes, Persian text', '”نام“ شما']]) {
    const got = await save(JSON.stringify(form(name)));
    c.check('Save sends a form with ' + what + ' unchanged', same(got, form(name)), got);
  }
  const got = await save(JSON.stringify(form('One')).replace(/"/g, '\\"'));
  c.check('a structure kept with escaped quotes is sent readable', same(got, form('One')), got);
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
