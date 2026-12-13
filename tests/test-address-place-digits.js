/**
 * QA fix, round 4 (F17 address): a typed city (the list could not load) with Persian ۰-۹ or Arabic-Indic ٠-٩ digits
 * passed the page's check and was refused only by the server after Send. The server refuses any Unicode digit
 * (Address_Schemes, preg_match('/\d/u'): with /u PHP's \d is every decimal digit, \p{Nd}). The page's rule
 * (EFBNameAddr.check, public/assets/js/name-address-efb.js) now uses the same class, so the visitor reads the reason
 * at the field. Each value is run through both rules (PHP through Address_Schemes::bad_place_chars) and must agree.
 *
 * Run: node tests/test-address-place-digits.js   (needs php on PATH)
 */
'use strict';
const path = require('path');
const { execFileSync } = require('child_process');
const NA = require(path.join(__dirname, '../public/assets/js/name-address-efb.js'));
let pass = 0, fail = 0;
const t = (name, ok, info) => { if (ok) { pass++; console.log('[PASS] ' + name); } else { fail++; console.log('[FAIL] ' + name + (info ? ': ' + info : '')); } };

const values = ['Tehran', 'تهران', 'Tehran 2', 'تهران ۲', 'القاهرة ٣', 'شهر۰۹', 'دمشق ٠', 'मुंबई ३', 'Tokyo ０', 'Saint-Étienne', "L'Aquila", 'a<b', 'ok\u0007'];
const php = `define('ABSPATH', '/'); if (!function_exists('esc_html')) { function esc_html($s) { return $s; } }
require ${JSON.stringify(path.join(__dirname, '../includes/class-Emsfb-address-schemes.php'))};
$out = array(); foreach (json_decode(stream_get_contents(STDIN), true) as $v) $out[] = \\Emsfb\\Address_Schemes::bad_place_chars($v);
echo json_encode($out);`;
const server = JSON.parse(execFileSync('php', ['-r', php], { input: JSON.stringify(values) }).toString());

const el = { tagName: 'INPUT', dataset: { addrPart: 'city' }, getAttribute: () => null };
const row = { cmp_grp: 'g1', type: 'cityList', name: 'City' };
values.forEach((v, i) => {
  const r = NA.check(el, row, v);
  const serverBad = server[i];
  t(`"${v}": the page ${serverBad.length ? 'refuses' : 'accepts'} it like the server`, r.ok === (serverBad.length === 0), JSON.stringify({ page: r, server: serverBad }));
  if (serverBad.length) {
    const named = serverBad.every((c) => (r.msg || '').indexOf('⁨' + c + '⁩') !== -1);
    t(`"${v}": the page's message names the same characters as the server (${serverBad.join(' ')})`, named, r.msg);
  }
});
console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
