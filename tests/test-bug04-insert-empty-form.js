/**
 * BUG-04 b (BUGS-FOUND row 127) in the real builder, no WordPress: efbBuilderApi.insertItems() on a brand-new form
 * (row 0 only: the step row comes with the first palette click) put the first field where the step row belongs; after
 * Save that field was not drawn on the public form. Now insertItems() gives the form its step 1 first, as the palette
 * does. A form that has its step row is unchanged; a step inserted into an empty form becomes step 2 after step 1.
 *
 * Run: node tests/test-bug04-insert-empty-form.js
 */
'use strict';
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const c = makeChecker();

/* The builder as "Create" opens it: valj_efb empty, creator_form_builder_Efb() writes row 0 and nothing else. */
async function openNew() {
  const h = await openBuilder({ pro: 1, packageType: 1 });
  await h.page.evaluate(() => { valj_efb = []; form_type_emsFormBuilder = 'form'; formName_Efb = 'form'; creator_form_builder_Efb(); });
  await h.page.waitForTimeout(100);
  return h;
}

(async () => {
  let h = await openNew();
  let r = await h.page.evaluate(async () => {
    const before = efbBuilderApi.getForm().length;
    const a = efbBuilderApi.insertItems(efbBuilderApi.newItems('text', { label: 'First' })).ids;
    const b = efbBuilderApi.insertItems(efbBuilderApi.newItems('email', { label: 'Mail' })).ids;
    const rendered = await efbBuilderApi.render();
    const f = efbBuilderApi.getForm();
    return {
      before, a, b, rendered: rendered && rendered.complete, steps: f[0].steps,
      types: f.map((x) => x.type), row1: { type: f[1].type, id_: String(f[1].id_), step: f[1].step },
      first: f.find((x) => x.id_ === a[0]), canvasStep: !!document.querySelector('#dropZoneEFB [data-tag="steps"], #dropZoneEFB .stepNavEfb'),
      onCanvas: [a[0], b[0]].every((id) => !!document.querySelector('#dropZoneEFB [data-id="' + id + '-id"]')),
    };
  });
  c.check('a brand-new form starts with row 0 only', r.before === 1, r);
  c.check('insertItems() on it: row 1 is step 1 (the field is not put where the step belongs)', r.row1.type === 'step' && r.row1.id_ === '1' && Number(r.row1.step) === 1, r.row1);
  c.check('the first field follows on step 1, numbered after the step (amount 2)', r.first && r.types[2] === 'text' && Number(r.first.step) === 1 && Number(r.first.amount) === 2, r.first);
  c.check('the form says one step', Number(r.steps) === 1, r.steps);
  c.check('render(): complete, the step and both fields are on the canvas', r.rendered === true && r.canvasStep && r.onCanvas, r);
  await h.browser.close();

  h = await openNew();
  r = await h.page.evaluate(() => {
    efbBuilderApi.insertItems(efbBuilderApi.newItems('steps'));
    const f = efbBuilderApi.getForm();
    return { steps: f[0].steps, ids: f.filter((x) => x.type === 'step').map((x) => String(x.id_)) };
  });
  c.check('a step inserted into an empty form: steps 1 and 2', Number(r.steps) === 2 && r.ids.join() === '1,2', r);
  await h.browser.close();

  h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm() });
  r = await h.page.evaluate(() => {
    const before = efbBuilderApi.getForm();
    efbBuilderApi.insertItems(efbBuilderApi.newItems('text', { label: 'X' }));
    const f = efbBuilderApi.getForm();
    return { stepRows: f.filter((x) => x.type === 'step').length, row1: f[1].name, before1: before[1].name, n: f.length };
  });
  c.check('a form that already has its step row keeps exactly one (unchanged)', r.stepRows === 1 && r.row1 === r.before1 && r.n === 3, r);
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
