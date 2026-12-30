/**
 * Next with too few points on the map: the notice says that (as text), not "fill in all required fields", which stays the
 * notice when something else is missing too or when the map is empty. The notice goes when the next step opens.
 * Run: node tests/test-map-few-points-toast.js   (CORE_JS = another copy of core-efb.js)
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const src = fs.readFileSync(process.env.CORE_JS || path.join(__dirname, '..', 'public/assets/js/core-efb.js'), 'utf8');
const fn = (n) => { const i = src.search(new RegExp('^function ' + n + '\\(', 'm')); return i < 0 ? '' : src.slice(i, Math.min(...['\n}\n', ' }\n'].map((e) => src.indexOf(e, i)).filter((x, k) => x > 0 && (k === 0 || src.slice(i, x).indexOf('\n') < 0))) + 2); };
let pass = 0, fail = 0;
const t = (n, ok, d) => { ok ? pass++ : fail++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${n}${ok ? '' : ': ' + JSON.stringify(d)}`); };
const run = (items, short) => {
  const said = [], rows = [{ type: 'form' }, { id_: 'm', type: 'maps', mark: 2 }, { id_: 'a', type: 'text' }];
  const c = { said, document: { getElementById: () => ({}), createElement: () => ({ set textContent(v) { this.innerHTML = String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;'); } }) }, efb_var: { text: { fillrequiredfields: 'REQUIRED', enterTheValueThisField: 'required', pleaseEnterVaildValue: 'VALID' } },
    efb_step_errors_efb: () => items, efb_on_efb: () => false, efb_rows_efb: () => rows, alert_message_efb: (m) => said.push(m), smoothy_scroll_postion_efb: () => {}, efb_field_target_efb: () => null, efbMapsCheck: () => !short, EFBInline: {} };
  c.window = c; vm.createContext(c); vm.runInContext('function efb_file_failed_efb() { return false; } function efb_na_text_efb() { return "not available"; }\n' + fn('efb_esc_text_efb') + '\n' + fn('efb_invalid_step_efb') + "\nefb_invalid_step_efb(7,'m');", c); return said;
};
const few = { id: 'm', label: 'Map', message: 'Mark 2 places on "<b>x</b>". So far: 1.' }, txt = { id: 'a', label: 'A', message: 'required' };
let r = run([few], true); t('only the map is short: the notice says it, as text', r.length === 1 && r[0] === 'Mark 2 places on "&lt;b>x&lt;/b>". So far: 1.', r);
r = run([few, txt], true); t('another field is missing too: the general notice', r[0] === 'REQUIRED', r);
r = run([{ id: 'm', label: 'Map', message: 'required' }], false); t('a required map without a point: the general notice', r[0] === 'REQUIRED', r);
r = run([txt], true); t('another field: the general notice', r[0] === 'REQUIRED', r);
r = run([{ id: 'm', label: 'Map', message: 'not available' }], false); t('a map whose script is missing: the notice says so', r[0] === 'not available', r);
t('the next step takes an old notice away', /no_step = Number\(no_step\)\+1;\s*efb_clear_toasts_efb\(\);/.test(src));
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
