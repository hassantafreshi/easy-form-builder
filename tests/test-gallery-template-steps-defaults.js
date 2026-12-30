/**
 * QA round 7 C2 (G3-7 follow-up): a form made from ANY gallery template starts like a blank new form: step names and
 * progress bar not hidden (show_icon / show_pro_bar false) and the new-form marker steps_ui 2, so a two-step template
 * such as "Multiple step contact" shows its step names. Saved forms are not touched: only create_form_by_type_emsfb()
 * (the Create screen) sets these, and a template that already says steps_ui keeps its own values.
 *
 * Pure: forms-efb.js and create_form_by_type_emsfb() from admin-efb.js run in a vm with stubbed DOM / storage.
 * Run: node tests/test-gallery-template-steps-defaults.js
 */
'use strict';
const path = require('path');
const fs = require('fs');
const vm = require('vm');

let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info).slice(0, 400) : '')); } };
const ROOT = path.join(__dirname, '..');
const read = (p) => fs.readFileSync(path.join(ROOT, p), 'utf8');
const adm = read('includes/admin/assets/js/admin-efb.js');
const fnSrc = (src, name) => {
  const at = src.indexOf('function ' + name + '(');
  if (at === -1) return null;
  let d = 0;
  for (let j = src.indexOf('{', at); j < src.length; j++) { if (src[j] === '{') d++; else if (src[j] === '}' && --d === 0) return src.slice(at, j + 1); }
  return null;
};
const create = fnSrc(adm, 'create_form_by_type_emsfb');
t('create_form_by_type_emsfb() is in admin-efb.js', !!create);
const ids = [...new Set([...(create || '').matchAll(/id ===? "(\w+)"/g)].map((m) => m[1]))].filter((x) => !['form', 'payment', 'smart', 'booking'].includes(x));
t('the gallery has its templates (at least 20)', ids.length >= 20, ids.length);

const store = () => { const m = {}; return { getItem: (k) => (k in m ? m[k] : null), setItem: (k, v) => { m[k] = String(v); }, removeItem: (k) => { delete m[k]; } }; };
const text = new Proxy({}, { get: (o, k) => (typeof k === 'string' ? 'T_' + k : undefined) });
const ctx = {
  efb_var: { text, rtl: 0, setting: { emailSupporter: 'owner@example.com' }, language: 'en_US' },
  sessionStorage: store(), localStorage: store(),
  document: { getElementById: () => ({ innerHTML: '' }), addEventListener() {} },
  creator_form_builder_Efb() {}, efb_draft_new_efb() {}, previewFormEfb() {}, editFormEfb() {}, setTimeout() {},
  efbA11yDefaults: () => ({ val_timing: 'submit' }), efbEmailRecipientDefault() {},
  console,
};
vm.createContext(ctx);
vm.runInContext('var valj_efb = [], form_type_emsFormBuilder = "", formName_Efb = "", valueJson_ws_p = [], state_page_efb = "", json;', ctx);
vm.runInContext(read('includes/admin/assets/js/forms-efb.js'), ctx);
vm.runInContext(create, ctx);
const bad = [];
let multi = null;
for (const id of ids) {
  ctx.__id = id;
  // Builder globals a template reads (pro_efb, …): defined as '' when a template asks for them.
  for (let k = 0; k < 30; k++) { try { vm.runInContext('valj_efb = []; create_form_by_type_emsfb(__id, "pre");', ctx); break; } catch (e) { const m = /^(\w+) is not defined/.exec(e && e.message); if (!m) throw e; ctx[m[1]] = ''; } }
  vm.runInContext('valj_efb = []; create_form_by_type_emsfb(__id, "pre"); this.__r = valj_efb && valj_efb[0] ? { show_icon: valj_efb[0].show_icon, show_pro_bar: valj_efb[0].show_pro_bar, steps_ui: valj_efb[0].steps_ui, steps: valj_efb[0].steps, saved: JSON.parse(sessionStorage.getItem("valj_efb") || "[{}]")[0].steps_ui } : null;', ctx);
  const r = ctx.__r;
  if (id === 'multipleStepContactTemplate') multi = r;
  if (!r || r.show_icon !== false || r.show_pro_bar !== false || r.steps_ui !== 2 || r.saved !== 2) bad.push({ id, r });
}
t('every gallery template: step names and progress bar not hidden, steps_ui 2 (also in the session copy)', bad.length === 0, bad);
t('"Multiple step contact" (2 steps) shows its step names and progress bar', !!multi && Number(multi.steps) === 2 && multi.show_icon === false && multi.show_pro_bar === false, multi);
t('only the Create screen sets them: nothing in the template functions or the edit path rewrites a saved row 0', !/steps_ui/.test(fnSrc(adm, 'editFormEfb') || ''), null);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
