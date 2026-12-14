/**
 * QA fix, round 2 (F17 address): in the International format, Georgia's provinces have no city list in the release
 * (bin/fetch-public-assets.sh pins a dataset without json/cites/ge/, and 23 more provinces of other countries have none).
 * The city list's load failed and the page showed "Oops! Something went wrong" with an empty, required city list the
 * visitor could not fill. EFBNameAddr.cityFailed() handled only a cascading city (data-cascade="1"); the international
 * group's city (data-addr-part="city", no cascade) fell through to the alert. Now any address group's city becomes a
 * text box when its list cannot load (required as the owner set it, not tied to a list), with no alert, and goes back to
 * the list when a later province's list loads (cityRestored()).
 *
 * In Chromium: the select as the form renders it, the plugin's own loader replaced by what it does on a failure.
 * Run: node tests/test-address-city-fallback-browser.js   (EFB_NA_JS=<file> runs it against another name-address-efb.js)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const JS = process.env.EFB_NA_JS || path.join(__dirname, '..', 'public/assets/js/name-address-efb.js');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 600) : '')); }
};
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
  const browser = await launch();
  const page = await browser.newPage();
  page.on('pageerror', (e) => check('no page error', false, e.message));
  const html = (cascade) => `<!doctype html><html><head><meta charset="utf-8"></head><body><div class="body_efb" id="body_efb_8" data-formid="8">
    <label id="ct_labG" for="ct_options">City</label>
    <select data-type="citylist" class="efb form-select emsFormBuilder_v w-100" data-vid="ct" id="ct_options" data-formid="8" aria-required="true" aria-label="City"
      data-grp="g8" data-addr-part="city"${cascade ? ' data-cascade="1"' : ''} required><option value="">Loading…</option></select>
    <div id="ct_-message"></div></div>
    <script>${fs.readFileSync(JS, 'utf8')}</script>
    <script>
      window.ALERTS = [];
      // What pro_els-efb.js callFetchCitiesEfb() does when json/cites/ge/aj.json cannot load.
      window.failLoad = function () {
        var el = document.getElementById('ct_options');
        if (window.EFBNameAddr && window.EFBNameAddr.cityFailed(el)) return 'box';
        window.ALERTS.push('Oops! Something went wrong. Please try refreshing the page and try again.');
        el.innerHTML = '<option selected disabled>Nothing selected</option>';
        return 'alert';
      };
      // …and when the next province's list loads.
      window.okLoad = function () {
        var el = document.getElementById('ct_options');
        el.innerHTML = '<option selected disabled>Nothing selected</option><option value="Lyon 01">Lyon 01</option>';
        if (window.EFBNameAddr.cityRestored) window.EFBNameAddr.cityRestored(el);
      };
    </script></body></html>`;
  for (const cascade of [false, true]) {
    const what = cascade ? 'a cascading city (fixed-country format)' : 'the International format\'s city (no cascade)';
    await page.setContent(html(cascade));
    const how = await page.evaluate(() => window.failLoad());
    const r = await page.evaluate(() => {
      const box = document.getElementById('ct_'), sel = document.getElementById('ct_options');
      return { box: !!box, type: box && box.type, req: box && box.getAttribute('aria-required'), grp: box && box.dataset.grp, part: box && box.dataset.addrPart, ph: box && box.placeholder, dir: box && box.getAttribute('dir'),
        selHidden: sel.classList.contains('d-none') && sel.disabled, label: document.getElementById('ct_labG').getAttribute('for'), alerts: window.ALERTS.length };
    });
    check(`${what}: the list cannot load → a text box takes its place, no "Oops" alert`, how === 'box' && r.box && r.type === 'text' && r.alerts === 0, { how, r });
    check(`${what}: the box keeps the group, the part and the owner's "required" (not tied to a list)`, r.grp === 'g8' && r.part === 'city' && r.req === 'true', r);
    check(`${what}: the select is hidden and off, the label points to the box, the box reads either direction (dir=auto)`, r.selHidden && r.label === 'ct_' && r.dir === 'auto', r);
    if (r.box) await page.fill('#ct_', 'Batumi');
    check(`${what}: the visitor can type the city`, r.box && (await page.inputValue('#ct_')) === 'Batumi');
    await page.evaluate(() => window.okLoad());
    const back = await page.evaluate(() => ({ box: !!document.getElementById('ct_'), sel: !document.getElementById('ct_options').classList.contains('d-none') && !document.getElementById('ct_options').disabled, label: document.getElementById('ct_labG').getAttribute('for') }));
    check(`${what}: a later province whose list loads gives the list back`, !back.box && back.sel && back.label === 'ct_options', back);
  }
  // QA fix, round 5: a fixed country's province list (needs_states, json/states/ir.json) cannot load. The province became a
  // text box, but the city of the group stayed a disabled, required select ("Choose the province first") that only a
  // chosen province fills, so the visitor could never send. The city becomes a text box too (the city fallback's rules).
  const prov = `<!doctype html><html><head><meta charset="utf-8"></head><body><div class="body_efb" id="body_efb_9" data-formid="9">
    <label id="st_labG" for="st_options">Province</label>
    <select data-type="stateProvince" class="efb form-select emsFormBuilder_v w-100 required" data-vid="st" id="st_options" data-formid="9" aria-required="true" aria-label="Province"
      data-grp="g9" data-addr-part="state" data-country="ir" data-na-fill="1"><option value="">Loading…</option></select>
    <label id="ci_labG" for="ci_options">City</label>
    <select data-type="citylist" class="efb form-select emsFormBuilder_v w-100 required" data-vid="ci" id="ci_options" data-formid="9" aria-required="true" aria-label="City"
      data-grp="g9" data-addr-part="city" data-cascade="1" disabled><option disabled selected id="efbNotingSelected">Choose the province first</option></select>
    <select data-type="citylist" class="efb form-select" data-vid="oc" id="oc_options" data-formid="9" aria-label="Other city" data-grp="g10" data-addr-part="city" data-cascade="1" disabled><option disabled selected>Choose the province first</option></select>
    </div><script>${fs.readFileSync(JS, 'utf8')}</script></body></html>`;
  await page.setContent(prov);
  const pr = await page.evaluate(() => {
    const handled = window.EFBNameAddr.listFailed(document.getElementById('st_options'));
    const s = document.getElementById('st_'), c = document.getElementById('ci_'), cs = document.getElementById('ci_options');
    return { handled, state: !!s && s.type, city: !!c && c.type, part: c && c.dataset.addrPart, grp: c && c.dataset.grp, req: c && c.getAttribute('aria-required'), ph: c && c.placeholder,
      dir: c && c.getAttribute('dir'), selOff: cs.disabled && cs.classList.contains('d-none') && cs.getAttribute('aria-hidden') === 'true', label: document.getElementById('ci_labG').getAttribute('for'),
      other: !document.getElementById('oc_') };
  });
  check('a fixed country\'s province list cannot load → the province becomes a text box', pr.handled === true && pr.state === 'text', pr);
  check('…and the city of the same group becomes a text box too (not a "Choose the province first" list the visitor can never fill)', pr.city === 'text' && pr.part === 'city' && pr.grp === 'g9' && pr.selOff, pr);
  check('…the city box keeps the owner\'s "required", reads either direction and asks for the city name; its label points to it', pr.req === 'true' && pr.dir === 'auto' && pr.ph === 'Type the city name' && pr.label === 'ci_', pr);
  check('…another group\'s city is left as it is', pr.other, pr);
  if (pr.city) await page.fill('#ci_', 'Karaj');
  check('…the visitor can type the city', pr.city && (await page.inputValue('#ci_')) === 'Karaj');

  // A select that is not an address group's city is left to the caller (its own alert).
  await page.setContent('<!doctype html><html><head><meta charset="utf-8"></head><body><select id="x_options" data-vid="x" data-formid="8"></select><script>' + fs.readFileSync(JS, 'utf8') + '</script></body></html>');
  check('a select that is not an address city is not turned into a box', await page.evaluate(() => window.EFBNameAddr.cityFailed(document.getElementById('x_options')) === false));
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
