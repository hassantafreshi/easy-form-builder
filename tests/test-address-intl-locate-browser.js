/**
 * QA g2 round 3 (F17 address), in Chromium without WordPress (tests/e2e-wp/g2-address-r3-e2e.js checks the same on a
 * real site):
 *  - International format, "Use my location": EFBNameAddr.fill() chose the country, then looked for the province in the
 *    list that was still the default country's (GB), so the province and the city were never filled. fill() now waits
 *    for the province list of the chosen country (its options' data-isoc), then fills the province and the city. An
 *    Arabic answer's country ("السعودية") is found through the province's ISO 3166-2 code ("SA-03" → data-iso "sa").
 *  - A "native (English)" place name wider than its select ("خراسان رضوی (Razavi Khorasan)" at 375 px, RTL) was cut.
 *    EFBNameAddr.fitSelect() (on each change of an address select) makes the text up to a fifth smaller so it fits,
 *    and a name still too long ends with "…" and keeps its whole text in the title.
 *
 * The page's own list loader (pro_els-efb.js) is replaced by what it does: a country change loads its provinces after a
 * delay, a province change loads its cities.
 * Run: node tests/test-address-intl-locate-browser.js   (EFB_NA_JS=<file> runs it against another name-address-efb.js)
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
const opt = (v, iso, isoc) => `<option value="${v}" data-iso="${iso}"${isoc ? ` data-isoc="${isoc}"` : ''}>${v}</option>`;

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.setContent(`<!doctype html><html><head><meta charset="utf-8"></head><body><div class="body_efb" id="body_efb_9" data-formid="9">
    <select id="co_options" data-vid="co" data-formid="9" data-grp="g9" data-addr-part="country"><option disabled selected id="efbNotingSelected">Nothing selected</option>
      ${opt('United Kingdom', 'gb')}${opt('Iran (ایران)', 'ir')}${opt('Saudi Arabia (المملكة العربية السعودية)', 'sa')}</select>
    <select id="st_options" data-vid="st" data-formid="9" data-grp="g9" data-addr-part="state"><option disabled selected id="efbNotingSelected">Nothing selected</option>
      ${opt('England', 'ENG', 'GB')}${opt('Scotland', 'SCT', 'GB')}</select>
    <select id="ct_options" data-vid="ct" data-formid="9" data-grp="g9" data-addr-part="city"><option disabled selected id="efbNotingSelected">Nothing selected</option>
      ${opt('Belfast', 'Belfast', 'GB')}</select>
    <input id="l1_" data-vid="l1" data-formid="9" data-grp="g9" data-addr-part="line1"></div>
    <script>${fs.readFileSync(JS, 'utf8')}</script>
    <script>
      var LISTS = { ir: ['<option value="البرز (Alborz)" data-iso="alb" data-isoc="ir">البرز (Alborz)</option>', '<option value="خراسان رضوی (Razavi Khorasan)" data-iso="khr" data-isoc="ir">خراسان رضوی (Razavi Khorasan)</option>'],
        sa: ['<option value="الرياض (Riyadh)" data-iso="ryd" data-isoc="sa">الرياض (Riyadh)</option>', '<option value="المدينة المنورة (Medina)" data-iso="mdm" data-isoc="sa">المدينة المنورة (Medina)</option>'] };
      var CITIES = { khr: ['مشهد (Mashhad)', 'نیشابور (Neyshabur)'], mdm: ['المدينة المنورة (Medina)', 'ينبع (Yanbu)'] };
      document.getElementById('co_options').addEventListener('change', function (e) { // fun_check_link_state_efb → callFetchStatesPovEfb
        var cc = e.target.options[e.target.selectedIndex].dataset.iso, st = document.getElementById('st_options');
        st.innerHTML = '<option value="">Loading…</option>'; st.classList.add('is-loading'); st.disabled = true;
        setTimeout(function () { st.innerHTML = '<option selected disabled>Nothing selected</option>' + (LISTS[cc] || []).join(''); st.classList.remove('is-loading'); st.disabled = false; }, 700);
      });
      document.getElementById('st_options').addEventListener('change', function (e) { // fun_check_link_city_efb → callFetchCitiesEfb
        var s = e.target.options[e.target.selectedIndex].dataset.iso, ct = document.getElementById('ct_options');
        ct.innerHTML = '<option value="">Loading…</option>'; ct.classList.add('is-loading'); ct.disabled = true;
        setTimeout(function () { ct.innerHTML = '<option selected disabled>Nothing selected</option>' + (CITIES[s] || []).map(function (c) { return '<option value="' + c + '">' + c + '</option>'; }).join(''); ct.classList.remove('is-loading'); ct.disabled = false; }, 400);
      });
    </script></body></html>`);
  for (const [what, map, want] of [
    ['Mashhad (en)', { country: 'Iran', state: 'Razavi Khorasan', city: 'Mashhad', line1: 'Eastern Tunnel' }, ['Iran (ایران)', 'خراسان رضوی (Razavi Khorasan)', 'مشهد (Mashhad)']],
    ['Medina (ar: "السعودية" is not the list\'s name; the country comes from the province\'s ISO code SA-03)', { country: 'السعودية', state: 'منطقة المدينة المنورة', state_iso: 'SA-03', city: 'المدينة المنورة' }, ['Saudi Arabia (المملكة العربية السعودية)', 'المدينة المنورة (Medina)', 'المدينة المنورة (Medina)']],
    ['Mashhad (en, the country changes again)', { country: 'Iran', state: 'Razavi Khorasan', city: 'Mashhad' }, ['Iran (ایران)', 'خراسان رضوی (Razavi Khorasan)', 'مشهد (Mashhad)']],
    ['Medina (en, after Iran: the country changes again)', { country: 'Saudi Arabia', state: 'Medina', city: 'Medina' }, ['Saudi Arabia (المملكة العربية السعودية)', 'المدينة المنورة (Medina)', 'المدينة المنورة (Medina)']],
  ]) {
    const r = await page.evaluate((map) => window.EFBNameAddr.fill('9', 'g9', map).then((done) => {
      const t = (id) => { const e = document.getElementById(id); return e.selectedIndex >= 0 && !e.options[e.selectedIndex].disabled ? e.value : ''; };
      return { done: done.slice(), cityPick: !!done.cityPick, country: t('co_options'), state: t('st_options'), city: t('ct_options') };
    }), map);
    check(`International "Use my location", ${what}: the country, then its province (once its list loaded) and city`, r.country === want[0] && r.state === want[1] && r.city === want[2] && r.done.indexOf('state') !== -1 && r.done.indexOf('city') !== -1, r);
  }

  // fitSelect(): the chosen name fits (a fifth smaller at most), else "…" and the whole name in the title.
  await page.setContent(`<!doctype html><html dir="rtl" lang="fa"><head><meta charset="utf-8"><style>select { font-size: 17px !important; font-family: sans-serif }</style></head><body>
    <select id="a" data-addr-part="state" style="width:257px;padding:7px 35px 7px 7px"><option disabled selected>-</option><option>خراسان رضوی (Razavi Khorasan)</option><option>تهران (Tehran)</option></select>
    <select id="b" data-addr-part="state" style="width:257px;padding:7px 35px 7px 7px"><option disabled selected>-</option><option>کهگیلویه و بویراحمد (Kohgiluyeh and Boyer-Ahmad Province of Iran)</option></select>
    <select id="c" style="width:257px;padding:7px 35px 7px 7px"><option>خراسان رضوی (Razavi Khorasan)</option></select>
    <select id="d" data-addr-part="city" style="width:257px;padding:7px 35px 7px 7px;font-size:16px !important"><option disabled selected>-</option><option>خراسان رضوی (Razavi Khorasan)</option><option>تهران (Tehran)</option></select>
    <script>${fs.readFileSync(JS, 'utf8')}</script></body></html>`);
  const measure = (id) => page.evaluate((id) => {
    const e = document.getElementById(id), cs = getComputedStyle(e), c = document.createElement('canvas').getContext('2d');
    c.font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
    return { size: parseFloat(cs.fontSize), need: c.measureText(e.options[e.selectedIndex].text).width, room: e.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight), title: e.title, ell: cs.textOverflow };
  }, id);
  await page.selectOption('#a', { index: 1 });
  let m = await measure('a');
  check('fitSelect: "خراسان رضوی (Razavi Khorasan)" in a 257 px RTL select is made to fit (even against an !important size), at most a fifth smaller', m.need <= m.room && m.size >= 17 * 0.8 - 0.05 && m.size < 17, m);
  await page.selectOption('#a', { index: 2 });
  m = await measure('a');
  check('fitSelect: a short name afterwards gets the select\'s own size back', m.size === 17 && m.title === '', m);
  await page.selectOption('#b', { index: 1 });
  m = await measure('b');
  check('fitSelect: a name too long even a fifth smaller ends with "…" and keeps its whole text in the title', m.size >= 17 * 0.8 - 0.1 && m.ell === 'ellipsis' && /Kohgiluyeh/.test(m.title), m);
  await page.selectOption('#c', { index: 0 });
  m = await measure('c');
  check('fitSelect: a select that is not an address part is left alone', m.size === 17 && m.title === '', m);
  await page.selectOption('#d', { index: 1 }); await page.selectOption('#d', { index: 2 });
  m = await measure('d');
  check('fitSelect: a size the page set on the select itself comes back with a short name', m.size === 16, m);
  check('no page error', errors.length === 0, errors);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
