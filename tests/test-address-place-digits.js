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

// QA fix, round 5: a typed PROVINCE (a fixed country's province list could not load: EFBNameAddr.listFailed()) had no
// check on the page (check() applied the rule only to a cityList row), while the server refuses the same characters in
// it (Address_Schemes::check_row, a province list the form does not hold). Each value goes through both: the page's
// check() of the province box, and the server's check_row() of an Iranian group made by the server templates
// (needs_states: no province options), with the typed city of the same group.
const php2 = `define('ABSPATH', '/'); if (!function_exists('esc_html')) { function esc_html($s) { return $s; } }
require ${JSON.stringify(path.join(__dirname, '../includes/class-Emsfb-address-schemes.php'))};
$f = array(array('type' => 'form'),
  array('id_' => 'st', 'type' => 'stateProvince', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_part' => 'state', 'country' => 'IR', 'name' => 'Province', 'required' => '1'),
  array('id_' => 'ct', 'type' => 'cityList', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'ir', 'addr_part' => 'city', 'addr_cascade' => '1', 'country' => 'IR', 'name' => 'City', 'required' => '1'));
$out = array(); foreach (json_decode(stream_get_contents(STDIN), true) as $v) {
  $sub = array(array('id_' => 'st', 'value' => $v), array('id_' => 'ct', 'value' => 'Karaj'));
  $s = \\Emsfb\\Address_Schemes::check_row($f[1], array('id_' => 'st', 'value' => $v), $f, array(), $sub);
  $c = \\Emsfb\\Address_Schemes::check_row($f[2], array('id_' => 'ct', 'value' => 'Karaj'), $f, array(), $sub);
  $out[] = array('ok' => $s['ok'], 'bad' => \\Emsfb\\Address_Schemes::bad_place_chars($v), 'city' => $c['ok']);
}
echo json_encode($out);`;
const pvals = ['Tehran', 'تهران', 'البرز', 'Tehran 2', 'تهران ۲', 'طهران ٣', 'a<b'];
const server2 = JSON.parse(execFileSync('php', ['-r', php2], { input: JSON.stringify(pvals) }).toString());
const pel = { tagName: 'INPUT', dataset: { addrPart: 'state' }, getAttribute: () => null };
const prow = { cmp_grp: 'g1', type: 'stateProvince', name: 'Province' };
pvals.forEach((v, i) => {
  const r = NA.check(pel, prow, v), sv = server2[i];
  t(`typed province "${v}": the page ${sv.ok ? 'accepts' : 'refuses'} it like the server`, r.ok === sv.ok, JSON.stringify({ page: r, server: sv }));
  if (!sv.ok) t(`typed province "${v}": the page's message names the characters (${sv.bad.join(' ')})`, sv.bad.every((c) => (r.msg || '').indexOf('⁨' + c + '⁩') !== -1), r.msg);
  t(`typed province "${v}": the server accepts the typed city of the same group ("Karaj")`, sv.city === true, JSON.stringify(sv));
});
t('a province chosen from a list (a select) is not checked by the page', NA.check({ tagName: 'SELECT', dataset: { addrPart: 'state' }, getAttribute: () => null }, prow, 'Tehran 2').ok === true);

console.log(`\nRESULTS: ${pass} passed, ${fail} failed`);
process.exit(fail ? 1 : 0);
