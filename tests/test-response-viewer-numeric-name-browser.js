/**
 * QA r8 B4: a row whose name is a number (a field labelled "2026", or a name stored as a number by an import or an
 * older version) must not stop the entry viewer. The rows' filter keeps any name that is not null or empty, but the
 * viewer called c.name.toLowerCase() for the plain, file, signature, color and rating rows, so a number threw and the
 * entry stayed on "Please Wait". Each kind is rendered with a numeric name: no error, and the number is the label.
 * Run: node tests/test-response-viewer-numeric-name-browser.js  (EFB_CHROMIUM=/path/to/chrome for another build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const R = path.join(__dirname, '..', 'includes', 'admin', 'assets', 'js') + path.sep;
const newSrc = fs.readFileSync(R + 'new-efb.js', 'utf8');
const grab = (n) => newSrc.match(new RegExp('function ' + n + '\\([\\s\\S]*?\\n}\\n'))[0];
const sanitizeSrc = newSrc.match(/const sanitize_text_efb=\(str[\s\S]*?\n}\n/)[0];
const imgRadio = newSrc.match(/fun_imgRadio_efb=\(id ,link,row ,state=true\)=>\{[\s\S]*?\n}\n/)[0];
const png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) pass++; else fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok || info === undefined ? '' : ' ' + JSON.stringify(info))); };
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
  const p = await b.newPage();
  await p.route('**/*', (r) => r.fulfill({ status: 200, contentType: 'text/html', body: '<div id=resp_efb></div>' }));
  await p.goto('http://site.test/');
  await p.addScriptTag({ content: `var efb_var={rtl:0,text:new Proxy({}, {get:(t,k)=>typeof k==='string'?k:undefined}),images:{head:'http://site.test/head.png'}};var lan_name_emsFormBuilder='en';var pro_efb=true;var poster_emsFormBuilder='';var ajax_object_efm={rtl:0,text:{}};var setting_emsFormBuilder={scaptcha:false};function change_url_back_persia_pay_efb(){}` + grab('replaceContentMessageEfb') + grab('text_nr_efb') + grab('efbOrderOf') + sanitizeSrc + imgRadio });
  await p.addScriptTag({ path: R + 'response-viewer-efb.js' });
  const cases = {
    'text': { type: 'text', value: 'Tehran' },
    'file': { type: 'allformat', value: '@file@', url: 'https://site.test/wp-content/uploads/b.pdf' },
    'signature': { type: 'esign', value: png },
    'color': { type: 'color', value: '#ff8800' },
    'rating': { type: 'rating', value: '3' },
  };
  for (const [kind, row] of Object.entries(cases)) {
    for (const name of [2026, 0]) {
      const r = await p.evaluate(([row, name]) => {
        const rows = [Object.assign({ id_: 'f1', name, amount: 1 }, row), { id_: 'f2', name: 'City', type: 'text', value: 'Shiraz', amount: 2 }, { type: 'w_link', value: 'x' }];
        let html = '', err = null;
        try { html = fun_emsFormBuilder_show_messages(rows, 0, '1.2.3.4', 'TRK1', '2026-12-18'); } catch (e) { err = e.message; }
        const box = document.getElementById('resp_efb'); box.innerHTML = html;
        return { err, labels: [...box.querySelectorAll('.efb-msg-field-label')].map((e) => e.textContent.trim()) };
      }, [row, name]);
      t(`${kind} row named ${name}: the entry renders, labelled ${name}, and the next row still shows`, r.err === null && r.labels.some((l) => l.replace(/:$/, '').trim().endsWith(String(name))) && r.labels.some((l) => /city/i.test(l)), r);
    }
  }
  // The points of a 1-5 or 0-10 question are stored as numbers: they are shown, a zero too.
  for (const [type, value] of [['pointr5', 4], ['pointr10', 9], ['pointr10', 0]]) {
    const txt = await p.evaluate((row) => { const box = document.getElementById('resp_efb'); box.innerHTML = fun_emsFormBuilder_show_messages([row, { type: 'w_link', value: 'x' }], 0, '1.2.3.4', 'TRK1', '2026-12-18'); const v = box.querySelector('.efb-msg-field-value'); return v ? v.textContent.trim() : null; }, { id_: 'f1', name: 'How easy was it?', type, value, amount: 1 });
    t(`${type}: the stored number ${value} is shown`, txt === String(value), txt);
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
