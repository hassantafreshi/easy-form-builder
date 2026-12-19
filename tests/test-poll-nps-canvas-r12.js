/**
 * QA r12 V4 (critic r11; decisions 22, 23): the NPS and matrix result cards wrote their canvas as "<field_id>-nps" /
 * "<field_id>-matrix", but the chart was drawn into "survey-chart-<form>-<index>-nps" / "-matrix": no element had that
 * id, so the bar chart under an NPS or matrix question was never drawn (an empty box), and two forms on one page with
 * the same field id gave two canvases one id. Now the card's canvas has the id the chart is drawn into: one chart per
 * card, ids unique per form and question, the canvas still hidden from screen readers (its numbers are written on the
 * card), in en, fa and ar at 375px.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 * Run: node tests/test-poll-nps-canvas-r12.js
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
const LANGS = { en: ['en-US', 'ltr', 'How likely are you to recommend us?'], fa: ['fa-IR', 'rtl', 'چقدر ما را پیشنهاد می‌کنید؟'], ar: ['ar', 'rtl', 'ما مدى احتمال أن توصي بنا؟'] };
const SHOTS = process.env.EFB_SHOTS || '';

(async () => {
  const b = await launch();
  const page = await b.newPage({ viewport: { width: 375, height: 1400 } });
  for (const [k, [html, dir, q]] of Object.entries(LANGS)) {
    for (const type of ['nps', 'matrix']) {
      await page.setContent(`<!doctype html><html lang="${html}" dir="${dir}"><head><meta name="viewport" content="width=device-width"><style>${css}</style></head>
        <body><div id="a" class="efb"></div><div id="b" class="efb"></div><script>${chartJs}</script><script>
        window.efbPollChart = { text: {} }; window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: ${JSON.stringify(type)} }]; };
        ${js}</script></body></html>`);
      await page.evaluate((a) => {
        const labels = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'];
        const res = (fid) => ({ field_id: fid, field_name: a.q, category: 'choice', total: 9, n: 9, labels, data: [1, 0, 0, 0, 0, 0, 1, 2, 1, 2, 2],
          nps_score: 22, detractors: 2, passives: 3, promoters: 4, rows: [{ name: 'Row', average: 3.5, count: 4 }] });
        // Two forms on one page, the same field id in both (a copied form).
        renderSurveyResultsChart({ survey_chart_type: a.type, survey_results: [res('f1'), res('f2')], survey_labels: { title: 'Survey Results', responses: 'N' } }, document.getElementById('a'), 7);
        renderSurveyResultsChart({ survey_chart_type: a.type, survey_results: [res('f1')], survey_labels: { title: 'Survey Results', responses: 'N' } }, document.getElementById('b'), 8);
      }, { type, q });
      await page.waitForTimeout(500);
      const r = await page.evaluate(() => {
        const cvs = Array.from(document.querySelectorAll('.survey-chart-item canvas'));
        const ids = cvs.map((c) => c.id);
        return { n: cvs.length, ids, unique: new Set(ids).size === ids.length, drawn: cvs.map((c) => !!(window.Chart && Chart.getChart(c))),
          hidden: cvs.every((c) => c.getAttribute('aria-hidden') === 'true'), wide: document.documentElement.scrollWidth <= 375 };
      });
      check(`${k} ${type}: three cards, three canvases`, r.n === 3, r);
      check(`${k} ${type}: each canvas has its own id (two forms, same field id)`, r.unique, r.ids);
      check(`${k} ${type}: a chart is drawn in every card`, r.drawn.every(Boolean), r);
      check(`${k} ${type}: the canvas stays hidden from screen readers`, r.hidden, r);
      check(`${k} ${type}: no sideways scroll at 375px`, r.wide, r);
      if (SHOTS && type === 'nps') await page.locator('#a .survey-chart-item').first().screenshot({ path: path.join(SHOTS, `v4-nps-chart-${k}-375.png`) });
    }
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
