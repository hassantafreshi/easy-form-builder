/**
 * QA r21 O4 (left over from r20 M): three odd stored amounts were read by the mail but not by the entry, which said
 * "Unknown": Persian digits with "٬", Arabic digits with "٫", a number with more than 12 decimals. The viewer's
 * efbPayRowMoneyEfb() and Emsfb\Payment_Row::money() / text() now read them the same (tests/pay-row-shapes-r20.json has
 * the rows that are really written: tests/test-pay-row-viewer-r20.js). A stored row is only read.
 * Run: node tests/test-pay-row-odd-r21.js   (needs php with intl for the texts)
 */
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const cp = require('child_process');
const ROOT = path.join(__dirname, '..');
let passed = 0, failed = 0;
const t = (name, got, want) => { const ok = JSON.stringify(got) === JSON.stringify(want); ok ? passed++ : failed++; console.log((ok ? '[PASS] ' : '[FAIL] ') + name + (ok ? '' : '\n   expected ' + JSON.stringify(want) + '\n   got      ' + JSON.stringify(got))); };
// [name, the stored amount as JSON text, the currency, the amount both read (null: not known)]
const C = [
  ['Persian digits with "٬"', '"۱۲۵٬۰۰۰"', 'IRR', '125000'],
  ['Persian digits with two "٬"', '"۱٬۲۵۰٬۰۰۰"', 'IRR', '1250000'],
  ['Persian digits with ","', '"۱۲۵,۰۰۰"', 'IRR', '125000'],
  ['Arabic digits with "٫"', '"٢٥٫٥٠"', 'SAR', '25.50'],
  ['Arabic digits with "٬" and "٫"', '"١٬٢٣٤٫٥"', 'SAR', '1234.5'],
  ['a number with 15 decimals', '33.333333333333336', 'USD', '33.3333333333'],
  ['the same as text', '"33.333333333333336"', 'USD', '33.3333333333'],
  ['text with 13 decimals, most of them zeros', '"25.5000000000000"', 'EUR', '25.5'],
  ['a sum that floating point left just under', '0.30000000000000004', 'EUR', '0.3'],
  ['a sum just under a whole one', '99.99999999999999', 'EUR', '100'],
  ['a tiny number', '1e-7', 'EUR', '0.0000001'],
  ['a number written with an exponent', '1.25e3', 'EUR', '1250'],
  ['a whole number as a decimal', '25.0', 'EUR', '25'],
  ['a number', '1234.5', 'KWD', '1234.5'],
  ['a text of 12 decimals stays as stored', '"1.123456789012"', 'EUR', '1.123456789012'],
  ['a negative one', '"-٢٫٥"', 'EUR', '-2.5'],
  ['a number too long for an amount', '1e20', 'EUR', null],
  ['two decimal marks', '"٢٫٥٫٠"', 'EUR', null],
  ['words', '"twelve"', 'EUR', null],
  ['a list', '[25]', 'EUR', null],
  ['a yes', 'true', 'EUR', null],
];
const row = (v, cur, x) => `{"id_":"payment","type":"payment","paymentGateway":"${x ? 'mollie' : 'stripe'}",${x || ''}"paymentAmount":${v},"paymentcurrency":"${cur}"}`;
const rows = [];
for (const [n, v, cur, want] of C) { rows.push([n, row(v, cur), want]); rows.push([n + ' (a gateway row)', row(v, cur, '"pay_uid":"u1",'), want]); rows.push([n + ' (in total)', row('""', cur).replace('}', `,"total":${v}}`), want]); }
const file = path.join(require('os').tmpdir(), `efb-odd-${process.pid}.json`);
fs.writeFileSync(file, '[' + rows.map((r) => r[1]).join(',') + ']');
const php = `define('ABSPATH','/');function __($s){return $s;}function get_locale(){return '';}
require $argv[1].'/includes/payments/class-Emsfb-payment-row.php';$rows=json_decode(file_get_contents($argv[2]),true);$b=serialize($rows);
foreach($rows as $r){$o['m'][]=\\Emsfb\\Payment_Row::money($r)['amount'];foreach(array('en_US','fa_IR','ar') as $l)$o[$l][]=\\Emsfb\\Payment_Row::label($r,$l);}
$o['same']=serialize($rows)===$b;$o['intl']=class_exists('NumberFormatter');echo json_encode($o);`;
const r = cp.spawnSync('php', ['-r', php, '--', ROOT, file], { encoding: 'utf8' });
const P = JSON.parse(r.stdout || '{}');
const src = fs.readFileSync(path.join(ROOT, 'includes/admin/assets/js/response-viewer-efb.js'), 'utf8');
const cut = (n) => { const i = src.indexOf(`function ${n}(`); return src.slice(i, src.indexOf('\n}\n', i) + 3); };
const view = (loc) => { const c = { efb_var: { wp_lan: loc, text: { payToman: '%s Toman' } }, Intl }; vm.createContext(c); vm.runInContext(cut('efbMoneyTextEfb') + cut('efbPayRowMoneyEfb'), c); return (j) => vm.runInContext(`efbPayRowMoneyEfb(${j})`, c); };
const norm = (s) => String(s).replace(/[\u200E\u200F\u061C\u2066-\u2069]/g, '').replace(/[\u00A0\u202F]/g, ' ');
rows.forEach(([n, j, want], i) => {
  t(`${n}: PHP reads ${want}`, P.m && P.m[i], want);
  t(`${n}: the viewer reads the same`, view('en_US')(j).amount, want);
  if (P.intl) for (const l of ['en_US', 'fa_IR', 'ar']) t(`${n}, ${l}: the entry's text is the mail's`, norm(view(l)(j).text || 'Unknown'), norm(P[l][i]));
});
t('the rows are only read', P.same, true);
fs.unlinkSync(file);
console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
