/**
 * A drawing the page put back (the browser's Back, a reload, a saved link) stays when the visitor draws on it: Undo takes
 * only the new lines off, the answer keeps the picture, Clear empties the field. The real scripts in Chromium:
 * drawing-board-efb.js (vendor/drawing-board), pro_els-efb.js and efb_restore_sign_efb() of core-efb.js.
 *
 * Run: node tests/test-drawing-board-restored.js
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const R = path.join(__dirname, '..'), src = (p) => fs.readFileSync(path.join(R, p), 'utf8');
let pass = 0, fail = 0;
const t = (n, ok, info) => { if (ok) { pass++; console.log('[PASS] ' + n); } else { fail++; console.log('[FAIL] ' + n + (info === undefined ? '' : ': ' + JSON.stringify(info))); } };
const DRAW = 'vendor/drawing-board/assets/js/drawing-board-efb.js';
if (!fs.existsSync(path.join(R, DRAW))) { console.log('[SKIP] vendor/drawing-board is not linked'); process.exit(0); }
/** the same ink (a line drawn again in one go has other soft edges) */
const near = (x, y) => [0, 1].every((i) => Math.abs(x[i] - y[i]) <= y[i] * 0.1);
const restore = src('public/assets/js/core-efb.js').match(/async function efb_restore_sign_efb[\s\S]*?\n}\n/)[0];
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
(async () => {
  const b = await launch();
  for (const dpr of [1, 2]) {
    const p = await (await b.newContext({ viewport: { width: 700, height: 500 }, deviceScaleFactor: dpr })).newPage(), errs = [];
    p.on('pageerror', (e) => errs.push(e.message));
    await p.route('**/*', (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><body style="margin:0"><div id="host" style="width:600px"></div>' }));
    await p.goto('http://site.test/');
    await p.addScriptTag({ content: "var efb_var={text:{},rtl:0,language:'en_US',wp_lan:'en_US'},ajax_object_efm={text:{},form_setting:{},ajax_value_forms:[]},sessionPub_emsFormBuilder='s';" });
    for (const f of ['includes/admin/assets/js/jquery.min-efb.js', 'includes/admin/assets/js/new-efb.js', 'includes/admin/assets/js/pro_els-efb.js', DRAW]) await p.addScriptTag({ content: src(f) });
    await p.addScriptTag({ content: restore });
    await p.evaluate(() => {
      window.get_row_sendback_by_id_efb = (id) => sendBack_emsFormBuilder_pub.findIndex((r) => r.id_ === id);
      window.fun_sendBack_emsFormBuilder = (o) => { const i = get_row_sendback_by_id_efb(o.id_); if (i > -1) sendBack_emsFormBuilder_pub.splice(i, 1); sendBack_emsFormBuilder_pub.push(o); };
      window.ready = (id) => { document.getElementById('host').innerHTML = EFBDraw.toolbar(id, false) + `<canvas id="${id}_" style="width:600px;height:240px;display:block"></canvas><input type="hidden" id="${id}-sig-data"><button type="button" id="${id}_b">x</button><div id="${id}_-message"></div>`; document.getElementById(id + '_b').onclick = () => fun_clear_esign_efb(id); EFBDraw.wire(document.getElementById(id + '_'), id, 1, false, { name: 'D', type: 'esign' }); };
      // ink in the left / the right half of the saved picture
      window.halves = async () => { const r = sendBack_emsFormBuilder_pub.find((x) => x.id_ === 'd'); if (!r) return 'no answer'; const i = new Image(); i.src = r.value; await i.decode(); const c = document.createElement('canvas'); c.width = i.width; c.height = i.height; const x = c.getContext('2d'); x.drawImage(i, 0, 0); const n = (a) => { const d = x.getImageData(a, 0, c.width / 2, c.height).data; let k = 0; for (let j = 3; j < d.length; j += 4) if (d[j] > 128) k++; return k; }; return [n(0), n(c.width / 2)]; };
      ready('d');
    });
    const box = await p.locator('#d_').boundingBox();
    const line = async (x) => { await p.mouse.move(box.x + x, box.y + 60); await p.mouse.down(); await p.mouse.move(box.x + x + 100, box.y + 60, { steps: 4 }); await p.mouse.up(); };
    const undo = p.locator('[data-draw-undo]');
    await line(100); const first = await p.evaluate(() => halves());
    const said = await p.evaluate(async () => { const row = JSON.parse(JSON.stringify(sendBack_emsFormBuilder_pub[0])); sendBack_emsFormBuilder_pub.length = 0; ready('d'); return efb_restore_sign_efb(row, 1); });
    const back = await p.evaluate(() => halves());
    t(`dpr ${dpr}: the drawing is put back as it was`, said === true && first[0] > 0 && first[1] === 0 && JSON.stringify(back) === JSON.stringify(first), [said, first, back]);
    t(`dpr ${dpr}: nothing to undo on it yet`, await undo.isDisabled());
    await line(400); const two = await p.evaluate(() => halves());
    t(`dpr ${dpr}: a line drawn on it is as thick as the first one, both are in the answer`, two[0] === first[0] && Math.abs(two[1] - first[0]) < first[0] * 0.1, [first, two]);
    await line(300); await undo.click();
    const less = await p.evaluate(() => halves()); t(`dpr ${dpr}: Undo takes the last line off`, near(less, two), [two, less]);
    await undo.click(); const one = await p.evaluate(() => halves());
    t(`dpr ${dpr}: Undo of every new line leaves the drawing that was put back, as the answer too`, JSON.stringify(one) === JSON.stringify(first) && await undo.isDisabled(), one);
    await line(400); t(`dpr ${dpr}: and it can be drawn on again`, near(await p.evaluate(() => halves()), two));
    await p.click('#d_b'); t(`dpr ${dpr}: Clear empties it`, (await p.evaluate(() => halves())) === 'no answer' && await undo.isDisabled());
    await line(400); const alone = await p.evaluate(() => halves()); t(`dpr ${dpr}: a new line after Clear stands alone`, alone[0] === 0 && alone[1] > 0, alone);
    await undo.click(); t(`dpr ${dpr}: Undo of the only line leaves no answer`, (await p.evaluate(() => halves())) === 'no answer');
    t(`dpr ${dpr}: no script error`, !errs.length, errs);
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})().catch((e) => { console.log('[FAIL] ' + e.stack); process.exit(1); });
