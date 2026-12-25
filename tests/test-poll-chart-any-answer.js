/**
 * The survey results are drawn by what each question measured, not only by the chart type of the form: a form set to
 * "bar" or "pie" (the two the builder offers) with a matrix, number or text question left an empty card and stopped
 * with "Cannot read properties of undefined (reading 'length')", and the questions after it were not shown.
 * Now a matrix shows its rows with their average, a number / text question its figures, a date question its months, and
 * the questions around them stay. en, fa and ar, 1280 and 375 px; stored text is never run as markup.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 * Run: node tests/test-poll-chart-any-answer.js   (EFB_SHOTS=<folder> keeps pictures)
 */
'use strict';
const fs = require('fs'), path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..'), read = (f) => fs.readFileSync(path.join(ROOT, f), 'utf8');
let pass = 0, fail = 0;
const check = (label, ok, detail) => { if (ok) { pass++; console.log('[PASS] ' + label); } else { fail++; console.log('[FAIL] ' + label + (detail !== undefined ? ' ' + JSON.stringify(detail).slice(0, 700) : '')); } };
async function launch() {
  if (process.env.EFB_CHROMIUM) return chromium.launch({ executablePath: process.env.EFB_CHROMIUM });
  try { return await chromium.launch(); } catch (e) {
    const base = process.env.PLAYWRIGHT_BROWSERS_PATH || '/opt/pw-browsers';
    const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter((d) => /^chromium_headless_shell-\d+$/.test(d)).sort().reverse() : [];
    for (const d of dirs) { const exe = path.join(base, d, 'chrome-headless-shell-linux64', 'chrome-headless-shell'); if (fs.existsSync(exe)) return chromium.launch({ executablePath: exe }); }
    throw e;
  }
}
if (!fs.existsSync(path.join(ROOT, 'public/assets/js/vendor/chart.umd.min.js'))) { console.log('[SKIP] Chart.js is not fetched'); console.log('\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
const chartJs = read('public/assets/js/vendor/chart.umd.min.js'), css = read('includes/admin/assets/css/bootstrap.min-efb.css'), js = read('public/assets/js/poll-chart-efb.js');
const L = {
  en: ['en-US', 'ltr', 'Average', 'Responses', ['Delivery speed', 'Packing & care']],
  fa: ['fa-IR', 'rtl', 'میانگین', 'پاسخ‌ها', ['سرعت تحویل', 'بسته‌بندی']],
  ar: ['ar', 'rtl', 'المتوسط', 'الردود', ['سرعة التوصيل', 'التغليف']],
};
(async () => {
  const b = await launch();
  for (const [k, [html, dir, avg, resp, rows]] of Object.entries(L)) for (const type of ['bar', 'pie']) for (const w of [1280, 375]) {
    const page = await b.newPage({ viewport: { width: w, height: 1500 } }), errs = [];
    page.on('pageerror', (e) => errs.push(e.message)); page.on('dialog', (d) => { errs.push('dialog'); d.dismiss(); });
    await page.setContent(`<!doctype html><html lang="${html}" dir="${dir}"><head><meta name="viewport" content="width=device-width"><style>${css}</style></head><body><div id="c" class="efb" style="max-width:645px"></div>
      <script>${chartJs}</script><script>window.efbPollChart=${JSON.stringify({ text: { pcResponses: resp, pcAverage: avg } })};window.get_structure_by_form_id_efb=()=>[{type:'form',survey_chart_type:'${type}'}];${js}</script></body></html>`);
    await page.evaluate(([rows, resp]) => renderSurveyResultsChart({ survey_chart_type: 'none', survey_results: [
      { field_id: 'a', field_name: 'Rate us', category: 'matrix', n: 4, rows: [{ name: rows[0], average: 4.25, count: 4 }, { name: rows[1], average: 3, count: 3 }, { name: '<img src=x onerror=alert(1)>', average: 1, count: 1 }] },
      { field_id: 'b', field_name: 'Age', category: 'numeric', n: 4, count: 4, average: 30, min: 20, max: 40, sum: 120 },
      { field_id: 'c', field_name: 'Comment', category: 'text', n: 4, count: 2, avg_length: 12 },
      { field_id: 'd', field_name: 'Date', category: 'date', n: 4, count: 4, labels: ['2026-01', '2026-02'], data: [1, 3] },
      { field_id: 'e', field_name: 'Colour', category: 'choice', n: 4, total: 4, labels: ['Red', 'Blue'], data: [3, 1] },
    ], survey_labels: { title: 'Survey Results', responses: resp } }, document.getElementById('c'), 7), [rows, resp]).catch((e) => errs.push(String(e.message).split('\n')[0]));
    await page.waitForTimeout(500);
    const r = await page.evaluate(() => ({ over: document.documentElement.scrollWidth - innerWidth, img: document.querySelectorAll('#c img').length,
      cards: [...document.querySelectorAll('.survey-chart-item')].map((c) => ({ text: c.innerText.replace(/\s+/g, ' ').trim(), rows: [...c.querySelectorAll('.matrix-row')].map((x) => x.innerText.replace(/\s+/g, ' ').trim()), sr: c.querySelector('table') ? c.querySelector('table').textContent : '',
        drawn: [...c.querySelectorAll('canvas')].map((v) => !!Chart.getChart(v) && v.offsetHeight > 20) })) }));
    const T = `${k} ${type} ${w}: `, m = r.cards[0] || { rows: [], drawn: [] };
    check(T + 'every question has its card and no error', r.cards.length === 5 && !errs.length, { n: r.cards.length, errs });
    check(T + 'the matrix lists its rows with their average and answers, in the page\'s words and digits, and its chart is drawn', m.rows.length === 3 && m.rows[0].includes(rows[0]) && m.rows[1].includes(rows[1])
      && m.rows[0].includes(avg) && m.rows[0].includes(resp) && (k === 'en' ? /4\.25/ : k === 'fa' ? /۴/ : /٤/).test(m.rows[0]) && m.drawn[0] === true, m);
    check(T + 'a row name is text, never markup', r.img === 0 && !!m.rows[2] && m.rows[2].includes('<img'), m.rows[2]);
    check(T + 'number and text questions show their figures', r.cards.length === 5 && r.cards[1].text.includes({ en: '30', fa: '۳۰', ar: '٣٠' }[k]) && r.cards[2].text.includes({ en: '12', fa: '۱۲', ar: '١٢' }[k]) && !r.cards[1].drawn.length, r.cards.slice(1, 3));
    check(T + 'dates and choices are drawn, with their shares', r.cards.length === 5 && r.cards[3].drawn[0] === true && r.cards[4].drawn[0] === true && (k !== 'en' || /3 \(75%\)/.test(r.cards[3].sr)), r.cards.slice(3));
    check(T + 'no sideways scroll', r.over <= 0, r.over);
    if (process.env.EFB_SHOTS) await page.screenshot({ path: path.join(process.env.EFB_SHOTS, `poll-${k}-${type}-${w}.png`), fullPage: true });
    await page.close();
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0);
})();
