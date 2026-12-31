/**
 * A phone number typed key by key into a box with a national phone mask (every phone preset with a country code): with and
 * without the country code, and with the 0 of the national number behind it. The box took +44 for its own 0, so
 * "+44 07700 900123" became +44 7077009001: another number, without a word. The same number must stand in the box each time.
 *
 * Run: node tests/test-phone-mask-country-code.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const L = require('./a11y-page-lib.js');
const { check, done } = L.reporter();
const read = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const M = require('../public/assets/js/masks-efb.js');
const defs = [];
(function walk(o) { if (!o || typeof o !== 'object') return; if (o.e164 && o.mask && o.id) defs.push(o); Object.values(o).forEach(walk); })(JSON.parse(read('includes/data/masks-catalog-efb.json')));
(async () => {
  const b = await L.launch(), page = await (await b.newContext()).newPage();
  await page.setContent('<input id="x" type="tel">');
  await page.addScriptTag({ content: read('public/assets/js/masks-efb.js') });
  let typed = 0;
  for (const d of defs) {
    const want = M.formatDisplay(d, d.examples_valid[0]), cc = String(d.e164.cc), t = d.e164.trunk || '', all = want.replace(/\D/g, ''), nat = t && all.indexOf(t) === 0 ? all.slice(t.length) : all, wrong = [];
    for (const s of new Set([t + nat, '+' + cc + nat, `+${cc} ${nat}`, `+${cc} ${t}${nat}`, `+${cc}(${t})${nat}`, `+${cc}-${t}-${nat}`, '00' + cc + nat, `00${cc} ${t}${nat}`])) {
      await page.evaluate((def) => { const o = document.getElementById('x'), e = document.createElement('input'); e.id = 'x'; e.type = 'tel'; o.replaceWith(e); EfbMasks.bindField(e, { kind: 'preset', def: def }); e.focus(); }, d);
      await page.keyboard.type(s);
      const v = await page.evaluate(() => { const e = document.getElementById('x'); e.blur(); return e.value; });
      typed++;
      if (v !== want) wrong.push([s, v]);
    }
    check(`${d.id}: ${want}`, wrong.length === 0, wrong);
  }
  check('every phone preset with a country code was typed', defs.length >= 30 && typed > 200, [defs.length, typed]);
  await b.close();
  done();
})();
