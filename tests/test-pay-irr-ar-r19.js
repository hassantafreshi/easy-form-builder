/**
 * QA r19 U3 (round-19 default; decision 22): on an Arabic page an Iranian rial amount read "٤٥٠٬٠٠٠ ر.إ.", CLDR's
 * short sign that an Arabic reader does not know (it is not the rial's usual sign anywhere). It now reads
 * "٤٥٠٬٠٠٠ ريال إيراني", CLDR's own Arabic name of the currency, in the PHP Money::format() and the JS format()
 * together (the visitor's pay box and the receipts / e-mails say the same, byte for byte). Other languages and other
 * currencies are unchanged; the stored amount is not touched (display only).
 *
 * Run: node tests/test-pay-irr-ar-r19.js   (the PHP side needs php with intl; without it only the JS side runs)
 */
'use strict';
const path = require('path');
const { execFileSync } = require('child_process');
const core = require(path.join(__dirname, '..', 'public', 'assets', 'js', 'payment-core-efb.js'));
let passed = 0, failed = 0;
const t = (name, ok, info) => { if (ok) { passed++; console.log('[PASS] ' + name); } else { failed++; console.log('[FAIL] ' + name + (info !== undefined ? ': ' + JSON.stringify(info) : '')); } };

const CASES = [
  ['ar', 45000000], ['ar', 100], ['ar', 0], ['ar', -45000000], ['ar', 12345], ['ar_EG', 2500000], ['ar_SA', 99900], ['arz', 45000000],
  ['fa_IR', 45000000], ['fa_IR', 12345], ['en_US', 45000000], ['de_DE', 45000000], ['ar', 'USD:1250'], ['ar', 'EGP:150000'],
];
const NAME = 'ريال إيراني';
const js = CASES.map(([loc, v]) => { const [cur, minor] = typeof v === 'string' ? [v.split(':')[0], Number(v.split(':')[1])] : ['IRR', v]; return core.format(minor, cur, loc, ''); });

for (let i = 0; i < CASES.length; i++) {
  const [loc, v] = CASES[i];
  if (typeof v === 'string' || !/^ar(_|$)/.test(loc)) continue;
  t(`JS ${loc} IRR ${v}: the currency's Arabic name "${NAME}", not "ر.إ." (${js[i]})`, js[i].indexOf(NAME) !== -1 && js[i].indexOf('ر.إ.') === -1, js[i]);
  t(`JS ${loc} IRR ${v}: Arabic-Indic digits as before`, /[٠-٩]/.test(js[i]) && !/[0-9]/.test(js[i]), js[i]);
}
t('JS ar IRR 450,000: "٤٥٠٬٠٠٠ ريال إيراني" (no decimals, as before)', js[0] === '٤٥٠٬٠٠٠ ' + NAME, js[0]);
t('JS arz IRR (no Arabic name of the rial in CLDR for it): unchanged, never an English name', js[7].indexOf('Iranian') === -1, js[7]);
t('JS ar IRR with a fraction (old data, 123.45): the fraction is still shown', js[4].indexOf('١٢٣٫٤٥') !== -1, js[4]);
t('JS ar IRR negative: the minus is kept', /-|−/.test(js[3]) && js[3].indexOf(NAME) !== -1, js[3]);
t('JS fa_IR IRR: unchanged ("ریال", Persian digits)', /ریال/.test(js[8]) && js[8].indexOf(NAME) === -1 && js[8].indexOf('۴۵۰٬۰۰۰') !== -1, js[8]);
t('JS en_US IRR: unchanged ("IRR 450,000")', js[10].replace(/\u00a0/g, ' ') === 'IRR 450,000', js[10]);
t('JS ar USD / EGP: unchanged (their signs)', js[12].indexOf('US$') !== -1 && js[13].indexOf('ج.م.') !== -1, [js[12], js[13]]);

// PHP twin, the same cases, byte for byte.
let php = null;
try {
  const code = `define('ABSPATH','/'); require ${JSON.stringify(path.join(__dirname, '..', 'includes', 'payments', 'class-Emsfb-payment-money.php'))};
if (!class_exists('NumberFormatter')) { echo 'NOINTL'; exit; }
$c = json_decode(${JSON.stringify(JSON.stringify(CASES))}, true); $o = array();
foreach ($c as $x) { $v = $x[1]; if (is_string($v)) { list($cur, $m) = explode(':', $v); $o[] = \\Emsfb\\Payments\\Money::format((int) $m, $cur, $x[0]); } else { $o[] = \\Emsfb\\Payments\\Money::format($v, 'IRR', $x[0]); } }
echo json_encode($o, JSON_UNESCAPED_UNICODE);`;
  const out = execFileSync('php', ['-r', code], { encoding: 'utf8' });
  php = out === 'NOINTL' ? null : JSON.parse(out);
} catch (e) { console.log('[SKIP] php not available: ' + e.message); }
if (php) {
  for (let i = 0; i < CASES.length; i++) {
    // The sign's isolation (FSI … PDI) is the runtime's own step in JS (payment-runtime-efb.js isolate()); the rial's
    // Arabic name has no sign to isolate, so those lines are compared as they are.
    const iso = (s) => String(s).replace(/[\u2068\u2069]/g, '');
    const same = /^ar(_|$)/.test(CASES[i][0]) && typeof CASES[i][1] === 'number' ? php[i] === js[i] : iso(php[i]) === iso(js[i]);
    t(`PHP = JS for ${CASES[i][0]} ${CASES[i][1]} (${php[i]})`, same, { php: php[i], js: js[i] });
  }
} else {
  console.log('[SKIP] PHP intl not installed: only the JS side checked');
}

console.log(`\nRESULTS: ${passed} passed, ${failed} failed`);
process.exit(failed ? 1 : 0);
