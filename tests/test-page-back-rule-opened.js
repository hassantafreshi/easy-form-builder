/**
 * Coming back to a form (reload, Back) with fields a rule opens (real renderer + shipped scripts + the Conditional Logic
 * page engine): the visitor's own answers are there again in them, not what the owner had filled in; a default he took away
 * stays away; the field the rule closes keeps the owner's value and nobody is asked to fill it in.
 *
 * Run: node tests/test-page-back-rule-opened.js   (needs the Conditional Logic add-on in vendor/logic)
 */
'use strict';
const fs = require('fs'), path = require('path');
const LOGIC = 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js';
if (!fs.existsSync(path.join(__dirname, '..', LOGIC))) { console.log('SKIP: vendor/logic is not there\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/choices-efb.js', LOGIC];
const opt = (id, parent, value) => ({ id_: id, type: 'option', parent, value }), shut = { lg_off: 1 };
const fields = (type) => [
  type === 'payment' ? Object.assign({ id_: 'pr', type: 'prcfld', name: 'Donation', value: '20' }, shut) : Object.assign({ id_: 'pr', type: 'text', name: 'Donation', value: '20' }, shut),
  Object.assign({ id_: 'co', type: 'text', name: 'Company', value: 'Acme' }, shut),
  Object.assign({ id_: 'cb', type: 'checkbox', name: 'Drinks', value: ['cb1'] }, shut), opt('cb1', 'cb', 'Water'), opt('cb2', 'cb', 'Milk'),
  Object.assign({ id_: 'rd', type: 'radio', name: 'Size', value: 'rd1' }, shut), opt('rd1', 'rd', 'Small'), opt('rd2', 'rd', 'Large'),
  Object.assign({ id_: 'cl', type: 'text', name: 'Closed', value: 'Owner' }, shut),
  { id_: 'k', type: 'radio', name: 'Own' }, opt('k1', 'k', 'Yes'), opt('k2', 'k', 'No'), opt('k3', 'k', 'Third')];
const cond = (value) => ({ type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: 'k', compare: 'is', value }] });
const rule = (id, value, ids) => ({ id, name: id, scope: 'field', enabled: true, priority: 10, stop_processing: false, conditions: cond(value), actions: ids.map((target) => ({ type: 'enable_field', target })) });
const now = (p) => p.evaluate(() => ({ rows: sendBack_emsFormBuilder_pub.filter((r) => r && r.id_).map((r) => r.id_ + '=' + r.value).sort().join(' | '),
  shown: [document.getElementById('pr_').value, document.getElementById('co_').value, document.getElementById('cb1').checked, document.getElementById('cb2').checked, document.getElementById('rd2').checked, document.getElementById('cl_').value].join(' | ') }));
(async () => {
  const b = await L.launch();
  for (const type of ['form', 'payment']) {
    const { ctx, page } = await L.open(b, { 73: { row0: { type, logic: '1', logic_rules: [rule('a', 'k1', ['pr', 'co', 'cb', 'rd']), rule('b', 'k3', ['cl'])] }, fields: fields(type) } }, { scripts: S,
      route: (rt, u) => { if (u.pathname !== '/other') return false; rt.fulfill({ status: 200, contentType: 'text/html', body: '<p>other</p>' }); return true; } });
    await page.waitForTimeout(800);
    check(`${type}: closed at first`, await page.isDisabled('#pr_') && await page.isDisabled('#cl_'));
    await page.check('#k1'); await page.waitForTimeout(400);
    await page.fill('#pr_', '35'); await page.fill('#co_', 'Mine'); await page.uncheck('#cb1'); await page.check('#cb2'); await page.check('#rd2'); await page.keyboard.press('Tab'); await page.waitForTimeout(500);
    const was = await now(page);
    check(`${type}: the answers before`, was.shown === '35 | Mine | false | true | true | Owner' && /pr=35/.test(was.rows) && /cb=Milk/.test(was.rows) && !/Water/.test(was.rows), was);
    for (const how of ['reload', 'back']) {
      if (how === 'reload') await page.reload(); else { await page.goto('http://site.test/other'); await page.goBack(); }
      await page.waitForFunction(() => typeof valj_efb_new !== 'undefined' && document.querySelector('.emsFormBuilder_v[data-efb-init="1"]')); await page.waitForTimeout(1800);
      const is = await now(page);
      check(`${type}: after ${how} the visitor's own answers, shown and known`, is.shown === was.shown && is.rows === was.rows, { was, is });
      check(`${type}: after ${how} nothing is asked for again`, !(await page.evaluate(() => /fill in again/.test(document.body.innerText))));
    }
    check(`${type}: no script error`, !page.errors.length, page.errors);
    await ctx.close();
  }
  await b.close(); done();
})();
