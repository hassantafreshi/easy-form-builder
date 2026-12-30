/**
 * QA of every field type, "numbers": a number that nobody types key by key is the same number.
 *
 *  - a default, a pasted value or one filled in by the browser in a number mask: 12.50 is 12,50 where "," is the decimal
 *    sign and "." parts thousands (it became 1250), 12,50 is 12.50 the other way round, and 1.250 stays 1250 there;
 *  - a draft, a rule, the page address and an autofill service put a clean number in a box with the signs of the box
 *    (1234.5 in a German amount box was read as 12345), and "?n=12,5" is 12.5 (it was 125).
 *
 * Run: node tests/test-number-values-by-code.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
const L = require('./a11y-page-lib.js');
const M = require(path.join(ROOT, 'public/assets/js/masks-efb.js'));
const { check, done } = L.reporter();
const wait = (p, ms = 250) => p.waitForTimeout(ms);
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

const de = M.numDef({ num_group: '.', num_radix: ',', num_digits: '2', num_digits_fixed: '1', num_suffix: ' €', num_negative: '1' });
const en = M.numDef({ num_group: ',', num_radix: '.', num_digits: '2' });
const d3 = M.numDef({ num_group: '.', num_radix: ',', num_digits: '3' });
[[de, '12.50', '12,50 €'], [de, '12.5', '12,5 €'], [de, '0.99', '0,99 €'], [de, '-3.5', '-3,5 €'], [de, '12.50 €', '12,50 €'], [de, '1234.5', '1.234,5 €'], [de, '۱۲.۵', '12,5 €'],
  [de, '1.250', '1.250 €'], [de, '1.250,50', '1.250,50 €'], [de, '12,50', '12,50 €'], [de, '1250', '1.250 €'], [de, '1.250.000', '1.250.000 €'], [de, '', ''],
  [en, '12,50', '12.50'], [en, '1,250', '1,250'], [en, '1,250.50', '1,250.50'], [d3, '0.125', '0,125'], [d3, '1.250', '1.250'], [de, '<b>', '']]
  .forEach(([d, v, w]) => { const g = M.numGiven(d, v) || ''; check(`given "${v}" where "${d.radix}" is the decimal sign shows "${w}"`, g === w, g); });

(async () => {
  const b = await L.launch();
  const amount = { type: 'text', mask_preset: 'numeric', num_group: '.', num_radix: ',', num_digits: '2' };
  const calc = process.env.EFB_CALC_DIR || path.join(ROOT, 'vendor/calc');
  const box = { num_format: 'group', num_dec_sep: ',', num_grp_sep: '.' };
  const fields = [Object.assign({ id_: 'a', name: 'a', value: '12.50' }, amount), Object.assign({ id_: 'b', name: 'b' }, amount), Object.assign({ id_: 'c', name: 'c', mask_store: 'display' }, amount),
    { id_: 'n', type: 'number', name: 'n', prefill_key: 'n' }, Object.assign({ id_: 'g', type: 'number', name: 'g', prefill_key: 'g' }, box), { id_: 'h', type: 'number', name: 'h' }];
  const { ctx, page } = await L.open(b, { 61: { row0: {}, fields } }, { scripts: ['public/assets/js/masks-efb.js', 'public/assets/js/smart-tags-efb.js'] });
  await wait(page, 500);
  // The number keys and the mask attributes as the server prints them.
  await page.evaluate(({ m, q }) => {
    for (const id of m) { const e = document.getElementById(id + '_'); e.dataset.maskPreset = 'numeric'; if (id === 'c') e.dataset.maskStore = 'display'; }
    const g = document.getElementById('g_'); g.type = 'text'; g.dataset.num = '1'; g.dataset.numcfg = JSON.stringify(q);
  }, { m: ['a', 'b', 'c'], q: { decimals: null, step: '', min: '', max: '', dec: ',', grp: '.', group: true, script: 'latin', prefix: '', suffix: '', cur: null, rtl: false } });
  await page.addScriptTag({ content: fs.readFileSync(path.join(calc, 'assets/js/calc-efb.js'), 'utf8') });
  const run = (f, x) => page.evaluate(`(${f})(${JSON.stringify(x)})`);
  await run(`() => { for (const id of ['a', 'b', 'c']) { const e = document.getElementById(id + '_'); e.removeAttribute('data-efb-mask-bound'); efb_bind_mask_efb(e, 61); } }`);
  check('the default 12.50 of an amount with a decimal comma', await page.inputValue('#a_') === '12,50', await page.inputValue('#a_'));

  // Pasted into the empty box, filled in as a whole, typed key by key.
  await page.evaluate(() => navigator.clipboard && 0);
  const put = (id, v, type) => run(`([id, v, type]) => { const e = document.getElementById(id); e.value = ''; e.focus(); if (type === 'insertFromPaste') e.dispatchEvent(new Event('paste')); e.value = v; e.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: type })); return e.value; }`, [id, v, type]);
  let g = [await put('b_', '12.50', 'insertFromPaste'), await put('b_', '12.50', ''), await put('b_', '1.250', ''), await put('b_', '1.250,5', 'insertFromPaste')];
  check('pasted and filled in as a whole', same(g, ['12,50', '12,50', '1.250', '1.250,5']), g);
  await page.fill('#b_', '');
  await page.click('#b_');
  await page.keyboard.type('1250,5');
  g = [await page.inputValue('#b_')];
  await page.keyboard.press('Backspace'); await page.keyboard.press('Backspace'); await page.keyboard.press('Backspace');
  g.push(await page.inputValue('#b_'));
  check('typed key by key, and taken back', same(g, ['1.250,5', '125']), g);

  // Clean numbers put in by code.
  g = await run(`() => ['b', 'c', 'g', 'n'].map((id) => { const e = document.getElementById(id + '_'); return [efb_box_number_efb(e, '1234.5'), efb_mask_display_efb(e, '1.250'), efb_box_number_efb(e, 'x"1')]; })`);
  check('a clean number is shown with the signs of its box, a text as it is', same(g, [['1.234,5', '1,250', 'x"1'], ['1234.5', '1.250', 'x"1'], ['1.234,5', '1,250', 'x"1'], ['1234.5', '1.250', 'x"1']]), g);
  g = await run(`() => ['g', 'n', 'h', 'b'].map((id) => { const e = document.getElementById(id + '_'); return ['12,50', '1.234,5', 'abc'].map((v) => efb_given_value_efb(e, v)); })`);
  check('what an autofill service sends is read as a number in number boxes only', same(g, [['12,50', '1.234,5', 'abc'], ['12.50', '1234.5', 'abc'], ['12.50', '1234.5', 'abc'], ['12,50', '1.234,5', 'abc']]), g);
  check('no script error', page.errors.length === 0, page.errors);
  await ctx.close();
  await b.close();
  done();
})();
