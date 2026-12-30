<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The visitor's answers as the server keeps them (_Public::validate_rows_efb() on a real WordPress, nothing is written):
 *  1 a Multiple Select with two choices of the same text: as many answers as were sent, never more.
 *
 * Run: php tests/test-visitor-rows-wp.php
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
$pub = \Emsfb\_Public::$instance_efb ? \Emsfb\_Public::$instance_efb : new \Emsfb\_Public();
/** The checks of a submit: [ok, stored values, field named, sentence]. */
$run = static function (array $fields, array $rows, array $ctx = array()) use ($pub) {
	$pub->prepare_validation_efb(0);
	$form = array_merge(array(array('type' => 'form', 'steps' => 1, 'formName' => 'T', 'email_send_type' => false)), array(array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S')), $fields);
	$r = $pub->validate_rows_efb($form, $rows, $ctx);
	return array($r['ok'], array_map(static function ($x) { return $x['value'] ?? null; }, $r['rows']), $r['field_id'], $r['m']);
};
$opt = static function ($id, $parent, $value) { return array('id_' => $id, 'type' => 'option', 'parent' => $parent, 'value' => $value); };

/* 1 Multiple Select, equal texts */
$ms = array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'maxSelect' => 3, 'minSelect' => 0), $opt('m1', 'ms', 'Red'), $opt('m2', 'ms', 'Red'), $opt('m3', 'ms', 'Tea &amp; milk'));
$ans = static function ($v) { return array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'id_ob' => 'ms', 'value' => $v)); };
foreach (array('two equal names' => 'Red@efb!Red@efb!', 'one of two equal names' => 'Red@efb!', 'an & as the browser sends it' => 'Red@efb!Tea & milk@efb!') as $n => $v) {
	$r = $run($ms, $ans($v));
	t("1 $n: kept as sent", array($r[0], $r[1]), array(true, array($v)));
}
t('1 a name that is no choice is dropped', $run($ms, $ans('Red@efb!Green@efb!'))[1], array('Red@efb!'));
t('1 three equal names, two choices: two', $run($ms, $ans('Red@efb!Red@efb!Red@efb!'))[1], array('Red@efb!Red@efb!'));
t('1 only unknown names: refused at the field', array_slice($run($ms, $ans('Green@efb!')), 0, 3), array(false, array(null), 'ms'));

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
