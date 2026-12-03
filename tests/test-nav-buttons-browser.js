/**
 * F16 phase 2: Next, Previous and Send are <button type="button"> (were <a role="button" tabindex="0">). Real PHP
 * renderer + shipped scripts in Chromium, both ways (EFB_TEST_LEGACY_BTN=1: the "Theme compatibility" switch):
 *  - the markup: button type=button tabindex=0 (as the link, for themes that style [tabindex]), no role; the same ids, classes, data and onclick as the links;
 *  - a click, Enter and Space each move one step (never two: no double fire);
 *  - the "disabled" look sets aria-disabled and back; the button stays focusable (no native disabled);
 *  - a script's .click() still works (payment and access gates call it), as with the links;
 *  - two forms on one page: each form's Next moves only its own form;
 *  - a button inside the form never submits it (type=button).
 *
 * Run: node tests/test-nav-buttons-browser.js
 */
'use strict';
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();

const form = () => ({ row0: { steps: 3, val_timing: 'blur' }, step_names: ['One', 'Two', 'Three'], fields: [
  { id_: 'a1', type: 'text', name: 'A' }, { id_: 'b1', type: 'text', name: 'B', step: 2 }, { id_: 'c1', type: 'text', name: 'C', step: 3 },
] });
const single = () => ({ row0: { steps: 1 }, fields: [{ id_: 'z1', type: 'text', name: 'Z' }] });
const zone = (html) => (html.match(/<(a|button)\b[^>]*\bid="(next_efb|prev_efb|btn_send_efb)"[^>]*>/g) || []);
const attrs = (tag) => { const o = {}; tag.replace(/\s([\w-]+)="([^"]*)"/g, (m, k, v) => { o[k] = v; }); return o; };
const step = (page, fid) => page.evaluate((fid) => document.getElementById('body_efb_' + fid).dataset.currentstep, String(fid));

(async () => {
  /* markup */
  process.env.EFB_TEST_LEGACY_BTN = '0';
  const nu = L.render({ 71: form(), 72: single() });
  process.env.EFB_TEST_LEGACY_BTN = '1';
  const old = L.render({ 71: form(), 72: single() });
  const zn = zone(nu[71].html + nu[72].html), zo = zone(old[71].html + old[72].html);
  check('new: every nav control is <button type="button" tabindex="0"> (tabindex: themes that style [tabindex] treat it as the link)', zn.length === 3 && zn.every((t) => /^<button type="button" tabindex="0" /.test(t)), zn);
  check('new: no role on the buttons', zn.every((t) => !/\srole=/.test(t)));
  check('legacy switch: the old <a role="button" tabindex="0"> links', zo.length === 3 && zo.every((t) => /^<a role="button" tabindex="0" /.test(t)), zo);
  const same = zn.map((t, i) => { const a = attrs(t), b = attrs(zo[i]); delete a.type; delete b.role; return JSON.stringify(a) === JSON.stringify(b); });
  check('same ids, classes, data-* and onclick both ways', same.every(Boolean), same);

  const browser = await L.launch();
  for (const mode of ['new', 'legacy']) {
    process.env.EFB_TEST_LEGACY_BTN = mode === 'legacy' ? '1' : '0';
    const { ctx, page } = await L.open(browser, { 71: form(), 73: form() });
    const t = (s) => `${mode}: ${s}`;
    const tag = await page.evaluate(() => document.querySelector('#body_efb_71 #next_efb').tagName);
    check(t('the tag'), tag === (mode === 'legacy' ? 'A' : 'BUTTON'), tag);
    await page.click('#body_efb_71 #next_efb');
    await page.waitForTimeout(600);
    check(t('a click: one step on, the other form stays'), (await step(page, 71)) === '2' && (await step(page, 73)) === '1', [await step(page, 71), await step(page, 73)]);
    await page.focus('#body_efb_71 #next_efb');
    await page.keyboard.press('Enter');
    await page.waitForTimeout(700);
    check(t('Enter: exactly one step on'), (await step(page, 71)) === '3', await step(page, 71));
    await page.focus('#body_efb_71 #prev_efb');
    await page.keyboard.press('Space');
    await page.waitForTimeout(700);
    check(t('Space: exactly one step back'), (await step(page, 71)) === '2', await step(page, 71));
    await page.click('#body_efb_73 #next_efb');
    await page.waitForTimeout(600);
    check(t('the second form on the page moves by itself'), (await step(page, 73)) === '2' && (await step(page, 71)) === '2');
    const dis = await page.evaluate(async () => {
      const b = document.querySelector('#body_efb_71 #next_efb');
      b.classList.add('disabled'); await new Promise((r) => setTimeout(r, 30));
      const on = [b.getAttribute('aria-disabled'), b.hasAttribute('disabled'), b.tabIndex >= 0];
      b.classList.remove('disabled'); await new Promise((r) => setTimeout(r, 30));
      return on.concat([b.getAttribute('aria-disabled')]);
    });
    check(t('"disabled" look → aria-disabled="true", still focusable, no native disabled; then cleared'), JSON.stringify(dis) === JSON.stringify(['true', false, true, null]), dis);
    const prog = await page.evaluate(async () => {
      const b = document.querySelector('#body_efb_73 #next_efb');
      b.classList.add('disabled'); b.click(); await new Promise((r) => setTimeout(r, 700));
      b.classList.remove('disabled');
      return document.getElementById('body_efb_73').dataset.currentstep;
    });
    check(t('a script\'s .click() still moves on while it looks disabled (payment / access gates)'), prog === '3', prog);
    const sub = await page.evaluate(() => { let n = 0; document.querySelectorAll('form').forEach((f) => f.addEventListener('submit', (e) => { n++; e.preventDefault(); })); document.querySelector('#body_efb_71 #prev_efb').click(); return new Promise((r) => setTimeout(() => r(n), 400)); });
    check(t('never submits the <form>'), sub === 0, sub);
    check(t('no page errors'), page.errors.length === 0, page.errors);
    await ctx.close();
  }
  await browser.close();
  done();
})().catch((e) => { console.error(e); process.exit(1); });
