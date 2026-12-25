/**
 * QA g2 round 3 (visitor address) on a real WordPress. Standalone (not part of run.js): it uses the suite's lib.js,
 * ctl.php and ctl-f17.php. It loads three forms saved by the builder (tests/fixtures/address-forms-r3: International,
 * Iran, Egypt), turns the Address & Postal add-on on in "direct" mode (the browser's Nominatim requests are answered
 * from the recorded real answers in tests/fixtures/nominatim). The site is put back as it was when it ends (QA r21 T4).
 *
 *  typed     A city list that cannot load (Georgia has none; Iran's and Egypt's are blocked here) becomes a text box.
 *            "Batumi 2", leave the field, Send: the visitor still reads which characters are not allowed, never
 *            "This field is required." (en; fa_IR and ar at 375 px for Georgia). A valid name is stored.
 *  summary   The error summary does not repeat the label ("City: City cannot …").
 *  locate    International format, "Use my location": the country, then its province and city (Mashhad en / fa, Medina
 *            en / ar: an Arabic country name is found through the province's ISO code); a
 *            country chosen by hand clears the city list of the country before (no GB city under Iran).
 *  rtl       fa_IR at 375 px: a long province name ("خراسان رضوی (Razavi Khorasan)") is shown whole in its select.
 *
 * Env: EFB_E2E_URL, EFB_E2E_WPCLI, EFB_E2E_SITE_DIR (README.md); EFB_G2R3_SHOTS (screenshots, default EFB_E2E_OUT/g2r3);
 * EFB_G2R3_ONLY=typed,locate,... runs some parts. Run: node tests/e2e-wp/g2-address-r3-e2e.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { CFG, ctl, wp, launch, sleep, keepForRun } = require('./lib.js');
keepForRun(false); // a guest on the site (README.md)

const SHOTS = process.env.EFB_G2R3_SHOTS || path.join(CFG.out, 'g2r3');
fs.mkdirSync(SHOTS, { recursive: true });
const ONLY = String(process.env.EFB_G2R3_ONLY || '').split(',').filter(Boolean);
const on = (k) => !ONLY.length || ONLY.indexOf(k) !== -1;
const F17 = (...a) => { const out = wp('eval-file', path.join(__dirname, 'ctl-f17.php'), ...a).trim().split('\n'); return JSON.parse(out[out.length - 1]); };
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); } };
const FIX = path.join(__dirname, '..', 'fixtures');
const REQUIRED = /required|الزامی|مطلوب|إلزامي|ضروری/i;

/** A form saved by the builder (fixture), stored as it is, and a page with it. */
function form(name) {
  const f = F17('form', 'g2r3-' + name, '[{"kind":"address","format":"us"}]');
  ctl('f05-raw-form', String(f.form_id), fs.readFileSync(path.join(FIX, 'address-forms-r3', name + '.json'), 'utf8').trim());
  const pg = ctl('page', String(f.form_id));
  return { id: f.form_id, url: pg.url };
}
async function page(browser, w, extra) {
  const mob = w < 500;
  const ctx = await browser.newContext(Object.assign({ viewport: { width: w, height: 900 }, isMobile: mob, hasTouch: mob }, extra || {}));
  const p = await ctx.newPage();
  p.errors = []; p.dialogs = [];
  p.on('pageerror', (e) => p.errors.push(e.message));
  p.on('dialog', (d) => { p.dialogs.push(d.message()); d.dismiss().catch(() => {}); });
  return p;
}
const shot = (p, name) => p.screenshot({ path: path.join(SHOTS, name + '.png'), fullPage: true }).catch(() => {});
/** Choose the option of an address part whose text matches re; waits for the lists that follow it. */
async function choose(p, part, re) {
  await p.waitForFunction(([part, re]) => { const e = document.querySelector(`select[data-addr-part="${part}"]`); return e && !e.disabled && [...e.options].some((o) => !o.disabled && new RegExp(re).test(o.text)); }, [part, re], { timeout: 10000 });
  const v = await p.evaluate(([part, re]) => [...document.querySelector(`select[data-addr-part="${part}"]`).options].find((o) => !o.disabled && new RegExp(re).test(o.text)).value, [part, re]);
  await p.selectOption(`select[data-addr-part="${part}"]`, v);
  await sleep(1500);
}
const shown = (p) => p.evaluate(() => {
  const t = (s) => { const e = document.querySelector(s); if (!e) return null; return e.tagName === 'SELECT' ? (e.selectedIndex >= 0 && !e.options[e.selectedIndex].disabled ? e.options[e.selectedIndex].text : '') : e.value; };
  const city = document.querySelector('select[data-addr-part="city"]:not(.d-none)');
  const st = document.querySelector('.efb-adl-status');
  return { country: t('select[data-addr-part="country"]'), state: t('select[data-addr-part="state"]'), city: city ? t('select[data-addr-part="city"]:not(.d-none)') : t('input[data-addr-part="city"]'),
    cityOptions: city ? [...city.options].filter((o) => !o.disabled).map((o) => o.text).slice(0, 5) : [], cityIsoc: city ? [...new Set([...city.options].map((o) => String(o.dataset.isoc || '').toLowerCase()).filter(Boolean))] : [],
    status: st ? st.innerText.trim() : '' };
});

async function typedCity(browser, f, cc, st, lang, w) {
  const p = await page(browser, w);
  await p.route(/\/json\/cites\//, (r) => r.abort()); // the province's city list cannot load
  await p.goto(f.url, { waitUntil: 'load' }); await sleep(2000);
  if (cc) await choose(p, 'country', cc);
  await choose(p, 'state', st);
  const box = 'input[data-addr-part="city"]';
  const hasBox = !!(await p.waitForSelector(box, { timeout: 8000 }).catch(() => null));
  const tag = `${f.name}-${lang}-${w}`;
  check(`${tag}: the city list cannot load → a text box, no alert`, hasBox && p.dialogs.length === 0, p.dialogs);
  if (!hasBox) { await p.context().close(); return; }
  const vid = await p.$eval(box, (e) => e.dataset.vid);
  const msg = () => p.evaluate((v) => { const m = document.getElementById(v + '_-message'); return m && m.offsetParent !== null ? m.innerText.trim() : ''; }, vid);
  await p.fill(box, 'Batumi 2'); await p.press(box, 'Tab'); await sleep(600);
  const m1 = await msg();
  check(`${tag}: "Batumi 2", leave the field → the characters that are not allowed are named`, /2/.test(m1) && !REQUIRED.test(m1), m1);
  await p.click('#btn_send_efb'); await sleep(2000);
  const m2 = await msg();
  check(`${tag}: then Send → still the real reason, never "This field is required."`, /2/.test(m2) && !REQUIRED.test(m2), m2);
  const sum = await p.evaluate((v) => { const a = document.querySelector(`.efb-errsum a[data-efb-field="${v}"]`); return a ? a.innerText.trim() : null; }, vid);
  const label = await p.evaluate((v) => { const l = document.getElementById(v + '_labG'); return l ? l.textContent.replace(/\*\s*$/, '').trim() : ''; }, vid);
  if (on('summary')) {
    const n = sum ? sum.replace(/[⁦-⁩]/g, '').split(label).length - 1 : -1;
    check(`${tag}: the error summary names the city once, with the real reason ("${sum}")`, sum !== null && n === 1 && /2/.test(sum) && !REQUIRED.test(sum), { sum, label });
  }
  await shot(p, `a-${tag}-digit-send`);
  check(`${tag}: no page error`, p.errors.length === 0, p.errors);
  await p.context().close();
}

(async () => {
  ctl('plan', '1');
  F17('adr', '1', 'direct', 'https://nominatim.openstreetmap.org');
  ctl('locale', 'en_US');
  const forms = {};
  for (const n of ['intl', 'ir', 'eg']) forms[n] = Object.assign(form(n), { name: n });
  const browser = await launch();
  try {
    if (on('typed') || on('summary')) {
      await typedCity(browser, forms.intl, 'Georgia', 'Adjara', 'en', 1280);
      await typedCity(browser, forms.ir, '', 'Tehran', 'en', 1280);
      await typedCity(browser, forms.eg, '', 'Giza', 'en', 1280);
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        await typedCity(browser, forms.intl, 'Georgia', 'Adjara', loc, 375);
      }
      ctl('locale', 'en_US');
      // A valid typed city is accepted and stored.
      const p = await page(browser, 1280);
      await p.goto(forms.intl.url, { waitUntil: 'load' }); await sleep(2000);
      await choose(p, 'country', 'Georgia'); await choose(p, 'state', 'Adjara');
      await p.waitForSelector('input[data-addr-part="city"]', { timeout: 8000 });
      await p.fill('input[data-addr-part="city"]', 'Batumi 2'); await p.press('input[data-addr-part="city"]', 'Tab');
      await p.fill('input[data-addr-part="city"]', 'Batumi'); await p.press('input[data-addr-part="city"]', 'Tab');
      await p.fill('input[data-addr-part="line1"]', 'Rustaveli 1'); await p.press('input[data-addr-part="line1"]', 'Tab'); await sleep(500);
      const before = (ctl('entries', String(forms.intl.id)) || []).length;
      await p.click('#btn_send_efb'); await sleep(5000);
      const rows = (F17('entry', String(forms.intl.id)) || {}).entry;
      const after = (ctl('entries', String(forms.intl.id)) || []).length;
      const city = rows && Array.isArray(rows.rows) ? (rows.rows.find((r) => r.part === 'city' || r.type === 'cityList') || {}).value : null;
      check('intl-en: "Batumi 2" corrected to "Batumi" → sent, the entry stores Batumi', after === before + 1 && city === 'Batumi', { before, after, city });
      await shot(p, 'a-intl-en-1280-batumi-sent');
      await p.context().close();
    }
    if (on('locate')) {
      for (const [fx, w, loc, want] of [['mashhad-en', 1280, 'en_US', { country: /Iran/, state: /Razavi/, city: /Mashhad/ }], ['medina-en', 1280, 'en_US', { country: /Saudi/, state: /Medina|Madinah/, city: /Medina|المدينة/ }], ['mashhad-fa', 375, 'fa_IR', { country: /Iran|ایران/, state: /Razavi|رضوی/, city: /مشهد/ }], ['medina-ar', 375, 'ar', { country: /Saudi/, state: /Madinah|المدينة/, city: /Medina|المدينة/ }]]) {
        ctl('locale', loc);
        const p = await page(browser, w, { geolocation: { latitude: 1, longitude: 1 }, permissions: ['geolocation'] });
        const body = fs.readFileSync(path.join(FIX, 'nominatim', fx + '.json'), 'utf8');
        await p.route('https://nominatim.openstreetmap.org/**', (r) => r.fulfill({ status: 200, contentType: 'application/json', body }));
        await p.goto(forms.intl.url, { waitUntil: 'load' }); await sleep(2000);
        await p.click('.efb-adl-go');
        await p.waitForFunction(() => { const b = document.querySelector('.efb-adl-go'); return b && !b.disabled; }, null, { timeout: 15000 }).catch(() => {});
        await sleep(500);
        const r = await shown(p);
        check(`intl locate ${fx} (${w}px): the country, its province and its city are filled`, want.country.test(r.country) && want.state.test(r.state || '') && want.city.test(r.city || ''), r);
        await shot(p, `b-intl-locate-${fx}-${w}`);
        check(`intl locate ${fx}: no page error, no alert`, p.errors.length === 0 && p.dialogs.length === 0, { e: p.errors, d: p.dialogs });
        await p.context().close();
      }
      ctl('locale', 'en_US');
      const p = await page(browser, 1280);
      await p.goto(forms.intl.url, { waitUntil: 'load' }); await sleep(2000);
      const gb = await shown(p);
      await choose(p, 'country', '^Iran');
      const r = await shown(p);
      check('intl: a country chosen by hand → the city list of the country before (GB) is cleared', r.cityIsoc.every((c) => c === 'ir') && !r.cityOptions.some((t) => gb.cityOptions.indexOf(t) !== -1) && !r.city, { gb: gb.cityOptions, r });
      await shot(p, 'b-intl-country-iran-city-cleared-en-1280');
      await choose(p, 'state', 'Razavi');
      await p.waitForFunction(() => [...document.querySelector('select[data-addr-part="city"]').options].some((o) => /Mashhad/.test(o.text)), null, { timeout: 10000 }).catch(() => {});
      const r2 = await shown(p);
      check('intl: then the province → its cities', r2.cityOptions.length > 0 && r2.cityIsoc.every((c) => c === 'ir'), r2);
      await p.context().close();
    }
    if (on('rtl')) {
      for (const loc of ['fa_IR', 'ar']) {
        ctl('locale', loc);
        const p = await page(browser, 375);
        await p.goto(forms.ir.url, { waitUntil: 'load' }); await sleep(2000);
        await choose(p, 'state', 'Razavi');
        const m = await p.evaluate(() => {
          const e = document.querySelector('select[data-addr-part="state"]'), cs = getComputedStyle(e);
          const c = document.createElement('canvas').getContext('2d');
          c.font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
          const text = e.options[e.selectedIndex].text;
          return { text, need: Math.ceil(c.measureText(text).width), room: e.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight), fontSize: cs.fontSize, title: e.title, hs: document.documentElement.scrollWidth > window.innerWidth + 1 };
        });
        check(`ir-${loc}-375: "${m.text}" is shown whole in its select (${m.need}px of text, ${m.room}px of room)`, m.need <= m.room + 1 && !m.hs, m);
        const el = await p.$('select[data-addr-part="state"]'); const bx = await el.boundingBox();
        await p.screenshot({ path: path.join(SHOTS, `c-ir-${loc}-375-province.png`), clip: { x: 0, y: Math.max(0, bx.y - 120), width: 375, height: 320 } });
        await p.context().close();
      }
      ctl('locale', 'en_US');
    }
  } finally {
    await browser.close();
    ctl('locale', 'en_US');
  }
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
