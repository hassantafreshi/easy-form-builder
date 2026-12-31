/**
 * QA of every field type, "numbers": Min and Max of a number or price field are values.
 *
 *  - the form's page read them as text lengths: a Min of -10 or 0.5 was lost or cut, so a visitor saw the wrong sentence or
 *    only the server's refusal; now the markup carries the value and the page answers like the server (0 or empty Max: none);
 *  - in the panel a Max above 524288 (a length) was refused for a price, an emptied Max was kept as "" and then blocked
 *    every Min, "12,50" was stored as typed; a refused number brings back the one that was there.
 *
 * Run: node tests/test-number-limits.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { execFileSync } = require('child_process');
const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
const EFBInline = require(path.join(ROOT, 'public/assets/js/inline-efb.js'));
let pass = 0, fail = 0;
const t = (n, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); if (ok) pass++; else { fail++; console.log('FAIL', n, '\n  got ', JSON.stringify(got), '\n  want', JSON.stringify(want)); } };
const fn = (src, name) => { const a = src.indexOf('function ' + name + '('); if (a < 0) throw new Error(name); let d = 0, i = src.indexOf('{', src.indexOf(')', a)); for (; i < src.length; i++) { if (src[i] === '{') d++; if (src[i] === '}' && --d === 0) break; } return src.slice(a, i + 1); };

/* ---------- the server's markup */
const php = read('includes/class-Emsfb-formbuilder.php');
const m = php.match(/private static function number_limits_efb\(\$vj\) \{[\s\S]*?\n\t\}/);
t('the page builder has one reader of the limits', !!m, true);
const cases = [{ milen: '-10', mlen: '-0.5' }, { milen: '0.5', mlen: '9.5' }, { milen: '0', mlen: '0' }, { milen: 0, mlen: 100 }, { milen: '', mlen: '' }, {}, { milen: '600000', mlen: '20000000' }, { milen: '1" onfocus="x', mlen: '<b>' }, { milen: [1], mlen: null }];
const out = JSON.parse(execFileSync('php', ['-r', `class T { ${m[0]} static function go($r) { return self::number_limits_efb((object) $r); } } echo json_encode(array_map(array('T', 'go'), json_decode($argv[1], true)));`, JSON.stringify(cases)]).toString());
t('markup: values as written, nothing for an empty or broken limit', out.map((o) => (o.minlen + ' ' + o.maxlen).trim()), ['minlength="-10" maxlength="-0.5"', 'minlength="0.5" maxlength="9.5"', 'minlength="0"', 'minlength="0" maxlength="100"', '', '', 'minlength="600000" maxlength="20000000"', '', '']);

/* ---------- the page */
const page = vm.runInNewContext('(' + fn(read('public/assets/js/core-efb.js'), 'efb_num_limit_efb') + ')');
const el = (i, price) => { const a = {}; ['minlen', 'maxlen'].forEach((k) => { const x = out[i][k].match(/^(\w+)="(.*)"$/); if (x) a[x[1]] = x[2]; }); return { getAttribute: (k) => (k in a ? a[k] : null), classList: { contains: (c) => c === 'payefb' && !!price } }; };
[[0, -20, 'mcplen'], [0, -5.5, null], [0, -0.2, 'mxcplen'], [1, 0.4, 'mcplen'], [1, '0.6', null], [1, 9.6, 'mxcplen'], [2, -1, 'mcplen'], [2, 1e6, null], [4, -5, null], [4, 9e9, null], [6, 599999, 'mcplen'], [6, 700000, null]]
  .forEach(([i, n, w]) => { const r = page(el(i), n); t(`page: ${JSON.stringify(cases[i])} and ${n}`, r && r.key, w); });
const zero = JSON.parse(execFileSync('php', ['-r', `class T { ${m[0]} static function go($r) { return self::number_limits_efb((object) $r); } } echo json_encode(array_map(array('T', 'go'), json_decode($argv[1], true)));`, JSON.stringify([{ type: 'number', milen: '-10', mlen: '0' }, { type: 'number', milen: '1', mlen: '0' }, { type: 'number', mlen: '0' }, { type: 'prcfld', milen: '-10', mlen: '0' }])]).toString());
t('markup: Max 0 is one beside a Min below 0, of a number', zero.map((o) => o.maxlen), ['maxlength="0"', '', '', '']);
const z = { getAttribute: (k) => ({ minlength: '-10', maxlength: '0' })[k], classList: { contains: () => false } };
t('page: -10 to 0', [-11, -10, 0, 0.5, 7].map((n) => (page(z, n) || {}).key || null), ['mcplen', null, null, 'mxcplen', 'mxcplen']);
t('page: a price without a Min is not below 0', (page(el(4, true), -3) || {}).key, 'mcplen');
t('page: the sentence names the exact limit', page(el(1), 0.1).at, 0.5);

/* ---------- the panel */
let said = [];
const core = (() => { const window = { EFBInline }; vm.runInNewContext(read('public/assets/js/payment-core-efb.js'), { window }); return window.efbPayCoreEfb; })();
const env = { EFBInline, efbPayCoreEfb: core, valj_efb: [{ type: 'payment', currency: 'EUR' }], efb_box_fine_efb: () => {}, efb_box_back_efb: (e, old, label, how) => { e.value = old === undefined ? '' : old; said.push('asked ' + label + ' ' + how); }, efb_var: { text: { mnvvXXX_: 'bad %s', max: 'Max', min: 'Min', mmlen: '524288', mxlmn: 'min over max', numMaxZeroN: 'zero' } }, alert_message_efb: (a, b) => said.push(b), Number, String, isNaN };
env.window = env;
vm.createContext(env);
vm.runInContext(fn(read('includes/admin/assets/js/admin-efb.js'), 'efb_price_box_efb'), env);
const edit = vm.runInContext('(' + fn(read('includes/admin/assets/js/admin-efb.js'), 'efb_len_edit_efb') + ')', env);
const run = (row, key, typed) => { said = []; const e = { value: typed }; edit(e, row, key); return [row[key], e.value, said.join()]; };
t('price: a Max above 524288', run({ type: 'prcfld' }, 'mlen', '2000000'), ['2000000', '2000000', '']);
t('price: a Min above 524288', run({ type: 'prcfld' }, 'milen', '600000'), ['600000', '600000', '']);
t('price: 12,50', run({ type: 'prcfld' }, 'milen', '12,50'), ['12.50', '12.50', '']);
t('price: 1.250 can be two amounts: asked, both named', run({ type: 'prcfld', mlen: '9' }, 'mlen', '1.250'), ['9', '9', 'asked Max 1250.00 / 1.25']);
t('price: 1.250,50', run({ type: 'prcfld' }, 'mlen', '1.250,50'), ['1250.50', '1250.50', '']);
t('price: ۱٬۲۵۰٫۵', run({ type: 'prcfld' }, 'mlen', '۱٬۲۵۰٫۵'), ['1250.5', '1250.5', '']);
t('price: more decimals than the currency has: asked', run({ type: 'prcfld' }, 'milen', '9.999'), [undefined, '', 'asked Min 9999.00']);
t('price: emptied', run({ type: 'prcfld', milen: '5' }, 'milen', ''), [undefined, '', '']);
env.valj_efb[0].currency = 'JPY';
t('¥: 1.250 is 1250, 12,50 is no amount', [run({ type: 'prcfld' }, 'mlen', '1.250'), run({ type: 'prcfld' }, 'mlen', '12,50')], [['1250', '1250', ''], [undefined, '', 'asked Max 1250']]);
env.valj_efb[0].currency = 'KWD';
t('KWD: 1.250 has its three decimals', run({ type: 'prcfld' }, 'mlen', '1.250'), ['1.250', '1.250', '']);
env.valj_efb[0].currency = 'EUR';
t('number: ۹٫۵', run({ type: 'number' }, 'mlen', '۹٫۵'), ['9.5', '9.5', '']);
t('number: -10', run({ type: 'number' }, 'milen', '-10'), ['-10', '-10', '']);
let r = { type: 'number', mlen: '50' };
t('an emptied Max is gone', run(r, 'mlen', ''), [undefined, '', '']);
t('... and no longer blocks a Min', run(r, 'milen', '5'), ['5', '5', '']);
t('a form stored with an empty Max takes a Min', run({ type: 'number', mlen: '' }, 'milen', '5'), ['5', '5', '']);
t('a text with an empty Max takes a Min', run({ type: 'text', mlen: '' }, 'milen', '5'), ['5', '5', '']);
t('Max 0 of a number without a Min below 0 is none: the box is empty, and that is said', run({ type: 'number', milen: '5' }, 'mlen', '0'), [undefined, '', 'zero']);
t('-10 to 0: the Max stays', run({ type: 'number', milen: '-10' }, 'mlen', '0'), ['0', '0', '']);
r = { type: 'number', milen: '-10', mlen: '0' };
t('... the Min cannot be raised or emptied beside it without a word', [run(r, 'milen', '3'), run(r, 'milen', ''), run(r, 'milen', '-4')], [['-10', '-10', 'zero'], ['-10', '-10', 'zero'], ['-4', '-4', '']]);
t('a price of 0 at most is none', run({ type: 'prcfld' }, 'mlen', '0'), [undefined, '', '']);
t('a Max below the Min: said, the old one back', run({ type: 'number', milen: '5', mlen: '9' }, 'mlen', '3'), ['9', '9', 'min over max']);
t('letters: said, the old one back', run({ type: 'number', milen: '5' }, 'milen', '5abc'), ['5', '5', 'bad <b>Min</b>']);
t('a text length keeps its ceiling', run({ type: 'text', mlen: '9' }, 'mlen', '600000'), ['9', '9', '524288']);
t('a text length is a whole number', run({ type: 'text' }, 'milen', '2.5'), [undefined, '', 'bad <b>Min</b>']);
t('a slider may end at 0', run({ type: 'range', milen: '-10' }, 'mlen', '0'), ['0', '0', '']);
t('the places of a choice: 0 is sold out', run({ type: 'option' }, 'mlen', '0'), ['0', '0', '']);

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
