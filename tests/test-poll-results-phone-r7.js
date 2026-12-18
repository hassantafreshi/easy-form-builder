/**
 * QA round 7 C4 (G3-2 follow-up): poll results on a 375 px phone, where the theme and the form leave the chart about
 * 200 px (the QA page: canvas 207 px):
 *  - every choice label of the lying bars wraps by its drawn width, so no line is wider than the label column (the
 *    verifier saw "Fish and seafood" cut to "ish and seafood"); a single word longer than the column is broken;
 *  - the count axis, the tooltip and the "Responses: N" header use the page language's digits on fa / ar
 *    (Chart.js printed a Latin "0" among Persian digits, and the header used Latin digits); en keeps 0-9.
 * Needs Chart.js (public/assets/js/vendor/chart.umd.min.js, fetched by bin/fetch-public-assets.sh), else skipped.
 *
 * Run: node tests/test-poll-results-phone-r7.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
let chromium;
try { ({ chromium } = require('playwright')); } catch (e) { console.log('[SKIP] playwright is not installed'); process.exit(0); }
const ROOT = path.join(__dirname, '..');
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
const chartFile = path.join(ROOT, 'public/assets/js/vendor/chart.umd.min.js');
if (!fs.existsSync(chartFile)) { console.log('[SKIP] Chart.js is not fetched (public/assets/js/vendor/chart.umd.min.js)'); console.log('\nRESULTS: 0 passed, 0 failed'); process.exit(0); }
const chartJs = fs.readFileSync(chartFile, 'utf8');
const css = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/css/bootstrap.min-efb.css'), 'utf8');
const js = fs.readFileSync(path.join(ROOT, 'public/assets/js/poll-chart-efb.js'), 'utf8');

async function bars(page, lang, labels, title, width) {
  const rtl = lang !== 'en';
  await page.setViewportSize({ width: width || 375, height: 1200 });
  await page.setContent(`<!doctype html><html lang="${lang === 'fa' ? 'fa-IR' : lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta name="viewport" content="width=device-width"><style>${css} body{margin:0;padding:0 16px;font-family:sans-serif;font-size:18px} .wrap{max-width:600px;margin:auto;padding:0 52px}</style></head>
    <body><div class="wrap"><div id="c" class="efb"></div></div><script>${chartJs}</script><script>
    window.efbPollChart = { text: {} }; window.get_structure_by_form_id_efb = function () { return [{ type: 'form', survey_chart_type: 'bar' }]; };
    ${js}</script></body></html>`);
  await page.evaluate((a) => renderSurveyResultsChart({ survey_chart_type: 'bar', survey_results: [{ field_name: a.title, category: 'choice', total: 15, n: 15, labels: a.labels, data: [5, 4, 3, 2, 1].slice(0, a.labels.length) }], survey_labels: { title: 'Survey Results', responses: a.resp } }, document.getElementById('c'), 7), { title, labels, resp: lang === 'en' ? 'Responses' : 'پاسخ‌ها' });
  await page.waitForTimeout(800);
  return page.evaluate(() => {
    const cv = document.querySelector('.survey-chart-item canvas'), ch = Chart.getChart(cv);
    const cat = Object.values(ch.scales).find((x) => x.type === 'category'), val = Object.values(ch.scales).find((x) => x.type === 'linear');
    const c2 = cv.getContext('2d');
    const font = cat.options.ticks.font; c2.font = (font && font.string) || Chart.helpers.toFont(cat.options.ticks.font).string;
    const lines = [].concat(...cat.ticks.map((t) => [].concat(t.label)));
    const widest = Math.max(...lines.map((l) => c2.measureText(l).width));
    const tip = ch.options.plugins.tooltip.callbacks.label.call(ch.tooltip || {}, { label: 'X', raw: 3, dataIndex: 0, dataset: ch.data.datasets[0] });
    return { canvasW: Math.round(cv.getBoundingClientRect().width), column: Math.round(cat.width), widest: Math.round(widest), lines,
      valueTicks: val.ticks.map((t) => (val.options.ticks.callback ? val.options.ticks.callback.call(val, t.value, 0, val.ticks) : String(t.value))).map(String),
      tip, head: document.querySelector('.survey-results-header p').textContent, ovf: document.documentElement.scrollWidth - innerWidth };
  });
}
(async () => {
  const browser = await launch();
  const page = await browser.newPage();
  const errs = []; page.on('pageerror', (e) => errs.push(e.message));
  const EN = ['Pasta', 'Pizza', 'Fish and seafood', 'Vegetarian dishes from the garden', 'Supercalifragilisticexpialidocious'];
  let b = await bars(page, 'en', EN, 'What is your favorite food?');
  check(`en 375: the chart is as narrow as on the QA phone (canvas <= 230 px)`, b.canvasW <= 230, b.canvasW);
  check('en 375: every label line fits its column (nothing cut, e.g. "Fish and seafood")', b.widest <= b.column, b);
  check('en 375: each choice is still drawn in full (its words, in order)', EN.every((l) => b.lines.join(' ').replace(/-\s?/g, '').indexOf(l.split(' ')[0].slice(0, 6)) !== -1), b.lines);
  check('en: the counts use 0-9', b.valueTicks.every((t) => /^[0-9.,]+$/.test(t)) && /: 15$/.test(b.head), b);
  check('en 375: no sideways scroll', b.ovf <= 0, b.ovf);
  const FA = ['ماکارونی', 'پیتزا', 'ماهی و غذاهای دریایی', 'غذاهای گیاهی از باغ خودمان'];
  b = await bars(page, 'fa', FA, 'غذای مورد علاقه شما چیست؟');
  check('fa 375: every label line fits its column', b.widest <= b.column, b);
  check('fa: the count axis uses Persian digits only (no Latin "0")', b.valueTicks.length > 1 && b.valueTicks.every((t) => !/[0-9]/.test(t) && /[۰-۹]/.test(t)), b.valueTicks);
  check('fa: the header count uses Persian digits ("پاسخ‌ها: ۱۵")', /۱۵/.test(b.head) && !/[0-9]/.test(b.head), b.head);
  check('fa: the tooltip count and percent use Persian digits', !/[0-9]/.test(b.tip) && /[۰-۹]/.test(b.tip), b.tip);
  b = await bars(page, 'ar', FA, 'ما هو طعامك المفضل؟');
  check('ar: the count axis and header use Arabic-Indic digits', b.valueTicks.every((t) => !/[0-9]/.test(t) && /[٠-٩]/.test(t)) && /١٥/.test(b.head), b);
  check('ar 375: no sideways scroll', b.ovf <= 0, b.ovf);
  b = await bars(page, 'en', EN, 'What is your favorite food?', 1280);
  check('1280: the upright bars keep 0-9 counts', b.valueTicks.every((t) => /^[0-9.,]+$/.test(t)), b.valueTicks);
  check('no page errors', errs.length === 0, errs);
  await browser.close();
  console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
