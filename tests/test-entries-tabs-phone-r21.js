/**
 * QA r21 O1 (decision 22): on a 375 px phone the status tabs of the Entries list ran into each other on a payment
 * form ("Payment pending" over "Closed" and "Spam"): the 44 px touch rule had replaced the tabs' own minimum width, so
 * the row squeezed each tab to 44 px while its words need up to 124 px.
 * Now a tab keeps the width of its words and the row goes on to a next line: every tab and its count is on the
 * screen, nothing is cut or covered, nothing scrolls sideways, each tab is a 44 px target with a visible focus ring.
 * In Chromium with the stylesheets of the Entries screen and the markup of renderTabs() (entries-efb.js): 320, 375,
 * 600 and 1280 px; English, Persian, Arabic and German words; left-to-right and right-to-left.
 * Run: node tests/test-entries-tabs-phone-r21.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
let pass = 0, fail = 0;
const check = (l, ok, d) => { if (ok) { pass++; console.log('[PASS] ' + l); } else { fail++; console.log('[FAIL] ' + l + (d !== undefined ? ' ' + JSON.stringify(d).slice(0, 700) : '')); } };
const dir = path.join(__dirname, '..', 'includes/admin/assets');
const js = fs.readFileSync(path.join(dir, 'js/entries-efb.js'), 'utf8');
check('renderTabs() still draws the markup this test lays out', /class="efb efb-ent-tabs" role="tablist"/.test(js) && /role="tab" class="efb efb-ent-tab\$\{on \? ' active' : ''\}"/.test(js) && /<span class="efb efb-ent-count"><bdi>/.test(js));
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] no Playwright here: the layout is not measured'); console.log(`RESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0); }
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const css = ['bootstrap.min-efb.css', 'admin-efb.css', 'entries-efb.css'].map((f) => fs.readFileSync(path.join(dir, 'css', f), 'utf8'));
const LANGS = {
  en: { rtl: false, words: ['All', 'Unread', 'Starred', 'Payment pending', 'Closed', 'Spam', 'Trash'], n: ['137', '60', '12', '12', '14', '123', '7'] },
  fa: { rtl: true, words: ['همه', 'خوانده‌نشده', 'ستاره‌دار', 'در انتظار پرداخت', 'بسته‌شده', 'هرزنامه', 'زباله‌دان'], n: ['۱۳۷', '۶۰', '۱۲', '۱۲', '۱۴', '۱۲۳', '۷'] },
  'fa, words not translated yet': { rtl: true, words: ['همه', 'Unread', 'Starred', 'Payment pending', 'Closed', 'Spam', 'Trash'], n: ['۱۳۷', '۶۰', '۱۲', '۱۲', '۱۴', '۱۲۳', '۷'] },
  ar: { rtl: true, words: ['الكل', 'غير مقروءة', 'المميّزة بنجمة', 'بانتظار الدفع', 'مغلقة', 'البريد المزعج', 'سلة المهملات'], n: ['١٣٧', '٦٠', '١٢', '١٢', '١٤', '١٢٣', '٧'] },
  de: { rtl: false, words: ['Alle', 'Ungelesen', 'Markiert', 'Zahlung ausstehend', 'Geschlossen', 'Spam', 'Papierkorb'], n: ['1.137', '60', '12', '12', '14', '123', '7'] },
};
const page = (L, on) => `<!doctype html><html dir="${L.rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{margin:0}${css.join('\n')}</style></head>
<body class="wp-admin${L.rtl ? ' rtl' : ''}"><div id="wpbody-content" style="padding:0 16px"><div class="efb efb-ent" id="efbEnt"><div class="efb efb-ent-tabs" role="tablist" aria-label="Entry status">${L.words.map((w, i) =>
  `<button type="button" role="tab" class="efb efb-ent-tab${i === on ? ' active' : ''}" id="efbEntTab-${i}" aria-selected="${i === on}" aria-controls="efbEntPanel" tabindex="${i === on ? 0 : -1}">${w} <span class="efb efb-ent-count"><bdi>${L.n[i]}</bdi></span></button>`).join('')}</div><div id="efbEntPanel" role="tabpanel">…</div></div></div></body></html>`;
const measure = () => {
  const list = document.querySelector('.efb-ent-tabs'), lr = list.getBoundingClientRect();
  const tabs = [...list.querySelectorAll('[role=tab]')].map((x) => { const r = x.getBoundingClientRect(), g = document.createRange(); g.selectNodeContents(x); const t = g.getBoundingClientRect(), c = x.querySelector('.efb-ent-count').getBoundingClientRect();
    return { l: r.left, r: r.right, t: r.top, b: r.bottom, w: r.width, h: r.height, tl: t.left, tr: t.right, cl: c.left, cr: c.right, cw: c.width, cut: x.scrollWidth > x.clientWidth + 1 }; });
  const over = [];
  for (let i = 0; i < tabs.length; i++) for (let j = i + 1; j < tabs.length; j++) { const a = tabs[i], c = tabs[j]; if (Math.min(a.b, c.b) - Math.max(a.t, c.t) > 1 && Math.min(a.tr, c.tr) - Math.max(a.tl, c.tl) > 1) over.push([i, j]); }
  return { tabs, over, list: { l: lr.left, r: lr.right, h: lr.height, sw: list.scrollWidth, cw: list.clientWidth }, page: document.documentElement.scrollWidth, win: window.innerWidth };
};
(async () => {
  const b = await launch();
  for (const w of [320, 375, 600, 1280]) {
    const p = await b.newPage({ viewport: { width: w, height: 700 } });
    for (const [name, L] of Object.entries(LANGS)) {
      const on = name === 'en' ? 0 : 5; // the list opens on "All"; "Spam" chosen in the others
      await p.route('http://efb.test/**', (r) => r.fulfill({ contentType: 'text/html; charset=utf-8', body: page(L, on) }));
      await p.goto('http://efb.test/' + w + encodeURIComponent(name));
      const m = await p.evaluate(measure), tag = `${w} px, ${name}: `;
      check(tag + 'no tab\'s words run into another tab\'s', m.over.length === 0, m.over);
      check(tag + 'every tab holds its own words and count', m.tabs.every((t) => !t.cut && t.tl >= t.l - 1 && t.tr <= t.r + 1 && t.cw > 0 && t.cl >= t.l - 1 && t.cr <= t.r + 1), m.tabs.filter((t) => t.cut));
      check(tag + 'every tab is on the screen, inside the row (nothing to scroll sideways)', m.tabs.every((t) => t.l >= m.list.l - 1 && t.r <= m.list.r + 1 && t.l >= 0 && t.r <= m.win) && m.list.sw <= m.list.cw + 1 && m.page <= m.win, { list: m.list, page: m.page });
      check(tag + 'every tab is at least 44 px high' + (w <= 576 ? ' and wide' : ''), m.tabs.every((t) => t.h >= 44 && (w > 576 || t.w >= 44)), m.tabs.map((t) => [Math.round(t.w), Math.round(t.h)]));
      if (w === 1280) check(tag + 'one line on a desktop', m.list.h < 60, m.list.h);
      // the keyboard: Tab reaches the chosen tab; each tab shows its ring whole
      await p.keyboard.press('Tab');
      const rings = await p.evaluate(() => [...document.querySelectorAll('[role=tab]')].map((x, i) => { if (i || document.activeElement !== x) x.focus(); const s = getComputedStyle(x), r = x.getBoundingClientRect(), lr = x.parentElement.getBoundingClientRect();
        return { first: i === 0 ? null : undefined, active: document.activeElement === x, style: s.outlineStyle, width: parseFloat(s.outlineWidth), off: parseFloat(s.outlineOffset), color: s.outlineColor, inside: r.left >= lr.left - 1 && r.right <= lr.right + 1 && r.top >= lr.top - 1 && r.bottom <= lr.bottom + 1 }; }));
      check(tag + 'a focused tab shows a 2 px ring that the row does not cut', rings.every((r) => r.active && r.style === 'solid' && r.width >= 2 && r.off <= 0 && r.inside && !/rgba\(0, 0, 0, 0\)|transparent/.test(r.color)), rings.filter((r) => !(r.active && r.style === 'solid' && r.width >= 2 && r.inside)));
      await p.unroute('http://efb.test/**');
    }
    await p.close();
  }
  await b.close();
  console.log(`RESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
