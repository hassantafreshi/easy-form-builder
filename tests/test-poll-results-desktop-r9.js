/**
 * QA r9 A3 (follow-up of r8 B5): poll results on a wide screen with many long choices.
 *  - At 1280 px, 10 long Arabic choices made the upright columns about 50 px wide: whole words wider than a column ran
 *    into the next label, and 10-12-line labels were cut at the bottom of a chart whose height stayed fixed (262 px).
 *  - Now, at any width, when a choice does not fit its upright column (a word wider than the column, or more than three
 *    lines), the bars lie down as on a phone, and the chart grows with the wrapped labels: nothing overlaps or is cut.
 *  - A few short choices on a wide screen keep their upright columns.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 * Run: node tests/test-poll-results-desktop-r9.js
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
  const wrapW = width >= 1000 ? 600 : 9999;
  await page.setContent(`<!doctype html><html lang="${lang === 'fa' ? 'fa-IR' : lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta name="viewport" content="width=device-width"><style>${css} body{margin:0;padding:0 16px;font-family:sans-serif;font-size:18px} ${'.wrap{max-width:' + wrapW + 'px;margin:auto;padding:0 52px}'}</style></head>
    <body><div class="wrap"><div id="c" class="efb"></div></div><script>${chartJs}</script><script>
    window.efbPollChart = { text: {} }; window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: 'bar' }]; };
    ${js}</script></body></html>`);
  await page.evaluate((a) => renderSurveyResultsChart({ survey_chart_type: 'bar', survey_results: [{ field_name: 'Q', category: 'choice', total: 15, n: 15, labels: a.labels, data: a.labels.map((x, i) => Math.max(1, 12 - i)) }], survey_labels: { title: 'Survey Results', responses: 'N' } }, document.getElementById('c'), 7), { labels });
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
    const cols = cat.axis === 'x' ? ticks.slice(1).map((t, i) => Math.abs(cat.getPixelForTick(i + 1) - cat.getPixelForTick(i))) : [];
    const lab = cat.axis === 'x' ? Math.max(...ticks.map((t) => t.lines.length)) * lh : 0;
    return { cut: cat.axis === 'x' ? Math.round(cat.bottom - cat.top - lab) : 0, ticks: ticks.map((t) => t.lines), gaps, col: Math.round(Math.abs(col)), widest: Math.round(widest), rot: cat.labelRotation, axis: cat.axis, top, bottom, area: [Math.round(ch.chartArea.top), Math.round(ch.chartArea.bottom)], h: Math.round(cv.getBoundingClientRect().height), ovf: document.documentElement.scrollWidth - innerWidth };
  });
}
(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  const errs = []; page.on('pageerror', (e) => errs.push(e.message));
  const AR10 = ['المأكولات البحرية الطازجة من سوق الميناء', 'والاستراتيجيات الوطنية للتنمية المستدامة', 'أنلزمكموها وأنتم لها كارهون', 'الرحلات الطويلة على ضفاف النهر مع العائلة', 'المعكرونة بالصلصة الحمراء والجبن',
    'الحدائق العامة والمتنزهات الكبيرة في المدينة', 'المكتبات العامة ومراكز القراءة للأطفال', 'الرياضات الجماعية في عطلة نهاية الأسبوع', 'المتاحف والمعارض الفنية والتاريخية', 'الطبخ المنزلي مع الأصدقاء والجيران'];
  let b = await bars(page, 'ar', AR10, 1280);
  check('ar 1280, 10 long choices: the bars lie down (the columns were too narrow for the words)', b.axis === 'y', { axis: b.axis, col: b.col, widest: b.widest });
  check('ar 1280: no two neighbouring labels overlap', b.axis === 'y' ? b.gaps.every((g) => g.have >= g.need) : b.widest <= b.col, b.gaps);
  check('ar 1280: the first and last labels stay inside the chart (nothing cut)', b.top >= 0 && b.bottom <= b.h && b.cut >= 0, { top: b.top, bottom: b.bottom, h: b.h, cut: b.cut });
  check('ar 1280: the chart grew taller than the fixed 262 px', b.h > 262, b.h);
  check('ar 1280: every Arabic word whole, none with a hyphen', b.ticks.every((l, i) => l.every((x) => !/-$/.test(x)) && l.join(' ').split(/\s+/).join(' ') === AR10[i]), b.ticks);
  check('ar 1280: no sideways scroll', b.ovf <= 0, b.ovf);
  const EN10 = AR10.map((s, i) => 'A long choice number ' + (i + 1) + ' about walks along the river with friends');
  b = await bars(page, 'en', EN10, 1280);
  check('en 1280, 10 long choices: lying bars, no overlap, nothing cut', b.axis === 'y' && b.gaps.every((g) => g.have >= g.need) && b.top >= 0 && b.bottom <= b.h, { axis: b.axis, gaps: b.gaps, top: b.top, bottom: b.bottom, h: b.h });
  b = await bars(page, 'fa', ['ماکارونی', 'پیتزا', 'سالاد', 'کباب', 'آش'], 1280);
  check('fa 1280, 5 short choices: the columns stay upright', b.axis === 'x' && b.rot === 0 && b.widest <= b.col && b.cut >= 0, b);
  b = await bars(page, 'en', ['Pasta', 'Pizza', 'Salad'], 1280);
  check('en 1280, 3 short choices: upright as before', b.axis === 'x' && b.rot === 0, { axis: b.axis, rot: b.rot });
  b = await bars(page, 'ar', AR10, 375);
  check('ar 375, 10 long choices: lying bars, no overlap, nothing cut (r8 B5 kept)', b.axis === 'y' && b.gaps.every((g) => g.have >= g.need) && b.top >= 0 && b.bottom <= b.h && b.ovf <= 0, { gaps: b.gaps, top: b.top, bottom: b.bottom, h: b.h });
  check('no page errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
