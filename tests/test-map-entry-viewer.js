/**
 * An entry with maps on the entries screen: the field's name stands above each map (it was missing), the places are in the
 * entry's CSV, and what a visitor put into an address is text in both.
 * Run: node tests/test-map-entry-viewer.js
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const src = fs.readFileSync(path.join(__dirname, '../includes/admin/assets/js/response-viewer-efb.js'), 'utf8');
let pass = 0, fail = 0;
const t = (name, ok, info) => { ok ? pass++ : fail++; console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name}${ok ? '' : ' ' + JSON.stringify(info)}`); };
const show = (rows, script) => {
  const el = () => ({ style: {}, classList: { add() {}, remove() {}, contains: () => false }, setAttribute() {}, appendChild() {}, addEventListener() {}, dataset: {} });
  const ctx = { window: { addEventListener() {}, location: { href: '' }, matchMedia: () => ({ matches: false, addEventListener() {} }) }, document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], createElement: el, body: el(), head: el(), documentElement: el(), readyState: 'complete' },
    console, setTimeout: () => 0, clearTimeout() {}, setInterval: () => 0, navigator: { userAgent: '' }, localStorage: { getItem: () => null, setItem() {} }, sessionStorage: { getItem: () => null, setItem() {} },
    efb_var: { text: new Proxy({}, { get: (o, k) => (k === 'from' ? undefined : String(k)) }), wp_lan: 'en_US', language: 'en_US', images: {}, rtl: 0 }, lan_name_emsFormBuilder: 'en-US', Intl, jQuery: () => ({ on() {}, ready() {} }), stock_state_efb: false, efbOrderOf: (i) => Number(i.amount) || 0, text_nr_efb: (v) => v, replaceContentMessageEfb: (v) => v, marker_maps_efb: null, maps_os_pro_efb: (a, b, id) => `<div id="${id}-f">MAP</div>` };
  if (script) ctx.efbCreateMap = () => {};
  ctx.globalThis = ctx; vm.createContext(ctx); vm.runInContext(src, ctx);
  return vm.runInContext('fun_emsFormBuilder_show_messages(ROWS, "admin", "", "T1", "2026-12-24 03:12:48")', Object.assign(ctx, { ROWS: JSON.parse(JSON.stringify(rows)) }));
};
const rows = [{ id_: 'a', type: 'maps', name: 'From', amount: 1, value: [{ lat: 1.5, lng: 2, address: 'Street "1" <img src=x onerror=alert(1)>' }, { lat: 3, lng: 4, address: '' }] }, { id_: 'b', type: 'maps', name: 'To <b>', amount: 2, value: [{ lat: 5, lng: 6, address: 'Town' }] }];
for (const script of [true, false]) {
  const h = show(rows, script), names = [...h.matchAll(/efb-msg-field-label">([^<]*):<\/span>/g)].map((m) => m[1]).filter((x) => /From|To/.test(x)), csv = [...h.matchAll(/data-csv="([^"]*)"/g)].map((m) => m[1]);
  const at = script ? 'with the map script' : 'without it';
  t(`${at}: each map has its name`, JSON.stringify(names) === '["From","To &lt;b&gt;"]', names);
  t(`${at}: the places are in the CSV`, csv.length === 2 && /Street/.test(csv[0]) && / \(1\.5, 2\) \| 3, 4$/.test(csv[0]) && csv[1] === 'Town (5, 6)', csv);
  t(`${at}: no markup of a visitor`, !/<img|<b>/.test(h), h.slice(0, 900));
  t(`${at}: ${script ? 'both maps' : 'the addresses'} are shown`, script ? /id="a-f"/.test(h) && /id="b-f"/.test(h) : /Town<\/bdi>/.test(h), h.slice(0, 900));
}
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
