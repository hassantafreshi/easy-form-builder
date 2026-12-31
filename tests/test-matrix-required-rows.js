/**
 * A required Matrix (choice-17): a Matrix added in the builder asks for an answer in every row (key req_rows); one without
 * the key, from a form that exists, asks for one answered row as ever.
 *  1 the page: which row is missing is said at the field and gets the focus, the sentence goes on to the next row;
 *  2 the server (validate_required_fields_present_efb()) decides the same for every set of answers;
 *  3 the builder: a new Matrix has the key, an old one gets it from the owner's switch only, a copy keeps what it had.
 *
 * Run: node tests/test-matrix-required-rows.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const { spawnSync } = require('child_process');
const L = require('./a11y-page-lib.js');
const { openBuilder, blankForm } = require('./ap-builder-harness.js');
const { check, done } = L.reporter();
const PHP = `$s = file_get_contents($argv[1]); $a = strpos($s, 'private function validate_required_fields_present_efb'); $f = substr($s, $a + 8, strpos($s, "\\n\\t}\\n", $a) + 3 - $a - 8);
eval('class T { static function plan_locked_field_types_efb() { return array("table_matrix"); } static function upload_row_types_efb() { return array("file"); } public ' . $f . '}');
$o = array(); foreach (json_decode(stream_get_contents(STDIN), true) as $c) { $o[] = (new T)->validate_required_fields_present_efb($c[0], $c[1], $c[2] ?? true); } echo json_encode($o);`;
const server = (cases) => { const r = spawnSync('php', ['-d', 'display_errors=stderr', '-r', PHP, '--', path.join(L.ROOT, 'includes/class-Emsfb-public.php')], { input: JSON.stringify(cases), encoding: 'utf8' }); if (r.stderr || !r.stdout) throw new Error(r.stderr || 'php'); return JSON.parse(r.stdout); };
const mx = (o, names = ['Taste', 'Price', 'How was the service?']) => [Object.assign({ id_: 'mx', type: 'table_matrix', name: 'Quality', required: 1 }, o), ...names.map((v, i) => ({ id_: 'q' + (i + 1), type: 'r_matrix', parent: 'mx', value: v, id_op: 'q' + (i + 1), step: (o || {}).step }))];
const msg = (p) => p.evaluate(() => { const m = document.getElementById('mx_-message'); return m && getComputedStyle(m).display !== 'none' ? m.textContent.trim() : ''; });
const star = async (p, row, n) => { await p.click(`[data-id="${row}"][data-point="${n}"]`); await p.waitForTimeout(60); };
const on = (p) => p.evaluate(() => { const a = document.activeElement; return (a && a.dataset && a.dataset.id) || ''; });
const bad = (p) => p.evaluate(() => [...document.querySelectorAll('[role="radiogroup"][aria-invalid="true"]')].map((g) => g.id + ':' + ((g.getAttribute('aria-describedby') || '').indexOf('mx_-message') !== -1)).join());

(async () => {
  const b = await L.launch();
  const open = async (f, o = {}) => {
    const fields = f.some((r) => r.id_ === 'nm') ? f : f.concat({ id_: 'nm', type: 'text', name: 'Name' });
    const sent = [], x = await L.open(b, { 91: { row0: o.row0 || {}, fields, step_names: o.step_names } }, { scripts: ['includes/admin/assets/js/pro_els-efb.js'], dir: o.dir, text: o.text, before: '<script>pro_efb = true;</script>', submit: (d) => { sent.push(d); return { success: true, data: { success: true, m: 'ok', track: 'T1' } }; } });
    await x.page.waitForTimeout(500);
    return { p: x.page, ctx: x.ctx, sent, press: async (id = '#btn_send_efb', n = 900) => { await x.page.click(id); await x.page.waitForTimeout(n); return sent.length; } };
  };
  const end = async (name, x) => { check(`${name}: no script error`, !x.p.errors.length, x.p.errors); await x.ctx.close(); };

  /* 1 and 2: the same answers on the page and on the server */
  const cases = [], page = [];
  for (const [name, key] of [['no key', {}], ['switched back', { req_rows: 0 }], ['every row', { req_rows: 1 }], ['every row, stored as text', { req_rows: '1' }], ['not required', { req_rows: 1, required: 0 }]]) {
    for (const got of [[], ['q2'], ['q1', 'q2'], ['q3', 'q1', 'q2']]) {
      const f = [{ id_: 'nm', type: 'text', name: 'Name' }, ...mx(key)], x = await open(f);
      await x.p.fill('#nm_', 'Mary'); for (const q of got) await star(x.p, q, 4);
      page.push([name, got.join('+') || 'none', await x.press() === 1, await msg(x.p)]);
      cases.push([[{ type: 'form' }, ...f], got.map((q) => ({ id_: 'mx', id_ob: q, type: 'r_matrix', value: '4' })).concat({ id_: 'nm', type: 'text', value: 'Mary' })]);
      if (name === 'every row' && got.length === 1) check('the focus is on the first row without an answer, and it is the one marked', await on(x.p) === 'q1' && await bad(x.p) === 'q1:true', [await on(x.p), await bad(x.p)]);
      await x.ctx.close();
    }
  }
  server(cases).forEach((r, i) => check(`page and server agree: ${page[i][0]}, answered ${page[i][1]}`, r.valid === page[i][2], [r, page[i]]));
  const said = (name) => page.filter((r) => r[0] === name).map((r) => r[3]);
  check('without the key one answered row is enough', JSON.stringify(said('no key')) === '["This field is required.","","",""]' && JSON.stringify(said('switched back')) === JSON.stringify(said('no key')), said('no key'));
  check('with it the first missing row is named', JSON.stringify(said('every row')) === '["Taste: This field is required.","Taste: This field is required.","How was the service? This field is required.",""]', said('every row'));
  const F = (o) => [{ type: 'form' }, ...mx(o)], A = (id, q, v = '3', type = 'r_matrix') => ({ id_: id, id_ob: q, type, value: v });
  const s = server([[F({ req_rows: 1 }), [A('mx', 'q1'), A('mx', 'q3')]], [F({ req_rows: 1 }), [A('mx', 'q1'), A('mx', 'q2', ' '), A('mx', 'q3')]], [F({ req_rows: 1 }), [A('other', 'q1'), A('mx', 'q2'), A('mx', 'q3')]],
    [F({ req_rows: 1 }), [A('mx', ['q1']), A('mx', 'q2', ['3']), A('mx', 'q3', '3', 'text')]], [F({ req_rows: 1 }), [], false], [F({ req_rows: [1] }), [A('mx', 'q1')]], [[{ type: 'form' }, mx({ req_rows: 1 })[0]], []]]);
  check('the server names the Matrix and the row', !s[0].valid && s[0].missing_field === 'mx' && s[0].missing_name === 'Quality › Price' && s[0].missing_row === 'Price', s[0]);
  check('an empty answer, one for another field or of another shape is no answer', !s[1].valid && s[1].missing_row === 'Price' && s[2].missing_row === 'Taste' && s[3].missing_row === 'Taste', s);
  check('not shown on this plan: not asked for; an unreadable key: one row; no rows: as before', s[4].valid && s[5].valid && !s[6].valid && s[6].missing_row === undefined, s);

  const u = server([[F({ req_rows: 1 }), [A('mx', 'q1'), A('mx', 'q2', '3', 'R_MATRIX'), A('mx', 'q3')]], [F({}), [A('mx', 'q1', '3', 'R_Matrix')]], [F({}), [A('mx', 'nothere')]], [F({}), [A('mx', 'q1', '3', 'text')]], [F({}), [A('mx', 'q2')]]]);
  check('a row counts only as it is stored: its own type and a row of this Matrix', !u[0].valid && u[0].missing_row === 'Price' && u[0].missing_row_id === 'q2' && !u[1].valid && !u[2].valid && !u[3].valid && u[4].valid, u);
  const bare = [{ type: 'form' }, mx({ req_rows: 1 })[0]], g = server([[bare, [A('mx', 'q1'), A('mx', 'q2')]], [F({}), [A('mx', 'old')]], [bare, []], [F({}), [A('mx', 'q1', ' ')]], [bare, [A('other', 'q1')]]]);
  check('answers in rows the form no longer has: the server says so, with rows left or without', g[0].gone === true && !g[0].valid && g[1].gone === true && !g[1].valid && [2, 3, 4].every((i) => !g[i].valid && !g[i].gone), g);

  /* the sentence follows the visitor, by keyboard, with the owner's own words, in steps, right to left */
  let x = await open(mx({ req_rows: 1, customRequiredMsg: 'Please rate it' }));
  await x.press(); check('the owner\'s own sentence, with the row', await msg(x.p) === 'Taste: Please rate it', await msg(x.p));
  await x.p.keyboard.press('End'); await x.p.waitForTimeout(80);
  check('answered with the keyboard: the next row is named and marked', await msg(x.p) === 'Price: Please rate it' && await bad(x.p) === 'q2:true', [await msg(x.p), await bad(x.p)]);
  await star(x.p, 'q3', 1); check('a later row answered: still the same row', await msg(x.p) === 'Price: Please rate it');
  await star(x.p, 'q2', 2); check('the last one: the sentence goes away', await msg(x.p) === '' && await bad(x.p) === '', [await msg(x.p), await bad(x.p)]);
  check('and the form is sent with every row', await x.press() === 1 && ['q1', 'q2', 'q3'].every((q) => x.sent[0].includes(q)), x.sent[0]); await end('own words', x);
  x = await open(mx({}));
  await x.press(); await star(x.p, 'q2', 3); check('without the key: the sentence goes away with the first answer', await msg(x.p) === '' && await bad(x.p) === ''); await end('old', x);
  x = await open([...mx({ req_rows: 1, step: 1 }), { id_: 'nm', type: 'text', name: 'Name', step: 2 }], { row0: { steps: 2 }, step_names: ['One', 'Two'] });
  const step = () => x.p.evaluate(() => document.getElementById('body_efb_91').dataset.currentstep);
  await star(x.p, 'q1', 5); await x.press('#next_efb'); check('Next stays at a half answered Matrix', await step() === '1' && await msg(x.p) === 'Price: This field is required.', [await step(), await msg(x.p)]);
  await star(x.p, 'q2', 5); await star(x.p, 'q3', 5); await x.press('#next_efb'); check('and goes on when every row has its answer', await step() === '2', await step()); await end('steps', x);
  for (const err_summary of [0, 1]) { // the names are text everywhere: at the field, in the pop-up message, in the list
    x = await open(mx({ req_rows: 1 }, ['Food & <u class="zz">drink</u>', 'Price']), { row0: { err_summary } });
    const n0 = await x.p.evaluate(() => document.querySelectorAll('.zz').length); await x.press();
    const r = await x.p.evaluate(() => [document.querySelectorAll('.zz').length, document.getElementById('mx_-message').textContent, document.body.innerText.includes('Food & <u class="zz">drink</u>: This field')]);
    check(`a name with markup stays text (list of errors: ${err_summary})`, r[0] === n0 && r[1] === 'Food & <u class="zz">drink</u>: This field is required.' && r[2], [n0, r]); await end('markup', x);
  }
  x = await open(mx({ req_rows: 1 }, ['طعم', 'رفتار چطور بود؟']), { dir: 'rtl', row0: { err_summary: 1 }, text: { enterTheValueThisField: 'این فیلد ضروری است.' } });
  await x.press(); check('right to left, with the list of errors', await msg(x.p) === 'طعم: این فیلد ضروری است.' && await x.p.evaluate(() => /طعم/.test(document.querySelector('.efb-errsum').innerText)), await msg(x.p));
  await x.p.click('.efb-errsum a'); await x.p.waitForTimeout(200); check('its link goes to the row', await on(x.p) === 'q1', await on(x.p));
  await star(x.p, 'q1', 3); check('a question keeps its own sign', await msg(x.p) === 'رفتار چطور بود؟ این فیلد ضروری است.', await msg(x.p)); 
  const list = () => x.p.evaluate(() => { const e = document.querySelector('.efb-errsum:not(.d-none)'); return e ? [...e.querySelectorAll('a')].map((l) => l.textContent).join() : ''; });
  check('the list of errors goes on to it as well', await list() === 'Quality: رفتار چطور بود؟ این فیلد ضروری است.', await list());
  await star(x.p, 'q2', 3); await x.p.waitForTimeout(100); check('and goes away with the last answer', await list() === '' && await msg(x.p) === '', await list()); await end('rtl', x);
  /* a long Matrix on a phone: the row that is missing is in sight, not the first one */
  const many = Array.from({ length: 14 }, (_, i) => 'Question ' + (i + 1));
  x = await open([{ id_: 'nm', type: 'text', name: 'Name' }, ...mx({ req_rows: 1 }, many)]); await x.p.setViewportSize({ width: 375, height: 700 });
  for (let i = 1; i <= 14; i++) if (i !== 11) await star(x.p, 'q' + i, 3);
  await x.press('#btn_send_efb', 2500);
  const at = await x.p.evaluate(() => { const r = document.getElementById('q11').getBoundingClientRect(); return [r.top, r.bottom, innerHeight]; });
  check('a long Matrix on a phone: the missing row is on the screen', await on(x.p) === 'q11' && at[0] > 0 && at[1] < at[2], at); await end('long', x);

  /* the owner added a row while the page was open */
  x = await open(mx({}));
  const told = (d) => x.p.evaluate((d) => { let m = ''; const f = window.efb_server_field_efb, k = window.efb_back_keep_efb; window.kept = 0; window.efb_back_keep_efb = () => { window.kept++; }; window.efb_server_field_efb = (i, r) => { m = r.m; return true; }; response_fill_form_efb({ success: true, data: d }, 91); window.efb_server_field_efb = f; window.efb_back_keep_efb = k; return [m, window.kept]; }, d);
  const no = { success: false, m: '<b>New</b>: This field is required.', field_id: 'mx', row_id: 'q9', changed: 'This form was updated. <i>Reload</i>.' };
  check('a row that is not on the open page: the form has changed, the answers are kept for the reload', JSON.stringify(await told(no)) === JSON.stringify([no.m + '<br><bdi>This form was updated. &lt;i&gt;Reload&lt;/i&gt;.</bdi>', 1]), await told(no));
  check('the same for a field; one that is there needs no such word', (await told({ ...no, field_id: 'new', row_id: undefined }))[0].includes('updated') && (await told({ ...no, row_id: 'q2' }))[0] === no.m && (await told({ ...no, row_id: undefined }))[0] === no.m);
  check('all rows of the open page are gone from the form: the same word', JSON.stringify(await told({ ...no, row_id: undefined, gone: true })) === JSON.stringify([no.m + '<br><bdi>This form was updated. &lt;i&gt;Reload&lt;/i&gt;.</bdi>', 1])); await end('changed', x);
  await b.close();

  /* 3 */
  const old = mx({ id: '', classes: '', message: '', dataId: 'mx-id', elementId: 'table_matrix', step: 1, amount: 2, el_height: 'h-d-efb', label_text_size: 'fs-6' }).map((r) => Object.assign({ dataId: r.id_ + '-id', step: 1 }, r));
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, form: blankForm().concat(old) });
  const r = await h.page.evaluate(async () => {
    const wait = () => new Promise((ok) => setTimeout(ok, 400)), row = () => valj_efb.find((z) => z.id_ === 'mx'), out = { fresh: efbBuilderApi.newItems('table_matrix')[0].req_rows, opened: 'req_rows' in row() };
    const sw = document.createElement('button'); sw.id = 'matrixRowsEl'; sw.dataset.id = 'mx-id'; sw.className = 'active'; document.body.append(sw);
    change_el_edit_Efb(sw); await wait(); out.on = row().req_rows; sw.className = ''; change_el_edit_Efb(sw); await wait(); out.off = row().req_rows;
    const may = (o, rules) => { valj_efb[0].logic_rules = rules; return efb_may_be_required_efb(Object.assign({ id_: 'mx' }, o)); }, rule = (type, target) => [{ id: 'r1', actions: [{ type, target }] }];
    out.may = [may({ required: 1 }), may({ required: 0 }), may({ required: 0 }, rule('set_required', 'mx')), may({}, rule('set_required', 'nm')), may({}, rule('show_field', 'mx')), may({}, [null, {}])].join(); return out;
  });
  check('a new Matrix has the key, an opened old one not; the switch sets it and takes it back', r.fresh === 1 && r.opened === false && r.on === 1 && r.off === 0, r);
  check('the switch is there too when only a rule makes the Matrix required', r.may === 'true,false,true,false,false,false', r.may);
  await h.browser.close();
  const src = (f) => fs.readFileSync(path.join(L.ROOT, 'includes/admin/assets/js', f), 'utf8');
  check('the key is set in one place only, where a new Matrix gets its first rows', (src('admin-efb.js').match(/req_rows = 1;/g) || []).length === 1 && !/req_rows\s*=[^=]/.test(src('val-efb.js')));
  check('to a screen reader every row is required only when it is', /!empty\(\$vj->required\) && \(\$vj->req_rows \?\? 0\) == 1 \? ' aria-required/.test(fs.readFileSync(path.join(L.ROOT, 'includes/class-Emsfb-formbuilder.php'), 'utf8')));
  const tpl = JSON.parse(fs.readFileSync(path.join(L.ROOT, 'includes/data/field-templates-efb.json'), 'utf8')).templates.table_matrix.rows[0];
  check('the server\'s copy of the new field has it too', tpl.req_rows === 1, tpl);
  done();
})().catch((e) => { console.error(e); process.exit(1); });
