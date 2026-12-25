/**
 * A drag-and-drop upload finds its field by id, not by the place the field had when the page was drawn: choosing a
 * country brings its states into the form's rows, every row after them moves, and the file card then read another row
 * ("Cannot read properties of undefined (reading 'toLowerCase')"): the file went, its card never showed. The same with
 * the remove button, and on a page with two forms, where the check of the file type read the other form's rows.
 * Run: node tests/test-dropfile-rows-move.js
 */
'use strict';
const fs = require('fs'), path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..'), A = 'includes/admin/assets/js/', read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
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
const cut = (src, start, end) => { const i = src.indexOf(start), j = src.indexOf(end, i); if (i < 0 || j < 0) throw new Error('not found: ' + start); return src.slice(i, j); };
const pro = read(A + 'pro_els-efb.js'), neu = read(A + 'new-efb.js');
const code = [cut(neu, 'function efb_esc_efb', 'const sanitize_text_efb'), cut(neu, 'function validExtensions_efb_fun', 'let steps_len_efb'),
  cut(pro, 'function ui_dadfile_efb', 'function viewfileReplyEfb'), cut(pro, 'function removeFileEfb', 'function gm_authFailure'), 'var set_dadfile_fun_efb, create_dadfile_efb;', cut(pro, 'set_dadfile_fun_efb =', 'reply_attach_efb =')].join('\n');
const png = { name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64') };
(async () => {
  const b = await launch();
  for (const [kind, file, up] of [['image', { file: 'image', value: 'image' }, png], ['document', { file: 'document', value: 'document' }, { name: 'notes.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') }],
    ['own types', { file: 'customize', value: 'customize', file_ctype: 'csv,dat' }, { name: 'list.csv', mimeType: 'text/csv', buffer: Buffer.from('a') }]]) {
    const page = await b.newPage(), errs = []; page.on('pageerror', (e) => errs.push(e.message));
    await page.setContent('<div id="f_box"></div><div id="f_-message"></div>');
    await page.addScriptTag({ content: `
      var efb_var={text:{dragAndDropA:'Drag',or:'or',browseFile:'Browse',removeTheFile:'Remove the file',close:'Close',pleaseUploadA:'Please upload NN',image:'image',document:'document',releaseToUpload:'Release'}};
      var S=[{type:'form'},{id_:'step',type:'step'},{id_:'c',type:'conturyList'},Object.assign({id_:'f',type:'dadfile',icon:'bi-file',icon_color:'text-dark',button_color:'btn-dark',required:0},${JSON.stringify(file)}),{id_:'last',type:'text'}];
      var valj_efb=[{type:'form'}], fileEfb='', files_emsFormBuilder=[], sendBack_emsFormBuilder_pub=[], sessionPub_emsFormBuilder='s';
      function get_structure_by_form_id_efb(){return S} function get_row_sendback_by_id_efb(){return -1} function fun_addProgessiveEl_efb(){} function fun_removeProgessiveEl_efb(){}
      function alert_message_efb(){} function valid_file_emsFormBuilder(){} ${code}
      document.getElementById('f_box').innerHTML = ui_dadfile_efb(3,true,7); set_dadfile_fun_efb('f',3,7);
      function states(n){ S.splice(3,0,...Array.from({length:n},(x,i)=>({id_:'o'+i,type:'option',parent:'c',value:'State '+i}))); }` });
    await page.waitForTimeout(200);
    await page.evaluate(() => states(6));
    await page.setInputFiles('#f_', up).catch((e) => errs.push(e.message)); await page.waitForTimeout(250);
    const card = await page.evaluate(() => ({ btn: !!document.querySelector('#f_box #rmvFileEfb'), title: (document.querySelector('#f_box #rmvFileEfb') || {}).title, img: !!document.querySelector('#f_box img'), msg: document.getElementById('f_-message').textContent }));
    check(`${kind}: the card of the chosen file shows after the rows moved (6 states came before it)`, card.btn && (kind !== 'image' || card.img) && !card.msg && !errs.length, { card, errs });
    check(`${kind}: its remove button says what it does`, card.title === 'Remove the file', card.title);
    await page.evaluate(() => states(3));
    await page.evaluate(() => { const x = document.getElementById('rmvFileEfb'); if (x) x.click(); }); await page.waitForTimeout(700);
    const again = await page.evaluate(() => ({ input: !!document.getElementById('f_'), btn: !!document.getElementById('rmvFileEfb') }));
    check(`${kind}: remove gives the empty drop area back, also after another country`, again.input && !again.btn && !errs.length, { again, errs });
    await page.setInputFiles('#f_', up).catch((e) => errs.push(e.message)); await page.waitForTimeout(250);
    check(`${kind}: a second file shows its card again`, await page.evaluate(() => !!document.getElementById('rmvFileEfb')) && !errs.length, errs);
    await page.close();
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
