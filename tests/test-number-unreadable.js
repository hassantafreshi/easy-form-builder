/**
 * What stands in a number box and is no number (5-3, 555-1234, 3+1, 1,250,5) is said at the field and holds Send: the
 * browser calls such a box empty, so an optional field was sent without a word and a required one said "required".
 * A pasted text the browser would cut to another number ("5 x 10" as 510, "EUR 12,50" as 1250) is read or refused.
 *
 * Run: node tests/test-number-unreadable.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
(async () => {
  const b = await L.launch();
  const text = { mskFormat_: 'The %1$s field is not in the correct format (example: %2$s).' };
  const fields = [{ id_: 'a', type: 'number', name: 'Amount' }, { id_: 'r', type: 'number', name: 'Needed', required: true }, { id_: 'p', type: 'prcfld', name: 'Gift' }];
  const { ctx, page } = await L.open(b, { 61: { row0: {}, fields } }, { text });
  await page.waitForTimeout(500);
  const msg = (id) => page.evaluate((i) => { const m = document.getElementById(i + '_-message'); return m && m.style.display !== 'none' ? m.textContent : ''; }, id);
  const kept = (id) => page.evaluate((i) => { const r = sendBack_emsFormBuilder_pub.find((x) => x.id_ === i); return r ? r.value : null; }, id);
  const type = async (id, v) => { await page.click('#' + id + '_'); await page.keyboard.press('Control+A'); await page.keyboard.press('Delete'); await page.keyboard.type(v); await page.keyboard.press('Tab'); await page.waitForTimeout(150); };
  const paste = (id, v) => page.evaluate(([i, t]) => { const e = document.getElementById(i + '_'), d = new DataTransfer(); e.focus(); d.setData('text/plain', t); const x = new InputEvent('beforeinput', { inputType: 'insertFromPaste', dataTransfer: d, bubbles: true, cancelable: true }); e.dispatchEvent(x); e.blur(); return [x.defaultPrevented, e.value]; }, [id, v]);
  const go = () => page.evaluate(() => fun_validation_efb_v4(61).then((x) => !!x).catch((e) => String(e)));
  const said = (n) => `The ${n} field is not in the correct format (example: 12.5).`;
  for (const [id, n] of [['a', 'Amount'], ['r', 'Needed'], ['p', 'Gift']]) {
    for (const v of id === 'p' ? ['5-3'] : ['5-3', '555-1234', '3+1', '1e', '1,250,5']) {
      await type(id, v);
      check(`${n}: "${v}" is said at the field`, await msg(id) === said(n), await msg(id));
      check(`${n}: "${v}" is no answer`, await kept(id) === null, await kept(id));
    }
  }
  await type('r', '1');
  await type('p', '5');
  check('the optional field holds Send', await go() === false);
  check('... with its own sentence', await msg('a') === said('Amount'), await msg('a'));
  await type('a', '12,5');
  check('a number: the sentence goes, the answer is kept', await msg('a') === '' && await kept('a') === '12.5', [await msg('a'), await kept('a')]);
  check('... and Send goes on', await go() === true, await go());
  await type('a', '');
  check('emptied again: nothing is said, nothing holds', await msg('a') === '' && await go() === true, await msg('a'));
  await type('a', '1e3');
  check('1e3 is a number: 1000', await msg('a') === '' && await kept('a') === '1000', [await msg('a'), await kept('a')]);
  for (const [v, w] of [['.5', '0.5'], ['-.25', '-0.25'], ['0.50', '0.50']]) { await type('a', v); check(`"${v}" is kept as ${w}`, await kept('a') === w, await kept('a')); }
  await type('a', '');
  let g = await paste('a', '5 x 10');
  check('"5 x 10" pasted is refused and said', g[0] && g[1] === '' && await msg('a') === said('Amount'), [g, await msg('a')]);
  for (const [v, w] of [['EUR 12,50', '12.50'], ['1.250,50 EUR', '1250.50'], ['$1,250.50', '1250.50']]) { await type('a', ''); g = await paste('a', v); check(`"${v}" pasted is ${w}`, g[1] === w, g); }
  check('no script error', page.errors.length === 0, page.errors);
  await ctx.close();
  await b.close();
  done();
})();
