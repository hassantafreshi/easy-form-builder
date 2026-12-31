/**
 * The builder's twin of Emsfb\Form_Heal::steps() (efbHealStepsEfb() in new-efb.js) gives the same numbers and ids, and
 * the builder keeps the numbers right: a deleted step renumbers the canvas, a new step never takes an id in use, the
 * steps of a stored form are always drawn.
 *
 * Run: node tests/test-form-heal-steps.js
 */
'use strict';
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const JS = path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js');
let pass = 0, fail = 0;
const t = (n, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + n); } else { fail++; console.log('[FAIL] ' + n + (d === undefined ? '' : ' ' + JSON.stringify(d).slice(0, 500))); } };
const newJs = fs.readFileSync(path.join(JS, 'new-efb.js'), 'utf8'), admin = fs.readFileSync(path.join(JS, 'admin-efb.js'), 'utf8'), api = fs.readFileSync(path.join(JS, 'builder-api-efb.js'), 'utf8');
const block = newJs.split('/* efbHealSteps:start */')[1].split('/* efbHealSteps:end */')[0];
const { heal, free } = new Function(block + '; return { heal: efbHealStepsEfb, free: efbFreeStepIdEfb };')();
const { in: cases, out, values } = JSON.parse(execFileSync('php', [path.join(__dirname, 'test-form-heal.php'), '--steps']).toString('utf8'));
Object.keys(cases).forEach((k) => { const r = heal(JSON.parse(JSON.stringify(cases[k]))); t('same as PHP: ' + k, JSON.stringify(r) === JSON.stringify(out[k]), { js: r, php: out[k] }); });
const vals = new Function(newJs.split('/* efbHealValues:start */')[1].split('/* efbHealValues:end */')[0] + '; return efbHealValuesEfb;')();
Object.keys(values).forEach((k) => { const c = values[k], r = vals([{ type: 'form' }, Object.assign({}, c.row)])[1]; t('values as in PHP: ' + k, JSON.stringify(r) === JSON.stringify(Object.assign({}, c.row, c.set)), r); });
t('a form without a name gets one, "0" is one', ['', ' ', null].every((n) => vals([{ type: 'form', formName: n }])[0].formName === 'Form') && vals([{ type: 'form', formName: '0' }])[0].formName === '0' && !('formName' in vals([{ type: 'form' }])[0]));
t('a new step: its number, or the first free one', free(cases.healthy, 3) === '3' && free(cases['middle step deleted'], 3) === '4');
t('nothing to heal in a new or broken form', heal([]).length === 0 && heal(null) === null && heal([{ steps: 1 }])[0].steps === 1);

const fn = (from, to) => { const a = admin.indexOf(from); return admin.slice(a, admin.indexOf(to, a)); };
const del = fn('function show_delete_window_efb(', 'const obj_delete_row');
t('deleting a step renumbers the canvas after its box is gone', /\.remove\(\);\s*sort_obj_el_efb_\(\);/.test(del));
t('the numbering sets the number of steps and the counter', /if \(last_setp > 0\) \{ valj_efb\[0\]\.steps = last_setp; step_el_efb = last_setp; \}/.test(fn('const sort_obj_el_efb_ =', 'const sort_obj_el_efb =')));
t('a stored form is healed when it is opened (canvas and API)', /efbHealStepsEfb\(valj_efb\)/.test(fn('let editFormEfb =', 'function obj_resort_row')) && /efbHealStepsEfb\(next\)/.test(api));
t('... its values too', /efbHealValuesEfb\(valj_efb\)/.test(fn('let editFormEfb =', 'function obj_resort_row')) && /efbHealValuesEfb\(/.test(api));
t('a new step takes a free id (canvas and API)', /id_: stepId, type: 'step'/.test(admin) && /efbFreeStepIdEfb\(list, next\)/.test(api));
t('the steps a form has are drawn on every plan, their number is kept', /step_el_efb <= 2 \|\| editState != false \|\| pro_efb == true/.test(admin) && !/valj_efb\[0\]\.steps = 2\b/.test(admin));
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
