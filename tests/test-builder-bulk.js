/**
 * F15 phase 2: the pure parts of includes/admin/assets/js/builder-bulk-efb.js in Node — removing, copying and moving
 * several fields (options, repeater groups, rows_from, the e-mail target and the payment type follow), required on /
 * off, the logic references a delete warns about, the "My fields" pack (no payment field, no secret-like key, only the
 * rules of the group, no step rule) and insert (new ids everywhere, rules remapped), and the version note (190
 * characters, joined with the restore / AutoPilot note).
 *
 *   node tests/test-builder-bulk.js
 */
'use strict';
const path = require('path');
const B = require(path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js', 'builder-bulk-efb.js'));

let pass = 0, fail = 0;
function t(label, actual, expected) {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + '  got ' + JSON.stringify(actual) + ' want ' + JSON.stringify(expected)); }
}
let seq = 0;
const nid = () => 'n' + String(++seq).padStart(6, '0');

function form() {
  return [
    { type: 'form', steps: 2, email_to: 'em0001', sendEmail: 1, logic_rules: [
      { id: 'r1', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'sel001', operator: 'equals', value: 'a' }] }, actions: [{ type: 'show', target: 'txt001' }] },
      { id: 'r2', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'sel001', operator: 'equals', value: 'b' }] }, actions: [{ type: 'jump_to_step', target: '2' }] },
      { id: 'r3', conditions: { type: 'group', operator: 'AND', items: [{ type: 'condition', field_id: 'num001', operator: 'equals', value: '1' }] }, actions: [{ type: 'show', target: 'em0001' }] },
    ] },
    { type: 'step', id_: '1', step: 1, name: 'One' },
    { type: 'text', id_: 'txt001', dataId: 'txt001-id', name: 'Name', required: 0, size: '100' },
    { type: 'email', id_: 'em0001', dataId: 'em0001-id', name: 'Mail', noti: 1, required: 1, smsnoti: 1, api_key: 'K' },
    { type: 'select', id_: 'sel001', dataId: 'sel001-id', name: 'Pick', required: 0 },
    { type: 'html', id_: 'htm001', dataId: 'htm001-id', name: 'Info' },
    { type: 'step', id_: '2', step: 2, name: 'Two' },
    { type: 'repeater', id_: 'rep001', dataId: 'rep001-id', name: 'Rows' },
    { type: 'text', id_: 'kid001', dataId: 'kid001-id', name: 'Kid', group: 'rep001' },
    { type: 'number', id_: 'num001', dataId: 'num001-id', name: 'Qty', rows_from: 'rep001' },
    { type: 'stripe', id_: 'str001', dataId: 'str001-id', name: 'Card' },
    { type: 'option', id_: 'opt001', dataId: 'opt001-id', parent: 'sel001', value: 'a', id_op: 'opt001' },
    { type: 'option', id_: 'opt002', dataId: 'opt002-id', parent: 'sel001', value: 'b', id_op: 'opt002' },
    { type: 'calc', id_: 'clc001', dataId: 'clc001-id', name: 'Sum', formula: '{num001}*2' },
  ];
}
B.renumber(form());
const names = (l) => l.filter((r, i) => i > 0 && !['option', 'r_matrix'].includes(r.type)).map((r) => r.type === 'step' ? '#' + r.step : r.name);

/* removeRows */
{
  const f = B.renumber(form());
  const r = B.removeRows(f, ['sel001', 'em0001-id']);
  t('remove: fields and their options go', [names(r.list), r.list.filter((x) => x.type === 'option').length], [['#1', 'Name', 'Info', '#2', 'Rows', 'Kid', 'Qty', 'Card', 'Sum'], 0]);
  t('remove: the e-mail target is cleared when no other notifying e-mail is left', [r.list[0].email_to, r.list[0].sendEmail], ['', 0]);
  t('remove: the input list is not changed', f.length, 14);
  const g = B.removeRows(f, ['rep001']);
  t('remove: a repeater takes its fields, rows_from is cleared', [names(g.list).includes('Kid'), g.list.find((x) => x.id_ === 'num001').rows_from, g.removed.sort()], [false, '', ['kid001', 'rep001']]);
  t('remove: amounts renumbered', g.list.filter((x, i) => i > 0 && x.type !== 'option').map((x) => x.amount), [1, 2, 3, 4, 5, 6, 7, 8, 9]);
  const p = B.removeRows(Object.assign(B.renumber(form()), {}), ['str001']);
  t('remove: unknown ids are ignored', B.removeRows(f, ['nope']).removed, []);
  t('remove: payment row 0 stays a form when it was one', p.list[0].type, 'form');
  const pf = B.renumber(form()); pf[0].type = 'payment';
  t('remove: the last gateway gone, a payment form becomes a form', B.removeRows(pf, ['str001']).list[0].type, 'form');
}

/* duplicateRows */
{
  seq = 0;
  const d = B.duplicateRows(B.renumber(form()), ['sel001', 'rep001'], nid, 'copy');
  t('duplicate: copies right after each original', names(d.list), ['#1', 'Name', 'Mail', 'Pick', 'Pick - copy', 'Info', '#2', 'Rows', 'Kid', 'Rows - copy', 'Kid', 'Qty', 'Card', 'Sum']);
  const pc = d.list.find((x) => x.name === 'Pick - copy');
  const opts = d.list.filter((x) => x.type === 'option' && x.parent === pc.id_);
  t('duplicate: options copied with new ids and the new parent', [opts.length, opts.every((o) => o.id_ !== 'opt001' && o.id_ !== 'opt002' && o.id_op === o.id_ && o.dataId === o.id_ + '-id')], [2, true]);
  const rc = d.list.find((x) => x.name === 'Rows - copy');
  t('duplicate: a group copy holds a copy of its field', d.list.filter((x) => x.group === rc.id_).length, 1);
  t('duplicate: returns the copies\' ids', d.ids, [pc.id_, rc.id_]);
  t('duplicate: ids unique', new Set(d.list.slice(1).map((x) => x.id_)).size, d.list.length - 1);
}

/* moveRows */
{
  const m = B.moveRows(B.renumber(form()), ['txt001', 'htm001'], 2);
  t('move: to the end of step 2', names(m), ['#1', 'Mail', 'Pick', '#2', 'Rows', 'Kid', 'Qty', 'Card', 'Sum', 'Name', 'Info']);
  t('move: step keys follow', [m.find((x) => x.id_ === 'txt001').step, m.find((x) => x.id_ === 'opt001').step], [2, 1]);
  const m1 = B.moveRows(B.renumber(form()), ['num001', 'rep001'], 1);
  t('move: to step 1 goes before the step-2 row, a group with its field', names(m1), ['#1', 'Name', 'Mail', 'Pick', 'Info', 'Rows', 'Kid', 'Qty', '#2', 'Card', 'Sum']);
}

/* setKey / canRequire */
{
  const s = B.setKey(B.renumber(form()), ['txt001', 'htm001', 'rep001', 'sel001-id'], 'required', 1, B.canRequire);
  t('required: html and repeater are left as they were', [s.changed, s.list.find((x) => x.id_ === 'htm001').required, s.list.find((x) => x.id_ === 'sel001').required], [2, undefined, 1]);
  t('width: every picked field', B.setKey(B.renumber(form()), ['txt001', 'htm001'], 'size', '50').changed, 2);
}

/* logicRefs */
{
  t('refs: rules and calculations that use the fields', B.logicRefs(B.renumber(form()), ['sel001', 'num001']), [{ kind: 'logic_rules', count: 3 }, { kind: 'calc', count: 1 }]);
  t('refs: a field nobody uses', B.logicRefs(B.renumber(form()), ['htm001']), []);
  t('refs: a group counts its fields', B.logicRefs(B.renumber(form()), ['rep001']).length, 0);
}

/* favPack */
{
  const f = B.renumber(form());
  const p = B.favPack(f, ['txt001', 'em0001', 'sel001', 'str001']);
  t('pack: the payment field is left out and reported', [p.rows.some((r) => r.type === 'stripe'), p.skipped], [false, ['str001']]);
  t('pack: fields and their options', p.rows.map((r) => r.id_), ['txt001', 'em0001', 'sel001', 'opt001', 'opt002']);
  const em = p.rows.find((r) => r.id_ === 'em0001');
  t('pack: secret-like keys, notification flags, amount and step are not kept', ['api_key', 'smsnoti', 'amount', 'step'].map((k) => k in em), [false, false, false, false]);
  t('pack: only rules inside the group, never a step rule', p.rules.map((r) => r.id), ['r1']);
  t('pack: the form is not changed', f.find((r) => r.id_ === 'em0001').api_key, 'K');
  const g = B.favPack(f, ['rep001']);
  t('pack: a group brings its fields', g.rows.map((r) => r.id_), ['rep001', 'kid001']);
}

/* favInsert */
{
  seq = 100;
  const f = B.renumber(form());
  const fav = B.favPack(f, ['txt001', 'sel001', 'rep001']);
  fav.rows.push({ type: 'stripe', id_: 'zzz999' });
  const before = f.length;
  const r = B.favInsert(f, fav, 1, nid);
  const ins = r.list.filter((x) => Object.values(r.map).includes(x.id_));
  t('insert: every row, new ids (payment rows never inserted)', [ins.length, Object.keys(r.map).length, r.list.length - before, 'zzz999' in r.map], [6, 6, 6, false]);
  t('insert: fields at the end of step 1, before the step-2 row', names(r.list).slice(0, 10), ['#1', 'Name', 'Mail', 'Pick', 'Info', 'Name', 'Pick', 'Rows', 'Kid', '#2']);
  const sel = r.list.find((x) => x.id_ === r.map.sel001), rep = r.list.find((x) => x.id_ === r.map.rep001);
  t('insert: options follow the new field', r.list.filter((x) => x.type === 'option' && x.parent === sel.id_).map((x) => [x.id_ === x.id_op, x.step]), [[true, 1], [true, 1]]);
  t('insert: the group field points at the new group', r.list.find((x) => x.id_ === r.map.kid001).group, rep.id_);
  const rule = r.list[0].logic_rules[r.list[0].logic_rules.length - 1];
  t('insert: the rule is remapped and has a new id', [rule.conditions.items[0].field_id, rule.actions[0].target, rule.id !== 'r1', r.rules], [r.map.sel001, r.map.txt001, true, 1]);
  t('insert: the old rules are untouched', r.list[0].logic_rules.length, 4);
  t('insert: returns the new field ids', r.ids, [r.map.txt001, r.map.sel001, r.map.rep001, r.map.kid001]);
  t('insert: dataId follows the id', ins.every((x) => x.dataId === x.id_ + '-id'), true);
  t('insert: a second insert gets other ids', Object.values(B.favInsert(r.list, fav, 2, nid).map).some((v) => Object.values(r.map).includes(v)), false);
  const calc = B.favInsert(f, { rows: [{ type: 'number', id_: 'a00001', name: 'A' }, { type: 'calc', id_: 'c00001', formula: '{a00001}+{zzzzzz}' }], rules: [] }, 2, nid);
  t('insert: a formula follows the new ids; unknown ids stay', calc.list.find((x) => x.type === 'calc' && x.id_ === calc.map.c00001).formula, '{' + calc.map.a00001 + '}+{zzzzzz}');
  t('insert: nothing to insert from a broken item', B.favInsert(f, { rows: 'x' }, 1, nid).ids, []);
  const sc = B.favInsert(f, { rows: [{ type: 'text', id_: 'b00001', webhook_url: 'https://x', token: 't' }] }, 1, nid);
  t('insert: secret-like keys are dropped again', ['webhook_url', 'token'].map((k) => k in sc.list.find((x) => x.id_ === sc.map.b00001)), [false, false]);
}

/* composeNote */
{
  t('note: trimmed, one line', B.composeNote('  hello\n  world ', ''), 'hello world');
  t('note: joined with the restore note', B.composeNote('mine', 'Restored version 3'), 'mine · Restored version 3');
  t('note: the restore note alone', B.composeNote('', 'Restored'), 'Restored');
  t('note: at most 190 characters (code points)', Array.from(B.composeNote('😀'.repeat(300), '')).length, B.NOTE_MAX);
  t('note: NOTE_MAX is the server limit', B.NOTE_MAX, 190);
}

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
