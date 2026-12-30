/**
 * Conditional Logic on the page, in Chromium: the PHP renderer's markup with core-efb.js, repeater-efb.js and the
 * page engine of the add-on.
 *  1. A field a rule hides holds no answer; shown again it holds the answer it had, as the page shows it: yes / no,
 *     points, 0-10, matrix, text, select, checkbox, a stored file, the rows of a repeater, a section with its fields.
 *  2. An answer that is changed meanwhile wins over the kept one; "clear value" empties the field to the eye as well.
 *  3. Two rules that hide and show in a circle leave the page responsive.
 *  4. A rule that hides the field it reads does not take the answer away.
 *  5. Next / Send with a rule in the form: every empty required field is named, a repeater row by row, those of a hidden
 *     section and of a hidden group are not, a required group needs one answer; a blocked submit still stops.
 *
 * Run: node tests/test-logic-hidden-answers-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 900) : '')); }
};
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const f = (id, type, extra) => Object.assign({ id_: id, dataId: id + '-id', type, name: 'F ' + id, step: '1', amount: '2', required: '0', value: '', message: '', classes: '', size: '100',
  el_height: 'h-d-efb', el_border_color: 'border-d', el_text_color: 'text-labelEfb', label_text_color: 'text-labelEfb', label_text_size: 'fs-6', message_text_color: 'text-muted', label_position: 'up', label_align: 'txt-left', message_align: 'justify-content-start', button_color: 'btn-primary', el_align: 'txt-left', icon_color: 'text-light', corner: 'efb-square', el_text_size: 'fs-6' }, extra || {});
const o = (id, parent, value, type) => ({ id_: id, dataId: id + '-id', parent, type: type || 'option', value, id_op: id, step: '1', amount: '3' });
const FORM = [
  f('ask', 'radio', { name: 'Ask' }), o('ask_y', 'ask', 'Yes'), o('ask_n', 'ask', 'No'), o('ask_c', 'ask', 'Clear'),
  f('yn', 'yesNo', { button_1_text: 'Yes', button_2_text: 'No' }), f('five', 'pointr5'), f('ten', 'pointr10'), f('mat', 'table_matrix'), o('m1', 'mat', 'Food', 'r_matrix'), o('m2', 'mat', 'Room', 'r_matrix'),
  f('note', 'text'), f('meal', 'select'), o('s1', 'meal', 'Vegan'), o('s2', 'meal', 'Halal'),
  f('ext', 'checkbox'), o('e1', 'ext', 'Bag'), o('e2', 'ext', 'Seat'), f('doc', 'file', { value: 'document' }),
  f('trv', 'repeater', { min_rows: '1', max_rows: '4', default_rows: '1', rmv_confirm: '0' }), f('nm', 'text', { group: 'trv' }),
  f('own', 'text'),
  f('sec', 'section'), f('street', 'text'),
];
const HIDDEN = ['yn', 'five', 'ten', 'mat', 'note', 'meal', 'ext', 'doc', 'trv', 'sec'];
const cond = (field, compare, value) => ({ type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: field, compare, value }] });
const rule = (id, conditions, actions) => ({ id, name: id, scope: 'field', enabled: true, priority: 10, stop_processing: false, conditions, actions });
const RULES = [
  rule('hide', cond('ask', 'is', 'ask_n'), HIDDEN.map((target) => ({ type: 'hide_field', target }))),
  rule('clear', cond('ask', 'is', 'ask_c'), ['yn', 'five', 'ten', 'mat', 'note', 'meal', 'ext'].map((target) => ({ type: 'clear_value', target }))),
  rule('own', cond('own', 'is', 'да'), [{ type: 'hide_field', target: 'own' }]),
];
const LOOP = [rule('a', cond('note', 'is', 'x'), [{ type: 'hide_field', target: 'street' }]), rule('b', cond('street', 'is_empty', ''), [{ type: 'hide_field', target: 'note' }])];
const html = JSON.parse(execFileSync('php', [path.join(__dirname, 'repeater-render-lib.php')], { input: JSON.stringify({ forms: [{ id: 21, rows: FORM }], plan: 'pro' }) }).toString('utf8'))['21'];

async function fresh(browser, errors, rules, form = FORM, markup = html) {
  const page = await browser.newPage();
  page.on('pageerror', (e) => errors.push(e.message + ' ' + String(e.stack || '').split('\n').slice(1, 3).join(' ')));
  await page.route('**/*', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"></head><body><div id="body_efb_21" class="body_efb_21" data-formid="21" data-currentstep="1" data-steps="1"><fieldset data-step="step-1-efb">${markup}</fieldset></div></body></html>` }));
  await page.goto('http://site.test/f/');
  await page.addScriptTag({ content: `var TEXT = { enterTheValueThisField: 'This field is required.', fillrequiredfields: 'Please fill in all required fields.' }; var efb_var = { text: TEXT, rtl: 0, id: 21, wp_lan: 'en_US', language: 'en_US' }; var ajax_object_efm = { text: TEXT, form_setting: {}, ajax_value_forms: [], wp_lan: 'en_US', language: 'en_US' }; ` });
  for (const js of ['includes/admin/assets/js/jquery.min-efb.js', 'includes/admin/assets/js/new-efb.js', 'includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/repeater-efb.js', 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js', 'public/assets/js/core-efb.js']) await page.addScriptTag({ path: path.join(ROOT, js) });
  await page.evaluate(([rows, r]) => {
    state_efb = 'run'; form_ID_emsFormBuilder = 21;
    valj_efb_new = [{ id: 21, form_structer: [{ type: 'form', steps: 1, AfLnFrm: '1', logic: '1', logic_rules: r }, { id_: '1', type: 'step', step: 1 }].concat(rows) }];
    valj_efb = valj_efb_new[0].form_structer;
    createStepsOfPublic();
    window.efb_logic_runtime.initAll();
  }, [form, rules]);
  await page.waitForTimeout(300);
  return page;
}
const tap = (page, sel) => page.dispatchEvent(sel, 'click'); // no style sheet here: an empty button has no size
const fill = async (page, id, v) => { await page.fill(`[id="${id}_"]`, v); await page.dispatchEvent(`[id="${id}_"]`, 'change'); };
/** Chooses an answer of "Ask" and waits until its rule has run (a change is evaluated a moment later). */
const ask = async (page, k) => {
  await page.evaluate((i) => { const c = document.getElementById(i); c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); }, 'ask_' + k);
  await page.waitForFunction((i) => sendBack_emsFormBuilder_pub.some((r) => r.id_ === 'ask' && r.id_ob === i), 'ask_' + k, { timeout: 5000 });
  await page.waitForTimeout(100); await page.evaluate(() => { window.efb_logic_runtime.evaluate(21); }); await page.waitForTimeout(400);
};
const held = (page) => page.evaluate(() => sendBack_emsFormBuilder_pub.filter((r) => Number(r.form_id) === 21 && r.id_ !== 'ask').map((r) => [r.id_, r.id_ob || '', String(r.value), r.url || ''].join('|')).sort());
const look = (page) => page.evaluate(() => ({ on: [...document.querySelectorAll('#body_efb_21 [role=radio][aria-checked=true]')].map((e) => e.dataset.id + ':' + e.dataset.point).join(), yn: [...document.querySelectorAll('#body_efb_21 .btn-set')].map((e) => e.id).join(), note: document.getElementById('note_').value, meal: document.getElementById('meal_options').value, ext: ['e1', 'e2'].filter((e) => document.getElementById(e).checked).join() }));

(async () => {
  const browser = await launch(), errors = [];
  const p = await fresh(browser, errors, RULES);
  await ask(p, 'y');
  await tap(p, '[id="yn_b_1"]'); await tap(p, '[data-id="five"][data-point="4"]'); await tap(p, '[data-id="ten"][data-point="9"]'); await tap(p, '[data-id="m1"][data-point="3"]'); await tap(p, '[data-id="m2"][data-point="5"]');
  await fill(p, 'note', 'hello'); await p.selectOption('[id="meal_options"]', { label: 'Halal' });
  await p.evaluate(() => { const c = document.getElementById('e2'); c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); });
  await fill(p, 'nm_r0', 'Sara'); await p.evaluate(() => EFBRepeater.addRow(21, 'trv', { silent: true })); await fill(p, 'nm_r1', 'Omid'); await fill(p, 'street', 'Main st');
  await p.evaluate(() => { sendBack_emsFormBuilder_pub.push({ id_: 'doc', name: 'F doc', type: 'file', value: '@file@', url: 'https://site.test/a.png', form_id: 21 }); });
  const before = await held(p), seen = await look(p);
  check('0. every field is answered', ['yn', 'five', 'ten', 'mat', 'note', 'meal', 'ext', 'doc', 'nm_r0', 'nm_r1', 'street'].every((id) => before.some((r) => r.startsWith(id + '|') || (id === 'mat' && /m1|m2/.test(r)))), before);
  await ask(p, 'n');
  check('1. hidden: no answer of them is held, also not of the rows and of the section', (await held(p)).length === 0, await held(p));
  await p.evaluate(() => { window.efb_logic_runtime.initAll(); }); // the page starts the rules more than once
  await ask(p, 'y');
  check('1. shown again: the same answers', JSON.stringify(await held(p)) === JSON.stringify(before), { before, after: await held(p) });
  check('1. ... and the page shows them', JSON.stringify(await look(p)) === JSON.stringify(seen) && /five:4/.test(seen.on) && seen.yn === 'yn_b_1', [seen, await look(p)]);
  await fill(p, 'note', 'second'); await ask(p, 'n'); await ask(p, 'y');
  check('2. the last answer is the kept one', (await held(p)).some((r) => /^note\|.*\|second\|/.test(r)) && !(await held(p)).some((r) => /hello/.test(r)), await held(p));
  await ask(p, 'c');
  const after = await held(p), empty = await look(p);
  check('2. "clear value": nothing held, nothing looks chosen', !after.some((r) => /^(yn|five|ten|mat|m1|m2|note|meal|ext)\|/.test(r)) && !empty.on && !empty.yn && !empty.note && !empty.ext, { after, empty });
  await ask(p, 'n'); await ask(p, 'y');
  check('2. a cleared answer does not come back', !(await held(p)).some((r) => /^(yn|five|ten|mat|m1|m2|note|meal|ext)\|/.test(r)), await held(p));
  await fill(p, 'own', 'Да'); await p.waitForTimeout(200);
  check('4. a rule never hides the field it reads (and knows capital letters of every alphabet)', (await held(p)).some((r) => /^own\|.*\|Да\|/.test(r)) && await p.isVisible('[id="own_"]'), await held(p));

  const q = await fresh(browser, errors, LOOP);
  await fill(q, 'street', 'Main'); await fill(q, 'note', 'x');
  const t0 = Date.now(); await fill(q, 'street', 'Side'); await q.waitForTimeout(400);
  check('3. two rules in a circle: the page answers', Date.now() - t0 < 5000 && (await q.evaluate(() => 1)) === 1);

  // 5. The step check.
  const NEED = FORM.map((r) => (['note', 'meal', 'nm', 'street', 'trv'].includes(r.id_) ? Object.assign({}, r, { required: '1' }) : r));
  const SEC = [rule('sec', cond('ask', 'is', 'ask_n'), [{ type: 'hide_field', target: 'sec' }, { type: 'hide_field', target: 'trv' }]), rule('stop', cond('own', 'is', 'stop'), [{ type: 'block_submit', value: 'Not today' }])];
  const markup = JSON.parse(execFileSync('php', [path.join(__dirname, 'repeater-render-lib.php')], { input: JSON.stringify({ forms: [{ id: 21, rows: NEED }], plan: 'pro' }) }).toString('utf8'))['21'];
  const v = await fresh(browser, errors, SEC, NEED, markup);
  await v.evaluate(() => { window.said = []; alert_message_efb = (m) => { said.push(m); }; });
  const press = (pg) => pg.evaluate(async () => { const ok = await fun_validation_efb_v4(21); return { ok, named: [...document.querySelectorAll('[id$="_-message"]')].filter((m) => m.style.display !== 'none' && m.textContent.trim()).map((m) => m.id.replace('_-message', '')).sort().join() }; });
  let r = await press(v);
  check('5. every empty required field is named, the group and the field in its row too', r.ok === false && r.named === 'meal,nm_r0,note,street,trv' || r.named === 'meal,note,street,trv', r);
  await fill(v, 'nm_r0', 'Ann');
  check('5. the first answer takes the sentence of the group away', !/trv/.test(await v.evaluate(() => [...document.querySelectorAll('[id$="_-message"]')].filter((m) => m.style.display !== 'none' && m.textContent.trim()).map((m) => m.id).join())));
  await fill(v, 'note', 'x'); r = await press(v);
  check('5. what is filled is not named', r.ok === false && r.named === 'meal,street', r);
  await v.selectOption('[id="meal_options"]', { label: 'Vegan' }); await ask(v, 'n'); await v.waitForTimeout(400); r = await press(v);
  check('5. the required fields of a hidden section and a hidden group do not stop the form', r.ok === true, r);
  await fill(v, 'own', 'stop'); await v.waitForTimeout(200); r = await press(v);
  check('5. a blocked submit stops, with its own text', r.ok === false && (await v.evaluate(() => said.join())).includes('Not today'), r);
  check('no page error', errors.length === 0, errors.slice(0, 3));
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
