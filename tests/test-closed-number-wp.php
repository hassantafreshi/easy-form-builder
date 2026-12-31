<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * A disabled number, price or slider whose default the owner wrote with signs ("1,250", "12,5", "۱۲"): the entry and the
 * order get the number its box shows. A disabled price of "1,250" was dropped as changed, and nobody could pay. What the
 * browser sends in its place never gets in. A real WordPress; nothing is written.
 *
 * Run: php tests/test-closed-number-wp.php
 */
define('DOING_AJAX', true);
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require_once __DIR__ . '/../includes/class-Emsfb-formbuilder.php';
$pub = \Emsfb\_Public::$instance_efb ? \Emsfb\_Public::$instance_efb : new \Emsfb\_Public();
foreach (array('number', 'prcfld', 'range') as $type) {
	foreach (array('1,250' => '1250', '12,5' => '12.5', '1.250,50' => '1250.50', '۱۲' => '12', '7' => '7') as $own => $n) {
		$f = array('id_' => 'p', 'type' => $type, 'name' => 'P', 'disabled' => 1, 'value' => (string) $own, 'milen' => '0', 'mlen' => '99999');
		foreach (array($n, '1') as $sent) {
			$pub->prepare_validation_efb(0);
			$r = $pub->validate_rows_efb(array(array('type' => 'payment', 'steps' => 1, 'formName' => 'F', 'currency' => 'EUR', 'email_send_type' => false), array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S'), $f), array(array('id_' => 'p', 'type' => $type, 'name' => 'P', 'value' => $sent, 'price' => $sent)));
			$got = $r['rows'][0]['value'] ?? null;
			$ok = $r['ok'] && ($sent === $n ? $got !== null && (float) $got === (float) $n : $got === null || (float) $got === (float) $n);
			t("$type, default $own, sent $sent", $ok, true);
		}
	}
	t("$type: the box shows the same number", \Emsfb\Formbuilder::number_default_efb((object) array('type' => $type, 'value' => '1,250')), '1250');
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
