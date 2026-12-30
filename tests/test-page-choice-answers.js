/**
 * The choices of a visitor as they leave the page (real renderer + shipped scripts, tests/a11y-page-lib.js):
 *  1 "Other" of a Check Box and a Box Checklist: the whole text is sent, not its first letter; a changed text replaces it,
 *    an emptied one goes, a taken back tick too;
 *  2 two choices with the same text, both ticked: two answers; one taken back: one;
 *  3 a Box Checklist is checked like every field: answered or optional it is never "required", a required empty one stops
 *    Next and Send at itself, and its background goes back to normal.
 *
 * Run: node tests/test-page-choice-answers.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const S = ['public/assets/js/choices-efb.js'];
const opt = (id, parent, value, x) => Object.assign({ id_: id, type: 'option', parent, value }, x);
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const wait = (p, n = 250) => p.waitForTimeout(n);
const rows = (p, id) => p.evaluate((i) => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === i).map((r) => r.value), id);
const msg = (p, id) => p.evaluate((i) => { const m = document.getElementById(i + '_-message'); return m && m.style.display === 'block' ? m.textContent : ''; }, id);
const step = (p, f) => p.evaluate((i) => document.getElementById('body_efb_' + i).dataset.currentstep, f);

(async () => {
  const b = await L.launch();
  for (const val_timing of ['blur', '']) {
    const tag = val_timing || 'change';
    const fields = [{ id_: 'nm', type: 'text', name: 'Name', required: '1' },
      { id_: 'cb', type: 'checkbox', name: 'Drinks', op_other: '1' }, opt('cb1', 'cb', 'Water'), opt('cb2', 'cb', 'Milk'),
      { id_: 'ch', type: 'chlCheckBox', name: 'Order', op_other: '1' }, opt('ch1', 'ch', 'Cup'), opt('ch2', 'ch', 'Pot'),
      { id_: 'dc', type: 'checkbox', name: 'Colours' }, opt('dc1', 'dc', 'Red'), opt('dc2', 'dc', 'Red'), opt('dc3', 'dc', 'Blue')];
    const sent = [];
    const { ctx, page } = await L.open(b, { 41: { row0: { val_timing, err_summary: '1' }, fields } }, { scripts: S, submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; } });
    for (const id of ['cb', 'ch']) {
      await page.check(`#${id}_oth`);
      await page.click(`#${id}_oth_t`);
      await page.keyboard.type('Green tea', { delay: 10 });
      await page.keyboard.press('Tab');
      await wait(page);
      check(`${tag} ${id}: the whole "Other" text is one answer`, same(await rows(page, id), ['Green tea']), await rows(page, id));
      await page.fill(`#${id}_oth_t`, 'Mint');
      await page.keyboard.press('Tab');
      await wait(page);
      check(`${tag} ${id}: a changed text replaces it`, same(await rows(page, id), ['Mint']), await rows(page, id));
      await page.check(`#${id}1`);
      await page.fill(`#${id}_oth_t`, '');
      await page.keyboard.press('Tab');
      await wait(page);
      check(`${tag} ${id}: an emptied text leaves the other choices only`, same(await rows(page, id), [id === 'cb' ? 'Water' : 'Cup']), await rows(page, id));
      await page.fill(`#${id}_oth_t`, 'Juice');
      await page.keyboard.press('Tab');
      await page.uncheck(`#${id}_oth`);
      await wait(page);
      check(`${tag} ${id}: "Other" taken back`, same(await rows(page, id), [id === 'cb' ? 'Water' : 'Cup']), await rows(page, id));
    }
    await page.check('#dc1');
    await page.check('#dc2');
    await wait(page);
    check(`${tag}: two choices with the same text are two answers`, same(await rows(page, 'dc'), ['Red', 'Red']), await rows(page, 'dc'));
    await page.uncheck('#dc1');
    await wait(page);
    const left = await page.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === 'dc').map((r) => r.id_ob));
    check(`${tag}: one taken back leaves the other`, same(left, ['dc2']), left);
    await page.uncheck('#dc2');
    // Send with an error elsewhere: an answered checklist is not "required"
    await page.click('#body_efb_41 #btn_send_efb');
    await wait(page, 500);
    check(`${tag}: Send with an empty name stops at the name only`, (await msg(page, 'nm')) !== '' && (await msg(page, 'ch')) === '' && sent.length === 0, [await msg(page, 'nm'), await msg(page, 'ch'), sent.length]);
    await page.uncheck('#ch1');
    await page.click('#body_efb_41 #btn_send_efb');
    await wait(page, 500);
    check(`${tag}: an optional empty checklist is not "required", nor yellow`, (await msg(page, 'ch')) === '' && !(await page.evaluate(() => document.getElementById('ch').classList.contains('bg-warning'))), await msg(page, 'ch'));
    check(`${tag}: no script error`, page.errors.length === 0, page.errors);
    await ctx.close();

    // a required checklist on step 1 of 2
    const two = [{ id_: 'rc', type: 'chlCheckBox', name: 'Parts', required: '1' }, opt('rc1', 'rc', 'Bolt'), opt('rc2', 'rc', 'Nut'), { id_: 'em', type: 'text', name: 'Note', step: '2' }];
    const o = await L.open(b, { 42: { row0: { val_timing, steps: 2, button_state: 'multi' }, fields: two } }, { scripts: S });
    await o.page.click('#body_efb_42 #next_efb');
    await wait(o.page, 500);
    check(`${tag}: a required empty checklist stops Next, with its sentence`, (await step(o.page, 42)) === '1' && (await msg(o.page, 'rc')) === 'This field is required.', [await step(o.page, 42), await msg(o.page, 'rc')]);
    await o.page.check('#rc2');
    await wait(o.page);
    check(`${tag}: ticked, the sentence goes`, (await msg(o.page, 'rc')) === '', await msg(o.page, 'rc'));
    await o.page.click('#body_efb_42 #next_efb');
    await wait(o.page, 700);
    check(`${tag}: and Next opens step 2`, (await step(o.page, 42)) === '2', await step(o.page, 42));
    check(`${tag}: no script error (two steps)`, o.page.errors.length === 0, o.page.errors);
    await o.ctx.close();
  }
  await b.close();
  done();
})();
