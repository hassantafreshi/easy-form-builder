/**
 * WORLD-10: the script of an add-on does not arrive (404, blocked). A required map or drawing board says "This part of the
 * form is not available right now.", not "This field is required."; words typed into the blanks are taken as the answer.
 * Run: node tests/test-addon-script-missing.js
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const js = fs.readFileSync(path.join(__dirname, '../public/assets/js/core-efb.js'), 'utf8');
const grab = (n) => (js.match(new RegExp('(?:async )?function ' + n + '\\([^)]*\\)\\s*\\{[\\s\\S]*?\\n\\}\\n')) || [''])[0];
let pass = 0, fail = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? pass++ : fail++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name}${ok ? '' : ': ' + JSON.stringify(got) + ', expected ' + JSON.stringify(want)}`); };
const run = async (row, { pad, maps, boxes = [], script = false, sent = [], win } = {}) => {
  const el = () => ({ textContent: '', className: '', dataset: {}, style: {}, classList: { contains: () => false, add() {}, remove() {} } });
  const msg = el(), body = { dataset: { currentstep: '1' }, querySelectorAll: () => boxes.map((value) => ({ value, dataset: { vid: 'f' } })) }, rows = [{ steps: 1 }, { type: 'step', id_: '1', step: 1 }, Object.assign({ id_: 'f', name: 'F', step: 1, amount: 2 }, row)], store = sent.slice();
  const B = script ? { EFBBlanks: { check: () => true } } : {}, ctx = { ...B, ...win, performance: { now: () => (win && win.now) || 60000 }, console, window: Object.assign(B, win), document: { getElementById: (i) => (i === 'body_efb_7' ? body : null), querySelector: () => null }, maps_efb: maps || {}, sendBack_emsFormBuilder_pub: store, files_emsFormBuilder: [], sessionPub_emsFormBuilder: 's', current_s_efb: 1, efb_bulk_efb: 0,
    efb_var: { text: { enterTheValueThisField: 'required' } }, ajax_object_efm: { text: { partNaVis: 'not available' } }, efb_steps_debug_efb() {}, efb_steps_dom_debug_efb() {}, efb_rpt_rows_for_checks_efb: (r) => r, get_structure_by_form_id_efb: () => rows, efb_rpt_hidden_efb: () => false, efb_file_failed_efb: () => false, efb_advdate_typed_invalid_efb: () => false, efb_rules_active_efb: () => false,
    get_row_sendback_by_id_efb_v4: (id) => store.findIndex((x) => x.id_ === id), efb_get_by_id_in_form_efb: (f, i) => (i === 'f_-message' ? msg : (i === 'f_' ? pad || null : null)), fun_el_select_in_efb: () => false, is_required_value_filled_efb: (r) => !!r.value, show_msg_efb() {}, hide_msg_efb() {}, type_validate_efb: () => false, colorBorderChangerEfb: (c) => c, fun_sendBack_emsFormBuilder: (r) => store.push(r), efb_invalid_step_efb() {} };
  vm.createContext(ctx);
  vm.runInContext(['efb_na_text_efb', 'efb_part_missing_efb', 'efb_blanks_take_efb', 'efb_matrix_missing_efb', 'fun_validation_efb_v4'].map(grab).join('\n'), ctx);
  const r = await ctx.fun_validation_efb_v4(7);
  return [r === false ? 'stopped' : 'sent', msg.textContent, (store.find((x) => x.type === 'blanks') || {}).value || ''];
};
(async () => {
  const map = { type: 'maps', required: 1, mark: 1 }, board = { type: 'esign', required: 1 }, blanks = { type: 'blanks', required: 1 };
  t('map without its script', await run(map), ['stopped', 'not available', '']);
  t('map drawn, no point yet', await run(map, { maps: { 1: { r: { id_: 'f' }, form_id: '7' } } }), ['stopped', 'required', '']);
  // The map is drawn about a second after the page is loaded.
  t('map still being drawn: Send in the first second', await run(map, { win: { efbCreateMap() {}, now: 900 } }), ['stopped', 'required', '']);
  t('its library is on the way', await run(map, { win: { efbCreateMap() {}, efbLeafletLoading: true } }), ['stopped', 'required', '']);
  t('its library did not arrive', await run(map, { win: { efbCreateMap() {}, efbLeafletLoading: false } }), ['stopped', 'not available', '']);
  t('drawing board not wired', await run(board, { pad: { dataset: { board: '1' } } }), ['stopped', 'not available', '']);
  t('drawing board wired, nothing drawn', await run(board, { pad: { dataset: { board: '1' }, _efbSignBound: true } }), ['stopped', 'required', '']);
  t('a plain signature', await run(board, { pad: { dataset: {} } }), ['stopped', 'required', '']);
  t('blanks filled, no script: the answer', await run(blanks, { boxes: ['Rome', 'May@efb!'] }), ['sent', '', 'Rome@efb!May']);
  t('required blanks half filled', await run(blanks, { boxes: ['Rome', ' '] }), ['stopped', 'required', '']);
  t('optional blanks half filled: kept', await run(Object.assign({}, blanks, { required: 0 }), { boxes: ['Rome', ''] }), ['sent', '', 'Rome@efb!']);
  t('optional blanks left empty: no answer', await run(Object.assign({}, blanks, { required: 0 }), { boxes: ['', ''] }), ['sent', '', '']);
  t('with the script the add-on decides', await run(Object.assign({}, blanks, { required: 0 }), { boxes: ['Rome'], script: true }), ['sent', '', '']);
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
