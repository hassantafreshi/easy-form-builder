/**
 * QA round 6 G4-3: the builder's "Compact view" and "Select fields" buttons, pressed (aria-pressed="true"), are
 * readable: text and icon at least 4.5:1 on the button, at rest, on hover and with keyboard focus, left to right and
 * right to left; pressed + hover keeps the brand blue, not purple (QA r7 B5). Pressed is also shown by a check mark (not by colour alone) and keyboard focus by a visible outline.
 * The real stylesheets in the builder's order: bootstrap.min-efb.css, admin-efb.css (+ admin-rtl-efb.css), builder-bulk-efb.css.
 *
 * Run: node tests/test-builder-view-buttons-contrast-browser.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const ROOT = path.join(__dirname, '..');
const css = (f) => fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css', f), 'utf8');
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
const html = (dir) => `<!doctype html><html dir="${dir}"><head><style>${css('bootstrap.min-efb.css')}</style><style>${css('admin-efb.css')}</style>${dir === 'rtl' ? `<style>${css('admin-rtl-efb.css')}</style>` : ''}<style>${css('builder-bulk-efb.css')}</style></head>
<body style="background:#fff;padding:20px"><button id="before">x</button><div class="efb d-flex justify-content-center mb-2 flex-wrap gap-1" id="viewToggleEfb"><div class="efb btn-group"><button type="button" class="efb btn active">Desktop</button><button type="button" class="efb btn">Mobile</button></div>
<div class="efb btn-group ms-2 efb-bulk-views" role="group"><button type="button" class="efb btn btn-sm btn-outline-primary efb-bulk-view" id="efbCompactBtn" aria-pressed="true"><i class="efb bi-list-ul" aria-hidden="true">i</i><span class="efb efb-bulk-txt">Compact view</span></button>
<button type="button" class="efb btn btn-sm btn-outline-primary efb-bulk-view" id="efbSelectModeBtn" aria-pressed="true"><i class="efb bi-check2-square" aria-hidden="true">i</i><span class="efb efb-bulk-txt">Select fields</span></button></div></div></body></html>`;
const read = (id) => {
  const L = (c) => { const m = c.match(/[\d.]+/g).map(Number); const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(m[0]) + 0.7152 * f(m[1]) + 0.0722 * f(m[2]); };
  const ratio = (a, b) => { const x = L(a), y = L(b); return Math.round((Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05) * 100) / 100; };
  const b = document.getElementById(id); const bg = getComputedStyle(b).backgroundColor;
  const after = getComputedStyle(b, '::after').content;
  return { bg, text: ratio(getComputedStyle(b.querySelector('.efb-bulk-txt')).color, bg), icon: ratio(getComputedStyle(b.querySelector('i')).color, bg), mark: after && after !== 'none' && after !== 'normal', outline: parseFloat(getComputedStyle(b).outlineWidth) || 0, outlineStyle: getComputedStyle(b).outlineStyle };
};
// The brand blue family (#263b8e and its darker hover shade): a blue hue, not the purple #6637bb (hue 262).
const blue = (c) => { const [r, g, b] = c.match(/[\d.]+/g).map(Number); const mx = Math.max(r, g, b), mn = Math.min(r, g, b); if (mx !== b || mx === mn) return false; const h = 60 * ((r - g) / (mx - mn)) + 240; return h >= 215 && h <= 240; };
(async () => {
  const browser = await launch();
  for (const dir of ['ltr', 'rtl']) {
    const p = await browser.newPage({ viewport: { width: 1280, height: 400 } });
    await p.setContent(html(dir));
    for (const id of ['efbCompactBtn', 'efbSelectModeBtn']) {
      await p.mouse.move(1, 1); await p.waitForTimeout(400);
      const r = await p.evaluate(read, id);
      t(`${dir} ${id} pressed: text >= 4.5:1`, r.text >= 4.5, r);
      t(`${dir} ${id} pressed: icon >= 4.5:1`, r.icon >= 4.5, r);
      t(`${dir} ${id} pressed: a check mark as well as colour`, r.mark, r);
      await p.hover('#' + id); await p.waitForTimeout(400);
      const h = await p.evaluate(read, id);
      t(`${dir} ${id} pressed + hover: text and icon >= 4.5:1`, h.text >= 4.5 && h.icon >= 4.5, h);
      t(`${dir} ${id} pressed + hover: stays the brand blue, not purple (QA r7 B5)`, blue(h.bg), h.bg);
      await p.mouse.move(1, 1);
      await p.focus('#before'); await p.keyboard.press('Tab'); await p.keyboard.press('Tab'); await p.keyboard.press('Tab'); if (id === 'efbSelectModeBtn') await p.keyboard.press('Tab');
      await p.waitForTimeout(400);
      const f = await p.evaluate(read, id);
      t(`${dir} ${id} pressed + keyboard focus: text and icon >= 4.5:1 and a visible outline`, f.text >= 4.5 && f.icon >= 4.5 && f.outline >= 2 && f.outlineStyle !== 'none', f);
    }
    // QA r7 B5 (G4-3): the active Desktop / Mobile pill keeps the brand blue under the pointer too.
    await p.hover('#viewToggleEfb .btn.active'); await p.waitForTimeout(400);
    const a = await p.evaluate(() => getComputedStyle(document.querySelector('#viewToggleEfb .btn.active')).backgroundColor);
    t(`${dir} active Desktop pill + hover: stays the brand blue, not purple`, blue(a), a);
    await p.close();
  }
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
