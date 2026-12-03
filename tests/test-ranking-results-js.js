/**
 * F05 phase 2: the ranking results in the browser.
 *  1. Entries screen (ranking-results-efb.js): the table escapes the labels and the question, a row per choice in
 *     the server's order, "—" for a choice nobody ranked, no table for a question without answers;
 *  2. the CSV: a BOM, a header line, a line per choice, quotes and formula-injection guarded;
 *  3. public survey results (poll-chart-efb.js renderRankingCard): escaped, the bars only decoration (aria-hidden).
 * Run: node tests/test-ranking-results-js.js
 */
const fs = require('fs');
const vm = require('vm');
const path = require('path');
let passed = 0, failed = 0;
const t = (name, actual, expected) => {
  const ok = JSON.stringify(actual) === JSON.stringify(expected);
  console.log(`[${ok ? 'PASS' : 'FAIL'}] ${name}${ok ? '' : `: expected ${JSON.stringify(expected)}, got ${JSON.stringify(actual)}`}`);
  ok ? passed++ : failed++;
};
const R = require('../includes/admin/assets/js/ranking-results-efb.js');
const f = { field_name: 'Best <b>fruit</b>', total: 3, labels: ['Banana & "Co"', '<img src=x onerror=alert(1)>', 'Cherry'], borda: [5, 3, 0], avg: [1.33, 2, null], ranked: [3, 3, 0] };
const h = R.card(f, 0);
t('1 the question and labels escaped', [h.includes('Best &lt;b&gt;fruit&lt;/b&gt;'), h.includes('&lt;img src=x'), h.includes('<img')], [true, true, false]);
t('1 a row per choice in the server order', (h.match(/<th scope="row"/g) || []).length, 3);
t('1 a choice nobody ranked: an em dash', h.includes('<td class="efb">—</td>'), true);
t('1 a question without answers: no table', R.card(Object.assign({}, f, { total: 0 }), 1).includes('<table'), false);
const c = R.csv([f, { field_name: '=cmd', labels: ['-1+2', '@x'], borda: [1, 0], avg: [1, null], ranked: [1, 0] }]);
const lines = c.replace(/^﻿/, '').trim().split('\r\n');
t('2 a BOM, a header and a line per choice', [c.charCodeAt(0), lines.length], [0xFEFF, 6]);
t('2 quotes doubled', lines[1], 'Best <b>fruit</b>,"Banana & ""Co""",5,1.33,3');
t('2 formula injection guarded', [lines[4].startsWith("'=cmd,'-1+2"), lines[5].includes(",'@x,")], [true, true]);
t('2 a choice nobody ranked: an empty average', lines[3].endsWith('Cherry,0,,0'), true);
const ctx = { document: { documentElement: { lang: 'en' } }, Intl, Math, String, console, efbPollChart: { text: { rnkBorda: 'Points <x>' } } };
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../public/assets/js/poll-chart-efb.js'), 'utf8'), ctx);
const p = ctx.renderRankingCard(f);
t('3 public card: escaped labels, question and phrases', [p.includes('&lt;img'), p.includes('<img'), p.includes('Best &lt;b&gt;'), p.includes('Points &lt;x&gt;')], [true, false, true, true]);
t('3 public card: the bars hidden from screen readers, the numbers in the table', [(p.match(/aria-hidden="true"/g) || []).length, p.includes('>1.33</td>')], [3, true]);
console.log(`RESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
