/**
 * QA of every field type, "numbers": what a slider shows is what is sent, and a default the owner set reaches the visitor.
 *
 *  - a slider starts at the owner's number (7, 0, -5; it stood in the middle and that was stored); without one an optional
 *    slider shows a dash until it is moved, clicked or taken with Enter, a required one is sent with the number it shows
 *    (it was refused as empty) and that number is an answer from the start: the amount, the summary and the rules of the page
 *    counted 0 until Send while the server charged for 50;
 *  - defaults 0, ۱۲ and 12,5 of number, price, text and long text fields stand in the box and in the entry.
 *
 * Run: node tests/test-slider-and-default-values.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const wait = (p, ms = 250) => p.waitForTimeout(ms);
const st = (p, ids) => p.evaluate((l) => l.map((id) => { const v = document.getElementById(id + '_rv'), r = sendBack_emsFormBuilder_pub.find((x) => x && x.id_ === id); return [document.getElementById(id + '_').value, v ? v.textContent.trim() : null, r ? r.value : null]; }), ids);
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

(async () => {
  const b = await L.launch();
  const r = (id, x) => Object.assign({ id_: id, type: 'range', name: id, milen: '0', mlen: '100' }, x);
  const fields = [r('a', {}), r('b', { mlen: '10', value: '7' }), r('c', { milen: '-10', mlen: '0', value: '0' }), r('d', { milen: '-10', mlen: '10', value: '-5' }), r('e', { value: '۲۰' }), r('q', { required: '1' }),
    { id_: 'n0', type: 'number', name: 'n0', value: '0', required: '1' }, { id_: 'n1', type: 'number', name: 'n1', value: '۱۲' }, { id_: 'n2', type: 'number', name: 'n2', value: '12,5' }, { id_: 'n3', type: 'number', name: 'n3', value: 'x"><b>' },
    { id_: 't0', type: 'text', name: 't0', value: '0' }, { id_: 'm0', type: 'textarea', name: 'm0', value: '0' }];
  const sent = [];
  const { ctx, page } = await L.open(b, { 51: { row0: {}, fields } }, { submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; } });
  await wait(page, 700);
  let g = await st(page, ['a', 'b', 'c', 'd', 'e', 'q']);
  check('sliders at the start: a dash without an answer, the owner\'s number with one, the middle of a required one, counted from the start', same(g, [['50', '–', null], ['7', '7', '7'], ['0', '0', '0'], ['-5', '-5', '-5'], ['20', '20', '20'], ['50', '50', '50']]), g);
  g = await page.evaluate(() => ['n0', 'n1', 'n2', 'n3', 't0', 'm0'].map((id) => { const x = sendBack_emsFormBuilder_pub.find((y) => y && y.id_ === id); return [document.getElementById(id + '_').value, x ? x.value : null]; }));
  check('defaults 0, ۱۲ and 12,5 stand in the box and in the answers; no number is none', same(g, [['0', '0'], ['12', '12'], ['12.5', '12.5'], ['', null], ['0', '0'], ['0', '0']]), g);
  await page.click('#body_efb_51 #btn_send_efb');
  await wait(page, 900);
  const val = (id) => { const s = JSON.stringify(sent[0] || ''); const m = s.replace(/\\+"/g, '"').match(new RegExp('"id_":"' + id + '".*?"value":"([^"]*)"')); return m ? m[1] : null; };
  check('a required slider nobody moved is sent with the number shown, an optional one stays out', sent.length === 1 && val('q') === '50' && val('a') === null && val('n0') === '0', [sent.length, val('q'), val('a'), val('n0')]);
  check('no script error', page.errors.length === 0, page.errors);
  await ctx.close();

  const o = await L.open(b, { 52: { row0: {}, fields: [r('a', {}), r('b', {}), r('c', {})] } });
  await wait(o.page, 500);
  await o.page.click('#a_');
  await o.page.focus('#b_'); await o.page.keyboard.press('Enter');
  await o.page.focus('#c_'); await o.page.keyboard.press('ArrowRight');
  await wait(o.page);
  g = await st(o.page, ['a', 'b', 'c']);
  check('a click in the middle, Enter and an arrow key choose', same(g, [['50', '50', '50'], ['50', '50', '50'], ['51', '51', '51']]), g);
  check('the dash is gone for screen readers too', await o.page.evaluate(() => ['a', 'b', 'c'].every((i) => !document.getElementById(i + '_').hasAttribute('aria-valuetext'))));
  await o.ctx.close();
  await b.close();

  done();
})();
