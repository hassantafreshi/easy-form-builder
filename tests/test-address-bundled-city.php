<?php
/**
 * QA fix (F17 address): a city whose name has a digit could not be sent. The server refused every answer of a list the
 * page loads at run time that held a digit ("قسم 15 مايو (15 Mayu)", Egypt; 382 names of the bundled lists: eg, ae,
 * fr, ca, kw, us …). Address_Schemes::check_row() now accepts a value that is one of the bundled list's names for the
 * group's country (and province, when it is known); the digit rule stays for a typed place (the list could not load,
 * or a forged value), and its message says what to do.
 *
 * Uses tests/fixtures/geo-mini (an excerpt of the bundled lists, public/assets/json/geo of a release build).
 * Run: php tests/test-address-bundled-city.php
 */
define('ABSPATH', __DIR__ . '/');
if (!function_exists('esc_html')) { function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
require_once __DIR__ . '/../includes/class-Emsfb-address-schemes.php';
use Emsfb\Address_Schemes as S;

$pass = 0; $fail = 0;
function t($name, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ($info !== '' ? ": {$info}" : '') . "\n"; } }
if (property_exists('Emsfb\\Address_Schemes', 'geo_dir')) S::$geo_dir = __DIR__ . '/fixtures/geo-mini/json/';

/** A group of a scheme: the state and city parts as the server templates make them. */
function grp($scheme, $cc) {
	return array(
		array('type' => 'form'),
		array('id_' => 'st', 'type' => 'stateProvince', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => $scheme, 'addr_part' => 'state', 'country' => strtoupper($cc), 'name' => 'Province'),
		array('id_' => 'ct', 'type' => 'cityList', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => $scheme, 'addr_part' => 'city', 'addr_cascade' => '1', 'country' => strtoupper($cc), 'name' => 'City'),
	);
}
function city($fields, $value, $state = null) {
	$sub = array();
	if ($state !== null) $sub[] = array('id_' => 'st', 'value' => $state);
	$sub[] = array('id_' => 'ct', 'value' => $value);
	return S::check_row($fields[2], array('id_' => 'ct', 'value' => $value), $fields, array(), $sub);
}
$eg = grp('eg', 'eg');
$r = city($eg, 'قسم 15 مايو (15 Mayu)', 'القاهرة (Cairo)');
t('eg: "قسم 15 مايو (15 Mayu)" of Cairo\'s list is accepted', $r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
t('eg: …stored as sent', $r['ok'] && $r['item']['value'] === 'قسم 15 مايو (15 Mayu)');
t('eg: the English name alone (a list shown in English) is accepted', city($eg, '15 Mayu', 'القاهرة (Cairo)')['ok']);
t('eg: the native name alone is accepted', city($eg, 'قسم 15 مايو', 'Cairo')['ok']);
t('eg: a name of the list without a digit still passes', city($eg, 'قسم عابدين (Abidin)', 'القاهرة (Cairo)')['ok']);
t('eg: the province not known (sent without it): the country\'s lists are searched', city($eg, 'قسم أول القاهرة الجديدة (Al-Qahirah al-Jadidah 1)')['ok']);
t('eg: a name of another province\'s list is refused when the province is known', !city($eg, 'قسم اول أسوان (Aswan 1)', 'القاهرة (Cairo)')['ok']);
$ae = grp('ae', 'ae');
t('ae: "القطاع 2 (Al-Qita 2)" of Dubai', city($ae, 'القطاع 2 (Al-Qita 2)', 'دبي (Dubai)')['ok']);
$kw = grp('intl', 'kw');
t('kw: "صباح الأحمد 1 (Sabah al-Ahmad 1)"', city($kw, 'صباح الأحمد 1 (Sabah al-Ahmad 1)')['ok']);
$us = grp('us', 'us');
t('us: "Route 7 Gateway" (no native name)', city($us, 'Route 7 Gateway', 'Connecticut')['ok']);
// Typed text keeps the rule.
$bad = city($eg, 'Flat 12 <b>', 'القاهرة (Cairo)');
t('a typed value with a digit that is not in the list is refused', !$bad['ok'] && $bad['code'] === 'na_list');
// Round 2: the message says which characters are not allowed, never "choose from the list" (test-address-intl-city.php).
t('…its message says which characters are not allowed (1 2 < >), not "choose from the list"', !$bad['ok'] && strpos($bad['m'], '&lt;') !== false && stripos($bad['m'], 'from the list') === false, $bad['m']);
t('a typed place name without digits is still accepted', city($eg, 'Zamalek', 'القاهرة (Cairo)')['ok']);
t('control characters are refused', !city($eg, "Abidin\x07", 'القاهرة (Cairo)')['ok']);
t('more than 100 characters is refused', !city($eg, str_repeat('a', 101), 'القاهرة (Cairo)')['ok']);
// Without bundled lists (a development copy: the page reads the CDN) the rule is the old one.
S::$geo_dir = __DIR__ . '/fixtures/no-such-folder/';
t('no bundled lists: a digit is refused as before (nothing to compare with)', !city($eg, 'قسم 15 مايو (15 Mayu)', 'القاهرة (Cairo)')['ok']);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
