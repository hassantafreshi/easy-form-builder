<?php
/**
 * Priced lists on the public page: a priced multiple select shows its prices in the form's currency (it said "USD" in
 * every form); a priced select names each choice with its price, as display text only (the stored value stays the
 * option's value), without repeating a price the owner wrote into the name; the first entry of an optional select can
 * be chosen again, that of a required one can not.
 *
 * Run: php tests/test-priced-lists-render.php
 */
if (!function_exists('wp_json_encode')) { function wp_json_encode($v) { return json_encode($v); } }
if (!function_exists('get_locale')) { function get_locale() { return $GLOBALS['efb_loc'] ?? 'en_US'; } }
if (!function_exists('__')) { function __($s) { return $s; } }
require_once __DIR__ . '/field-rules-render-lib.php';
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-money.php';
$pass = 0; $fail = 0;
function check($l, $ok, $d = '') { global $pass, $fail; if ($ok) { $pass++; echo "[PASS] $l\n"; } else { $fail++; echo "[FAIL] $l " . substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 700) . "\n"; } }
function page($type, array $opts, array $row0 = array(), array $extra = array(), array $more = array()) {
	$f = efb_fr_field('f1', $type, $extra + array('minSelect' => '0', 'maxSelect' => '2'));
	$rows = array((object) ($row0 + array('type' => 'payment', 'steps' => 1, 'formName' => 'T', 'currency' => 'EUR')), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'), (object) $f);
	foreach ($opts as $i => $o) $rows[] = (object) array('id_' => 'o' . $i, 'dataId' => 'o' . $i . '-id', 'parent' => 'f1', 'type' => 'option', 'value' => $o[0], 'id_op' => 'o' . $i, 'step' => '1', 'price' => $o[1]);
	foreach ($more as $m) $rows[] = (object) $m;
	$fb = new \Emsfb\Formbuilder($rows, true);
	$r = $fb->addNewElement_efb(2, 'f1', 7, array('nothingSelected' => 'Nothing selected', 'selectOption' => 'Select an option', 'search' => 'Search'), true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
/** option id => array(value, shown text) */
function options($h) { preg_match_all('#<option[^>]*data-op="(\w+)" value="([^"]*)"[^>]*>(.*?)</option>#s', $h, $m, PREG_SET_ORDER); $r = array(); foreach ($m as $x) $r[$x[1]] = array(html_entity_decode($x[2], ENT_QUOTES), html_entity_decode($x[3], ENT_QUOTES)); return $r; }
$plain = function ($s) { return preg_replace('/[\x{2066}-\x{2069}\x{200e}\x{200f}]/u', '', html_entity_decode(strip_tags($s))); };

$h = page('payMultiselect', array(array('Tuesday', '4'), array('Wednesday', '6.5')));
check('priced multiple select: the form\'s currency, no USD', strpos($h, 'USD') === false && strpos($plain($h), '€4.00') !== false && strpos($plain($h), '€6.50') !== false, $plain($h));
$h = page('payMultiselect', array(array('A', '450000')), array('currency' => 'JPY'));
check('…with the decimals of that currency (yen: none)', preg_match('/450,000(?!\.)/', $plain($h)) === 1, $plain($h));
$h = page('multiselect', array(array('A', '4')));
check('an ordinary multiple select shows no price', strpos($h, 'efb-crrncy') === false);

$o = options(page('paySelect', array(array('Stalls', '11'), array('Balcony', '7'), array('Free seat', '0'), array('Box 25 €', '25'), array('Row 12', '1.2'), array('Hall 1,250.00', '1250'), array('لژ ۳۰', '30'))));
check('priced select: the price stands behind the name', isset($o['o0']) && $o['o0'] === array('Stalls', 'Stalls (€11.00)') && $o['o1'][1] === 'Balcony (€7.00)', $o);
check('a free choice has no price', $o['o2'][1] === 'Free seat', $o['o2']);
check('a price the owner wrote into the name is not repeated (also 1,250.00 and Persian digits)', $o['o3'][1] === 'Box 25 €' && $o['o5'][1] === 'Hall 1,250.00' && $o['o6'][1] === 'لژ ۳۰', $o);
check('a number that is not the price does not hide it', $o['o4'][1] === 'Row 12 (€1.20)', $o['o4']);
check('the stored value is the name alone', array_column($o, 0) === array('Stalls', 'Balcony', 'Free seat', 'Box 25 €', 'Row 12', 'Hall 1,250.00', 'لژ ۳۰'), $o);
$h = page('paySelect', array(array('<img src=x onerror=alert(1)>"A" & \'B\'', '3'), array('</option></select><script>x()</script>', '4')));
check('markup in a choice stays text, with and without a price', strpos($h, '<img') === false && strpos($h, '<script') === false && strpos($h, '"A"') === false, $h);
$o = options(page('select', array(array('Stalls', '11'))));
check('an ordinary select shows no price', $o['o0'][1] === 'Stalls', $o);
$h = page('paySelect', array(array('Stalls', '110000')), array('currency' => 'IRT'), array(), array(array('id_' => 'p', 'type' => 'persiaPay', 'step' => '1')));
check('on the older Persia Pay field the list says the rials that are charged', preg_match('/110,?000/', $plain($h)) === 1 && stripos($plain($h), 'toman') === false, $plain($h));

$ph = function ($h) { return preg_match('#<option[^>]*id="efbNotingSelected"[^>]*>#', $h, $m) ? $m[0] : ''; };
foreach (array('select', 'paySelect') as $t) {
	foreach (array(array(0, false), array('0', false), array(false, false), array('', false), array(1, true), array('1', true), array(true, true)) as $r) {
		$x = $ph(page($t, array(array('A', '1')), array(), array('required' => $r[0])));
		check($t . ', required ' . var_export($r[0], true) . ': "Nothing selected" ' . ($r[1] ? 'is only a hint' : 'can be chosen again') . ', value empty', $x !== '' && strpos($x, 'value=""') !== false && (strpos($x, 'disabled') !== false) === $r[1] && strpos($x, 'selected') !== false, $x);
	}
}
echo "\nRESULTS: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
