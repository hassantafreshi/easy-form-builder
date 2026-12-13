/**
 * QA fix (F17 "Use my location", address search): the Region / Province and City of a fixed-country address group were
 * never filled from REAL OpenStreetMap Nominatim answers. Nominatim says "Riyadh Region" / "منطقة الرياض",
 * "Tehran Province" / "استان تهران", "Dubai Emirate", while the options read "الرياض (Riyadh)", "تهران (Tehran)",
 * "دبي (Dubai)". EFBNameAddr.fill() (name-address-efb.js) now compares each half of a "native (English)" option on its
 * own, without the generic words (Region, Province, Governorate, Emirate, State, منطقة, استان, محافظة, إمارة, ولاية),
 * with Arabic / Persian letter forms made one (ي ی ى, ك ک, ة ه, أ إ آ ا, diacritics, tatweel, ZWNJ), takes the ISO 3166-2
 * code (ISO3166-2-lvl4, passed as state_iso) when the options carry codes, then waits for the province's city list and
 * matches the city (or, when the list has no such city, one of the other names of the place: city_alt).
 *
 * The answers are recorded from nominatim.openstreetmap.org (/reverse, jsonv2, zoom 18; data © OpenStreetMap
 * contributors, ODbL) in tests/fixtures/nominatim/<place>-<lang>.json: Riyadh 24.7136,46.6753; Tehran 35.6892,51.389;
 * Cairo 30.0444,31.2357; Dubai 25.2048,55.2708, each in English and in the place's language. The lists are
 * tests/fixtures/geo-mini (the bundled lists). The map from the answer to the parts is the Address & Postal add-on's
 * (address-lookup-efb.js mapOsm(): state = state || province || region, city = city || town || village || municipality,
 * state_iso, city_alt).
 *
 * In Chromium, one page per case: an address group (state + cascading city select) rendered as the page renders it.
 *
 * Run: node tests/test-address-locate-real-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const GEO = path.join(__dirname, 'fixtures/geo-mini/json');
const NOM = path.join(__dirname, 'fixtures/nominatim');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); }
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
const js = fs.readFileSync(path.join(ROOT, 'public/assets/js/name-address-efb.js'), 'utf8');
const read = (p) => JSON.parse(fs.readFileSync(p, 'utf8'));
/** The add-on's mapOsm() for the two parts (address-lookup-efb.js). */
function mapOsm(a) {
  const city = a.city || a.town || a.village || a.municipality || '';
  const m = { state: a.state || a.province || a.region || '', city: city };
  const iso = a['ISO3166-2-lvl4'] || '';
  if (/^[A-Z]{2}-[A-Z0-9]{1,3}$/.test(iso)) m.state_iso = iso;
  const alt = [a.town, a.village, a.suburb, a.city_district, a.district, a.county].filter((x, i, l) => x && x !== city && l.indexOf(x) === i);
  if (alt.length) m.city_alt = alt;
  Object.keys(m).forEach((k) => { if (!m[k]) delete m[k]; });
  return m;
}
/** Options as pro_els-efb.js writes them: "native (English)" (or one name when both are the same), data-iso = the key. */
const opts = (list) => Object.keys(list).map((k) => { const e = list[k]; const v = !e.l || e.l === e.n ? e.n : `${e.l} (${e.n})`; return { v: v, iso: String(e.s || k).toLowerCase() }; });

async function run(page, cc, ans, withCity) {
  const states = opts(read(path.join(GEO, 'states', cc + '.json')));
  const cities = {};
  if (withCity) for (const s of states) { const f = path.join(GEO, 'cites', cc, s.iso + '.json'); if (fs.existsSync(f)) cities[s.iso] = opts(read(f)); }
  await page.setContent(`<!doctype html><html><body><div class="body_efb" id="body_efb_9" data-formid="9">
    <select id="st_options" data-vid="st" data-formid="9" data-grp="g1" data-addr-part="state" data-country="${cc}" data-na-states="1">
      <option disabled selected id="efbNotingSelected">Nothing selected</option>
      ${states.map((s) => `<option value="${s.v}" data-iso="${s.iso}">${s.v}</option>`).join('')}</select>
    ${withCity ? '<select id="ct_options" data-vid="ct" data-formid="9" data-grp="g1" data-addr-part="city" data-cascade="1"><option disabled selected id="efbNotingSelected">Choose the province first</option></select>' : ''}
  </div><script>${js}</script><script>
    window.CITIES = ${JSON.stringify(cities)};
    document.getElementById('st_options').addEventListener('change', function (e) {
      var o = e.target.options[e.target.selectedIndex], ct = document.getElementById('ct_options');
      if (!ct) return;
      setTimeout(function () { // the city list arrives a moment later (pro_els-efb.js fetches it)
        ct.innerHTML = '<option disabled selected id="efbNotingSelected">Nothing selected</option>' + (window.CITIES[o.dataset.iso] || []).map(function (c) { return '<option value="' + c.v + '">' + c.v + '</option>'; }).join('');
      }, 400);
    });
  </script></body></html>`);
  const map = mapOsm(ans.address);
  const done = await page.evaluate((m) => window.EFBNameAddr.fill('9', 'g1', m), map);
  return page.evaluate((d) => ({ done: d, state: document.getElementById('st_options').value, city: document.getElementById('ct_options') ? document.getElementById('ct_options').value : null }), done);
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  page.on('pageerror', (e) => check('no page error', false, e.message));
  const cases = [
    ['riyadh', 'en', 'sa', true, 'الرياض (Riyadh)', 'الرياض (Riyadh)'],
    ['riyadh', 'ar', 'sa', true, 'الرياض (Riyadh)', 'الرياض (Riyadh)'],
    ['tehran', 'en', 'ir', true, 'تهران (Tehran)', 'تهران (Tehran)'],
    ['tehran', 'fa', 'ir', true, 'تهران (Tehran)', 'تهران (Tehran)'],
    ['dubai', 'en', 'ae', false, 'دبي (Dubai)', null],
    ['dubai', 'ar', 'ae', false, 'دبي (Dubai)', null],
    ['cairo', 'en', 'eg', true, 'القاهرة (Cairo)', null],
    ['cairo', 'ar', 'eg', true, 'القاهرة (Cairo)', null],
  ];
  for (const [place, lang, cc, withCity, wantState, wantCity] of cases) {
    const ans = read(path.join(NOM, `${place}-${lang}.json`));
    const r = await run(page, cc, ans, withCity);
    check(`${place} (${lang}): Nominatim "${ans.address.state}" fills the province "${wantState}"`, r.state === wantState, r);
    if (wantCity) check(`${place} (${lang}): the city list of that province loads and "${ans.address.city}" is matched ("${wantCity}")`, r.city === wantCity && r.done.indexOf('city') !== -1, r);
    if (cc === 'eg') check(`${place} (${lang}): Cairo's list holds districts, not "Cairo": the city is left for the visitor, never a wrong one`, r.city === '' || r.city === null || r.city === 'Nothing selected' || r.done.indexOf('city') === -1, r);
  }
  // The ISO code wins over a name when the options carry codes (data-iso / value = the code after the dash).
  await page.setContent(`<!doctype html><html><body><div class="body_efb" id="body_efb_9" data-formid="9">
    <select id="st_options" data-grp="g1" data-addr-part="state" data-formid="9"><option disabled selected id="efbNotingSelected">-</option>
    <option value="California" data-iso="ca">California</option><option value="Carolina" data-iso="nc">Carolina</option></select></div><script>${js}</script></body></html>`);
  const iso = await page.evaluate(() => window.EFBNameAddr.fill('9', 'g1', { state: 'Carolina del Norte', state_iso: 'US-CA' }).then(() => document.getElementById('st_options').value));
  check('the ISO 3166-2 code (US-CA) picks the option whose code is CA, whatever the name says', iso === 'California', iso);
  // A name that is only a generic word never matches every option.
  await page.setContent(`<!doctype html><html><body><div class="body_efb" id="body_efb_9" data-formid="9">
    <select id="st_options" data-grp="g1" data-addr-part="state" data-formid="9"><option disabled selected id="efbNotingSelected">-</option>
    <option value="منطقة الرياض (Riyadh Region)">منطقة الرياض (Riyadh Region)</option><option value="منطقة مكة (Makkah Region)">منطقة مكة (Makkah Region)</option></select></div><script>${js}</script></body></html>`);
  const gen = await page.evaluate(() => window.EFBNameAddr.fill('9', 'g1', { state: 'Region' }).then((d) => d));
  check('"Region" alone matches nothing (generic words are not a name)', gen.indexOf('state') === -1, gen);
  // The Address & Postal add-on itself (vendor/address, or EFB_ADDRESS_DIR): "Use my location" on the page, the answer
  // served from the recorded file (direct mode), and its server copy keeping the ISO code (proxy mode).
  const adr = process.env.EFB_ADDRESS_DIR || path.join(ROOT, 'vendor/address');
  if (!fs.existsSync(path.join(adr, 'assets/js/address-lookup-efb.js'))) {
    console.log('[SKIP] the Address & Postal add-on is not here (vendor/address or EFB_ADDRESS_DIR)');
  } else {
    const ajs = fs.readFileSync(path.join(adr, 'assets/js/address-lookup-efb.js'), 'utf8');
    for (const [place, lang, cc, lat, lon, wantState, wantCity] of [['riyadh', 'ar', 'sa', 24.7136, 46.6753, 'الرياض (Riyadh)', 'الرياض (Riyadh)'], ['tehran', 'fa', 'ir', 35.6892, 51.389, 'تهران (Tehran)', 'تهران (Tehran)']]) {
      const ctx = await browser.newContext({ geolocation: { latitude: lat, longitude: lon }, permissions: ['geolocation'] });
      const pg = await ctx.newPage();
      await pg.route('https://nominatim.test/**', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(NOM, `${place}-${lang}.json`), 'utf8') }));
      // A secure context (localhost) so the add-on shows its button, as on a real HTTPS page.
      await pg.route('http://localhost/efb-page', (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>efb</title>' }));
      await pg.goto('http://localhost/efb-page');
      await run(pg, cc, { address: {} }, true); // the group, empty
      await pg.evaluate(([code, l]) => {
        document.documentElement.lang = l;
        const b = document.createElement('div');
        b.className = 'efb efb-addr-locate'; b.dataset.grp = 'g1'; b.dataset.formid = '9'; b.dataset.scheme = code; b.dataset.mode = 'direct'; b.dataset.url = 'https://nominatim.test'; b.hidden = true;
        b.innerHTML = '<button type="button" class="efb-adl-go">Use my location</button><div class="efb-adl-status" role="status"></div>';
        document.getElementById('body_efb_9').prepend(b);
      }, [cc, lang]);
      await pg.addScriptTag({ content: ajs });
      await pg.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
      await pg.click('.efb-adl-go');
      await pg.waitForFunction(() => document.getElementById('ct_options').value && document.getElementById('ct_options').value !== 'Choose the province first' && document.getElementById('ct_options').value !== 'Nothing selected', null, { timeout: 8000 }).catch(() => {});
      const got = await pg.evaluate(() => ({ state: document.getElementById('st_options').value, city: document.getElementById('ct_options').value, say: document.querySelector('.efb-adl-status').textContent }));
      check(`add-on "Use my location", ${place} (${lang}), the recorded answer: province and city filled`, got.state === wantState && got.city === wantCity, got);
      await ctx.close();
    }
    const php = `define('ABSPATH','/'); function wp_strip_all_tags($s){return strip_tags((string)$s);} require ${JSON.stringify(path.join(adr, 'class-Emsfb-address-lookup.php'))};
      $a = json_decode(file_get_contents(${JSON.stringify(path.join(NOM, 'tehran-en.json'))}), true); $o = \\Emsfb\\Address_Lookup::trim_results(array($a)); echo json_encode($o[0]['address']);`;
    let kept = {};
    try { kept = JSON.parse(require('child_process').execFileSync('php', ['-r', php], { encoding: 'utf8' }).trim().split('\n').pop()); } catch (e) { kept = { error: String(e.message).slice(0, 300) }; }
    check('the add-on\'s server copy of an answer (proxy mode) keeps ISO3166-2-lvl4 for the page', kept['ISO3166-2-lvl4'] === 'IR-23', kept);
  }
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
