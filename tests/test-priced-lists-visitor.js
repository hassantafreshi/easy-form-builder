/**
 * Priced fields on the public page, in Chromium with the shipped core-efb.js:
 *  - a required priced multiple select counts its choices (it counted none: "Min selection 0", the form could never be sent);
 *  - a price box that is emptied, or refused by its limits, leaves the total;
 *  - "Nothing selected" of an optional (priced) select takes the choice and its price back.
 * Run: node tests/test-priced-lists-visitor.js   (CORE_JS = another copy of core-efb.js)
 */
'use strict';
const fs = require('fs'), path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d).slice(0, 500) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const PAGE = `<!doctype html><html><body><div id="body_efb_7" data-formid="7" data-currentstep="1"><fieldset data-step="step-1-efb">
 <div id="d"><div class="efb efblist" id="d_options" data-vid="d"></div><small id="d_-message"></small></div>
 <div id="g"><input type="number" class="efb emsFormBuilder_v payefb" data-vid="g" data-formid="7" id="g_" minlength="5" value=""><small id="g_-message"></small></div>
 <div id="s"><select class="efb form-select emsFormBuilder_v payefb" data-vid="s" data-formid="7" id="s_options"><option value="" selected id="efbNotingSelected">Nothing selected</option><option data-op="s1" value="Stalls">Stalls (€11.00)</option></select><small id="s_-message"></small></div>
 <div id="p"><select class="efb form-select emsFormBuilder_v" data-vid="p" data-formid="7" id="p_options"><option value="" selected id="efbNotingSelected">Nothing selected</option><option data-op="p1" value="One">One</option></select><small id="p_-message"></small></div>
</fieldset></div></body></html>`;
(async () => {
  const b = await launch(), page = await b.newPage(), errs = [];
  page.on('pageerror', (e) => errs.push(e.message));
  await page.route('**/*', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: PAGE }));
  await page.goto('http://site.test/form/');
  await page.addScriptTag({ content: `var efb_var = { text: { minSelect: 'Min selection', selectOption: 'Select', mcplen: 'At least NN', mxcplen: 'At most NN', mmplen: 'NN letters', enterTheValueThisField: 'This field is required' }, rtl: 0, id: 7 }, ajax_object_efm = { text: {}, form_setting: {}, ajax_value_forms: [] };` });
  await page.addScriptTag({ path: process.env.CORE_JS || path.join(ROOT, 'public/assets/js/core-efb.js') });
  await page.addScriptTag({ content: `
    const el = { el_border_color: 'border-d', step: 1, amount: 1, required: 0 };
    window.S = [{ type: 'payment', steps: 1, currency: 'EUR' }, { id_: '1', type: 'step', step: 1 }, { ...el, id_: 'd', name: 'Days', type: 'payMultiselect', required: 1, minSelect: '1' },
      { ...el, id_: 'g', name: 'Tip', type: 'prcfld' }, { ...el, id_: 's', name: 'Row', type: 'paySelect' }, { id_: 's1', id_op: 's1', parent: 's', type: 'option', value: 'Stalls', price: '11' }, { ...el, id_: 'p', name: 'Plain', type: 'select' }];
    valj_efb_new = [{ id: 7, form_structer: S }]; window.sendBack_emsFormBuilder_pub = []; form_ID_emsFormBuilder = 7;
    var valj_efb, total = null; valj_efb = S; price_efb = '';
    var fun_total_pay_efb = () => { total = sendBack_emsFormBuilder_pub.reduce((t, r) => t + (r.price === undefined ? 0 : Math.abs(parseFloat(r.price))), 0); };
    if (typeof sanitize_text_efb !== 'function') window.sanitize_text_efb = (s) => String(s);
    ['alert_message_efb', 'colorBorderChangerEfb', 'offset_view_efb', 'smoothy_scroll_postion_efb', 'noti_message_efb_v4', 'valid_email_emsFormBuilder', 'type_validate_efb', 'fun_text_forbiden_convert_efb', 'remove_ttmsg_efb'].forEach((f) => { if (typeof window[f] !== 'function') window[f] = (x) => x === undefined ? '' : x; });
    window.fun_el_select_in_efb = (t) => ['conturyList', 'stateProvince', 'cityList', 'select', 'multiselect', 'paySelect', 'payMultiselect'].indexOf(t) !== -1;
    window.selected_option_id_efb = (e) => e.options[e.selectedIndex].dataset.op || '';
  ` });
  /* the multiple select's own message after the form's check */
  const days = (value, min, type) => page.evaluate(async ([value, min, type]) => {
    S[2].minSelect = min; S[2].type = type;
    sendBack_emsFormBuilder_pub = value === null ? [] : [{ id_: 'd', type, value, form_id: 7, name: 'Days', amount: 1 }];
    const m = document.getElementById('d_-message'); m.textContent = '';
    const ok = await fun_validation_efb_v4(7);
    return { ok: ok !== false, m: m.textContent };
  }, [value, min, type]);
  for (const t of ['payMultiselect', 'multiselect']) {
    for (const [v, min, want] of [['Tue@efb!', '0', true], ['Tue@efb!', '1', true], ['Tue@efb!Wed@efb!', '1', true], ['Tue@efb!Wed@efb!', '2', true], ['Tue@efb!', '2', false], [null, '0', false], [null, '1', false]]) {
      const r = await days(v, min, t), n = v ? v.split('@efb!').length - 1 : 0;
      check(`${t}, required, minimum ${min}, ${n} chosen: ${want ? 'sent' : 'held back with a sentence'}`, r.ok === want && (want ? !/Min selection/.test(r.m) : n ? /Min selection 2/.test(r.m) : true), r);
    }
  }
  const set = (id, v) => page.evaluate(async ([id, v]) => { const e = document.getElementById(id); e.value = v; await handle_change_event_efb_v4(e, 7); return { total, rows: sendBack_emsFormBuilder_pub.map((r) => r.id_ + '=' + r.value) }; }, [id, v]);
  await page.evaluate(() => { sendBack_emsFormBuilder_pub = []; });
  let r = await set('s_options', 'Stalls'); check('a priced choice counts', r.total === 11 && r.rows.join() === 's=Stalls', r);
  r = await set('g_', '30'); check('a price typed counts', r.total === 41, r);
  r = await set('g_', ''); check('the price box emptied: its amount leaves the total', r.total === 11 && r.rows.join() === 's=Stalls', r);
  await set('g_', '30'); r = await set('g_', '2'); check('a price refused by its minimum leaves the total too', r.total === 11 && r.rows.join() === 's=Stalls', r);
  r = await set('s_options', ''); check('"Nothing selected" takes the choice and its price back', r.total === 0 && r.rows.length === 0, r);
  r = await set('p_options', 'One'); r = await set('p_options', ''); check('…also of an ordinary optional select', r.rows.length === 0, r);
  check('no page error', errs.length === 0, errs);
  await b.close(); console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
