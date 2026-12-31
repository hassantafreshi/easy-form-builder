/**
 * Checklists: the quantity box of a choice. In a single-choice list (chlRadio) no box ever opened; in a multiple-choice
 * list (chlCheckBox) the box of a choice that was taken off stayed open with its old number, and a choice taken again
 * was sent without the number still shown. Now the box is open while its choice is on, empty and closed when it is off;
 * the number goes with the answer (never with the next choice), into the entry, the export and a saved draft.
 * Run: node tests/test-chl-quantity-boxes.js
 */
'use strict';
const fs = require('fs'), path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..'), read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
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
/* The real functions of core-efb.js, a top-level function = "function name(" ... "\n}". */
const src = read('public/assets/js/core-efb.js');
const fn = (name) => { const m = new RegExp('^(?:async )?function ' + name + '\\(|^' + name + ' ?= ?(?:async ?)?\\(', 'm').exec(src); if (!m) throw new Error('no ' + name); const j = src.indexOf('\n}', m.index); return src.slice(m.index, j + 2); };
(async () => {
  const b = await launch(), page = await b.newPage(), errs = [];
  page.on('pageerror', (e) => errs.push(e.message));
  const field = (t, id) => [0, 1, 2].map((i) => `<input class="efb emsFormBuilder_v" type="${t === 'chlRadio' ? 'radio' : 'checkbox'}" name="${id}" value="C${i}" id="${id}${i}" data-vid="${id}" data-formid="7" data-tag="${t}"><input type="text" class="efb checklist emsFormBuilder_v border-d" data-id="${id}${i}" data-type="${t}" data-formid="7" data-vid="${id}${i}" id="${id}${i}_chl" disabled>`).join('') + `<div id="${id}_-message"></div>`;
  await page.setContent(field('chlRadio', 'r') + field('chlCheckBox', 'c'));
  await page.addScriptTag({ content: `
    var S=[{type:'form',steps:1},{id_:'r',type:'chlRadio',name:'R',amount:1},{id_:'c',type:'chlCheckBox',name:'C',amount:2}].concat(...['r','c'].map((p)=>[0,1,2].map((i)=>({id_:p+i,type:'option',parent:p,value:'C'+i,name:'C'+i,amount:3}))));
    var valj_efb=S, valueJson_ws=S, sendBack_emsFormBuilder_pub=[], sessionPub_emsFormBuilder='s', price_efb='', efb_var={text:{}}, ajax_object_efm={text:{}};
    var sendback_state_handler_efb_v4=()=>{}, get_structure_by_form_id_efb=()=>S, hide_msg_efb=()=>{}, show_msg_efb=()=>{}, updateStepButtonState_efb=()=>{}, efb_reevaluate_logic_after_change_efb=()=>{}, efb_get_logic_runtime_efb=()=>null, fun_statement_logic_efb=()=>{},
      sanitize_text_efb=(s)=>String(s), fun_text_forbiden_convert_efb=(s)=>String(s), colorBorderChangerEfb=(c,n)=>c.replace(/\\bborder-[\\w-]+/, n), efb_mask_fd_efb=()=>null, efb_rules_owns_length_efb=()=>false, efb_rules_check_efb=()=>true, efb_rules_active_efb=()=>false, get_row_sendback_by_id_efb_v4=(id)=>sendBack_emsFormBuilder_pub.findIndex((x)=>x.id_===id), get_row_sendback_by_id_efb=(id)=>sendBack_emsFormBuilder_pub.findIndex((x)=>x.id_===id), efb_sendback_for_storage_efb=()=>'[]', efb_unsaved_dirty_efb=()=>{},
      slice_sback=(i)=>sendBack_emsFormBuilder_pub.splice(i,1), delete_by_id=(id)=>{}, efb_row_belongs_to_form_efb=()=>true, efb_payment_return_pending_efb=()=>false, remove_ttmsg_efb=()=>{}, form_ID_emsFormBuilder=()=>{}, efb_mask_display_efb=(e,v)=>v;
    ${/^const EFB_RESTORABLE_FIELD_TYPES.*$/m.exec(src)[0]}
    ${fn('fun_sendBack_emsFormBuilder')}\nvar normalize_sendback_row_form_id_efb=()=>{};\n${fn('handle_change_event_efb_v4')}\n${fn('efb_apply_saved_rows_efb')}\n${fn('efb_rows_efb')}\nvar efb_on_efb=(v)=>v==1, efb_look_up_how_efb=()=>null;
    document.addEventListener('change',(e)=>{handle_change_event_efb_v4(e.target,7).catch((x)=>{window.E=String(x);});});` });
  const st = (p) => page.evaluate((p) => ({ box: [0, 1, 2].map((i) => { const q = document.getElementById(p + i + '_chl'); return (q.disabled ? '-' : '+') + q.value; }).join(' '), rows: sendBack_emsFormBuilder_pub.filter((r) => r.id_ === p).map((r) => r.id_ob + (r.qty === undefined ? '' : ':' + r.qty)).join(' '), E: window.E }), p);
  const qty = async (id, v) => { if (await page.isEnabled(`#${id}_chl`)) { await page.fill(`#${id}_chl`, v); await page.press(`#${id}_chl`, 'Tab'); } await page.waitForTimeout(60); };
  const on = async (id) => { await page.click('#' + id); await page.waitForTimeout(60); };
  let r;
  const green = (id) => page.evaluate((i) => /border-success/.test(document.getElementById(i + '_chl').className), id);
  await on('r0'); r = await st('r'); check('one choice: choosing opens its box, the others stay closed', r.box === '+ - -', r);
  await qty('r0', '5'); r = await st('r'); check('one choice: the number goes with the answer', r.rows === 'r0:5' && r.box === '+5 - -', r); const was = await green('r0');
  await on('r1'); r = await st('r'); check('one choice: another choice closes and empties the first box, and does not take its number', r.box === '- + -' && r.rows === 'r1', r);
  await qty('r1', '12'); await qty('r1', ''); r = await st('r'); check('one choice: an emptied box is no number', r.rows === 'r1', r);
  check('an empty box is not marked valid (green): neither one closed again nor one emptied', was && !(await green('r0')) && !(await green('r1')), [was, await green('r0'), await green('r1')]);
  await on('c0'); await qty('c0', '3'); await on('c1'); r = await st('c'); check('several choices: each has its own box', r.box === '+3 + -' && r.rows === 'c0:3 c1', r);
  await on('c0'); r = await st('c'); check('several choices: a choice taken off closes and empties its box', r.box === '- + -' && r.rows === 'c1', r);
  await on('c0'); r = await st('c'); check('several choices: taken again, the box is open and empty (what is shown is what is sent)', r.box === '+ + -' && /c0(?!:)/.test(r.rows), r);
  await page.evaluate(() => { sendBack_emsFormBuilder_pub = []; document.querySelectorAll('input').forEach((i) => { if (/_chl$/.test(i.id)) { i.value = ''; i.disabled = true; } else i.checked = false; }); });
  const types = await page.evaluate(async () => { await efb_apply_saved_rows_efb(7, [{ id_: 'r', id_ob: 'r2', type: 'radio', value: 'C2', qty: '7', form_id: 7 }, { id_: 'c', id_ob: 'c1', type: 'checkbox', value: 'C1', qty: '4', form_id: 7 }]); return 1; });
  const rr = await st('r'), rc = await st('c'); check('a saved draft brings the choices back with their numbers', rr.box === '- - +7' && rr.rows === 'r2:7' && rc.box === '- +4 -' && rc.rows === 'c1:4', [rr, rc, types]);
  check('no page error', !errs.length && !rr.E, [errs, rr.E]);
  await b.close();
  const pub = read('includes/class-Emsfb-public.php'), ent = read('includes/admin/class-Emsfb-entries.php'), fb = read('includes/class-Emsfb-formbuilder.php');
  check('the server keeps the number of a single choice (its allow-list)', /'chlRadio' => \[[^\]]*'qty' => true/.test(pub));
  check('the entries list and the export write it for both lists', /strpos\(\(string\) \$type, 'chl'\) === 0 && isset\(\$r\['qty'\]\)/.test(ent));
  check('a box has a name for a screen reader', /_chl"  placeholder="%s" aria-label="%s"/.test(fb));
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
