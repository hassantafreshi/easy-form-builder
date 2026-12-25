/**
 * The icons a form page draws. The page carries only the glyphs of the icons in the form and of a fixed list
 * (class-Emsfb-public.php, $icons), so an icon written by a visitor script or by the payment box has to be in that
 * list, or its place stays empty (the mail icon of the password recovery card, the lock on the Pay button).
 *
 * Run: node tests/test-visitor-icons.js
 */
'use strict';
const fs = require('fs');
const path = require('path');
const read = (f) => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const names = (s) => [...new Set(s.match(/\bbi-[a-z0-9]+(?:-[a-z0-9]+)*/g) || [])];
let fail = 0;
const check = (label, ok, detail) => { if (!ok) fail++; console.log((ok ? '[PASS] ' : '[FAIL] ') + label + (ok || detail === undefined ? '' : ' ' + JSON.stringify(detail))); };

const php = read('includes/class-Emsfb-public.php');
const from = php.indexOf('$icons=[['), list = names(php.slice(from, php.indexOf(']];', from)));
check('the list is found', from > 0 && list.length > 40, list.length);
const glyphs = php.slice(php.indexOf('public function bootstrap_icon_efb'));
check('every icon of the list has a glyph', list.every((n) => glyphs.includes('.' + n + '::before {')), list.filter((n) => !glyphs.includes('.' + n + '::before {')));
const notDrawn = ['bi-undefined']; // a value of old forms, tested for
for (const f of ['public/assets/js/core-efb.js', 'public/assets/js/poll-chart-efb.js', 'public/assets/js/form-access-efb.js', 'public/assets/js/upload-efb.js', 'public/assets/js/verify-efb.js', 'includes/payments/payment-field-functions-efb.php', 'public/assets/js/payment-core-efb.js']) {
  // the Pay button's icons an owner can choose are in the form itself
  const src = read(f).replace(/ICONS\s*=\s*(\[[^\]]*\]|array\s*\([^)]*\))/g, '');
  const miss = names(src).filter((n) => !list.includes(n) && !notDrawn.includes(n));
  check(`${f}: every icon it draws is in the list`, miss.length === 0, miss);
}
console.log(fail ? `${fail} failed` : 'all passed');
process.exit(fail ? 1 : 0);
