/**
 * P2 review of the builder (docs/feature-gaps/BUGS-FOUND.fa.md "P2 review builder"), the pure parts of
 * includes/admin/assets/js/builder-bulk-efb.js: B1 (a repeater field moved alone), B2 (a copied repeater's calc), B3 / B12
 * (My fields: the name / address group key), B4 (required on Jalali / Hijri dates), B5 (login / register fields),
 * B10 (a duplicated part is a plain field), B13 (calc references {field:id}, {group.child}, {id.part}), B14 (any id),
 * B15 (a "calculate" action's formula), B16 (gateway fields and ttlprc), B17 (options that shared an id_), and a
 * favourite saved by My fields 1.0.0 still inserts.
 *
 *   node tests/test-p2-review-builder-bulk.js       (EFB_BULK_JS=<file> runs it against another copy, e.g. the old one)
 */
'use strict';
const path = require('path');
const B = require(process.env.EFB_BULK_JS || path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'builder-bulk-efb.js'));

let pass = 0, fail = 0;
function t(label, actual, expected) {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + '  got ' + JSON.stringify(actual) + ' want ' + JSON.stringify(expected)); }
}
let seq = 0;
const nid = () => 'n' + String(++seq).padStart(6, '0');
const find = (l, id) => l.find((x) => x && x.id_ === id);

/* B1: a repeater field moved alone to another step leaves its group */
{
  const f = B.renumber([{ type: 'form', steps: 2 }, { type: 'step', id_: '1', step: 1 }, { type: 'repeater', id_: 'rpt0001', name: 'R' },
    { type: 'number', id_: 'num0001', group: 'rpt0001' }, { type: 'step', id_: '2', step: 2 }, { type: 'text', id_: 'txt0001' }]);
  const m = B.moveRows(f, ['num0001'], 2);
  t('B1: moved alone to step 2, the field leaves its repeater', [find(m, 'num0001').step, find(m, 'num0001').group], [2, '']);
  const m2 = B.moveRows(f, ['rpt0001'], 2);
  t('B1: the whole group keeps its field', [find(m2, 'num0001').group, find(m2, 'num0001').step], ['rpt0001', 2]);
}

/* B2: a duplicated repeater's calc reads the copy's own fields */
{
  seq = 0;
  const f = B.renumber([{ type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 }, { type: 'repeater', id_: 'rpt0001', name: 'R' },
    { type: 'number', id_: 'num0001', group: 'rpt0001' }, { type: 'calc', id_: 'calc0001', group: 'rpt0001', formula: '{num0001}*2+{out0001}' }, { type: 'number', id_: 'out0001' }]);
  const d = B.duplicateRows(f, ['rpt0001'], nid, 'copy');
  const rc = d.list.find((x) => x.name === 'R - copy');
  const kids = d.list.filter((x) => x.group === rc.id_);
  const num = kids.find((x) => x.type === 'number'), calc = kids.find((x) => x.type === 'calc');
  t('B2: the copied calc reads the copied number; an outside field stays', calc.formula, '{' + num.id_ + '}*2+{out0001}');
  t('B2: the original calc is unchanged', find(d.list, 'calc0001').formula, '{num0001}*2+{out0001}');
}

/* B4: Jalali and Hijri dates can be required */
{
  const f = B.renumber([{ type: 'form' }, { type: 'step', id_: '1', step: 1 }, { type: 'pdate', id_: 'pd00001' }, { type: 'ardate', id_: 'ad00001' }, { type: 'html', id_: 'ht00001' }]);
  const r = B.setKey(f, ['pd00001', 'ad00001', 'ht00001'], 'required', 1, B.canRequire);
  t('B4: pdate and ardate become required, html does not', [r.changed, find(r.list, 'pd00001').required, find(r.list, 'ad00001').required], [2, 1, 1]);
}

/* B5: the fixed login / register fields are never removed */
{
  const login = B.renumber([{ type: 'login' }, { type: 'step', id_: '1', step: 1 }, { type: 'email', id_: 'emaillogin' }, { type: 'password', id_: 'passwordlogin' }, { type: 'text', id_: 'extra001' }]);
  const r = B.removeRows(login, ['emaillogin', 'passwordlogin', 'extra001']);
  t('B5: login form: emaillogin and passwordlogin stay, the other field goes', [r.list.slice(1).map((x) => x.id_), r.removed], [['1', 'emaillogin', 'passwordlogin'], ['extra001']]);
  const reg = B.renumber([{ type: 'register' }, { type: 'step', id_: '1', step: 1 }, { type: 'text', id_: 'usernameRegisterEFB' }, { type: 'password', id_: 'passwordRegisterEFB' }, { type: 'email', id_: 'emailRegisterEFB' }]);
  t('B5: register form: all three stay', B.removeRows(reg, ['usernameRegisterEFB', 'passwordRegisterEFB', 'emailRegisterEFB']).list.length, 5);
  const form = B.renumber([{ type: 'form' }, { type: 'step', id_: '1', step: 1 }, { type: 'email', id_: 'emaillogin' }]);
  t('B5: in an ordinary form a field with that id can go', B.removeRows(form, ['emaillogin']).list.length, 2);
}

/* B10: a duplicated name / address part is a plain field */
{
  seq = 0;
  const f = B.renumber([{ type: 'form' }, { type: 'step', id_: '1', step: 1 },
    { type: 'text', id_: 'adr0001', cmp_grp: 'adr0001', cmp_kind: 'address', addr_part: 'street', addr_scheme: 'IR', addr_lookup: '1', addr_copy_from: 'zzz0001' }]);
  const c = B.duplicateRows(f, ['adr0001'], nid, '').list.find((x) => x.id_ !== 'adr0001' && x.type === 'text');
  t('B10: no group key is left on the copy', Object.keys(c).filter((k) => /^(cmp_|addr_|name_)/.test(k)), []);
}

/* My fields: a name / address group, calc references, any id, calculate formulas, payment fields, shared option ids */
function addrForm() {
  return B.renumber([
    { type: 'form', steps: 1, logic_rules: [] }, { type: 'step', id_: '1', step: 1 },
    { type: 'text', id_: 'addr00001', name: 'Street', cmp_grp: 'addr00001', cmp_kind: 'address', addr_part: 'street' },
    { type: 'text', id_: 'addr00002', name: 'City', cmp_grp: 'addr00001', cmp_kind: 'address', addr_part: 'city' },
    { type: 'text', id_: 'bill00001', name: 'Bill street', cmp_grp: 'bill00001', cmp_kind: 'address', addr_part: 'street', addr_copy_from: 'addr00001' },
  ]);
}
{
  seq = 0;
  const f = addrForm();
  const fav = B.favPack(f, ['addr00001', 'addr00002']);
  const r1 = B.favInsert(f, fav, 1, nid);
  const r2 = B.favInsert(r1.list, fav, 1, nid);
  const g1 = r1.ids.map((id) => find(r1.list, id).cmp_grp), g2 = r2.ids.map((id) => find(r2.list, id).cmp_grp);
  t('B3/B12: an inserted group is its own group (key = its first part), twice in one form', [g1[0] === r1.ids[0], g1[0] === g1[1], g2[0] === r2.ids[0], g2[0] === g2[1], new Set([g1[0], g2[0], 'addr00001']).size], [true, true, true, true, 3]);
  const both = B.favPack(f, ['addr00001', 'addr00002', 'bill00001']);
  const r3 = B.favInsert([{ type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 }], both, 1, nid);
  const bill = r3.list.find((x) => x.name === 'Bill street');
  t('B12: "Same as" follows the inserted group', bill.addr_copy_from, find(r3.list, r3.map.addr00001).cmp_grp);
  const lone = B.favPack(f, ['bill00001']);
  const r4 = B.favInsert([{ type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 }], lone, 1, nid);
  t('B12: "Same as" to a group that is not in the new form is dropped', 'addr_copy_from' in r4.list[2], false);
  const r5 = B.favInsert(f, lone, 1, nid);
  t('B12: "Same as" to a group that is in the form is kept', find(r5.list, r5.ids[0]).addr_copy_from, 'addr00001');
}
{
  seq = 0;
  const f = B.renumber([
    { type: 'form', steps: 1, logic_rules: [] }, { type: 'step', id_: '1', step: 1 },
    { type: 'repeater', id_: 'grp000001', name: 'Items' }, { type: 'number', id_: 'child0001', name: 'Price', group: 'grp000001' },
    { type: 'number', id_: 'qty0001', name: 'Qty' },
    { type: 'calc', id_: 'calc00001', name: 'Total', formula: 'sum({grp000001.child0001})+{field:qty0001}*2+{qty0001.value}+{other999}' },
    { type: 'html', id_: 'htm000001', name: 'Info', value: 'You ordered {field:qty0001}.' },
  ]);
  const fav = B.favPack(f, ['grp000001', 'qty0001', 'calc00001', 'htm000001']);
  const r = B.favInsert(f, fav, 1, nid);
  const m = r.map;
  t('B13: {group.child}, {field:id} and {id.part} follow the copies; an outside id stays', find(r.list, m.calc00001).formula,
    'sum({' + m.grp000001 + '.' + m.child0001 + '})+{field:' + m.qty0001 + '}*2+{' + m.qty0001 + '.value}+{other999}');
  t('B13: a smart tag in an html block follows the copy', find(r.list, m.htm000001).value, 'You ordered {field:' + m.qty0001 + '}.');
}
{
  seq = 0;
  // AutoPilot ids (efbBuilderApi accepts [A-Za-z0-9_-]+)
  const f = B.renumber([
    { type: 'form', steps: 1, logic_rules: [
      { id: 'r1', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'qty', operator: 'greater', value: '5' }] }, actions: [{ type: 'show', target: 'unit_price' }] },
      { id: 'r2', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'qty', operator: 'equals', value: '1' }] }, actions: [{ type: 'show', target: 'zip' }] },
      { id: 'r3', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'qty', operator: 'changed', value: '' }] }, actions: [{ type: 'calculate', target: 'total', value: '{qty}*{unit_price}' }] },
      { id: 'r4', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'qty', operator: 'changed', value: '' }] }, actions: [{ type: 'calculate', target: 'total', value: '{qty}*{zip}' }] },
    ] },
    { type: 'step', id_: '1', step: 1 },
    { type: 'number', id_: 'qty', name: 'Qty' }, { type: 'number', id_: 'unit_price', name: 'Unit price' },
    { type: 'calc', id_: 'total', name: 'Total', formula: '{qty}*{unit_price}' }, { type: 'text', id_: 'zip', name: 'Zip' },
  ]);
  const fav = B.favPack(f, ['qty', 'unit_price', 'total']);
  t('B14/B15: rules over short / underscored ids are kept; a rule or formula reading an outside field is not', fav.rules.map((x) => x.id), ['r1', 'r3']);
  const r = B.favInsert(f, fav, 1, nid);
  const m = r.map;
  const added = r.list[0].logic_rules.slice(-2);
  t('B14: the rule drives the copies', [added[0].conditions.items[0].field_id, added[0].actions[0].target], [m.qty, m.unit_price]);
  t('B15: the calculate formula follows the copies', [added[1].actions[0].target, added[1].actions[0].value], [m.total, '{' + m.qty + '}*{' + m.unit_price + '}']);
  t('B14: the formula of a short id follows the copies', find(r.list, m.total).formula, '{' + m.qty + '}*{' + m.unit_price + '}');
  t('B14: the operator and the condition value are not ids', [added[0].conditions.items[0].operator, added[0].conditions.items[0].value], ['greater', '5']);
}
{
  seq = 0;
  global.efb_var = { pay: { gateways: { mollie: {} }, field_types: ['mollie', 'xendit', 'payplug'] } };
  const f = B.renumber([
    { type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 },
    { type: 'text', id_: 'txt0001', name: 'Name' }, { type: 'mollie', id_: 'mol0001', pgw_map_email: 'txt0001' },
    { type: 'xendit', id_: 'xen0001' }, { type: 'ttlprc', id_: 'ttl0001' }, { type: 'kenpay', id_: 'ken0001', pgw_methods: 'card' },
  ]);
  const p = B.favPack(f, ['txt0001', 'mol0001', 'xen0001', 'ttl0001', 'ken0001']);
  t('B16: gateway fields (registry and catalogue), ttlprc and a row with gateway keys are not kept', [p.rows.map((x) => x.id_), p.skipped], [['txt0001'], ['mol0001', 'xen0001', 'ttl0001', 'ken0001']]);
  const old = { rows: [{ type: 'text', id_: 'txt0001', name: 'Name' }, { type: 'payplug', id_: 'pp00001' }, { type: 'ttlprc', id_: 'tt00001' }], rules: [] };
  const r = B.favInsert([{ type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 }], old, 1, nid);
  t('B16: a favourite of 1.0.0 that holds a gateway or ttlprc inserts without them', r.list.slice(2).map((x) => x.type), ['text']);
  delete global.efb_var;
}
{
  seq = 0;
  // the support template's select: two options with one id_ (admin-efb.js b2xssuo2w)
  const fav = { rows: [{ type: 'select', id_: 'sel000001', name: 'Topic', value: 'opB000001' },
    { type: 'option', id_: 'dupopt001', id_op: 'opA000001', parent: 'sel000001', value: 'A' },
    { type: 'option', id_: 'dupopt001', id_op: 'opB000001', parent: 'sel000001', value: 'B' }], rules: [] };
  const r = B.favInsert([{ type: 'form', steps: 1 }, { type: 'step', id_: '1', step: 1 }], fav, 1, nid);
  const ops = r.list.filter((x) => x.type === 'option');
  t('B17: each option gets its own id and id_op', [ops.length, new Set(ops.map((o) => o.id_op)).size, ops.every((o) => o.id_ === o.id_op)], [2, 2, true]);
  t('B17: the default choice still points at option B', find(r.list, r.ids[0]).value, ops[1].id_op);
}
{
  seq = 0;
  // A favourite as My fields 1.0.0 stored it (rows and rules of the old pack): it still inserts, with new ids everywhere.
  const v100 = { id: 'abc', label: 'Contact', rows: [
    { type: 'text', id_: 'k3j4h5g6f', dataId: 'k3j4h5g6f-id', name: 'Name', required: '1' },
    { type: 'select', id_: 'q1w2e3r4t', dataId: 'q1w2e3r4t-id', name: 'Topic' },
    { type: 'option', id_: 'z9x8c7v6b', dataId: 'z9x8c7v6b-id', parent: 'q1w2e3r4t', value: 'Sales', id_op: 'z9x8c7v6b' },
  ], rules: [{ id: 'rq1', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'q1w2e3r4t', operator: 'equals', value: 'z9x8c7v6b' }] }, actions: [{ type: 'show', target: 'k3j4h5g6f' }] }] };
  const r = B.favInsert([{ type: 'form', steps: 1, logic_rules: [] }, { type: 'step', id_: '1', step: 1 }], v100, 1, nid);
  const rule = r.list[0].logic_rules[0];
  t('1.0.0 favourite: fields, option and rule inserted with new ids', [r.ids.length, r.list.filter((x) => x.type === 'option')[0].parent === r.ids[1], rule.conditions.items[0].field_id === r.ids[1], rule.conditions.items[0].value === r.map.z9x8c7v6b, rule.actions[0].target === r.ids[0], rule.id !== 'rq1'], [2, true, true, true, true, true]);
}

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
