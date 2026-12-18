/**
 * QA round 6 G4-2: Settings › Localization is not a 380 px box inside the page.
 * The real admin-efb.css + l10n-settings-efb.css + l10n-settings-efb.js, 80 phrases:
 *  - at 375 px (left to right and right to left) the list is in the page flow: no inner scroll box, at least 4 phrases
 *    in view; after scrolling far down the search row and Save are still on screen (sticky);
 *  - at 375 px the floating Save never covers a row that is scrolled into view or focused, the last one too (QA r7 B5);
 *  - at 1280 px the box is up to 70 % of the window (not 380 px) and its search row stays at its top while it scrolls.
 *
 * Run: node tests/test-l10n-settings-phone-browser.js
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
const css = read('includes/admin/assets/css/admin-efb.css') + '\n' + read('includes/admin/assets/css/l10n-settings-efb.css');
const js = read('includes/admin/assets/js/l10n-settings-efb.js');
const text = { l10nSearch: 'Search phrases', l10nShown: '%1$s of %2$s phrases', l10nChangedN: 'Changed: %s' };
for (let i = 0; i < 80; i++) text['p' + i] = 'Phrase number ' + i;
const page = (dir) => `<!doctype html><html dir="${dir}"><head><meta name="viewport" content="width=device-width, initial-scale=1">
<style>body{margin:0;font:14px sans-serif;background:#f0f0f1}.d-none{display:none!important}.form-control{display:block;box-sizing:border-box;width:100%;padding:.375rem .75rem;border:1px solid #ccc}${css}</style></head>
<body><p style="height:300px">Settings</p><div class="efb tab-content" id="nav-tabContent"><div class="efb tab-pane active" id="nav-text"><div id="textList-efb" class="efb mt-2 py-2"></div></div>
<button type="button" id="save-stng-efb" class="efb btn">Save</button></div><p style="height:200px"></p>
<script>window.efb_var=${JSON.stringify({ text, rtl: dir === 'rtl' ? 1 : 0 })};${js};document.getElementById('textList-efb').innerHTML=efbL10nEfb.list(${JSON.stringify(text)});</script></body></html>`;
const measure = () => {
  const b = document.getElementById('textList-efb'); const cs = getComputedStyle(b); const br = b.getBoundingClientRect();
  const inner = b.scrollHeight > b.clientHeight + 2 && /auto|scroll/.test(cs.overflowY);
  const rows = [...b.querySelectorAll('.efb-l10n-row')].filter((r) => { const q = r.getBoundingClientRect(); return q.height > 0 && q.top >= Math.max(0, inner ? br.top : 0) && q.bottom <= Math.min(innerHeight, inner ? br.bottom : innerHeight); }).length;
  const on = (id) => { const q = document.getElementById(id).getBoundingClientRect(); const e = document.elementFromPoint(q.left + q.width / 2, q.top + q.height / 2); return q.top >= 0 && q.bottom <= innerHeight && !!e && !!e.closest('#' + id); };
  return { inner, h: Math.round(b.clientHeight), rows, search: on('efbL10nSearch'), save: on('save-stng-efb'), sideways: document.documentElement.scrollWidth > innerWidth + 1 };
};
(async () => {
  const browser = await launch();
  for (const dir of ['ltr', 'rtl']) {
    const p = await browser.newPage({ viewport: { width: 375, height: 800 } });
    await p.setContent(page(dir));
    await p.evaluate(() => window.scrollTo(0, document.querySelector('.efb-l10n-tools').getBoundingClientRect().top + scrollY - 10));
    const a = await p.evaluate(measure);
    t(`375 px ${dir}: no scroll box inside the page`, !a.inner, a);
    t(`375 px ${dir}: at least 4 phrases in view`, a.rows >= 4, a);
    await p.evaluate(() => { window.scrollBy(0, 2500); document.getElementById('textList-efb').scrollTop = 2500; });
    const b = await p.evaluate(measure);
    t(`375 px ${dir}: far down the list the search is still on screen`, b.search, b);
    t(`375 px ${dir}: far down the list Save is still on screen`, b.save, b);
    t(`375 px ${dir}: no sideways scroll`, !b.sideways, b);
    // QA r7 B5 (G4-2): the floating Save never sits on the row a person scrolls to or tabs into (the last one too).
    const under = await p.evaluate(async () => {
      const rows = [...document.querySelectorAll('#textList-efb .efb-l10n-row')], s = document.getElementById('save-stng-efb'), out = [];
      const hit = (r) => { const q = r.getBoundingClientRect(), b = s.getBoundingClientRect(); return q.bottom > b.top && q.top < b.bottom; };
      for (const r of rows.slice(-3)) { window.scrollTo(0, 0); r.scrollIntoView({ block: 'end' }); await new Promise((z) => setTimeout(z, 50)); if (hit(r)) out.push('scroll ' + r.textContent.trim().slice(0, 20)); }
      for (const r of rows.slice(-3)) { window.scrollTo(0, 0); const i = r.querySelector('input,textarea'); if (i) { i.focus(); await new Promise((z) => setTimeout(z, 50)); if (hit(r)) out.push('focus ' + r.textContent.trim().slice(0, 20)); } }
      return out;
    });
    t(`375 px ${dir}: Save does not cover the last rows when they are scrolled to or focused`, under.length === 0, under);
    await p.close();
  }
  const d = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await d.setContent(page('ltr'));
  await d.evaluate(() => window.scrollTo(0, 300));
  const c = await d.evaluate(measure);
  t('1280 px: the box is taller than 380 px and at most 70 % of the window', c.h > 380 && c.h <= 630, c);
  await d.evaluate(() => { document.getElementById('textList-efb').scrollTop = 1500; });
  const e = await d.evaluate(measure);
  t('1280 px: the search row stays at the top of the box while it scrolls', e.search, e);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
