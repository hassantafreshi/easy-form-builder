/**
 * Two country or state lists in one form hold the same codes: a choice renamed, deleted or set as default in the second
 * one's panel changed the first one, without a word. Needs Chromium (playwright) and no WordPress.
 *
 * Run: node tests/test-builder-two-same-lists.js
 */
'use strict';
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const c = makeChecker();

(async () => {
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm() });
  const r = await h.page.evaluate(async () => {
    const form = efbBuilderApi.getForm(), wait = () => new Promise((d) => setTimeout(d, 260)), box = (id) => document.querySelector('#optionListefb [id="' + id + '"]');
    for (const p of ['a', 'b']) form.push(Object.assign(efbBuilderApi.newItems('stateProvince')[0], { id_: p, dataId: p + '-id', value: '', step: 1, amount: form.length }),
      ...['Kent', 'Wales', 'Fife'].map((v) => ({ type: 'option', parent: p, id_: p + v, dataId: p + v + '-id', id_op: '_' + v, value: v, step: 1, amount: form.length })));
    await efbBuilderApi.setForm(form, { render: true });
    efbBuilderApi.openSettings('b');
    await wait(); await wait();
    const now = () => ['a', 'b'].map((p) => valj_efb.filter((x) => x.parent === p).map((x) => x.value).join() + '|' + valj_efb.find((x) => x.id_ === p).value);
    const out = {};
    const n = box('EditOption'); n.value = 'Corrected'; n.dispatchEvent(new Event('change', { bubbles: true })); await wait(); out.name = now();
    out.canvas = ['a', 'b'].map((p) => document.querySelector(`[id="${p}_options"] [data-id="${p}Kent"]`).textContent);
    const d = box('ElvalueOptions'); d.checked = true; d.dispatchEvent(new Event('change', { bubbles: true })); await wait(); out.def = now();
    document.querySelectorAll('#optionListefb button#deleteOption')[1].click(); await wait(); out.del = now();
    return out;
  });
  c.check('renamed in the second list, there only', JSON.stringify(r.name) === '["Kent,Wales,Fife|","Corrected,Wales,Fife|"]', r.name);
  c.check('... on the canvas too', r.canvas.join() === 'Kent,Corrected', r.canvas);
  c.check('the default of the second list is one of its own', JSON.stringify(r.def) === '["Kent,Wales,Fife|","Corrected,Wales,Fife|bKent"]', r.def);
  c.check('deleted in the second list, there only', JSON.stringify(r.del) === '["Kent,Wales,Fife|","Corrected,Fife|bKent"]', r.del);
  c.check('no script error', !h.errors.length, h.errors);
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
