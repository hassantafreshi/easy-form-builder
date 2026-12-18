/**
 * QA round 7 B5 (G4-9): the note on what deleting the plugin does with the data looks like a warning when it deletes
 * (Settings › Privacy › "Delete all data when the plugin is deleted" on), and like information when it keeps the data.
 * The real deactivation-feedback-efb.css; the markup of Deactivation_Feedback::render_modal_efb() and
 * Privacy::uninstall_note_html(). Checks: amber warning look (not the blue info look), an icon as well as colour,
 * text at least 4.5:1, left to right and right to left.
 *
 * Run: node tests/test-uninstall-note-style-browser.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const ROOT = path.join(__dirname, '..');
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
const css = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/deactivation-feedback-efb.css'), 'utf8');
const php = fs.readFileSync(path.join(ROOT, 'includes/class-Emsfb-deactivation-feedback.php'), 'utf8');
// The dialog's paragraph takes the warning class from the same setting as the note inside it.
t('render_modal_efb(): the paragraph gets efb-deactivate-data-warn while the setting deletes the data', /efb-deactivate-data<\?php[^\n]*?deletes_data_on_uninstall\(\) \? . efb-deactivate-data-warn/.test(php));
const note = (on) => `<p class="efb-deactivate-data${on ? ' efb-deactivate-data-warn' : ''}" dir="auto"><span class="efb-uninstall-note" data-efb-delete-data="${on ? 1 : 0}">${on ? '<strong>Deleting this plugin also deletes all its forms, entries and uploaded files.</strong>' : 'Deleting this plugin keeps your forms, entries and uploaded files.'} <a href="#">Privacy settings</a></span></p>`;
const page = (dir) => `<!doctype html><html dir="${dir}"><head><style>body{font:13px sans-serif;background:#fff}${css}</style></head><body><div id="keep">${note(false)}</div><div id="del">${note(true)}</div></body></html>`;
const read = () => {
  const L = (c) => { const m = c.match(/[\d.]+/g).map(Number); const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(m[0]) + 0.7152 * f(m[1]) + 0.0722 * f(m[2]); };
  const ratio = (a, b) => Math.round((Math.max(L(a), L(b)) + 0.05) / (Math.min(L(a), L(b)) + 0.05) * 100) / 100;
  const one = (id) => { const p = document.querySelector('#' + id + ' p'); const cs = getComputedStyle(p); const before = getComputedStyle(p, '::before').content;
    return { bg: cs.backgroundColor, edge: cs.borderInlineStartColor, text: ratio(cs.color, cs.backgroundColor), link: ratio(getComputedStyle(p.querySelector('a')).color, cs.backgroundColor), icon: !!before && before !== 'none' && before !== 'normal' }; };
  return { keep: one('keep'), del: one('del') };
};
(async () => {
  const browser = await launch();
  for (const dir of ['ltr', 'rtl']) {
    const p = await browser.newPage({ viewport: { width: 600, height: 300 } });
    await p.setContent(page(dir));
    const r = await p.evaluate(read);
    t(`${dir}: "keeps" stays the blue information note`, r.keep.edge === 'rgb(34, 113, 177)' && r.keep.bg === 'rgb(240, 246, 252)', r.keep);
    t(`${dir}: "deletes" is a warning, not the information look`, r.del.bg !== r.keep.bg && r.del.edge !== r.keep.edge && r.del.edge === 'rgb(219, 166, 23)', r.del);
    t(`${dir}: "deletes" shows a warning icon as well as colour`, r.del.icon && !r.keep.icon, r);
    t(`${dir}: both notes' text and link >= 4.5:1`, r.keep.text >= 4.5 && r.del.text >= 4.5 && r.keep.link >= 4.5 && r.del.link >= 4.5, r);
    await p.close();
  }
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
