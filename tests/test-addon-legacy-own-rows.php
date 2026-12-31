<?php
/**
 * Older Stripe, PayPal and Persia Pay field: what the visitor cannot change counts with the owner's value
 * (legacy-own-rows-efb.php of the three add-ons).
 *
 *  1. the plugin's efb_legacy_order_rows() is asked when there is one, and its refusal answers the request;
 *  2. with an older plugin a fixed value of the form is read by the add-on; an honest order is priced as it was sent, and
 *     what a rule or a look-up may have changed stays as it was sent;
 *  3. the three add-ons ship the same file and ask it before they price an order.
 *
 * Run: php tests/test-addon-legacy-own-rows.php
 */
define('ABSPATH', __DIR__ . '/');
class EfbOrStop extends Exception { public $data; public function __construct($d) { parent::__construct('json'); $this->data = $d; } }
function esc_html__($s, $d = '') { return $s; }
function esc_html($s) { return htmlspecialchars($s); }
function wp_strip_all_tags($s) { return strip_tags($s); }
function get_option($k, $d = false) { return $GLOBALS['pro'] ?? 1; }
function wp_send_json_success($d) { throw new EfbOrStop($d); }
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n"; $failed++;
}
$dir = array();
foreach (array('stripe', 'paypal', 'persiapay') as $a) foreach (array(getenv('EFB_VENDORES_DIR') ?: '', __DIR__ . '/../vendor') as $d) if (!isset($dir[$a]) && $d !== '' && is_dir("$d/$a")) $dir[$a] = "$d/$a";
if (count($dir) < 3) { echo "[SKIP] the Stripe, PayPal and Persia Pay add-ons were not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
/* 3. */
$sums = array();
foreach ($dir as $a => $d) $sums[] = is_readable("$d/legacy-own-rows-efb.php") ? md5_file("$d/legacy-own-rows-efb.php") : "none in $a";
t('the three add-ons ship the same file', count(array_unique($sums)), 1);
foreach (array('stripe' => 'class-Emsfb-stripe-legacy.php', 'paypal' => 'class-Emsfb-paypal-handler.php', 'persiapay' => 'zarinpal.php') as $a => $f) {
	$s = file_get_contents("{$dir[$a]}/$f");
	$at = strpos($s, 'Legacy_Own_Rows_V1::take(');
	t("$a asks it before the price", $at !== false && $at < (strpos($s, 'Legacy_Server_Price_V1::price(') ?: strpos($s, 'apply_server_prices($val_')), true);
}
if (!is_readable("{$dir['stripe']}/legacy-own-rows-efb.php")) { echo "RESULTS: {$passed} passed, {$failed} failed\n"; exit(1); }
require "{$dir['stripe']}/legacy-own-rows-efb.php";

/* 2. */
$opt = function ($id, $of, $v, $p) { return array('id_' => $id, 'parent' => $of, 'type' => 'option', 'value' => $v, 'price' => $p); };
$form = function ($f, $row0 = array()) use ($opt) { return array_merge(array($row0 + array('type' => 'payment'), array('id_' => 'tic', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1), $opt('t1', 'tic', 'Adult', '25')), $f, array(array('id_' => 'pay', 'type' => 'paypal', 'step' => 1))); };
$adult = array('id_' => 'tic', 'type' => 'payRadio', 'id_ob' => 't1', 'value' => 'Adult', 'price' => '25', 'form_id' => 7);
$take = function ($form, $rows) use ($adult) { try { return \Emsfb\Legacy_Own_Rows_V1::take(array_merge(array($adult), $rows), $form, 7); } catch (EfbOrStop $s) { return $s->data; } };
$sum = function ($rows) { return isset($rows['m']) ? $rows['field_id'] . ' ' . $rows['m'] : (float) array_sum(array_column($rows, 'price')); };
$fee = array('id_' => 'fee', 'type' => 'prcfld', 'name' => 'Fee', 'value' => '20', 'step' => 1);
$paid = function ($v, $x = array()) { return $x + array('id_' => 'fee', 'id_ob' => 'fee_', 'type' => 'prcfld', 'value' => $v, 'price' => $v); };
foreach (array('disabled' => '1', 'hidden' => true) as $k => $on) {
	$f = $form(array(array($k => $on) + $fee));
	t("a $k fee as the page has it: the rows as they were sent", $take($f, array($paid('20'))), array($adult, $paid('20')));
	foreach (array('left out' => array(), '0 sent' => array($paid('0')), 'without its price' => array(array('id_' => 'fee', 'type' => 'prcfld', 'value' => '20')), 'sent as another form\'s' => array($paid('20', array('form_id' => 8, 'price' => '0')))) as $n => $r) t("a $k fee, $n", $sum($take($f, $r)), 45.0);
	foreach (array('payRadio', 'paySelect', 'payCheckbox', 'payMultiselect') as $type) {
		$c = $form(array(array($k => $on, 'id_' => 'cho', 'type' => $type, 'name' => 'Booking', 'value' => array('o1'), 'step' => 1), $opt('o1', 'cho', 'Standard', '20'), $opt('o2', 'cho', 'None', '0')));
		$own = array('id_' => 'cho', 'type' => $type, 'price' => '20') + ($type === 'payMultiselect' ? array('ids' => 'o1', 'value' => 'Standard@efb!') : array('id_ob' => 'o1', 'value' => 'Standard'));
		t("a $k $type as the page has it", $take($c, array($own)), array($adult, $own));
		t("a $k $type, left out", $sum($take($c, array())), 45.0);
		t("a $k $type, another choice", $sum($take($c, array(array('id_' => 'cho', 'type' => $type, 'id_ob' => 'o2', 'ids' => 'o2', 'value' => 'None', 'price' => '0')))), 45.0);
	}
}
t('an open price with a default is the visitor\'s', $sum($take($form(array($fee)), array())), 25.0);
t('a hidden fee the address may fill', $sum($take($form(array(array('hidden' => '1', 'prefill_key' => 'fee') + $fee)), array($paid('5')))), 30.0);
t('a hidden fee a look-up filled', $sum($take($form(array(array('hidden' => '1') + $fee), array('autofill_conditions' => array(array('id_' => 'fee')))), array($paid('5')))), 30.0);
$rule = array('logic_rules' => array(array('actions' => array(array('type' => 'show_field', 'target' => 'fee')))));
t('a fee a rule shows', $sum($take($form(array(array('hidden' => '1') + $fee), $rule), array())), 25.0);
t('a disabled fee no rule names', $sum($take($form(array(array('disabled' => '1') + $fee), array('logic_rules' => array(array('actions' => array(array('type' => 'show_field', 'target' => 'note')))))), array())), 45.0);
$req = array('required' => '1', 'value' => '', 'name' => 'Donation <i>now</i>') + $fee;
t('a required price left out is named', $sum($take($form(array($req)), array())), 'fee Donation now: This field is required.');
t('... or empty', $sum($take($form(array($req)), array($paid('')))), 'fee Donation now: This field is required.');
t('... a 0 is an answer', $sum($take($form(array($req)), array($paid('0')))), 25.0);
t('... not on a step after the payment', $sum($take($form(array(array('step' => 2) + $req)), array())), 25.0);
$GLOBALS['pro'] = 2;
t('... not on the free plan (the page has a notice there)', $sum($take($form(array($req)), array())), 25.0);
$GLOBALS['pro'] = 1;
t('what is no list of rows is left to the price', \Emsfb\Legacy_Own_Rows_V1::take('x', array(array()), 7), 'x');

/* 1. */
if (true) { function efb_legacy_order_rows($rows, $form, $request) { $GLOBALS['asked'] = $request; return $GLOBALS['answer']; } }
$GLOBALS['answer'] = array(array('own'), null);
t('the plugin\'s own function is asked', \Emsfb\Legacy_Own_Rows_V1::take(array(), array(array('type' => 'payment')), 7, array('url' => 'https://site.example/?a=1', 'query' => array('x'), 'value' => 'y')), array('own'));
t('... with the form and the address of the page', $GLOBALS['asked'], array('id' => 7, 'url' => 'https://site.example/?a=1'));
$GLOBALS['answer'] = array(array(), array('success' => false, 'm' => 'Room: This field is required.', 'field_id' => 'r'));
t('... and its refusal answers the request', $sum($take($form(array()), array())), 'r Room: This field is required.');
echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
