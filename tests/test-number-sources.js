#!/usr/bin/env node
/**
 * What a formula reads from each kind of field: the calculation field (EFBCalc / \Emsfb\Calc) and the rule "Calculate"
 * (efb_logic_runtime / Emsfb_Logic_Validator), page and server alike, from the row as the page sends it and from the row as
 * the server keeps it after its checks (a switch is "1" on the page and its word there). The builder offers no type that
 * cannot give a number.
 *
 * Run: node tests/test-number-sources.js   (needs php on PATH)
 */
'use strict';
const fs = require('fs'), path = require('path'), os = require('os');
const { spawnSync } = require('child_process');
const V = process.env.EFB_VENDORES_DIR || path.join(__dirname, '..', 'vendor');
const files = { calc: path.join(process.env.EFB_CALC_DIR || path.join(V, 'calc'), 'assets/js/calc-efb.js'), calcPhp: path.join(process.env.EFB_CALC_DIR || path.join(V, 'calc'), 'class-Emsfb-calc.php'), logic: path.join(V, 'logic/logic/assets/public/js/conditional-logic-efb.js'), logicPhp: path.join(V, 'logic/logic/class-Emsfb-logic-validator.php') };
if (Object.values(files).some((f) => !fs.existsSync(f))) { console.log('[SKIP] the add-ons are not here'); process.exit(0); }
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); if (ok) passed++; else { failed++; console.log('[FAIL] ' + name + '\n  got:  ' + JSON.stringify(got) + '\n  want: ' + JSON.stringify(want)); } };
const opts = (id, list) => list.map((o, i) => Object.assign({ id_: id + '_o' + (i + 1), parent: id, type: 'option', step: 1 }, o));
const num = [{ value: '2', calc: '3' }, { value: 'Two & a half', calc: '2.5' }];
/* name, field, row(s), what the calculation field reads, what the rule reads (null = no number: the result says so, on both sides) */
const T = [];
const add = (name, f, rows, calc, rule, more) => T.push({ name, f: Object.assign({ id_: 's', name: 'Source', step: 1 }, f), rows: [].concat(rows || []).map((r) => Object.assign({ id_: 's', id_ob: 's_', type: f.type }, r)), calc, rule, more: more || [] });
const sw = { type: 'switch', on: 'Ja', off: 'Nein' };
add('switch on, from the page', sw, { value: '1' }, 1, 1);
add('switch on, checked by the server', sw, { value: 'Ja' }, 1, 1);
add('switch off, from the page', sw, { value: '0' }, 0, 0);
add('switch off, checked by the server', sw, { value: 'Nein' }, 0, 0);
add('switch without words of its own, on', { type: 'switch' }, { value: 'On' }, 1, 1);
add('switch without words of its own, off', { type: 'switch' }, { value: 'Off' }, 0, 0);
add('switch with signs in its words', { type: 'switch', on: 'Food & drink', off: '<none>' }, { value: 'Food &amp; drink' }, 1, 1);
add('switch untouched', sw, null, 0, 0);
add('switch with a word nobody knows', sw, { value: 'zzz' }, null, null);
const yn = { type: 'yesNo', button_1_text: 'Bring it', button_2_text: 'No, thanks' };
add('yes', yn, { value: 'Bring it', id_ob: 's_1' }, 1, 1);
add('no', yn, { value: 'No, thanks', id_ob: 's_2' }, 0, 0);
add('yes / no unanswered', yn, null, 0, 0);
add('number', { type: 'number' }, { value: '2.5' }, 2.5, 2.5);
add('slider', { type: 'range' }, { value: '4' }, 4, 4);
add('stars', { type: 'rating' }, { value: '3' }, 3, 3);
add('five-point scale', { type: 'pointr5' }, { value: '4' }, 4, 4);
add('ten-point scale', { type: 'pointr10' }, { value: '9' }, 9, 9);
add('price', { type: 'prcfld' }, { value: '12.5' }, 12.5, 12.5);
add('hidden field', { type: 'hiddenField', value: '6' }, { value: '6' }, 6, 6);
add('text with a number', { type: 'text' }, { value: '7' }, 7, 7);
add('text without one', { type: 'text' }, { value: 'seven' }, null, null);
add('single choice: its calculation value, in a rule its text', { type: 'radio' }, { value: '2', id_ob: 's_o1' }, 3, 2, opts('s', num));
add('single choice without a number, in a rule', { type: 'radio' }, { value: 'Two & a half', id_ob: 's_o2' }, 2.5, null, opts('s', num));
add('drop-down', { type: 'select' }, { value: '2' }, 3, 2, opts('s', num));
add('priced choice', { type: 'payRadio' }, { value: '2', id_ob: 's_o1', price: '9' }, 3, 2, opts('s', num));
add('ticks', { type: 'checkbox' }, [{ value: '2', id_ob: 's_o1' }, { value: '4', id_ob: 's_o2' }], 8, 6, opts('s', [{ value: '2', calc: '3' }, { value: '4', calc: '5' }]));
add('multiple select', { type: 'multiselect' }, { value: '2@efb!4@efb!' }, 8, 6, opts('s', [{ value: '2', calc: '3' }, { value: '4', calc: '5' }]));
const forms = T.map((c) => [{ type: 'form', logic: '1', logic_rules: [{ id: 'r', enabled: true, priority: 1, conditions: { type: 'group', operator: 'OR', items: [{ type: 'condition', source: 'field', field_id: 'go', compare: 'is', value: 'go' }] }, actions: [{ type: 'calculate', target: 'out', value: '{s}*10+1' }] }] },
  { id_: '1', type: 'step', step: 1 }, c.f, ...c.more, { id_: 'go', type: 'text', step: 1 }, { id_: 'out', type: 'prcfld', step: 1 }, { id_: 'cal', type: 'calc', name: 'C', step: 1, formula: '{s}*10+1', num_decimals: '2' }]);
const rows = T.map((c) => c.rows.concat({ id_: 'go', id_ob: 'go_', type: 'text', value: 'go' }));
const want = (n) => (n === null ? null : n * 10 + 1);

global.window = global; global.efb_var = { text: {} };
const C = require(files.calc);
global.document = undefined;
const L = require(files.logic);
const read = (form, r) => {
  const cal = C.evaluateForm(form, r, {}).cal;
  const res = L.evaluateDefinition(form, r), out = (res.values_map || res.values || {}).out;
  return [cal.ok ? Number(cal.value) : null, out === undefined || out === '' ? null : Number(out)];
};
const php = path.join(os.tmpdir(), 'efb-number-sources-' + process.pid + '.php');
fs.writeFileSync(php, `<?php
namespace { define('ABSPATH', __DIR__ . '/'); function get_locale() { return 'en_US'; } function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); } function __($s, $d = '') { return $s; } function apply_filters($h, $v) { return $v; } function add_filter() { return true; } function add_action() { return true; } function sanitize_text_field($v) { return trim((string) $v); } function wp_strip_all_tags($v) { return strip_tags((string) $v); } }
namespace {
require ${JSON.stringify(files.calcPhp)}; require ${JSON.stringify(files.logicPhp)};
$in = json_decode(stream_get_contents(STDIN), true); $o = array(); $v = null;
foreach (get_declared_classes() as $c) if (method_exists($c, 'build_values_map') && method_exists($c, 'evaluate')) $v = new $c();
foreach ($in['forms'] as $i => $f) { $c = \\Emsfb\\Calc::evaluate_form($f, $in['rows'][$i])['cal']; $r = $v->evaluate($f, $in['rows'][$i]); $x = $r['values_map']['out'] ?? ''; $o[] = array($c['ok'] ? (float) $c['value'] : null, $x === '' ? null : (float) $x); }
echo json_encode($o);
}`);
const run = spawnSync('php', [php], { input: JSON.stringify({ forms, rows }), encoding: 'utf8' });
fs.unlinkSync(php);
let server = []; try { server = JSON.parse(run.stdout); } catch (e) { console.log(run.stdout.slice(0, 800), run.stderr.slice(0, 800)); }
T.forEach((c, i) => {
  t(c.name + ': page', read(forms[i], rows[i]), [want(c.calc), want(c.rule)]);
  t(c.name + ': server', server[i], [want(c.calc), want(c.rule)]);
});
/* what the builder offers */
const none = ['email', 'url', 'date', 'advdate', 'pdate', 'ardate', 'color', 'conturyList', 'stateProvince', 'cityList', 'ranking', 'table_matrix', 'trmCheckbox', 'esign', 'booking', 'ttlprc', 'stripe', 'maps', 'repeater', 'section'];
t('no type without a number is a source', none.filter((x) => (C.NUMBER_SOURCES || none).concat(C.CHOICE_TYPES).includes(x)), []);
global.valj_efb = [{ type: 'form' }, ...none.concat(['number', 'switch', 'yesNo', 'radio', 'text']).map((x) => ({ id_: 'f_' + x, name: x, type: x, step: 1 })), { id_: 'k', type: 'calc', name: 'K', formula: '{f_email}', step: 1 }];
global.EFBCalc = C; global.efb_var = { text: {}, calc: {} };
const B = require(files.calc.replace('calc-efb.js', 'calc-builder-efb.js'));
const box = /<select id="calcInsertEl"[\s\S]*?<\/select>/.exec(B.efbCalcPanelEls(valj_efb.length - 1, 0));
t('"Insert field" of a calculation', box && Array.from(box[0].matchAll(/<option value="([^"]+)"/g)).map((m) => m[1]), ['f_number', 'f_switch', 'f_yesNo', 'f_radio', 'f_text']);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
