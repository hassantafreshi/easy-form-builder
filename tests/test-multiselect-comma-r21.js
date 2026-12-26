/**
 * QA r21 (decision 23): a list of several choices with a comma in a choice ("Bread, basics"), in Chromium with the plugin's
 * real scripts (bootstrap-select.min-efb.js, choices-efb.js, smart-tags-efb.js, fun_offline_Efb of new-efb.js).
 *  1 the answer names each choice whole: it was cut at every comma, so two choices of at most two counted as three and a
 *    visitor who had paid could not send, and the server dropped the choice of an unpaid list;
 *  2 a restored answer (back from the bank, the kept answers) shows every choice, with its price, and a dropdown is filled
 *    in again (its row names the choice, not the element: the restore stopped with an error);
 *  3 a list filled from the address can be changed without losing the choices it had;
 *  4 too few or too many paid choices are said before the pay button starts a payment; once it is paid, never again.
 *  5 a restored switch looks as it was left, and says so.
 *
 * Run: node tests/test-multiselect-comma-r21.js   (EFB_CHROMIUM picks a browser build)
 */
'use strict';
const fs = require('fs'), path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
let pass = 0, fail = 0;
const t = (l, ok, d) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + l + (ok || d === undefined ? '' : ' ' + JSON.stringify(d))); };
const js = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const launch = () => (process.env.EFB_CHROMIUM ? chromium.launch({ executablePath: process.env.EFB_CHROMIUM }) : chromium.launch().catch(() => chromium.launch({ executablePath: '/opt/pw-browsers/chromium' })));
const opt = (id, parent, value, price) => ({ id_: id, parent, type: 'option', value, price });
const FORM = [{ type: 'payment', steps: 1, getway: 'paypal' }, { id_: 'sel', type: 'paySelect', name: 'Meal' }, opt('s1', 'sel', 'Fish, grilled', '30'), opt('s2', 'sel', 'Water', '2'),
  { id_: 'mul', type: 'payMultiselect', name: 'Workshops', minSelect: 2, maxSelect: 2 }, opt('o1', 'mul', 'Bread, basics', '12'), opt('o2', 'mul', 'Cake & cream', '15'), opt('o3', 'mul', 'Tea', '7'),
  { id_: 'fre', type: 'multiselect', name: 'Days', maxSelect: 3, prefill_key: 'days' }, opt('f1', 'fre', 'Mon, early'), opt('f2', 'fre', 'Tue'), opt('f3', 'fre', 'Wed')];
const esc = (s) => s.replace(/&/g, '&amp;');
const list = (id, pay, no) => `<div class="efb efblist inplist ${pay ? 'payefb' : ''}" tabindex="0" id="${id}_options" data-id="menu-${id}" data-no="${no}" data-icon="1" data-parent="1" data-select="" data-vid="${id}" data-formid="9">Choose, please</div>
  <div class="efb efblist d-none" data-list="menu-${id}"><table class="menu-${id}"><tbody>${FORM.filter((o) => o.parent === id).map((o) => `<tr class="efb efblist" data-id="${id}" data-name="${esc(o.value)}" data-row="${o.id_}" data-formid="9" tabindex="-1"><th class="efb bi-square efb"></th><td>${esc(o.value)}</td>${pay ? `<td><span class="efb-crrncy">$${o.price}</span></td>` : ''}</tr>`).join('')}</tbody></table></div><small id="${id}_-message"></small>`;
const HTML = `<!doctype html><meta charset="utf-8"><style>.d-none{display:none}</style><div id="body_efb_9" data-formid="9"><fieldset data-step="1"><select id="sel_options" data-vid="sel"><option value="">-</option><option value="Fish, grilled" data-op="s1">Fish, grilled</option><option value="Water" data-op="s2">Water</option></select>${list('mul', 1, 2)}${list('fre', 0, 3)}<button type="button" id="paypalEfb" onclick="window.started=(window.started||0)+1">Pay</button></fieldset></div>`;

(async () => {
  const br = await launch(), pg = await br.newPage(), errs = [];
  pg.on('pageerror', (e) => errs.push(String(e).slice(0, 160)));
  await pg.route('**/*', (r) => r.fulfill({ contentType: 'text/html', body: HTML }));
  const offline = js('includes/admin/assets/js/new-efb.js').match(/\nasync function fun_offline_Efb\(\) {[\s\S]*?\n}\n/)[0];
  const load = async (kept, query) => {
    errs.length = 0; await pg.goto('http://site.example/' + (query || ''));
    await pg.evaluate(([F, kept]) => { localStorage.clear(); if (kept) localStorage.setItem('sendback', JSON.stringify(kept)); Object.assign(window, { valj_efb: F, valueJson_ws: [], efb_var: { text: { selectOption: 'Choose, please' }, language: 'en' }, ajax_object_efm: {}, sessionPub_emsFormBuilder: 's', sendBack_emsFormBuilder_pub: [], valj_efb_new: [{ id: 9, form_structer: F }],
      get_structure_by_form_id_efb: () => F, get_row_sendback_by_id_efb_v4: (id) => window.sendBack_emsFormBuilder_pub.findIndex((x) => x.id_ === id), fun_total_pay_efb() {}, isNumericEfb: () => false, sanitize_text_efb: (s) => s,
      efb_esc_efb: (v) => String(v == null ? '' : v).replace(/&(?!(?:#\d+|#x[\da-f]+|[a-z][\da-z]*);)/gi, '&amp;').replace(/[<>"'`]/g, (c) => '&#' + c.charCodeAt(0) + ';'), fun_sendBack_emsFormBuilder: (o) => { const i = window.sendBack_emsFormBuilder_pub.findIndex((x) => x.id_ === o.id_); if (i >= 0) window.sendBack_emsFormBuilder_pub.splice(i, 1); window.sendBack_emsFormBuilder_pub.push(o); } }); }, [FORM, kept || null]);
    for (const f of ['includes/admin/assets/js/bootstrap-select.min-efb.js', 'public/assets/js/choices-efb.js', 'public/assets/js/smart-tags-efb.js']) await pg.addScriptTag({ content: js(f) });
    await pg.addScriptTag({ content: offline });
  };
  const pick = async (id, rows) => { await pg.focus(`#${id}_options`); await pg.keyboard.press('Enter'); for (const r of rows) { await pg.focus(`tr[data-row="${r}"]`); await pg.keyboard.press('Enter'); } await pg.keyboard.press('Escape'); };
  const see = (id) => pg.evaluate((id) => { const b = document.getElementById(id + '_options'), r = window.sendBack_emsFormBuilder_pub.find((x) => x.id_ === id); return { text: b.textContent, value: r ? r.value : null, ids: r && r.ids, price: r && r.price, on: [...document.querySelectorAll(`[data-list="menu-${id}"] tr`)].filter((x) => /bi-check-square/.test(x.querySelector('th').className)).map((x) => x.dataset.row + (x.querySelector('.efb-crrncy') ? '$' : '')) }; }, id);
  const problem = (id) => pg.evaluate((id) => { const p = EfbChoices.problem(9, window.valj_efb.find((x) => x.id_ === id)); return p ? p.msg : null; }, id);

  await load(); await pick('mul', ['o1', 'o2']);
  let r = await see('mul');
  t('1 a paid list: each choice whole in the answer', r.value === 'Bread, basics@efb!Cake &amp; cream@efb!' && r.ids === 'o1,o2' && r.price === 27, r);
  t('1 two choices of at most two are not refused', await problem('mul') === null, await problem('mul'));
  await pick('fre', ['f1', 'f2', 'f3']); r = await see('fre');
  t('1 an unpaid list: the server finds each choice by its text', r.value === 'Mon, early@efb!Tue@efb!Wed@efb!' && r.text === 'Mon, early,Tue,Wed,', r);
  await pick('fre', ['f1']); r = await see('fre');
  t('1 un-picked, it leaves the box and the answer', r.value === 'Tue@efb!Wed@efb!' && r.text === 'Tue,Wed,', r);
  await pick('fre', ['f2', 'f3']); r = await see('fre');
  t('1 nothing chosen: the hint (it has a comma) is back, no answer', r.value === null && r.text === 'Choose, please', r);

  await load([{ id_: 'sel', id_ob: 's1', type: 'paySelect', value: 'Fish, grilled', price: '30', form_id: 9 }, { id_: 'mul', type: 'payMultiselect', value: 'Bread, basics@efb!Cake &amp; cream@efb!', ids: 'o1,o2', price: 27, form_id: 9 }]);
  await pg.evaluate(() => fun_offline_Efb().catch((e) => { setTimeout(() => { throw e; }); })); await pg.waitForTimeout(100);
  r = await see('mul');
  t('2 restored: the dropdown is filled in, no error', await pg.inputValue('#sel_options') === 'Fish, grilled' && !errs.length, errs);
  t('2 restored: every choice is marked, with its price', r.on.join() === 'o1$,o2$' && r.text === 'Bread, basics,Cake & cream,', r);
  await pick('mul', ['o2', 'o3']); r = await see('mul');
  t('2 ...and can be changed: the others stay, the price follows', r.value === 'Bread, basics@efb!Tea@efb!' && r.price === 19, r);

  await load(null, '?days=f1,f2'); await pg.evaluate(() => { window.EFBSmart.applyPrefill(9); }); r = await see('fre');
  t('3 filled from the address: both choices marked', r.on.join() === 'f1,f2' && r.value === 'Mon, early@efb!Tue', r);
  await pick('fre', ['f3']); r = await see('fre');
  t('3 ...a choice more keeps the two it had', r.value === 'Mon, early@efb!Tue@efb!Wed@efb!', r);

  await load(); await pick('mul', ['o3']); await pg.click('#paypalEfb');
  const at = () => pg.evaluate(() => [window.started || 0, document.getElementById('mul_-message').textContent, document.activeElement.id]);
  let a = await at();
  t('4 one choice of at least two: said at the field, no payment is started, the list has the focus', a[0] === 0 && /at least \S*2/.test(a[1]) && a[2] === 'mul_options', a);
  await pick('mul', ['o1']); await pg.click('#paypalEfb'); a = await at();
  t('4 two choices: the payment starts, the sentence is gone', a[0] === 1 && a[1] === '', a);
  await pick('mul', ['o1']);
  t('4 not paid yet: too few is refused', /at least \S*2/.test(await problem('mul') || ''), await problem('mul'));
  await pg.evaluate(() => window.sendBack_emsFormBuilder_pub.push({ id_: 'payment', type: 'paypal', form_id: 9 }));
  t('4 paid: not refused any more', await problem('mul') === null, await problem('mul'));
  const php = execFileSync('php', ['-r', "define('ABSPATH','/'); function __($s){return $s;} require 'includes/class-Emsfb-choices.php'; $f=array(array('type'=>'payment'),array('id_'=>'c','type'=>'payCheckbox','name'=>'Extras','minSelect'=>2),array('id_'=>'d','type'=>'checkbox','name'=>'Days','minSelect'=>2)); $c=array('id_'=>'c','id_ob'=>'c1'); $d=array('id_'=>'d','id_ob'=>'d1'); $p=array('id_'=>'payment','type'=>'paypal'); $r=function($i) use($f){$x=\\Emsfb\\Choices::count_check($f,$i); return $x?$x['field_id']:'-';}; echo $r(array($c)),$r(array($c,$p)),$r(array($c,$p,$d));"], { cwd: path.join(__dirname, '..') }).toString();
  t('4 the server: a paid choice box is not refused after the payment, an unpaid one still is', php === 'c-d', php);
  for (const [kept, on] of [['1', 'true'], ['0', 'false']]) {
    const said = []; const hear = (m) => { if (/EFB restore/.test(m.text())) said.push(m.text()); }; pg.on('console', hear);
    await load([{ id_: 'swt', id_ob: 'swt_', type: 'switch', value: kept, form_id: 9 }]);
    await pg.evaluate((o) => { document.body.insertAdjacentHTML('beforeend', `<button type="button" id="swt_" class="btn-toggle ${o === 'true' ? '' : 'active'}" aria-pressed="false"></button>`); return fun_offline_Efb(); }, on);
    r = await pg.evaluate(() => { const b = document.getElementById('swt_'); return [String(b.classList.contains('active')), b.getAttribute('aria-pressed')]; }); pg.off('console', hear);
    t(`5 a switch kept as ${kept} is shown that way, without a script error`, r[0] === on && r[1] === on && !said.length, { r, said });
  }

  await br.close(); console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
