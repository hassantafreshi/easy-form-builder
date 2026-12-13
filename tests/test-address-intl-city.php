<?php
/**
 * QA fix, round 2 (F17 address, International format): a city of the list whose name has a digit ("القطاع 2 (Al-Qita 2)"
 * in Dubai, "Lyon 01" in France) was refused. Address_Schemes::in_bundled_list() read the country stored on the row: the
 * builder stores its default "GB" on the International group's province and city rows, so the GB lists were searched.
 * It now takes the country the visitor sent in the group's country part, only when it is one of the form's own
 * countries (an option of that part). And the refusal of a typed place says which characters are not allowed (or that
 * it is too long), never "choose from the list", which left a visitor who had chosen there stuck.
 *
 * Uses tests/fixtures/geo-mini (an excerpt of the bundled lists). Run: php tests/test-address-intl-city.php
 */
define('ABSPATH', __DIR__ . '/');
if (!function_exists('esc_html')) { function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } }
require_once __DIR__ . '/../includes/class-Emsfb-address-schemes.php';
use Emsfb\Address_Schemes as S;

$pass = 0; $fail = 0;
function t($name, $ok, $info = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ($info !== '' ? ": {$info}" : '') . "\n"; } }
S::$geo_dir = __DIR__ . '/fixtures/geo-mini/json/';

/** The International group as the builder stores it (form 8 of the QA site): country with its options, province and city with "GB". */
function intl() {
	$f = array(
		array('type' => 'form'),
		array('id_' => 'co', 'type' => 'conturyList', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'intl', 'addr_part' => 'country', 'name' => 'Country', 'required' => '1'),
		array('id_' => 'st', 'type' => 'stateProvince', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'intl', 'addr_part' => 'state', 'country' => 'GB', 'name' => 'State'),
		array('id_' => 'ct', 'type' => 'cityList', 'cmp_grp' => 'g1', 'cmp_kind' => 'address', 'addr_scheme' => 'intl', 'addr_part' => 'city', 'addr_cascade' => '0', 'country' => 'GB', 'statePov' => 'Antrim_Newtownabbey', 'name' => 'City'),
	);
	foreach (array('ae' => 'United Arab Emirates (الإمارات العربيّة المتّحدة)', 'fr' => 'France (France)', 'gb' => 'United Kingdom (United Kingdom)', 'eg' => 'Egypt (مصر)') as $code => $v) {
		$f[] = array('id_' => 'o' . $code, 'parent' => 'co', 'type' => 'option', 'value' => $v, 'id_op' => $code);
	}
	return $f;
}
function city(array $fields, $country, $state, $value) {
	$sub = array(array('id_' => 'co', 'value' => $country), array('id_' => 'st', 'value' => $state), array('id_' => 'ct', 'value' => $value));
	return S::check_row($fields[3], array('id_' => 'ct', 'value' => $value), $fields, array(), $sub);
}
$g = intl();
$r = city($g, 'United Arab Emirates (الإمارات العربيّة المتّحدة)', 'دبي (Dubai)', 'القطاع 2 (Al-Qita 2)');
t('intl, United Arab Emirates, Dubai: "القطاع 2 (Al-Qita 2)" chosen from the list is accepted', $r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
t('…stored as sent', $r['ok'] && $r['item']['value'] === 'القطاع 2 (Al-Qita 2)');
$r = city($g, 'France (France)', 'Auvergne - Rhone - Alpes', 'Lyon 01');
t('intl, France, Auvergne - Rhone - Alpes: "Lyon 01" chosen from the list is accepted', $r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
t('intl, Egypt, Cairo: "قسم 15 مايو (15 Mayu)" is accepted', city($g, 'Egypt (مصر)', 'القاهرة (Cairo)', 'قسم 15 مايو (15 Mayu)')['ok']);
t('the province is still read: "Lyon 01" under Dubai is refused', !city($g, 'United Arab Emirates (الإمارات العربيّة المتّحدة)', 'دبي (Dubai)', 'Lyon 01')['ok']);
// The submitted country counts only when the form offers it.
$r = city($g, 'Kuwait (الكويت)', '', 'صباح الأحمد 1 (Sabah al-Ahmad 1)');
t('a country the form does not offer (Kuwait) is not trusted: its city with a digit is refused', !$r['ok'], json_encode($r, JSON_UNESCAPED_UNICODE));
// The messages.
$r = city($g, 'United Arab Emirates (الإمارات العربيّة المتّحدة)', 'دبي (Dubai)', 'Flat 12 <b>');
t('a typed value with a digit and < > is refused (na_list)', !$r['ok'] && $r['code'] === 'na_list');
t('…its message names the field and the characters that are not allowed (1 2 < >)', !$r['ok'] && strpos($r['m'], 'City') !== false && strpos($r['m'], '1') !== false && strpos($r['m'], '2') !== false && strpos($r['m'], '&lt;') !== false && strpos($r['m'], '&gt;') !== false, $r['m']);
t('…and never tells the visitor to choose from the list', !$r['ok'] && stripos($r['m'], 'from the list') === false, $r['m']);
t('…each character is isolated (FSI … PDI), so it keeps its place in a right-to-left sentence', strpos($r['m'], "\u{2068}1\u{2069}") !== false, $r['m']);
$r = city($g, 'France (France)', 'Auvergne - Rhone - Alpes', str_repeat('a', 101));
t('more than 100 characters: refused, and the message says it is too long (100)', !$r['ok'] && strpos($r['m'], '100') !== false && stripos($r['m'], 'from the list') === false, $r['m']);
$r = city($g, 'France (France)', 'Auvergne - Rhone - Alpes', "Lyon\x07");
t('a control character: refused and shown as its code (U+0007)', !$r['ok'] && strpos($r['m'], 'U+0007') !== false, $r['m']);
t('a typed place without digits is still accepted (a city the list does not have)', city($g, 'France (France)', 'Auvergne - Rhone - Alpes', 'Villeurbanne')['ok']);
// A translated phrase is used as it is, its placeholders filled.
$tr = S::check_row($g[3], array('id_' => 'ct', 'value' => 'X9'), $g, array('addrPlaceCharsX' => 'در %1$s این نویسه‌ها مجاز نیست: %2$s'), array(array('id_' => 'co', 'value' => 'France (France)'), array('id_' => 'ct', 'value' => 'X9')));
t('a translated phrase gets the field and the characters', !$tr['ok'] && strpos($tr['m'], 'در ') === 0 && strpos($tr['m'], 'City') !== false && strpos($tr['m'], "\u{2068}9\u{2069}") !== false, $tr['m']);

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
