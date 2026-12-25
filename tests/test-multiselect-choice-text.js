/**
 * The multi-select list (bootstrap-select.min-efb.js): the box shows a picked choice as written, "<" and "&" included, as
 * text; the answer it sends is the same text as before; un-picking a choice takes it out of the box and of the answer.
 */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
let ok = 0, bad = 0;
const check = (n, c, more) => { c ? ok++ : bad++; console.log(`  [${c ? 'PASS' : 'FAIL'}] ${n}${c ? '' : ' :: ' + JSON.stringify(more)}`); };
const ser = (s) => s.replace(/&/g, '&amp;').replace(/\u00a0/g, '&nbsp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const dec = (s) => s.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;/g, '\u00a0').replace(/&amp;/g, '&');
/** An element whose innerHTML reads back as a browser writes it; tags counts markup that got in. */
const el = (o) => Object.assign({ id: '', className: '', tags: 0, h: '', classList: { contains: () => false, add() {}, remove() {} }, setAttribute() {}, querySelector: () => el({}), querySelectorAll: () => [], closest: () => null,
  get innerHTML() { return this.h; }, set innerHTML(v) { if (/<[a-z]/i.test(v)) { this.tags++; this.h = v; } else this.h = ser(dec(v)); }, set textContent(v) { this.h = ser(String(v)); }, get textContent() { return dec(this.h); } }, o);
function el2(o) { const e = el({}); const d = Object.getOwnPropertyDescriptors({ get innerHTML() { return this.h; }, set innerHTML(v) { if (/<[a-z]/i.test(v)) { this.tags++; this.h = v; } else this.h = ser(dec(v)); }, get textContent() { return dec(this.h); }, set textContent(v) { this.h = ser(String(v)); } }); return Object.assign(Object.defineProperties(e, d), o); }

function run(no, picks) {
  let click; const box = el2({ id: 'f1_options', dataset: { id: 'menu-f1', no: String(no), select: '', icon: '1', vid: 'f1', formid: '7' } });
  const ctx = { console, setTimeout: () => 0, efb_var: { text: { selectOption: 'Select an option' } }, ajax_object_efm: {}, valj_efb: [{ type: 'form' }, { id_: 'f1', name: 'F', type: 'multiselect', amount: 1 }], sendBack_emsFormBuilder_pub: [], sessionPub_emsFormBuilder: 's', localStorage: { setItem() {} },
    document: { addEventListener: (n, f) => { if (n === 'click') click = click || f; }, createElement: () => el2({}), getElementById: () => null, querySelector: (s) => { if (/^\[data-id="menu-f1"\]$/.test(s)) return box; const m = /data-row="([^"]*)"/.exec(s), p = m && picks.find((x) => x[0] === m[1]); return p ? el2({ dataset: { row: p[0], name: p[1] } }) : /data-row|data-list/.test(s) ? el2({}) : null; }, querySelectorAll: () => [] } };
  ctx.window = ctx; ctx.get_row_sendback_by_id_efb = (id) => ctx.sendBack_emsFormBuilder_pub.findIndex((r) => r.id_ === id);
  vm.createContext(ctx); vm.runInContext(fs.readFileSync(path.join(__dirname, '../includes/admin/assets/js/bootstrap-select.min-efb.js'), 'utf8'), ctx);
  picks.forEach(([row, name]) => { vm.runInContext('idOfMenu_efb = "menu-f1"', ctx); const tr = el2({ dataset: { row, name, formid: '7' }, classList: { contains: (c) => c === 'efblist', add() {}, remove() {} } }); click({ target: { dataset: {}, tagName: 'TD', parentNode: tr, classList: { contains: () => false } } }); });
  const r = ctx.sendBack_emsFormBuilder_pub[0];
  return { shown: box.textContent, tags: box.tags, select: box.dataset.select, value: r ? r.value : null };
}
const M = '<i x=1>5</i> kg';
let r = run(3, [['opt_1', M]]);
check('a choice with "<" is shown as written, as text', r.tags === 0 && r.shown === M + ',', r);
r = run(1, [['opt_1', M]]);
check('the same in a list of one choice', r.tags === 0 && r.shown === M, r);
r = run(3, [['opt_1', 'Red'], ['opt_2', 'Size "XL" it\'s']]);
check('ordinary choices: shown and sent as before', r.shown === 'Red,Size "XL" it\'s,' && r.value === 'Red@efb!Size "XL" it\'s@efb!' && r.select === 'opt_1 @efb!opt_2 @efb!', r);
r = run(3, [['opt_1', 'Salt & Oil'], ['opt_2', 'Red']]);
check('a choice with "&": the answer is the text it was before', r.value === 'Salt &amp; Oil@efb!Red@efb!', r);
r = run(3, [['opt_1', 'Salt & Oil'], ['opt_2', 'Red'], ['opt_1', 'Salt & Oil']]);
check('un-picked, it leaves the box and the answer', r.shown === 'Red,' && r.value === 'Red@efb!' && r.select === 'opt_2 @efb!', r);
r = run(3, [['opt_1', 'Red'], ['opt_1', 'Red']]);
check('nothing picked any more: the hint is back and no answer is sent', r.shown === 'Select an option' && r.value === null, r);
console.log(`\n${ok} passed, ${bad} failed`);
process.exit(bad ? 1 : 0);
