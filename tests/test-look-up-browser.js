/**
 * Auto-Populate on the page, in Chromium: the PHP renderer's markup with core-efb.js, repeater-efb.js, Conditional Logic and the
 * data-set script of the add-on; the site's answer is a stand-in.
 *  1. What a look-up answers is an answer of the form (its rows name the form), in open, read-only and disabled fields alike.
 *  2. Nothing else opens: a disabled field stays disabled, also one no look-up fills.
 *  3. A field the visitor corrected stays as it is when the search field is left without a change; nothing found takes back only
 *     what a look-up had put in and never an answer of the visitor.
 *  4. A required field the visitor cannot change does not stop the form when the look-up knows nothing for it.
 *  5. A field a rule closes again has the look-up's answer; every row of a repeater has it, also one added later.
 *  6. Markup in an answer is text.
 *
 * Run: node tests/test-look-up-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const ROOT = path.join(__dirname, '..');
const SCRIPT = path.join(ROOT, 'vendor/autofill/assets/js/autofill-public-efb.js'), LOGIC = path.join(ROOT, 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js');
if (!fs.existsSync(SCRIPT) || !fs.existsSync(LOGIC)) { console.log('[SKIP] the Auto-Populate or the Conditional Logic add-on is not here\n\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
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
  el_height: 'h-d-efb', el_border_color: 'border-d', el_text_color: 'text-labelEfb', label_text_color: 'text-labelEfb', label_text_size: 'fs-6', message_text_color: 'text-muted', label_position: 'up', label_align: 'txt-left', message_align: 'justify-content-start', el_align: 'justify-content-start', corner: 'efb-square', icon: 'bi-ui-checks', icon_color: 'text-dark', pro: false }, extra);
const o = (id, parent, value) => ({ id_: id, dataId: id + '-id', parent, type: 'option', value, id_op: id, step: '1', amount: '3' });
const A = { auto_fill: 1 };
const FORM = [
  f('no', 'text'), f('open', 'text', A), f('mail', 'email', { ...A, readonly: 1 }), f('dis', 'text', { ...A, disabled: 1, required: '1' }), f('lone', 'text', { disabled: 1 }), f('mine', 'text'),
  f('rad', 'radio', { ...A, disabled: 1 }), o('r1', 'rad', 'Adult'), o('r2', 'rad', 'Bed & breakfast'), f('chk', 'checkbox', A), o('c1', 'chk', 'Bag'), o('c2', 'chk', 'Seat'), f('sel', 'select', { ...A, disabled: 1 }), o('s1', 'sel', 'Vegan'), o('s2', 'sel', 'Halal'),
  f('ask', 'radio'), o('ask_y', 'ask', 'Yes'), o('ask_n', 'ask', 'No'), f('ruled', 'text', { ...A, disabled: 1, lg_off: 1, required: '1', value: 'own' }),
  f('trv', 'repeater', { min_rows: '1', max_rows: '4', default_rows: '1', rmv_confirm: '0' }), f('nm', 'text', { ...A, group: 'trv', readonly: 1 }),
];
const RULES = [{ id: 'r', name: 'r', scope: 'field', enabled: true, priority: 10, stop_processing: false, conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', source: 'field', field_id: 'ask', compare: 'is', value: 'ask_y' }] }, actions: [{ type: 'enable_field', target: 'ruled' }] }];
const row = (id_, value) => ({ id_, value, id_ob: id_ + '_', form_id: 21 });
const DATA = {
  C1: [row('open', 'Ann & Co'), row('mail', 'a@example.com'), row('dis', '12'), row('rad', 'Bed & breakfast'), row('chk', 'Bag, Seat'), row('sel', 'Halal'), row('ruled', 'VIP'), row('nm', 'Ann')],
  C2: [row('open', '<img src=x onerror="window.HIT=1">'), row('mail', 'b@example.com'), row('dis', ''), row('rad', 'r1'), row('chk', ['Seat'])],
};
const html = JSON.parse(execFileSync('php', [path.join(__dirname, 'repeater-render-lib.php')], { input: JSON.stringify({ forms: [{ id: 21, rows: FORM }], plan: 'pro' }) }).toString('utf8'))['21'];

(async () => {
  const browser = await launch(), errors = [], asked = [];
  const fresh = async (rules) => {
  const page = await browser.newPage(); asked.length = 0;
  page.on('pageerror', (e) => errors.push(e.message + ' ' + String(e.stack || '').split('\n').slice(1, 3).join(' ')));
  await page.route('**/*', (r) => {
    if (/autofill\/get/.test(r.request().url())) {
      const v = JSON.parse(JSON.parse(r.request().postData()).data)[0].value; asked.push(v);
      return r.fulfill({ status: 200, contentType: 'application/json', body: 'A theme prints this ' + JSON.stringify({ success: true, data: DATA[v] ? { success: true, m: 'done', data: DATA[v] } : { success: false, m: 'Not Found' } }) });
    }
    return r.fulfill({ status: 200, contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"></head><body><div id="body_efb_21" class="body_efb_21" data-formid="21" data-currentstep="1" data-steps="1"><fieldset data-step="step-1-efb">${html}</fieldset></div></body></html>` });
  });
  await page.goto('http://site.test/f/');
  await page.addScriptTag({ content: `var TEXT = { enterTheValueThisField: 'This field is required.', fillrequiredfields: 'Please fill in all required fields.' }; var efb_var = { text: TEXT, rtl: 0, id: 21, wp_lan: 'en_US', language: 'en_US', rest_url: 'http://site.test/wp-json/', nonce: 'n', sid: 's' }; var ajax_object_efm = { text: TEXT, form_setting: {}, ajax_value_forms: [], wp_lan: 'en_US', language: 'en_US', page_id: 1 }; ` });
  for (const js of ['includes/admin/assets/js/jquery.min-efb.js', 'includes/admin/assets/js/new-efb.js', 'includes/admin/assets/js/pro_els-efb.js', 'public/assets/js/repeater-efb.js', 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js', 'public/assets/js/core-efb.js', 'vendor/autofill/assets/js/autofill-public-efb.js']) await page.addScriptTag({ path: path.join(ROOT, js) });
  await page.evaluate(([rows, r]) => {
    state_efb = 'run'; form_ID_emsFormBuilder = 21;
    valj_efb_new = [{ id: 21, form_structer: [{ type: 'form', steps: 1, AfLnFrm: '1', auto_fill: 1, autofill_id: 5, autofill_conditions: [{ id_: 'no', source: 'nr' }], logic: '1', logic_rules: r }, { id_: '1', type: 'step', step: 1 }].concat(rows) }];
    valj_efb = valj_efb_new[0].form_structer;
    createStepsOfPublic();
    window.efb_logic_runtime.initAll();
  }, [FORM, rules]);
  await page.waitForTimeout(300);
  return page;
  };
  let page = await fresh(RULES);
  const fill = async (id, v) => { await page.fill(`[id="${id}_"]`, v); await page.dispatchEvent(`[id="${id}_"]`, 'change'); };
  const search = async (v) => { await fill('no', v); await page.dispatchEvent('[id="no_"]', 'blur'); await page.waitForTimeout(1200); };
  const rows = () => page.evaluate(() => sendBack_emsFormBuilder_pub.map((r) => [r.id_, r.form_id === undefined ? 'no form' : Number(r.form_id), r.type === 'radio' || r.type === 'checkbox' ? r.id_ob : String(r.value)].join('|')).sort());
  const box = (id) => page.$eval(`[id="${id}_"]`, (e) => [e.value, e.disabled, e.readOnly]);
  const pick = async (k) => { await page.evaluate((i) => { const c = document.getElementById(i); c.checked = true; c.dispatchEvent(new Event('change', { bubbles: true })); }, k); await page.waitForTimeout(500); };

  await fill('mine', 'my own'); await search('C1');
  let r = await rows();
  check('1. every value is an answer of this form', ['open|21|Ann & Co', 'mail|21|a@example.com', 'dis|21|12', 'rad|21|r2', 'chk|21|c1', 'chk|21|c2', 'sel|21|Halal', 'ruled|21|VIP', 'nm_r0|21|Ann'].every((x) => r.includes(x)) && !r.some((x) => /no form/.test(x)), r);
  check('1. ... and stands in its field', JSON.stringify([(await box('open'))[0], (await box('mail'))[0], (await box('dis'))[0]]) === '["Ann & Co","a@example.com","12"]' && await page.evaluate(() => document.getElementById('r2').checked && document.getElementById('c1').checked && document.getElementById('sel_options').value === 'Halal'));
  check('2. what is closed stays closed', (await box('dis'))[1] && (await box('mail'))[2] && (await box('lone'))[1] && await page.evaluate(() => document.getElementById('r1').disabled && document.getElementById('sel_options').disabled), [await box('dis'), await box('mail'), await box('lone')]);
  check('2. the answers of the visitor are there', r.includes('mine|21|my own') && r.includes('no|21|C1'), r);
  await fill('open', 'Corrected'); await page.dispatchEvent('[id="no_"]', 'blur'); await page.waitForTimeout(500);
  check('3. a correction stays, the site is asked once', (await rows()).includes('open|21|Corrected') && asked.length === 1, [asked, await rows()]);
  await page.evaluate(() => EFBRepeater.addRow(21, 'trv', { silent: true })); await page.waitForTimeout(500);
  check('5. a row added later has it too', (await rows()).includes('nm_r1|21|Ann'), await rows());
  await pick('ask_y'); await fill('ruled', 'Mine'); await pick('ask_n'); await page.waitForTimeout(300);
  check('5. closed again by its rule: the look-up\'s answer', (await rows()).includes('ruled|21|VIP') && (await box('ruled'))[0] === 'VIP', [await box('ruled'), await rows()]);
  await search('ZZ'); r = await rows();
  check('3. nothing found: only what the look-up had put in is gone', r.includes('mine|21|my own') && r.includes('no|21|ZZ') && r.includes('open|21|Corrected') && !r.some((x) => /^(mail|dis|rad|chk|sel)\|/.test(x)), r);
  check('3. ... and a default of the owner is back', (await box('ruled'))[0] === 'own', await box('ruled'));
  const need = () => page.evaluate(() => Number(valj_efb_new[0].form_structer.find((x) => x.id_ === 'dis').required));
  check('5. a rule still decides what is needed', await page.evaluate(() => { const x = valj_efb_new[0].form_structer; return Number(x.find((f) => f.id_ === 'ruled').required); }) === 0);
  await pick('ask_y');
  check('5. ... an opened required field is required', await page.evaluate(() => Number(valj_efb_new[0].form_structer.find((f) => f.id_ === 'ruled').required)) === 1);
  await page.close(); page = await fresh([]);
  await search('ZZ');
  check('4. nothing found: a required one is still asked for', await need() === 1);
  await search('C2'); r = await rows();
  check('4. found, with nothing for a required field nobody can fill in', await need() === 0 && !r.some((x) => /^dis\|/.test(x)), r);
  check('1. a choice by its id, a list as a list', r.includes('rad|21|r1') && r.includes('chk|21|c2') && !r.includes('chk|21|c1'), r);
  await fill('open', ''); await search('C1'); await search('C2'); await page.waitForTimeout(200);
  check('6. markup in an answer is text', !(await page.evaluate(() => window.HIT || document.querySelector('#body_efb_21 img[src="x"]'))) && !(await rows()).some((x) => /^open\|.*</.test(x)), await rows());
  check('no error on the page', errors.length === 0, errors);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
