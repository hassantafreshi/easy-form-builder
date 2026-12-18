/**
 * QA r10 A3 (critic r9, low; decision 22): the poll results chart is a <canvas>: a screen reader read nothing of it
 * (no name, no role, no content). Now each bar / pie chart comes with a table that only screen readers read: its
 * caption is the question, one row per choice with its count and share ("3 (25%)"), in the page's digits and direction
 * (en, fa, ar). The canvas itself is hidden from them (the same numbers twice would be noise), and so are the NPS and
 * matrix canvases, whose numbers are already written on the card.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 * Run: node tests/test-poll-results-text-alt-r10.js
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
const LANGS = {
  en: { html: 'en-US', dir: 'ltr', q: 'Favourite colour', labels: ['Red', 'Green', 'Blue'], digit: /^[0-9]/ },
  fa: { html: 'fa-IR', dir: 'rtl', q: 'رنگ مورد علاقه', labels: ['قرمز', 'سبز', 'آبی'], digit: /[\u06f0-\u06f9]/ },
  ar: { html: 'ar', dir: 'rtl', q: 'اللون المفضل', labels: ['أحمر', 'أخضر', 'أزرق'], digit: /[\u0660-\u0669]/ },
};

(async () => {
  const b = await launch();
  const page = await b.newPage({ viewport: { width: 375, height: 1400 } });
  for (const [k, L] of Object.entries(LANGS)) {
    for (const type of ['bar', 'pie', 'nps', 'matrix']) {
      await page.setContent(`<!doctype html><html lang="${L.html}" dir="${L.dir}"><head><meta name="viewport" content="width=device-width"><style>${css}</style></head>
        <body><div id="c" class="efb"></div><script>${chartJs}</script><script>
        window.efbPollChart = { text: { pcResponses: 'Responses', rnkChoice: 'Choice' } }; window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: ${JSON.stringify(type)} }]; };
        ${js}</script></body></html>`);
      await page.evaluate((a) => renderSurveyResultsChart({ survey_chart_type: a.type, survey_results: [{ field_id: 'f1', field_name: a.q, category: 'choice', total: 12, n: 12, labels: a.labels, data: [6, 3, 3],
        nps_score: 10, detractors: 2, passives: 3, promoters: 4, rows: [{ name: a.labels[0], average: 3.5, count: 4 }] }], survey_labels: { title: 'Survey Results', responses: 'N' } }, document.getElementById('c'), 7), { type, q: L.q, labels: L.labels });
      await page.waitForTimeout(400);
      const r = await page.evaluate(() => {
        const card = document.querySelector('.survey-chart-item');
        const cv = card && card.querySelector('canvas');
        const tb = card && card.querySelector('table');
        const named = cv && (cv.getAttribute('aria-hidden') === 'true' || (cv.getAttribute('role') === 'img' && (cv.getAttribute('aria-label') || cv.getAttribute('aria-labelledby'))));
        let t = null;
        if (tb) {
          const cs = getComputedStyle(tb.closest('.visually-hidden') || tb), rc = tb.getBoundingClientRect();
          t = { cap: tb.caption ? tb.caption.textContent.trim() : '', head: Array.from(tb.querySelectorAll('thead th')).map((x) => x.textContent.trim()),
            rows: Array.from(tb.querySelectorAll('tbody tr')).map((tr) => Array.from(tr.children).map((c) => c.textContent.trim())), scope: Array.from(tb.querySelectorAll('tbody th')).every((x) => x.getAttribute('scope') === 'row'),
            hidden: cs.display !== 'none' && cs.visibility !== 'hidden' && (rc.width <= 1 || rc.height <= 1 || /inset\(50%\)|rect\(0/.test(cs.clipPath + ' ' + cs.clip)), dir: getComputedStyle(tb).direction };
        }
        return { canvas: !!cv, aria: cv ? { hidden: cv.getAttribute('aria-hidden'), role: cv.getAttribute('role'), label: cv.getAttribute('aria-label') } : null, named: !!named, t };
      });
      const tag = `${k} ${type}`;
      check(`${tag}: the canvas is not an unnamed image for a screen reader (hidden, or a named img)`, r.canvas && r.named, r.aria);
      if (type === 'bar' || type === 'pie') {
        check(`${tag}: a table for screen readers, its caption the question`, r.t && r.t.cap === L.q, r.t);
        check(`${tag}: one row per choice (scope=row), with its count and share: ${L.labels[0]} 6 (50%)`, r.t && r.t.scope && r.t.rows.length === 3 && r.t.rows[0][0] === L.labels[0] && /6|۶|٦/.test(r.t.rows[0][1]) && /50|۵۰|٥٠/.test(r.t.rows[0][1]), r.t);
        check(`${tag}: the numbers in the page's digits, the table in the page's direction`, r.t && L.digit.test(r.t.rows[1][1]) && r.t.dir === L.dir, r.t);
        check(`${tag}: visually hidden, but not removed (screen readers still read it)`, r.t && r.t.hidden, r.t);
      }
    }
  }
  await b.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
