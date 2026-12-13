/**
 * QA fix (public poll results): "Responses: N" summed the answers of every question (3 questions answered by 5
 * people said 15). The server now sends each result's n (the number of entries that count) and poll-chart-efb.js
 * shows it; without n (an older server) it shows the largest per-question total, never the sum. The ranking results
 * table is readable on a 375 px phone: every column inside its box, and its box scrolls (never the page) when a long
 * choice still needs more room.
 *
 * In Chromium: bootstrap.min-efb.css + poll-chart-efb.js, renderSurveyResultsChart() with the chart type "stats"
 * (no Chart.js needed) at 1280 and 375 px; at 375 the theme's gutters and the form's padding leave the card about 240 px
 * (a block theme at 18 px, as the QA page).
 *
 * Run: node tests/test-poll-results-browser.js   (EFB_CHROMIUM=/path/to/chrome to pick a build)
 */
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
let pass = 0, fail = 0;
const check = (label, ok, detail) => {
  if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); }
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
const css = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/bootstrap.min-efb.css'), 'utf8');
const js = fs.readFileSync(path.join(ROOT, 'public/assets/js/poll-chart-efb.js'), 'utf8');
const stat = (name, total, n) => Object.assign({ field_name: name, category: 'choice', total: total, labels: ['A', 'B'], data: [total - 1, 1] }, n === undefined ? {} : { n: n });
const rank = (n) => Object.assign({ field_name: 'Rank the fruits', category: 'ranking', total: 5, labels: ['Apple', 'Banana', 'Cherry'], borda: [10, 9, 5], avg: [1.75, 1.88, 2.38], ranked: [4, 4, 4] }, n === undefined ? {} : { n: n });

async function render(page, width, data, dir) {
  await page.setViewportSize({ width: width, height: 900 });
  await page.setContent(`<!doctype html><html lang="${dir === 'rtl' ? 'fa-IR' : 'en'}" dir="${dir || 'ltr'}"><head><meta name="viewport" content="width=device-width"><style>${css} body{margin:0;padding:0 16px;font-family:sans-serif;font-size:18px} .wrap{max-width:600px;margin:auto;padding:0 20px}</style></head>
    <body><div class="wrap"><div id="c" class="efb"></div></div><script>
    window.efbPollChart = { text: { rnkChoice: 'Choice', rnkBorda: 'Points', rnkAvg: 'Average rank', rnkTimes: 'Ranked by' } };
    window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: 'stats' }]; };
    ${js}
    </script></body></html>`);
  const err = await page.evaluate((d) => { try { renderSurveyResultsChart(d, document.getElementById('c'), 7); return ''; } catch (e) { return String(e && e.message); } }, data);
  if (err) return { error: err };
  return page.evaluate(() => {
    const p = document.querySelector('.survey-results-header p');
    const tw = document.querySelector('.survey-chart-item table');
    const box = tw ? tw.parentElement : null;
    const ths = tw ? Array.from(tw.querySelectorAll('thead th')) : [];
    const cells = tw ? Array.from(tw.querySelectorAll('tbody th, tbody td')) : [];
    const br = box ? box.getBoundingClientRect() : null;
    return {
      responses: p ? p.textContent.trim() : '',
      pageScroll: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      boxOverflowX: box ? getComputedStyle(box).overflowX : '',
      colsInside: br ? cells.length > 0 && cells.every((c) => { const r = c.getBoundingClientRect(); return r.left >= br.left - 1 && r.right <= br.right + 1; }) : false,
      tableFits: tw ? tw.scrollWidth <= box.clientWidth + 1 : false,
      labelled: tw ? Array.from(tw.querySelectorAll('tbody td')).every((td) => { const thv = ths[td.cellIndex]; return getComputedStyle(td, '::before').content.indexOf(td.dataset.label || '#') !== -1 || (thv && thv.getBoundingClientRect().width > 1); }) : false,
      cols: ths.map((th) => th.textContent),
      statNums: Array.from(document.querySelectorAll('.survey-chart-item .stat-item')).map((x) => x.textContent.replace(/\s+/g, ' ').trim()),
    };
  });
}

(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  page.on('pageerror', (e) => check('no page error', false, e.message));
  let s = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [stat('Q1', 5, 5)], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('the "stats" chart type draws its cards (renderStatsCard read a variable of another function and threw)', !s.error, s);
  // QA round 4: a choice result carries total (its count is undefined): the card said "undefined Responses".
  check('the "stats" card of a choice question shows its total: "5 Responses" (it said "undefined Responses")', s.statNums && s.statNums[0] === '5 Responses', s.statNums);
  check('... and no "0 Avg Length" card for a choice question (only text answers have a length)', s.statNums && s.statNums.length === 1, s.statNums);
  s = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [{ field_name: 'Age', category: 'numeric', count: 3, average: 30, min: 20, max: 40, n: 4 }], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('the "stats" card of a number question keeps its count: "3 Responses"', s.statNums && s.statNums[0] === '3 Responses', s.statNums);
  s = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [{ field_name: 'Empty', category: 'choice', labels: [], data: [] }], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('the "stats" card without a count or total shows 0, never "undefined"', s.statNums && s.statNums[0] === '0 Responses', s.statNums);
  let r = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [stat('Q1', 5, 5), stat('Q2', 5, 5), rank(5)], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('3 questions answered by 5 people: "Responses: 5" (it said 15, the sum of the answers)', r.responses === 'Responses: 5', r);
  r = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [stat('Q1', 5, 6), stat('Q2', 4, 6)], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('an optional question skipped by some: the number of entries (n = 6), not a question\'s total', r.responses === 'Responses: 6', r);
  r = await render(page, 1280, { survey_chart_type: 'stats', survey_results: [stat('Q1', 5), stat('Q2', 4), stat('Q3', 3)], survey_labels: { title: 'Survey Results', responses: 'Responses' } });
  check('an older server without n: the largest question total (5), never the sum (12)', r.responses === 'Responses: 5', r);
  for (const dir of ['ltr', 'rtl']) {
    r = await render(page, 375, { survey_chart_type: 'stats', survey_results: [rank(5)], survey_labels: { title: 'Survey Results', responses: 'Responses' } }, dir);
    check(`375 px ${dir}: every choice and number of the ranking results is inside its box, each number with its heading`, r.colsInside && r.tableFits && r.labelled && r.cols.length === 4, r);
    r = await render(page, 375, { survey_chart_type: 'stats', survey_results: [Object.assign(rank(5), { labels: ['Apple', 'Banana', 'Cherry'], field_name: 'میوه‌ها' })], survey_labels: { title: 'نتایج', responses: 'پاسخ‌ها' } }, dir);
    check(`375 px ${dir}: still inside with Persian text`, r.colsInside && r.tableFits, r);
    check(`375 px ${dir}: the page itself never scrolls sideways; the table's box scrolls if it must`, r.pageScroll <= 0 && r.boxOverflowX === 'auto', r);
  }
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
