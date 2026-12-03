/**
 * F16 phase 2 "H": floating labels (label_position "float", "Inside the box"), real PHP renderer + shipped CSS/JS in
 * Chromium, LTR and RTL:
 *  - only one-line text boxes float (text, email, number, …); a select, a field with an icon or a hidden label keeps
 *    the label above (no efb-float);
 *  - the label stays a real <label for>; an empty placeholder becomes " " (needed for :placeholder-shown);
 *  - empty and not focused: the label rests inside the box, the placeholder is not drawn on top of it;
 *  - focus, a typed value or an autofilled value: the label moves up and gets smaller; it stays up after the blur;
 *  - RTL: the label starts at the right edge of the box.
 *
 * Run: node tests/test-float-label-browser.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();

const form = () => ({ row0: { steps: 1, val_timing: 'blur' }, fields: [
  { id_: 'fa', type: 'text', name: 'Full name', label_position: 'float' },
  { id_: 'fb', type: 'email', name: 'E-mail', label_position: 'float', placeholder: 'you@example.com' },
  { id_: 'fc', type: 'select', name: 'City', label_position: 'float' },
  { id_: 'c1', type: 'option', parent: 'fc', value: 'Rome', id_op: 'c1' },
  { id_: 'fd', type: 'text', name: 'Icon', label_position: 'float', icon_input: 'bi-person' },
  { id_: 'fe', type: 'text', name: 'Hidden', label_position: 'float', hflabel: '1' },
  { id_: 'ff', type: 'text', name: 'Up', label_position: 'up' },
] });

const geo = (page, id) => page.evaluate((id) => {
  const w = document.getElementById(id); const l = document.getElementById(id + '_labG'); const i = document.getElementById(id + '_');
  const lr = l.getBoundingClientRect(); const ir = i.getBoundingClientRect();
  return { float: w.classList.contains('efb-float'), lTop: Math.round(lr.top - ir.top), lH: Math.round(lr.height), iH: Math.round(ir.height), lLeft: Math.round(lr.left - ir.left), lRight: Math.round(ir.right - lr.right),
    inside: lr.top >= ir.top - 1 && lr.bottom <= ir.bottom + 1, ph: i.getAttribute('placeholder'), phColor: getComputedStyle(i, '::placeholder').color, forOk: l.getAttribute('for') === id + '_' };
}, id);

(async () => {
  const browser = await L.launch();
  for (const dir of ['ltr', 'rtl']) {
    const { ctx, page } = await L.open(browser, { 61: form() }, { dir });
    const t = (s) => `${dir}: ${s}`;
    const cls = await page.evaluate(() => ['fa', 'fb', 'fc', 'fd', 'fe', 'ff'].map((id) => document.getElementById(id).classList.contains('efb-float')));
    check(t('only text-like boxes with a visible label and no icon float'), JSON.stringify(cls) === JSON.stringify([true, true, false, false, false, false]), cls);
    let a = await geo(page, 'fa');
    check(t('the label is still a real <label for>; an empty placeholder becomes " "'), a.forOk && a.ph === ' ', a);
    check(t('empty, not focused: the label rests inside the box, about in the middle'), a.inside && Math.abs(a.lTop - (a.iH - a.lH) / 2) <= 3, a);
    const b0 = await geo(page, 'fb');
    check(t('a placeholder is not drawn under the resting label'), b0.phColor === 'rgba(0, 0, 0, 0)', b0.phColor);
    await page.focus('#fa_');
    await page.waitForTimeout(300);
    const f = await geo(page, 'fa');
    check(t('focus: the label moves up, smaller, still inside the box'), f.lTop < a.lTop - 4 && f.lH < a.lH && f.inside, { rest: a, focus: f });
    await page.focus('#fb_');
    await page.waitForTimeout(300);
    check(t('focus: the placeholder shows'), (await geo(page, 'fb')).phColor !== 'rgba(0, 0, 0, 0)');
    await page.focus('#fa_');
    await page.keyboard.type('Sara');
    await page.focus('#ff_');
    await page.waitForTimeout(300);
    const v = await geo(page, 'fa');
    check(t('a value: the label stays up after the blur'), Math.abs(v.lTop - f.lTop) <= 1, { focus: f, value: v });
    await page.evaluate(() => { const i = document.getElementById('fb_'); i.value = 'x@example.com'; });
    await page.waitForTimeout(300);
    check(t('a value set by script (autofill, a saved draft): up'), (await geo(page, 'fb')).lTop < b0.lTop - 4);
    check(t('start edge: ' + (dir === 'rtl' ? 'right' : 'left')), dir === 'rtl' ? a.lRight >= 4 && a.lRight <= 16 : a.lLeft >= 4 && a.lLeft <= 16, a);
    check(t('no page errors'), page.errors.length === 0, page.errors);
    await ctx.close();
  }
  /* P2 review builder B20 / B21 / B22: the label goes back above the box when something else holds its place */
  const f2 = () => ({ row0: { steps: 1, val_timing: 'blur' }, fields: [
    { id_: 'pa', type: 'text', name: 'Price', label_position: 'float', prefix: 'USD$' },
    { id_: 'pb', type: 'text', name: 'Code', label_position: 'float', message: 'Six letters', message_place: 'above' },
    { id_: 'pc', type: 'email', name: 'Mail', label_position: 'float', placeholder: 'you@example.com', mobile_hflabel: '1' },
    { id_: 'pd', type: 'email', name: 'Work e-mail', label_position: 'float', required: '1' },
    { id_: 'pe', type: 'text', name: 'Next', label_position: 'up' },
  ] });
  for (const dir of ['ltr', 'rtl']) {
    const { ctx, page } = await L.open(browser, { 62: f2() }, { dir });
    const t = (s) => `${dir}: ${s}`;
    const cls = await page.evaluate(() => ['pa', 'pb', 'pc', 'pd'].map((id) => document.getElementById(id).classList.contains('efb-float')));
    check(t('B21 / B20 / B22: a prefix, help above the box or a label hidden on phones: no floating label'), JSON.stringify(cls) === JSON.stringify([false, false, false, true]), cls);
    await page.focus('#pd_');
    await page.keyboard.type('bad');
    await page.focus('#pe_');
    await page.waitForTimeout(400);
    const e = await page.evaluate(() => {
      const l = document.getElementById('pd_labG').getBoundingClientRect(), i = document.getElementById('pd_').getBoundingClientRect();
      const m = document.getElementById('pd_-message'); const mr = m.getBoundingClientRect();
      const shown = m.textContent.trim() !== '' && mr.height > 0;
      const overlap = (a, b) => a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;
      return { shown, inv: document.getElementById('pd_').getAttribute('aria-invalid'), overMsg: shown && overlap(l, mr), overInput: overlap(l, i), above: l.bottom <= i.top + 1 };
    });
    check(t('B20: with an error shown, the label sits above the box, over neither the message nor the box'), e.shown && e.inv === 'true' && !e.overMsg && !e.overInput && e.above, e);
    await page.fill('#pd_', 'ok@example.com');
    await page.focus('#pe_');
    await page.waitForTimeout(400);
    const ok = await page.evaluate(() => { const l = document.getElementById('pd_labG').getBoundingClientRect(), i = document.getElementById('pd_').getBoundingClientRect(); return { inside: l.top >= i.top - 1 && l.bottom <= i.bottom + 1, inv: document.getElementById('pd_').getAttribute('aria-invalid') }; });
    check(t('B20: the error fixed, the label floats inside the box again'), ok.inside && ok.inv !== 'true', ok);
    await ctx.close();
  }
  {
    const { ctx, page } = await L.open(browser, { 63: f2() }, { dir: 'rtl', viewport: { width: 375, height: 800 } });
    const m = await page.evaluate(() => ({ lab: getComputedStyle(document.getElementById('pc_labG')).display, ph: getComputedStyle(document.getElementById('pc_'), '::placeholder').color }));
    check('B22: 375 px, label hidden on phones: the placeholder shows (the box is not empty of cues)', m.lab === 'none' && m.ph !== 'rgba(0, 0, 0, 0)', m);
    await ctx.close();
  }
  await browser.close();
  done();
})().catch((e) => { console.error(e); process.exit(1); });
