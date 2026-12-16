/**
 * QA round 6 G4-10: Settings › General › "Theme compatibility" looks and works like the other settings of the tab
 * (Location picker, Development Mode): a card title with its icon, the explanation under it, and the same switch
 * (button.btn-toggle with aria-pressed and a label), not a smaller check box hidden in a closed section. Kept: the
 * setting key (legacy_link_buttons), the OceanWP note, the administrator-only note and efb_compat_settings_patch_efb()
 * (never saved + untouched = nothing stored). The real stylesheets, left to right and right to left, 1280 and 375 px.
 *
 * Run: node tests/test-compat-setting-style-browser.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const ROOT = path.join(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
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
const css = ['bootstrap.min-efb.css', 'admin-efb.css'].map((f) => `<style>${read('includes/admin/assets/css/' + f)}</style>`).join('');
const rtlCss = `<style>${read('includes/admin/assets/css/admin-rtl-efb.css')}</style>`;
// The sibling exactly as list_form-efb.js draws it (Location picker).
const sibling = (mx, mx4) => `<h5 class="efb  card-title mt-3 mobile-title" id="sibT"><i class="efb  m-3 bi-pin-map-fill mobile-text"></i>Location picker</h5>
<p class="efb  ${mx} mobile-text" id="sibP">Explanation of the location picker.</p>
<div class="efb card-body mx-0 py-1 ${mx4}"><button type="button" id="osLocationPicker_emsFormBuilder" data-state="off" data-name="disabled" class="efb mx-0 btn h-s-efb  btn-toggle " data-toggle="button" aria-pressed="false" autocomplete="off"><div class="efb handle"></div></button>
<label class="efb form-check-label fs-6 efb mx-2 my-3" for="osLocationPicker_emsFormBuilder">Use the location picker</label></div>`;
const page = (dir, mobile, can, auto, settings) => `<!doctype html><html dir="${dir}" lang="${dir === 'rtl' ? 'fa' : 'en'}"><head>${css}${dir === 'rtl' ? rtlCss : ''}</head>
<body class="${dir === 'rtl' ? 'rtl' : ''}" style="background:#fff;margin:0"><div class="efb card" id="tab" style="max-width:100%">${sibling(mobile ? 'mx-1' : 'mx-5', mobile ? 'mx-1' : 'mx-4')}<div id="host"></div></div>
<script>window.efb_var = { text: {}, privacy: { can_manage: ${can} }, legacy_btn_auto: ${auto ? 1 : 0}, rtl: ${dir === 'rtl' ? 1 : 0} };</script>
<script>${read('includes/admin/assets/js/a11y-check-efb.js')}</script>
<script>document.getElementById('host').innerHTML = window.efb_compat_settings_html_efb(${JSON.stringify(settings)}, '${mobile ? 'mx-1' : 'mx-4'}');</script></body></html>`;

(async () => {
  const browser = await launch();
  for (const dir of ['ltr', 'rtl']) {
    for (const w of [1280, 375]) {
      const tag = `${dir} ${w}`;
      const p = await browser.newPage({ viewport: { width: w, height: 900 } });
      await p.setContent(page(dir, w < 600, true, false, {}));
      const r = await p.evaluate(() => {
        const q = (s) => document.querySelector(s);
        const h = q('#host h5.card-title'), b = q('#host #legacyLinkBtn_efb'), lab = q('#host label[for="legacyLinkBtn_efb"]'), help = q('#host #legacyLinkBtnHelp_efb');
        const sb = q('#osLocationPicker_emsFormBuilder'), sl = q('label[for="osLocationPicker_emsFormBuilder"]'), st = q('#sibT'), sp = q('#sibP');
        const cs = (e, k) => (e ? getComputedStyle(e)[k] : null);
        const rect = (e) => (e ? e.getBoundingClientRect() : null);
        return {
          details: !!q('#host details'),
          title: !!h && !!h.querySelector('i.bi-palette') && /Theme compatibility/.test(h.textContent),
          titleFont: [cs(h, 'fontSize'), cs(st, 'fontSize'), cs(h, 'fontWeight'), cs(st, 'fontWeight')],
          helpP: !!help && help.tagName === 'P' && /real buttons/.test(help.textContent), helpFont: [cs(help, 'fontSize'), cs(sp, 'fontSize')],
          sw: !!b && b.tagName === 'BUTTON' && b.classList.contains('btn-toggle') && b.getAttribute('aria-pressed') === 'false',
          swSize: b && sb ? [Math.round(rect(b).width), Math.round(rect(b).height), Math.round(rect(sb).width), Math.round(rect(sb).height)] : null,
          label: !!lab && /Use links/.test(lab.textContent), labelFont: [cs(lab, 'fontSize'), cs(sl, 'fontSize')],
          described: b ? (b.getAttribute('aria-describedby') || '').split(' ').indexOf('legacyLinkBtnHelp_efb') !== -1 : false,
          // the switch starts at the same inline edge as the sibling's
          edge: b && sb ? Math.abs((document.dir === 'rtl' ? rect(b).right - rect(sb).right : rect(b).left - rect(sb).left)) : 999,
          hscroll: document.documentElement.scrollWidth > innerWidth + 1,
        };
      });
      t(`${tag}: not a closed <details> any more`, r.details === false);
      t(`${tag}: a card title with the palette icon, as big and bold as the sibling's`, r.title && r.titleFont[0] === r.titleFont[1] && r.titleFont[2] === r.titleFont[3], r.titleFont);
      t(`${tag}: the explanation is a paragraph the size of the sibling's`, r.helpP && r.helpFont[0] === r.helpFont[1], r.helpFont);
      t(`${tag}: the same switch (button.btn-toggle, aria-pressed=false) and size as the sibling's`, r.sw && r.swSize && r.swSize[0] === r.swSize[2] && r.swSize[1] === r.swSize[3], r.swSize);
      t(`${tag}: a label the size of the sibling's, and the explanation tied to the switch`, r.label && r.labelFont[0] === r.labelFont[1] && r.described, r.labelFont);
      t(`${tag}: the switch lines up with the sibling's`, r.edge <= 1, r.edge);
      t(`${tag}: no sideways scroll`, !r.hscroll);
      // Click and keyboard.
      await p.click('#legacyLinkBtn_efb', { timeout: 2000 }).catch(() => {});
      let s = await p.evaluate(() => [document.getElementById('legacyLinkBtn_efb').getAttribute('aria-pressed'), document.getElementById('legacyLinkBtn_efb').classList.contains('active'), JSON.stringify(window.efb_compat_settings_patch_efb())]);
      t(`${tag}: a click turns it on once (aria-pressed, active) and the patch stores "1"`, s[0] === 'true' && s[1] === true && s[2] === '{"legacy_link_buttons":"1"}', s);
      await p.focus('#legacyLinkBtn_efb'); await p.keyboard.press('Space');
      s = await p.evaluate(() => [document.getElementById('legacyLinkBtn_efb').getAttribute('aria-pressed'), JSON.stringify(window.efb_compat_settings_patch_efb())]);
      t(`${tag}: Space turns it off again; untouched (back to the default) stores nothing`, s[0] === 'false' && s[1] === '{}', s);
      if (w === 1280) await p.screenshot({ path: path.join(require('os').tmpdir(), `efb-compat-${dir}.png`) });
      await p.close();
    }
  }
  // Saved on, administrator.
  let p = await browser.newPage();
  await p.setContent(page('ltr', false, true, false, { legacy_link_buttons: '1' }));
  let s = await p.evaluate(() => [document.getElementById('legacyLinkBtn_efb').getAttribute('aria-pressed'), JSON.stringify(window.efb_compat_settings_patch_efb())]);
  t('saved on: shown on; Save keeps "1"', s[0] === 'true' && s[1] === '{"legacy_link_buttons":"1"}', s);
  await p.close();
  // OceanWP default, never saved.
  p = await browser.newPage();
  await p.setContent(page('ltr', false, true, true, {}));
  s = await p.evaluate(() => [document.getElementById('legacyLinkBtn_efb').getAttribute('aria-pressed'), !!document.getElementById('legacyLinkBtnAuto_efb'), JSON.stringify(window.efb_compat_settings_patch_efb())]);
  t('OceanWP, never saved: on, with its note, and an untouched Save stores nothing', s[0] === 'true' && s[1] === true && s[2] === '{}', s);
  await p.close();
  // Not an administrator.
  p = await browser.newPage();
  await p.setContent(page('rtl', true, false, false, {}));
  s = await p.evaluate(() => { const b = document.getElementById('legacyLinkBtn_efb'); return [b.disabled, !!document.getElementById('legacyLinkBtnNote_efb'), (b.getAttribute('aria-describedby') || '').indexOf('legacyLinkBtnNote_efb') !== -1, JSON.stringify(window.efb_compat_settings_patch_efb())]; });
  t('not an administrator: the switch is disabled, the note says why, nothing is stored', s[0] === true && s[1] && s[2] && s[3] === '{}', s);
  await p.close();
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
