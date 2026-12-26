<?php
/**
 * The older Persia Pay field keeps the answers of a visitor who is at the bank, for the page the bank opens (perhaps in
 * another browser). A kept text comes back whole: nothing in angle brackets is lost and nothing can be read as a tag
 * ("<" gets a space where one could begin); a long text in Persian letters fits as well as a Latin one.
 *
 * Run: php tests/test-persiapay-kept-text.php
 */
define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
$passed = 0; $failed = 0;
function t($name, $actual, $expected = true) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . substr(var_export($actual, true), 0, 300) . "\n";
	$failed++;
}
$dir = (getenv('EFB_ADDONS_REPO') ?: __DIR__ . '/../vendor') . '/persiapay';
if (!is_file("$dir/zarinpal.php")) { echo "SKIP: the add-on is not here\n"; exit(0); }
$kept = array();
function add_option($k, $v) { $GLOBALS['kept'][] = $v; return true; }
function delete_option($k) { return true; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function apply_filters($h, $v) { return $v; }
function add_action() {}
function add_filter() {}
$wpdb = new class { public $options = 'wp_options'; public $prefix = 'wp_'; public function get_var() { return 0; } public function get_results() { return array(); } };
require_once "$dir/zarinpal.php";
$c = 'Emsfb\zarinPalEFB';
$keep = new ReflectionMethod($c, 'keep_answers_efb');
$keep->setAccessible(true);
$back = function ($value) use ($keep) {
	$GLOBALS['kept'] = array();
	$keep->invoke(null, array('value' => json_encode(array(array('id_' => 'a', 'type' => 'textarea', 'value' => $value, 'form_id' => 5)), JSON_UNESCAPED_UNICODE)), 5, 'TRACK1', 'A1', str_repeat('k', 32), array());
	$v = $GLOBALS['kept'] ? json_decode(substr($GLOBALS['kept'][0], strpos($GLOBALS['kept'][0], '|') + 1), true) : null;
	return $v['r'][0]['value'] ?? null;
};
foreach (array(
	array('Mina <b@example.test>', 'Mina < b@example.test>'),
	array('5<b and a>c', '5< b and a>c'),
	array('a <b', 'a <b'),
	array('1 < 2 & 3 > 2, <3', '1 < 2 & 3 > 2, <3'),
	array("line 1\nline 2 \"x\" 'y'", "line 1\nline 2 \"x\" 'y'"),
	array('سلام <دوست> من', 'سلام <دوست> من'),
) as $x) t('kept: ' . json_encode($x[0], JSON_UNESCAPED_UNICODE), $back($x[0]), $x[1]);
$bad = array('<b>x</b>', '<i<i a=1>', '<<p>p a=1>', '<p a=1', '<!--x-->', "<p\n a=1>", '</p>', '<?x?>', str_repeat('<p>', 50));
t('no tag can begin in a kept text', array_filter($bad, function ($x) use ($back) { return (bool) preg_match('~<[a-z!/?]~i', (string) $back($x)); }), array());
t('... and its other characters are all there', array_filter($bad, function ($x) use ($back) { return str_replace(' ', '', (string) $back($x)) !== str_replace(' ', '', $x); }), array());
$long = str_repeat('متن بلند ', 30000);
t('a Persian text of 270,000 characters is kept', $back($long) === $long, true);
t('a text over the limit is not kept', $back(str_repeat('long ', 220000)), null);
$t0 = microtime(true);
$back(str_repeat('<a', 300000));
t('a long row of "<" is no work', microtime(true) - $t0 < 2, true);
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
