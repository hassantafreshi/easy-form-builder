/**
 * Country, province and city lists: a change that finds nothing picked (the province list is emptied while another
 * country's provinces load) is "no answer", never a script error; a picked option still gives its codes.
 * Run: node tests/test-address-list-nothing-picked.js   (CORE_JS = another copy of core-efb.js)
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
const src = process.env.CORE_JS ? fs.readFileSync(process.env.CORE_JS, 'utf8') : read('public/assets/js/core-efb.js');
const fn = (name) => { const m = new RegExp('^(?:async )?function ' + name + '\\(|^' + name + ' ?= ?(?:async ?)?\\(', 'm').exec(src); if (!m) throw new Error('no ' + name); const j = src.indexOf('\n}', m.index); return src.slice(m.index, j + 2); };
(async () => {
  const b = await launch(), page = await b.newPage(), errs = [];
  page.on('pageerror', (e) => errs.push(e.message));
  const list = (id, type, ops) => `<select class="efb emsFormBuilder_v" id="${id}_options" data-vid="${id}" data-formid="7" data-type="${type}">${ops}</select><div id="${id}_-message"></div>`;
  await page.setContent(list('c', 'conturyList', '<option selected disabled>-</option><option value="France" data-iso="fr">France</option>') + list('s', 'stateProvince', '<option value="Paris" data-iso="idf" data-isoc="fr">Paris</option>') + list('t', 'cityList', '<option value="Paris" data-statepov="idf" data-isoc="fr">Paris</option>'));
  await page.addScriptTag({ content: `
    var S=[{type:'form',steps:1},{id_:'c',type:'conturyList',name:'C',amount:1},{id_:'s',type:'stateProvince',name:'S',amount:2},{id_:'t',type:'cityList',name:'T',amount:3}], calls=[], iso_con, iso_state;
    var fun_check_link_state_efb=async(i)=>calls.push('state '+i), fun_check_link_city_efb=async(c,i)=>calls.push('city '+c+' '+i);
    var valj_efb=S, valueJson_ws=S, sendBack_emsFormBuilder_pub=[], sessionPub_emsFormBuilder='s', price_efb='', efb_var={text:{}}, ajax_object_efm={text:{}};
    var sendback_state_handler_efb_v4=()=>{}, get_structure_by_form_id_efb=()=>S, hide_msg_efb=()=>{}, show_msg_efb=()=>{}, updateStepButtonState_efb=()=>{}, efb_reevaluate_logic_after_change_efb=()=>{}, efb_get_logic_runtime_efb=()=>null, fun_statement_logic_efb=()=>{},
      sanitize_text_efb=(s)=>String(s), fun_text_forbiden_convert_efb=(s)=>String(s), colorBorderChangerEfb=(c)=>c, efb_mask_fd_efb=()=>null, efb_rules_owns_length_efb=()=>false, efb_rules_check_efb=()=>true, efb_rules_active_efb=()=>false, get_row_sendback_by_id_efb_v4=(id)=>sendBack_emsFormBuilder_pub.findIndex((x)=>x.id_===id), get_row_sendback_by_id_efb=(id)=>sendBack_emsFormBuilder_pub.findIndex((x)=>x.id_===id), efb_sendback_for_storage_efb=()=>'[]', efb_unsaved_dirty_efb=()=>{},
      slice_sback=(i)=>sendBack_emsFormBuilder_pub.splice(i,1), delete_by_id=(id)=>{}, efb_row_belongs_to_form_efb=()=>true, efb_payment_return_pending_efb=()=>false, remove_ttmsg_efb=()=>{}, form_ID_emsFormBuilder=()=>{}, efb_mask_display_efb=(e,v)=>v;
    ${(/^function efb_picked_efb.*$/m.exec(src) || [''])[0]}
    ${fn('fun_sendBack_emsFormBuilder')}\nvar normalize_sendback_row_form_id_efb=()=>{};\n${fn('handle_change_event_efb_v4')}
    document.addEventListener('change',(e)=>{handle_change_event_efb_v4(e.target,7).catch((x)=>{window.E=String(x);});});` });
  const st = (id) => page.evaluate((id) => { const r = { rows: sendBack_emsFormBuilder_pub.filter((x) => x.id_ === id).map((x) => x.value).join(), calls: calls.join('; '), E: window.E }; calls.length = 0; delete window.E; return r; }, id);
  const fire = async (id, k) => { await page.evaluate(([id, k]) => { const e = document.getElementById(id + '_options'); if (k < 0) e.innerHTML = ''; else e.selectedIndex = k; e.dispatchEvent(new Event('change', { bubbles: true })); }, [id, k]); await page.waitForTimeout(250); return st(id); };
  let r = await fire('c', 1); check('a picked country asks for its provinces and is the answer', r.calls === 'state fr' && r.rows === 'France' && !r.E, r);
  r = await fire('s', 0); check('a picked province asks for its cities', r.calls === 'city fr idf' && r.rows === 'Paris' && !r.E, r);
  r = await fire('t', 0); check('a picked city is the answer', r.rows === 'Paris' && !r.E, r);
  for (const id of ['s', 't', 'c']) { r = await fire(id, -1); check(`nothing picked in the ${{ s: 'province', t: 'city', c: 'country' }[id]} list: no script error, no city asked for`, !r.E && !/city/.test(r.calls), r); }
  check('no page error', errs.length === 0, errs);
  await b.close(); console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
