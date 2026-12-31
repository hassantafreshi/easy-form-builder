/**
 * State and city lists, maps and dates in the settings panel: "National language" stores names, a new country and its
 * states change together (a save waits for them), a list that cannot be loaded keeps the old one and says so, a city list
 * takes the first state that has cities; a map stores a whole number of places and a readable position; a date limit is a
 * day, the earliest one first. Needs Chromium (playwright) and no WordPress.
 *
 * Run: node tests/test-builder-place-map-date.js
 */
'use strict';
const fs = require('fs'), path = require('path');
const { openBuilder, makeChecker, blankForm } = require('./ap-builder-harness.js');
const GEO = path.join(__dirname, 'fixtures', 'geo-mini');
const c = makeChecker();

(async () => {
  const h = await openBuilder({ builder: true, pro: 1, packageType: 1, addons: { AdnPDP: 1, AdnADP: 1 }, scripts: ['includes/admin/assets/js/pro_els-efb.js'], form: blankForm(), extraVar: { zone_area: 'http://site.test/geo/' }, text: { placeListFail: 'No list of %s.' } });
  const { page } = h;
  let wait = 0, block = false;
  await page.route('**/geo/**', async (r) => {
    const f = path.join(GEO, decodeURIComponent(new URL(r.request().url()).pathname.replace(/^\/geo\//, '')));
    if (wait) await new Promise((d) => setTimeout(d, wait));
    return block || !fs.existsSync(f) ? r.fulfill({ status: 404, body: '' }) : r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) });
  });
  const ids = await page.evaluate(async () => {
    const f = efbBuilderApi.getForm(), out = {};
    for (const t of ['stateProvince', 'cityList', 'maps', 'date', 'pdate', 'ardate']) {
      const rows = efbBuilderApi.newItems(t); out[t] = rows[0].id_;
      if (/List|Prov/.test(t)) rows.push({ id_: t + 'o', dataId: t + 'o-id', parent: rows[0].id_, type: 'option', value: 'Old', id_op: 'old', n: 'Alt', l: 'Old' });
      f.push(...rows.map((r) => Object.assign(r, { step: 1 })));
    }
    f.forEach((r, i) => { if (i > 1) r.amount = i; });
    await efbBuilderApi.setForm(f, { render: true });
    return out;
  });
  const row = (id) => page.evaluate((i) => valj_efb.find((r) => r.id_ === i), id);
  const names = (id) => page.evaluate((i) => valj_efb.filter((r) => r.parent === i).map((r) => r.value), id);
  let open = '';
  /** The stored value and the box with its note after typing into a box of the field's panel. */
  const type = async (id, box, value, ms) => {
    if (open !== id) { await page.evaluate((i) => efbBuilderApi.openSettings(i), id); await page.waitForTimeout(500); open = id; }
    return page.evaluate(async ([b, v, ms]) => {
      const el = document.querySelector('#sideMenuConEfb #' + b);
      if (!el) return { box: 'no ' + b, note: '' };
      if (el.tagName === 'SELECT' && !Array.from(el.options).some((o) => o.value === v)) el.add(new Option(v, v));
      el.value = v; el.dispatchEvent(new Event('change', { bubbles: true }));
      await new Promise((d) => setTimeout(d, 220));
      if (ms !== 0) { while (efb_place_busy_efb) await efb_place_busy_efb; await new Promise((d) => setTimeout(d, 30)); }
      const n = el.nextElementSibling;
      return { box: el.value, note: n && n.classList.contains('efb-box-note') ? n.textContent : '' };
    }, [box, value, ms]);
  };

  // places
  await type(ids.stateProvince, 'countriesListEl', 'IR');
  const ir = await names(ids.stateProvince);
  c.check('a new country: its states', ir.length > 1 && ir.every((n) => n) && (await row(ids.stateProvince)).country.toLowerCase() === 'ir', ir);
  for (const [v, re] of [['1', /[\u0600-\u06ff].*\([A-Z]/], ['2', /^[^A-Za-z]+$/], ['3', /^[A-Za-z]/]]) {
    await type(ids.stateProvince, 'languageSelectPresentEl', v);
    const n = await names(ids.stateProvince);
    c.check(`"language" ${v}: every choice has a name of that kind`, n.length === ir.length && n.every((x) => typeof x === 'string' && x.trim() !== '' && re.test(x)), n);
  }
  wait = 900;
  await type(ids.stateProvince, 'countriesListEl', 'US', 0);
  const early = { row: (await row(ids.stateProvince)).country, n: await names(ids.stateProvince) };
  c.check('while the list loads the old country and its states stand together', early.row.toLowerCase() === 'ir' && early.n.length === ir.length, early);
  c.check('... and a save waits', await page.evaluate(() => !!efb_place_busy_efb && /while \(efb_place_busy_efb\)/.test(String(saveFormEfb))));
  await page.evaluate(async () => { while (efb_place_busy_efb) await efb_place_busy_efb; });
  wait = 0;
  const us = await names(ids.stateProvince);
  c.check('then the new ones', (await row(ids.stateProvince)).country.toLowerCase() === 'us' && us.length > 0 && ir.indexOf(us[0]) === -1 && us.indexOf('Old') === -1, us.slice(0, 3));
  block = true;
  await type(ids.stateProvince, 'countriesListEl', 'FR');
  const toast = await page.evaluate(() => document.getElementById('alert_container_efb').textContent);
  c.check('no list: country and states stay, a sentence says so', (await row(ids.stateProvince)).country.toLowerCase() === 'us' && (await names(ids.stateProvince)).length === us.length && /No list of/.test(toast), { toast, row: (await row(ids.stateProvince)).country });
  block = false;
  await type(ids.cityList, 'countriesListEl', 'EG');
  const city = await row(ids.cityList), eg = await names(ids.cityList);
  c.check('a city list: the first state with cities, never empty', eg.length > 0 && eg.every((x) => x) && !!city.statePov && city.country.toLowerCase() === 'eg', { city, eg });
  for (const t of ['stateProvince', 'cityList']) { // corrected in the still open panel, right after the new list came
    await type(ids[t], 'countriesListEl', t === 'cityList' ? 'EG' : 'IR');
    await page.evaluate(async () => { const b = document.querySelector('#optionListefb #EditOption'); b.value = 'Corrected'; b.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((d) => setTimeout(d, 220)); });
    c.check(`${t}: a name corrected right after another country is stored`, (await names(ids[t]))[0] === 'Corrected', (await names(ids[t])).slice(0, 2));
  }

  // map
  const mark = async (v) => { const x = await type(ids.maps, 'marksEl', v); return [String((await row(ids.maps)).mark), x.box, !!x.note].join(); };
  c.check('number of places: 3', (await mark('3')) === '3,3,false');
  for (const v of ['1.5', 'two', '-1', '10000']) c.check(`"${v}" is not stored and said`, (await mark(v)) === '3,3,true', await mark(v));
  c.check('empty is one place, local digits count', (await mark('')).startsWith('1,1') && (await mark('\u06f2')) === '2,2,false');
  const at = async (b, k, v) => { const x = await type(ids.maps, b, v); return String((await row(ids.maps))[k]) + (x.note ? '!' : ''); };
  c.check('position: a comma, local digits', (await at('letEl', 'lat', '52,52')) === '52.52' && (await at('lonEl', 'lng', '\u06f1\u06f3\u066b\u06f5')) === '13.5');
  c.check('position: empty, words and out of range keep the last good one', (await at('letEl', 'lat', '')) === '52.52!' && (await at('letEl', 'lat', 'Berlin')) === '52.52!' && (await at('letEl', 'lat', '91')) === '52.52!' && (await at('lonEl', 'lng', '181')) === '13.5!');
  await at('letEl', 'lat', '48.1371, 11.5754');
  c.check('a pasted pair fills both', (await row(ids.maps)).lat == 48.1371 && (await row(ids.maps)).lng == 11.5754);
  await at('zoomMapEl', 'zoom', '7');
  c.check('zoom', (await at('zoomMapEl', 'zoom', '25')) === '7!' && (await at('zoomMapEl', 'zoom', '')) === '7!');

  // date
  const day = async (b, k, v) => { const x = await type(ids.date, b, v); return String((await row(ids.date))[k]) + '|' + x.box + (x.note ? '!' : ''); };
  c.check('earliest day: slashes, dots, local digits', (await day('miLenEl', 'milen', '2027/1/15')) === '2027-01-15|2027-01-15' && (await day('miLenEl', 'milen', '16.01.2027')) === '2027-01-16|2027-01-16' && (await day('miLenEl', 'milen', '\u06f2\u06f0\u06f2\u06f7-\u06f0\u06f1-\u06f1\u06f7')) === '2027-01-17|2027-01-17');
  c.check('what can be two days, or none, is said', (await day('miLenEl', 'milen', '01/02/2027')) === '2027-01-17|2027-01-17!' && (await day('miLenEl', 'milen', '2027-02-30')) === '2027-01-17|2027-01-17!');
  c.check('a latest day before it is said', /^(undefined|)\|!$/.test(await day('mLenEl', 'mlen', '2026-12-01')), await day('mLenEl', 'mlen', '2026-12-01'));
  c.check('a later one is kept', (await day('mLenEl', 'mlen', '2027-02-20')) === '2027-02-20|2027-02-20' && (await day('miLenEl', 'milen', '2027-03-01')) === '2027-01-17|2027-01-17!');
  c.check('1 = today, 0 and empty = no limit', (await day('miLenEl', 'milen', '1')) === '1|1' && (await day('mLenEl', 'mlen', '0')) === '|' && (await day('miLenEl', 'milen', '')) === '|');

  for (const [t, ok, want] of [['pdate', '\u06f1\u06f4\u06f0\u06f5/\u06f1\u06f0/\u06f2\u06f5', '1405-10-25'], ['ardate', '1448.7.5', '1448-07-05']]) {
    const def = async (v) => { await type(ids[t], 'valueEl', v); const said = await page.evaluate(() => { const a = [...document.querySelectorAll('.alert_item_efb')]; const x = a.map((e) => e.innerText).join(' '); a.forEach((e) => e.remove()); return /mskFormat_|correct format/.test(x); }); return ((await row(ids[t])).value || '') + (said ? '!' : ''); };
    const got = [await def(ok), await def('today'), await def('2027-01-15'), await def('')];
    c.check(`${t}: a default of its own calendar is kept, another one is said`, got.join() === [want, want + '!', want + '!', ''].join(), got);
  }
  c.check('no script error', h.errors.length === 0, h.errors);
  await h.browser.close();
  c.done();
})().catch((e) => { console.error(e); process.exit(1); });
