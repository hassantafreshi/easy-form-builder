/**
 * QA fix, round 2 (F17 "Use my location"): Medina (en, SA-03), Giza (en, EG-GZ, "Aj Jiza") and the city of Mashhad in
 * Persian ("شهر مشهد") were not filled. The answer's ISO 3166-2 code never matched: the bundled lists key their
 * provinces with their own codes ("MDM", "JIZ"). Now:
 *  - public/assets/json/iso-3166-2-efb.json (made by bin/geo-iso3166-2.py from the bundled lists and Wikidata) maps
 *    the ISO code to the bundled code, and EFBNameAddr.fill() reads it (from next to its own script) before names;
 *  - "شهر", "مدينة", "City", "شهرستان", "مركز" … are generic words, the Arabic article is left out of each word, and a
 *    name matches when either side holds the other (four letters at least, one option only, never two that share a name);
 *  - when the province's city list holds districts (Cairo) and none is the place, the city is left for the visitor
 *    and fill() says so (cityPick), so the add-on's status line can ask the visitor to choose it.
 *
 * The answers are REAL, recorded from nominatim.openstreetmap.org (/reverse, jsonv2, zoom 18, one request every few
 * seconds, the plugin's user agent; data © OpenStreetMap contributors, ODbL) in tests/fixtures/nominatim/<place>-<lang>.json.
 * The lists are tests/fixtures/geo-mini (copies of the bundled lists). A place whose recording is missing is skipped
 * with a [SKIP] line.
 *
 * Run: node tests/test-address-locate-iso-browser.js   (EFB_NA_JS=<file> runs it against another name-address-efb.js)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const GEO = path.join(__dirname, 'fixtures/geo-mini/json');
const NOM = path.join(__dirname, 'fixtures/nominatim');
const ISO = path.join(ROOT, 'public/assets/json/iso-3166-2-efb.json');
const JS = process.env.EFB_NA_JS || path.join(ROOT, 'public/assets/js/name-address-efb.js');
let pass = 0, fail = 0, skip = 0;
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
const read = (p) => JSON.parse(fs.readFileSync(p, 'utf8'));
const vals = (d) => (Array.isArray(d) ? d : Object.keys(d).map((k) => d[k]));
/** Options as pro_els-efb.js / the form renderer write them: "native (English)", data-iso = the entry's code (lower case), data-isoc = the country. */
const opt = (e) => (!e.l || e.l === e.n ? e.n : `${e.l} (${e.n})`);
/** The Address & Postal add-on's mapOsm() for these parts (address-lookup-efb.js). */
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
const BASE = 'http://efb.test/wp-content/plugins/easy-form-builder/public/assets/';

async function run(page, cc, map, withCity) {
  const states = vals(read(path.join(GEO, 'states', cc + '.json')));
  const cities = {};
  if (withCity) for (const s of states) { const f = path.join(GEO, 'cites', cc, s.s.toLowerCase() + '.json'); if (fs.existsSync(f)) cities[s.s.toLowerCase()] = vals(read(f)).map(opt); }
  await page.goto('http://efb.test/page');
  await page.evaluate(([cc, states, cities, withCity]) => {
    const body = document.getElementById('body_efb_9');
    body.innerHTML = `<select id="st_options" data-vid="st" data-formid="9" data-grp="g1" data-addr-part="state" data-country="${cc}">
      <option disabled selected id="efbNotingSelected">Nothing selected</option>${states.map((s) => `<option value="${s.v}" data-iso="${s.iso}" data-isoc="${cc.toUpperCase()}">${s.v}</option>`).join('')}</select>`
      + (withCity ? '<select id="ct_options" data-vid="ct" data-formid="9" data-grp="g1" data-addr-part="city" data-cascade="1"><option disabled selected id="efbNotingSelected">Choose the province first</option></select>' : '');
    window.CITIES = cities;
    document.getElementById('st_options').addEventListener('change', (e) => {
      const o = e.target.options[e.target.selectedIndex], ct = document.getElementById('ct_options');
      if (!ct) return;
      ct.innerHTML = '<option value="">Loading…</option>'; ct.classList.add('is-loading'); ct.disabled = true;
      setTimeout(() => { // the list arrives a moment later (pro_els-efb.js fetches it)
        ct.innerHTML = '<option disabled selected id="efbNotingSelected">Nothing selected</option>' + (window.CITIES[o.dataset.iso] || []).map((c) => `<option value="${c}">${c}</option>`).join('');
        ct.classList.remove('is-loading'); ct.disabled = false;
      }, 300);
    });
  }, [cc, states.map((s) => ({ v: opt(s), iso: s.s.toLowerCase() })), cities, withCity]);
  const t0 = Date.now();
  const done = await page.evaluate((m) => window.EFBNameAddr.fill('9', 'g1', m).then((d) => ({ parts: d.slice(), cityPick: !!d.cityPick })), map);
  return page.evaluate(([d, ms]) => {
    const st = document.getElementById('st_options'), ct = document.getElementById('ct_options');
    return { done: d.parts, cityPick: d.cityPick, ms: ms, state: st.selectedIndex > 0 ? st.value : '', city: ct && ct.selectedIndex >= 0 && !ct.options[ct.selectedIndex].disabled ? ct.value : '' };
  }, [done, Date.now() - t0]);
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  let isoAsked = 0, pages = 0;
  page.on('pageerror', (e) => check('no page error', false, e.message));
  await page.route('http://efb.test/**', (route) => {
    const u = route.request().url();
    if (u === 'http://efb.test/page') return route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: `<!doctype html><html><head><meta charset="utf-8"></head><body><div class="body_efb" id="body_efb_9" data-formid="9"></div><script src="${BASE}js/name-address-efb.js?ver=4.3.2.1"></script></body></html>` });
    if (u.startsWith(BASE + 'js/name-address-efb.js')) return route.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: fs.readFileSync(JS, 'utf8') });
    if (u.startsWith(BASE + 'json/iso-3166-2-efb.json')) { isoAsked++; return fs.existsSync(ISO) ? route.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(ISO, 'utf8') }) : route.fulfill({ status: 404, body: '' }); }
    return route.fulfill({ status: 404, body: '' });
  });

  // [place, cc, has a city part, province (option text), city (option text) | 'pick' (left for the visitor, cityPick)]
  const S = { RYD: 'الرياض (Riyadh)', MDM: 'المدينة المنورة (Madinah)', MKM: 'مكة المكرمة (Makkah)', DUB: 'دبي (Dubai)', ABU: 'أبو ظبي (Abu Dhabi)', QAH: 'القاهرة (Cairo)', JIZ: 'الجيزة (Giza)', ISK: 'الإسكندرية (Alexandria)', TEH: 'تهران (Tehran)', KHR: 'خراسان رضوی (Razavi Khorasan)', ESF: 'اصفهان (Isfahan)', FAR: 'فارس (Fars)' };
  const cases = [
    ['riyadh', 'sa', true, S.RYD, 'الرياض (Riyadh)'],
    ['medina', 'sa', true, S.MDM, 'المدينة المنورة (Medina)'],
    ['jeddah', 'sa', true, S.MKM, 'جدة (Jeddah)'],
    ['dubai', 'ae', false, S.DUB, null],
    ['abudhabi', 'ae', false, S.ABU, null],
    ['cairo', 'eg', true, S.QAH, 'pick'],
    ['giza', 'eg', true, S.JIZ, 'pick'],
    ['alexandria', 'eg', true, S.ISK, 'pick'],
    ['tehran', 'ir', true, S.TEH, 'تهران (Tehran)'],
    ['mashhad', 'ir', true, S.KHR, 'مشهد (Mashhad)'],
    ['isfahan', 'ir', true, S.ESF, 'اصفهان (Isfahan)'],
    ['shiraz', 'ir', true, S.FAR, 'شیراز (Shiraz)'],
  ];
  for (const [place, cc, withCity, wantState, wantCity] of cases) {
    for (const lang of ['en', 'ar', 'fa']) {
      const f = path.join(NOM, `${place}-${lang}.json`);
      if (!fs.existsSync(f)) { skip++; console.log(`[SKIP] ${place} (${lang}): no recorded answer`); continue; }
      const ans = read(f);
      const map = mapOsm(ans.address);
      const r = await run(page, cc, map, withCity);
      pages++;
      const tag = `${place} (${lang}, "${map.state}", ${map.state_iso || 'no code'})`;
      check(`${tag}: the province is "${wantState}"`, r.state === wantState, r);
      if (!withCity) continue;
      if (wantCity === 'pick') {
        check(`${tag}: the city list holds districts and none is "${map.city}": left for the visitor, who is told (cityPick)`, r.city === '' && r.cityPick === true && r.ms < 4000, r);
      } else {
        check(`${tag}: the city "${map.city}" is "${wantCity}"`, r.city === wantCity && r.done.indexOf('city') !== -1, r);
      }
    }
  }
  check(`the ISO map is read from next to the script (public/assets/json/iso-3166-2-efb.json), at most once a page (${isoAsked} reads, ${pages} pages)`, isoAsked >= 1 && isoAsked <= pages, { isoAsked, pages });

  // The map itself: the countries the brief names are there, and every code points to an entry of the bundled list.
  const doc = fs.existsSync(ISO) ? read(ISO) : { map: {} };
  const need = ['sa', 'ae', 'eg', 'ir', 'iq', 'kw', 'qa', 'bh', 'om', 'jo', 'tr'];
  check('iso-3166-2-efb.json has sa, ae, eg, ir, iq, kw, qa, bh, om, jo, tr', need.every((c) => doc.map[c] && Object.keys(doc.map[c]).length > 3), need.filter((c) => !doc.map[c]));
  const full = path.join(ROOT, 'public/assets/json/geo/json/states');
  const geoDir = fs.existsSync(path.join(full, 'ir.json')) ? full : path.join(GEO, 'states');
  const broken = [];
  for (const cc of Object.keys(doc.map)) {
    const f = path.join(geoDir, cc + '.json');
    if (!fs.existsSync(f)) { broken.push(cc + ': no states list in ' + path.relative(ROOT, geoDir)); continue; } // geo-mini must hold every country of the map (a fresh clone has no fetched lists)
    const codes = vals(read(f)).map((e) => e.s);
    const seen = {};
    for (const [k, v] of Object.entries(doc.map[cc])) { if (codes.indexOf(v) === -1 || seen[v]) broken.push(cc + '-' + k + '→' + v); seen[v] = 1; }
  }
  check(`every code of the map is an entry of the bundled list, used once (${geoDir === full ? 'the bundled lists' : 'geo-mini'})`, broken.length === 0, broken);

  // Matching rules on small lists (no service answer needed).
  await page.goto('http://efb.test/page');
  const rules = await page.evaluate(() => {
    const body = document.getElementById('body_efb_9');
    const sel = (opts) => { body.innerHTML = '<select id="s" data-grp="g1" data-formid="9" data-addr-part="state"><option disabled selected id="efbNotingSelected">-</option>' + opts.map((o) => `<option value="${o}">${o}</option>`).join('') + '</select>'; };
    const go = (opts, v) => { sel(opts); return window.EFBNameAddr.fill('9', 'g1', { state: v }).then(() => { const s = document.getElementById('s'); return s.selectedIndex > 0 ? s.value : ''; }); };
    const all = [
      [['مشهد (Mashhad)', 'مشهدریزه (Mashahadaryz)'], 'شهر مشهد'],
      [['المدينة المنورة (Medina)', 'ينبع (Yanbu)'], 'مدینه'],
      [['قسم الجيزة (Al-Jizah)', 'مركز الجيزة (Al-Jizah)'], 'الجيزة'],
      [['Riyadh', 'Makkah'], 'Riyadh City'],
      [['Ray (ری)', 'Rayen (راین)'], 'Ra'],
      [['منطقة الرياض (Riyadh Region)', 'منطقة مكة (Makkah Region)'], 'Region'],
    ];
    const out = [];
    return all.reduce((p, [o, v]) => p.then(() => go(o, v)).then((x) => { out.push(x); }), Promise.resolve()).then(() => out);
  });
  check('"شهر مشهد" is "مشهد (Mashhad)", not "مشهدریزه"', rules[0] === 'مشهد (Mashhad)', rules[0]);
  check('"مدینه" (fa) is "المدينة المنورة (Medina)": either side may hold the other, the Arabic article left out', rules[1] === 'المدينة المنورة (Medina)', rules[1]);
  check('"الجيزة" between "قسم الجيزة (Al-Jizah)" and "مركز الجيزة (Al-Jizah)": two share a name, no guess', rules[2] === '', rules[2]);
  check('"Riyadh City" is "Riyadh" ("City" is a generic word)', rules[3] === 'Riyadh', rules[3]);
  check('a name under four letters ("Ra") is never matched by containment', rules[4] === '', rules[4]);
  check('"Region" alone matches nothing', rules[5] === '', rules[5]);

  // The Address & Postal add-on (vendor/address or EFB_ADDRESS_DIR): its status line after "Use my location".
  const adr = process.env.EFB_ADDRESS_DIR || path.join(ROOT, 'vendor/address');
  if (!fs.existsSync(path.join(adr, 'assets/js/address-lookup-efb.js'))) {
    skip++; console.log('[SKIP] the Address & Postal add-on is not here (vendor/address or EFB_ADDRESS_DIR)');
  } else {
    const ajs = fs.readFileSync(path.join(adr, 'assets/js/address-lookup-efb.js'), 'utf8');
    for (const [place, lang, cc, lat, lon, want] of [['cairo', 'en', 'eg', 30.0444, 31.2357, /choose your city or district/], ['medina', 'en', 'sa', 24.4672, 39.6112, /address was filled in/]]) {
      const f = path.join(NOM, `${place}-${lang}.json`);
      if (!fs.existsSync(f)) { skip++; console.log(`[SKIP] add-on ${place} (${lang}): no recorded answer`); continue; }
      const ctx = await browser.newContext({ geolocation: { latitude: lat, longitude: lon }, permissions: ['geolocation'] });
      const pg = await ctx.newPage();
      await pg.route('http://efb.test/**', (route) => {
        const u = route.request().url();
        if (u.startsWith(BASE + 'js/name-address-efb.js')) return route.fulfill({ status: 200, contentType: 'application/javascript; charset=utf-8', body: fs.readFileSync(JS, 'utf8') });
        if (u.startsWith(BASE + 'json/iso-3166-2-efb.json')) return route.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(ISO, 'utf8') });
        return route.fulfill({ status: 404, body: '' });
      });
      await pg.route('https://nominatim.test/**', (route) => route.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f, 'utf8') }));
      // A secure context (localhost) so the add-on shows its button, as on a real HTTPS page.
      await pg.route('http://localhost/efb-page', (route) => route.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: `<!doctype html><html><head><meta charset="utf-8"></head><body><div class="body_efb" id="body_efb_9" data-formid="9"></div><script src="${BASE}js/name-address-efb.js"></script></body></html>` }));
      await pg.goto('http://localhost/efb-page');
      const states = vals(read(path.join(GEO, 'states', cc + '.json')));
      const cities = {};
      for (const s of states) { const cf = path.join(GEO, 'cites', cc, s.s.toLowerCase() + '.json'); if (fs.existsSync(cf)) cities[s.s.toLowerCase()] = vals(read(cf)).map(opt); }
      await pg.evaluate(([cc, states, cities, l]) => {
        document.documentElement.lang = l;
        const body = document.getElementById('body_efb_9');
        body.innerHTML = `<div class="efb efb-addr-locate" data-grp="g1" data-formid="9" data-scheme="${cc}" data-mode="direct" data-url="https://nominatim.test" hidden><button type="button" class="efb-adl-go">Use my location</button><div class="efb-adl-status" role="status"></div></div>
          <select id="st_options" data-vid="st" data-formid="9" data-grp="g1" data-addr-part="state" data-country="${cc}"><option disabled selected id="efbNotingSelected">-</option>${states.map((s) => `<option value="${s.v}" data-iso="${s.iso}" data-isoc="${cc.toUpperCase()}">${s.v}</option>`).join('')}</select>
          <select id="ct_options" data-vid="ct" data-formid="9" data-grp="g1" data-addr-part="city" data-cascade="1" required aria-required="true"><option disabled selected id="efbNotingSelected">-</option></select>`;
        document.getElementById('st_options').addEventListener('change', (e) => {
          const o = e.target.options[e.target.selectedIndex], ct = document.getElementById('ct_options');
          ct.classList.add('is-loading');
          setTimeout(() => { ct.innerHTML = '<option disabled selected id="efbNotingSelected">-</option>' + (cities[o.dataset.iso] || []).map((c) => `<option value="${c}">${c}</option>`).join(''); ct.classList.remove('is-loading'); }, 300);
        });
      }, [cc, states.map((s) => ({ v: opt(s), iso: s.s.toLowerCase() })), cities, lang]);
      await pg.addScriptTag({ content: ajs });
      await pg.evaluate(() => document.dispatchEvent(new Event('DOMContentLoaded')));
      await pg.click('.efb-adl-go');
      await pg.waitForFunction(() => { const t = document.querySelector('.efb-adl-status').textContent; return t && !/Finding/.test(t); }, null, { timeout: 10000 }).catch(() => {});
      const say = await pg.evaluate(() => ({ say: document.querySelector('.efb-adl-status').textContent, state: document.getElementById('st_options').value, city: document.getElementById('ct_options').value, focus: document.activeElement && document.activeElement.id }));
      check(`add-on "Use my location", ${place} (${lang}): the status line says ${want}`, want.test(say.say) && (place !== 'cairo' || say.focus === 'ct_options'), say);
      await ctx.close();
    }
  }

  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed, ${skip} skipped`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
