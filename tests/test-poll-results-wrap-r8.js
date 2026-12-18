/**
 * QA r8 B5 (follow-up of r7 C4): poll results on a 375 px phone with long choices.
 *  - The lying bars' area grows with the wrapped label lines: before, each choice had a fixed 36 px row, so a choice
 *    that wrapped to three or more lines ran into the next one. Now no two neighbouring labels overlap.
 *  - A Persian or Arabic word is never broken with a hyphen (a cut changes the letters' joined shapes and a hyphen is
 *    not how these scripts break); a too long Persian word may break only at its zero-width non-joiner, else it stays
 *    whole. Latin words keep the hyphen break of r7 C4.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 * Run: node tests/test-poll-results-wrap-r8.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 900) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
const chartFile = path.join(ROOT, 'public/assets/js/vendor/chart.umd.min.js');
if (!fs.existsSync(chartFile)) { console.log('[SKIP] Chart.js is not fetched (public/assets/js/vendor/chart.umd.min.js)'); console.log('\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
const chartJs = fs.readFileSync(chartFile, 'utf8');
const css = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/bootstrap.min-efb.css'), 'utf8');
const js = fs.readFileSync(path.join(ROOT, 'public/assets/js/poll-chart-efb.js'), 'utf8');
const AR = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/;

async function bars(page, lang, labels, width) {
  const rtl = lang !== 'en';
  await page.setViewportSize({ width: width || 375, height: 1600 });
  await page.setContent(`<!doctype html><html lang="${lang === 'fa' ? 'fa-IR' : lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta name="viewport" content="width=device-width"><style>${css} body{margin:0;padding:0 16px;font-family:sans-serif;font-size:18px} .wrap{max-width:600px;margin:auto;padding:0 52px}</style></head>
    <body><div class="wrap"><div id="c" class="efb"></div></div><script>${chartJs}</script><script>
    window.efbPollChart = { text: {} }; window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: 'bar' }]; };
    ${js}</script></body></html>`);
  await page.evaluate((a) => renderSurveyResultsChart({ survey_chart_type: 'bar', survey_results: [{ field_name: 'Q', category: 'choice', total: 15, n: 15, labels: a.labels, data: [5, 4, 3, 2, 1, 1].slice(0, a.labels.length) }], survey_labels: { title: 'Survey Results', responses: 'N' } }, document.getElementById('c'), 7), { labels });
  await page.waitForTimeout(800);
  return page.evaluate(() => {
    const cv = document.querySelector('.survey-chart-item canvas'), ch = Chart.getChart(cv);
    const cat = Object.values(ch.scales).find((x) => x.type === 'category');
    const lh = Chart.helpers.toFont(cat.options.ticks.font).lineHeight;
    const ticks = cat.ticks.map((t, i) => ({ lines: [].concat(t.label), y: cat.getPixelForTick(i) }));
    const gaps = ticks.slice(1).map((t, i) => ({ need: Math.round(((ticks[i].lines.length + t.lines.length) / 2) * lh), have: Math.round(t.y - ticks[i].y) }));
    const top = ticks.length ? Math.round(ticks[0].y - (ticks[0].lines.length / 2) * lh) : 0;
    const last = ticks[ticks.length - 1];
    const bottom = last ? Math.round(last.y + (last.lines.length / 2) * lh) : 0;
    const c2 = cv.getContext('2d'); c2.font = Chart.helpers.toFont(cat.options.ticks.font).string;
    const col = cat.ticks.length > 1 ? cat.getPixelForTick(1) - cat.getPixelForTick(0) : cat.width;
    const widest = Math.max(...[].concat(...ticks.map((t) => t.lines)).map((l) => c2.measureText(l).width));
    return { ticks: ticks.map((t) => t.lines), gaps, col: Math.round(Math.abs(col)), widest: Math.round(widest), rot: cat.labelRotation, axis: cat.axis, top, bottom, area: [Math.round(ch.chartArea.top), Math.round(ch.chartArea.bottom)], h: Math.round(cv.getBoundingClientRect().height), ovf: document.documentElement.scrollWidth - innerWidth };
  });
}
(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  const errs = []; page.on('pageerror', (e) => errs.push(e.message));
  const EN = ['Pasta', 'A long walk along the river with friends and family on a quiet Sunday morning', 'Fish and seafood from the market by the harbour every Friday evening', 'Pizza'];
  let b = await bars(page, 'en', EN);
  check('en 375: long choices wrap to several lines (the case of the report)', b.ticks.some((l) => l.length >= 3), b.ticks);
  check("en 375: no two neighbouring labels overlap", b.gaps.every((g) => g.have >= g.need), b);
  check('en 375: the first and last labels stay inside the chart', b.top >= 0 && b.bottom <= b.h, b);
  check('en 375: the words come in full and in order', b.ticks.map((l) => l.join(' ').replace(/-\s?/g, '')).every((s, i) => s.replace(/\s/g, '') === EN[i].replace(/\s/g, '')), b.ticks);
  const FA = ['ماکارونی', 'گشت‌وگذار طولانی کنار رودخانه با دوستان و خانواده در صبح آرام جمعه', 'بین‌المللی‌سازی‌شده‌ها', 'پیتزا'];
  b = await bars(page, 'fa', FA);
  check('fa 375: no two neighbouring labels overlap', b.gaps.every((g) => g.have >= g.need), b.gaps);
  check('fa 375: no Persian word is broken with a hyphen', b.ticks.every((l) => l.every((x) => !(AR.test(x) && /-$/.test(x)))), b.ticks);
  check('fa 375: every Persian word is whole (a break only at a zero-width non-joiner)', b.ticks.every((l, i) => l.join('').replace(/\s/g, '') === FA[i].replace(/\s/g, '')), b.ticks);
  check('fa 375: no sideways scroll', b.ovf <= 0, b.ovf);
  const AR_L = ['المعكرونة', 'المأكولات البحرية الطازجة من سوق الميناء كل يوم جمعة في المساء مع العائلة', 'والاستراتيجيات', 'البيتزا'];
  b = await bars(page, 'ar', AR_L);
  check('ar 375: no two neighbouring labels overlap', b.gaps.every((g) => g.have >= g.need), b.gaps);
  check('ar 375: no Arabic word is broken (no hyphen, every word whole)', b.ticks.every((l, i) => l.every((x) => !/-$/.test(x)) && l.join(' ').split(/\s+/).join(' ') === AR_L[i]), b.ticks);
  b = await bars(page, 'en', EN, 1280);
  // R9 A3: a choice that needs more than three lines in its upright column makes the bars lie down (any width).
  const whole = (x) => (x.axis === 'x' && x.rot === 0 && x.widest <= x.col) || (x.axis === 'y' && x.gaps.every((g) => g.have >= g.need) && x.top >= 0 && x.bottom <= x.h);
  check('en 1280: each choice in full, upright in its own column or lying when a column is too narrow (nothing cut at the edge)', whole(b), b);
  b = await bars(page, 'fa', FA, 1280);
  check('fa 1280: the same in RTL, with whole Persian words', whole(b) && b.ticks.every((l, i) => l.join('').replace(/\s/g, '') === FA[i].replace(/\s/g, '')), b);
  check('no page errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
