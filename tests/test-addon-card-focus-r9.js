/**
 * QA r9 A5 (critic r8, low): the buttons of an add-on card (Install / Pro / Remove! and the Help link, admin-efb.js
 * Add-ons page) had no visible focus: Bootstrap's ring was taken away and nothing replaced it, so a keyboard user
 * could not see where they were (decision 22).
 * In Chromium with the CSS the Add-ons page loads (bootstrap.min-efb.css, style-efb.css, admin-efb.css): each card
 * button, reached with Tab, shows an outline of 2px or more whose colour stands out from the card (3:1, WCAG 1.4.11),
 * in LTR and RTL; a mouse click shows none (only :focus-visible).
 * Run: node tests/test-addon-card-focus-r9.js
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d).slice(0, 600) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const css = ['bootstrap.min-efb.css', 'style-efb.css', 'admin-efb.css'].map((f) => fs.readFileSync(path.join(__dirname, '..', 'includes/admin/assets/css', f), 'utf8'));
const lum = (c) => { const m = c.match(/[\d.]+/g).slice(0, 3).map(Number).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * m[0] + 0.7152 * m[1] + 0.0722 * m[2]; };
const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
(async () => {
  const b = await launch();
  const page = await b.newPage({ viewport: { width: 1280, height: 800 } });
  for (const rtl of [false, true]) {
    const card = (color, label) => `<div class="efb tag mt-0 mb-2 col ${rtl ? 'rtl-text' : ''}"><div class="efb card efb"><div class="efb card-body"><h5 class="efb card-title">Card</h5>
      <a class="efb float-end btn addons mb-1 efb ${color} btn-lg float-end btn-r" role="button" tabindex="0">${label}</a>
      <a class="efb float-end btn mx-1 efb rounded-pill border-danger text-danger efb-addon-help" href="#h" target="_blank">Help</a></div></div></div>`;
    const html = `<!doctype html><html dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><style>${css.join('\n')}</style></head><body class="wp-admin"><div id="wpbody-content"><div class="efb row">
      ${card('btn-primary', 'Install')}${card('btn-warning', 'Pro')}${card('btn-secondary', 'Remove!')}</div></div></body></html>`;
    await page.route('http://efb.test/**', (r) => r.fulfill({ contentType: 'text/html; charset=utf-8', body: html }));
    await page.goto('http://efb.test/');
    const n = await page.evaluate(() => document.querySelectorAll('#wpbody-content a').length);
    const seen = [];
    for (let i = 0; i < n; i++) {
      await page.keyboard.press('Tab');
      await page.waitForTimeout(400); // .btn's colour transition ends
      seen.push(await page.evaluate(() => { const e = document.activeElement; const cs = getComputedStyle(e); let bg = 'rgb(255, 255, 255)', p = e.parentElement;
        while (p) { const c = getComputedStyle(p).backgroundColor; if (c && !/rgba\(0, 0, 0, 0\)|transparent/.test(c)) { bg = c; break; } p = p.parentElement; }
        return { t: e.textContent.trim(), style: cs.outlineStyle, w: parseFloat(cs.outlineWidth), color: cs.outlineColor, bg }; }));
    }
    const dir = rtl ? 'RTL' : 'LTR';
    seen.forEach((s) => check(`${dir}: "${s.t}" reached with Tab shows a ring (2px or more, ${s.color} on ${s.bg}, 3:1 or more)`, s.style !== 'none' && s.w >= 2 && !/rgba\(.*, 0\)$/.test(s.color) && ratio(s.color, s.bg) >= 3, s));
    await page.mouse.click(5, 5);
    await page.click('#wpbody-content a.addons');
    const m = await page.evaluate(() => { const e = document.activeElement; return { fv: e.matches(':focus-visible'), style: getComputedStyle(e).outlineStyle }; });
    check(`${dir}: a mouse click shows no ring (only keyboard focus does)`, !m.fv || m.style === 'none', m);
    await page.unroute('http://efb.test/**');
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
