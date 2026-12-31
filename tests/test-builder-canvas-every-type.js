/**
 * Every tile of the palette is drawn on the canvas as its field, never as the box "This field is currently
 * unavailable", and the look of a Drag and Drop file field is changed and stored without a script error
 * (a function of the canvas had gone in a clean-up while a typeof guard hid the loss).
 * Needs Chromium (playwright) and no WordPress.
 *
 * Run: node tests/test-builder-canvas-every-type.js
 */
'use strict';
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const c = makeChecker();

(async () => {
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm() });
  const { page } = h;
  const r = await page.evaluate(async () => {
    const out = { drawn: 0, bad: [], none: [] };
    for (const id of efbBuilderApi.paletteIds()) {
      const f = efbBuilderApi.getForm().slice(0, 2);
      let rows; try { rows = efbBuilderApi.newItems(id); } catch (e) { continue; } // a step, or a field of an add-on that is not there
      f.push(...rows.map((x) => Object.assign(x, { step: 1 }, x.type === 'calc' ? { formula: '1+1' } : {})));
      await efbBuilderApi.setForm(f, { render: true });
      const box = document.getElementById('dropZoneEFB').innerHTML;
      if (box.includes('T:tfnapca')) out.bad.push(id); else out.drawn++;
      if (!box.includes(rows[0].id_)) out.none.push(id);
    }
    return out;
  });
  c.check(`every tile is drawn as its field (${r.drawn})`, r.drawn > 50 && !r.bad.length && !r.none.length, r);

  const id = await page.evaluate(async () => {
    const f = efbBuilderApi.getForm().slice(0, 2), [x] = efbBuilderApi.newItems('dadfile');
    f.push(Object.assign(x, { step: 1 }));
    await efbBuilderApi.setForm(f, { render: true });
    efbBuilderApi.openSettings(x.id_);
    return x.id_;
  });
  await page.waitForTimeout(500);
  h.errors.length = 0;
  const set = (sel, value) => page.evaluate(async ([s, v]) => {
    const el = document.querySelector('#sideMenuConEfb ' + s);
    if (!el) return false;
    el.value = v; el.dispatchEvent(new Event('change', { bubbles: true }));
    await new Promise((d) => setTimeout(d, 300));
    return true;
  }, [sel, value]);
  const row = () => page.evaluate((i) => valj_efb.find((x) => x.id_ === i), id);
  c.check('no box without a name of its own (the row of the form is no field)', await page.evaluate(() => !document.querySelector('#dropZoneEFB [data-id="undefined-id"], #dropZoneEFB [id="undefined"]')));
  c.check('the box of the field stands on the canvas', await page.evaluate((i) => !!document.querySelector(`#dropZoneEFB [id="${i}_box"] [id="${i}_b"]`), id));
  c.check('button colour: stored, no script error', await set('#btnColorEl', '#12ab34') && /12ab34/i.test(JSON.stringify(await row())) && !h.errors.length, h.errors);
  c.check('border colour: stored, no script error', await set('#selectBorderColorEl', '#cc0000') && /cc0000/i.test(JSON.stringify(await row())) && !h.errors.length, h.errors);
  c.check('height: stored, no script error', await set('#selectHeightEl', 'h-xl-efb') && (await row()).el_height === 'h-xl-efb' && !h.errors.length, h.errors);
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
