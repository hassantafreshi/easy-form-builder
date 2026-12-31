/**
 * A drag-and-drop upload finds its field by id, not by the place the field had when the page was drawn: choosing a
 * country brings its states into the form's rows, every row after them moves, and the file card then read another row
 * ("Cannot read properties of undefined (reading 'toLowerCase')"): the file went, its card never showed. The same with
 * the remove button, and on a page with two forms, where the check of the file type read the other form's rows.
 * Its browse button is a control of its own: reached with Tab, Enter and Space open the file list (once), and the focus
 * goes on to the remove button of the card and back.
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
const code = [cut(neu, 'function efb_esc_efb', 'const sanitize_text_efb'), cut(neu, 'const efb_file_presets_efb', 'let steps_len_efb'),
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
      document.getElementById('f_box').innerHTML = ui_dadfile_efb(3,true,7); set_dadfile_fun_efb('f',3,7); if (S[3].file === 'image') document.getElementById('f_').setAttribute('accept', '.png,.webp'); // the server's own list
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
    check(`${kind}: the new input has the list of the first one`, await page.evaluate(() => document.getElementById('f_').getAttribute('accept')) === (kind === 'image' ? '.png,.webp' : await page.evaluate(() => efb_file_accept_efb(S.find((r) => r.id_ === 'f')))));
    await page.setInputFiles('#f_', up).catch((e) => errs.push(e.message)); await page.waitForTimeout(250);
    check(`${kind}: a second file shows its card again`, await page.evaluate(() => !!document.getElementById('rmvFileEfb')) && !errs.length, errs);
    await page.close();
  }
  { // every preset, after a file was taken away: the extensions the server takes for it are taken again (report 31 Dec: "All formats" refused every picture)
    const page = await b.newPage(); await page.setContent('<div id="f_box"></div>');
    await page.addScriptTag({ content: `var efb_var={text:{}}, S=[], valj_efb=[]; function get_structure_by_form_id_efb(){return S} ${code}` });
    const guard = read('includes/class-Emsfb-upload-guard.php').split('function preset_extensions')[1];
    for (const [p, takes, not] of [['allformat', 'png jpg heic webp mp3 mov pptx pdf csv zip 7z', 'php svg html exe'], ['image', 'png webp heif', 'pdf'], ['media', 'mp3 m4a webm mov', 'png'], ['document', 'pptx pdf dot odt', 'png php'], ['zip', 'zip rar tz2', 'pdf jar'], ['customize', 'csv dat', 'png']]) {
      const got = await page.evaluate(([p, l]) => { S = [{ id_: 'f', file: p, value: p, file_ctype: '.CSV, dat', icon: '' }]; const d = document.createElement('div'); d.innerHTML = ui_dadfile_efb(0, true, 7); const a = d.querySelector('input').getAttribute('accept');
        return l.split(' ').filter((x) => validExtensions_efb_fun(p, 'some/type', S[0], 'A file.' + x.toUpperCase(), a) && validExtensions_efb_fun(p, '', S[0], 'a.' + x, '')).join(' '); }, [p, takes + ' ' + not]);
      check(`preset ${p}: a file chosen again is taken, another type is not`, got === takes, got);
      if (p !== 'customize' && p !== 'allformat') { const php = new RegExp("'" + p + "'\\s*=> array\\(([^)]*)\\)").exec(guard)[1].match(/'([a-z0-9]+)'/g).map((x) => x.slice(1, -1)).sort().join(); check(`preset ${p}: the page's list is the server's`, php === await page.evaluate((p) => efb_file_presets_efb[p].split(' ').sort().join(), p), php); }
    }
    await page.close();
  }
  for (const off of [0, 1]) {
    const page = await b.newPage(), errs = []; page.on('pageerror', (e) => errs.push(e.message));
    await page.setContent('<input id="before"><span id="f_lab">Photo</span><label for="f_"><div id="f_box"></div></label><div id="f_-message"></div>');
    await page.addScriptTag({ content: `
      var efb_var={text:{dragAndDropA:'Drag',or:'or',browseFile:'Browse',removeTheFile:'Remove the file',close:'Close',pleaseUploadA:'x',image:'image'}};
      var S=[{type:'form'},{id_:'step',type:'step'},{id_:'c',type:'text'},{id_:'f',type:'dadfile',file:'image',value:'image',icon:'bi-file',icon_color:'text-dark',button_color:'btn-dark',required:1,disabled:${!!off}}];
      var valj_efb=[{type:'form'}], fileEfb='', files_emsFormBuilder=[], sendBack_emsFormBuilder_pub=[], sessionPub_emsFormBuilder='s', opened=0;
      function get_structure_by_form_id_efb(){return S} function get_row_sendback_by_id_efb(){return -1} function fun_addProgessiveEl_efb(){} function fun_removeProgessiveEl_efb(){}
      function alert_message_efb(){} function valid_file_emsFormBuilder(){} ${code}
      document.getElementById('f_box').innerHTML = ui_dadfile_efb(3,true,7); set_dadfile_fun_efb('f',3,7);
      document.addEventListener('click',(e)=>{ if (e.target.id==='f_') opened++; });` });
    await page.waitForTimeout(200);
    if (off) { check('a switched-off field has no such control', await page.evaluate(() => !document.querySelector('#f_box [tabindex="0"]'))); await page.close(); continue; }
    const at = () => page.evaluate(() => { const a = document.activeElement; return a.id + '|' + (a.getAttribute('role') || a.tagName) + '|' + (a.getAttribute('aria-label') || ''); });
    await page.focus('#before'); await page.keyboard.press('Tab');
    check('Tab reaches the browse button (a button, named by the field and itself)', (await at()).startsWith('f_b|button') && await page.getByRole('button', { name: 'Photo Browse' }).count() === 1, await at());
    for (const how of ['Enter', 'Space', 'click']) {
      const ch = page.waitForEvent('filechooser', { timeout: 1500 }).then((c) => c, () => null); await page.evaluate(() => { opened = 0; });
      if (how === 'click') await page.click('#f_b'); else await page.keyboard.press(how);
      const c = await ch, n = await page.evaluate(() => opened); check(`${how} opens the file list, once`, !!c && n === 1, [!!c, n]);
      if (how === 'click' && c) await c.setFiles(png);
    }
    await page.waitForTimeout(300); check('a chosen file: the focus is on the remove button of its card, which says what it does', await at() === 'rmvFileEfb|BUTTON|Remove the file', await at());
    await page.keyboard.press('Enter'); await page.waitForTimeout(700); check('after Remove the focus is on the browse button again', (await at()).startsWith('f_b|button') && !errs.length, [await at(), errs]);
    await page.close();
  }
  {
    const page = await b.newPage(), errs = []; page.on('pageerror', (e) => errs.push(e.message));
    await page.setContent('<div id="f_box"></div>');
    await page.addScriptTag({ content: `${cut(pro, 'set_dadfile_fun_efb =', 'reply_attach_efb =').replace(/^/, 'var valj_efb=[], set_dadfile_fun_efb, create_dadfile_efb;')}
      document.getElementById('f_box').innerHTML = '<input id="f_">'; set_dadfile_fun_efb('f',3,7); document.getElementById('f_box').innerHTML = 'the card of a kept file';` });
    await page.waitForTimeout(250); check('a kept file put into its field before the field is wired: no script error', !errs.length, errs); await page.close();
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
