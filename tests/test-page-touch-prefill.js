/**
 * Two ways of the page (real renderer + shipped scripts, tests/a11y-page-lib.js):
 *  1 on a phone the first press on Send counts after a refused field was put right: the closing message does not move the
 *    button away between the finger and the click, with old ("change") and new ("blur") timing; a scrolled page (the browser
 *    takes the finger over) does not leave the messages waiting;
 *  2 a choice with a comma in its text is ticked from the page's address, alone and in a list.
 *
 * Run: node tests/test-page-touch-prefill.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const opt = (id, parent, value, x) => Object.assign({ id_: id, type: 'option', parent, value }, x);
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

(async () => {
  const b = await L.launch();
  for (const val_timing of ['', 'blur']) for (const pause of [0, 700]) {
    const tag = `${val_timing || 'change'} ${pause} ms`, sent = [];
    const { ctx, page } = await L.open(b, { 81: { row0: { val_timing, err_summary: '1' }, fields: [{ id_: 'nm', type: 'text', name: 'Name', required: '1' }, { id_: 'tw', type: 'text', name: 'Town', required: '1' }] } },
      { viewport: { width: 375, height: 760 }, ctx: { hasTouch: true, isMobile: true }, submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; } });
    const S = '#btn_send_efb, #next_efb';
    await page.locator(S).first().tap();
    await page.waitForTimeout(700);
    check(`${tag}: refused at both fields`, sent.length === 0 && await page.evaluate(() => ['nm', 'tw'].every((i) => document.getElementById(i + '_-message').style.display === 'block')));
    for (const [id, v] of [['nm', 'Mary'], ['tw', 'Rome']]) { await page.tap(`#${id}_`); await page.keyboard.type(v, { delay: 15 }); }
    await page.waitForTimeout(pause);
    // One finger press where the button is now: nothing scrolls or waits for it.
    await page.locator(S).first().scrollIntoViewIfNeeded();
    const r = await page.locator(S).first().boundingBox();
    await page.touchscreen.tap(r.x + r.width / 2, r.y + r.height / 2);
    await page.waitForTimeout(1500);
    check(`${tag}: the first press sends`, sent.length === 1, sent.length);
    await ctx.close();
  }
  {
    const { ctx, page } = await L.open(b, { 82: { row0: { val_timing: 'blur' }, fields: [{ id_: 'nm', type: 'text', name: 'Name', required: '1' }] } }, { ctx: { hasTouch: true } });
    const r = await page.evaluate(async () => {
      const el = document.getElementById('nm_');
      window.EFBInline.setError(el, 'Wrong');
      document.body.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, pointerType: 'touch' }));
      document.body.dispatchEvent(new PointerEvent('pointercancel', { bubbles: true, pointerType: 'touch' }));
      window.EFBInline.clearError(el);
      await new Promise((x) => setTimeout(x, 50));
      return [window.EFBInline.busy(), document.getElementById('nm_-message').style.display];
    });
    check('after a scroll with the finger a message still closes', same(r, [false, 'none']), r);
    await ctx.close();
  }
  const field = (type) => [{ id_: 'c', type, name: 'Colour', prefill_key: 'key', maxSelect: 4 }, opt('c1', 'c', 'Red, dark'), opt('c2', 'c', 'Blue'), opt('c3', 'c', 'Red'), opt('c4', 'c', 'a, b, c')];
  for (const type of ['checkbox', 'multiselect', 'radio']) for (const [q, want] of [['Red%2C%20dark', ['Red, dark']], ['Blue', ['Blue']], ['Blue,Red%2C%20dark', ['Blue', 'Red, dark']], ['Red,Blue', ['Red', 'Blue']], ['a%2C%20b%2C%20c,Red', ['a, b, c', 'Red']]]) {
    if (type === 'radio' && want.length > 1) continue;
    const { ctx, page } = await L.open(b, { 83: { row0: {}, fields: [{ id_: 'nm', type: 'text', name: 'Name' }].concat(field(type)) } }, { query: '?key=' + q, scripts: ['includes/admin/assets/js/bootstrap-select.min-efb.js', 'public/assets/js/smart-tags-efb.js'] });
    await page.waitForTimeout(400);
    const got = await page.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => r && r.id_ === 'c').map((r) => r.value.split('@efb!').filter(Boolean)).flat().sort());
    check(`${type} ?key=${decodeURIComponent(q)}`, same(got, want.slice().sort()), got);
    await ctx.close();
  }
  await b.close();
  done();
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
