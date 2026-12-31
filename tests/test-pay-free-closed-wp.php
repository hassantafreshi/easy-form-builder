<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * An order is free only by the form as it is stored (a real WordPress, nothing is written): a field the visitor cannot
 * change counts with the owner's value, whatever a request sends for it or leaves out, and a calculation counts only with
 * answers that are there. An honest order, and a field a rule has opened, are taken as before.
 *
 * Run: php tests/test-pay-free-closed-wp.php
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
$call = static function ($m, ...$a) use ($pub) { $r = new ReflectionMethod('\Emsfb\_Public', $m); $r->setAccessible(true); return $r->invoke($pub, ...$a); };
$opt = static function ($id, $of, $v, $x = array()) { return $x + array('id_' => $id, 'parent' => $of, 'type' => 'option', 'value' => $v); };
$pf = array('id_' => 'pf', 'type' => 'stripe', 'name' => 'Pay');
$base = array(array('type' => 'payment', 'currency' => 'EUR', 'paymentmethod' => 'charge', 'steps' => 1), array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S'));
/** The answer for an order: free, or the refusal with its field or amount. */
$is = static function (array $fields, array $rows, $skip = array(), $logic = null) use ($pub, $call, $base, $pf) {
	$form = array_merge($base, $fields, array($pf));
	$pub->prepare_validation_efb(0);
	$rows = $call('readonly_rows_efb', $form, $rows, array());
	$rows = $call('closed_rows_efb', $form, $rows, array('id' => 7), $skip, $logic);
	$a = \Emsfb\Payments\Service::free(array('form' => $form, 'rows' => $rows, 'skip' => $skip, 'payer_email' => ''));
	return isset($a['row']) ? 'free' : $a['code'] . (isset($a['total_minor']) ? ' ' . $a['total_minor'] : '') . (isset($a['field_id']) ? '@' . $a['field_id'] : '');
};
$row = static function ($id, $type, $v, $ob = '') { return array('id_' => $id, 'type' => $type, 'value' => $v, 'id_ob' => $ob ?: $id . '_'); };

/** The total of an order that is not free. */
$total = static function (array $fields, array $rows, $row0 = array()) use ($pub, $call, $base, $pf) {
	$form = array_merge($base, $fields, array($pf));
	$form[0] += $row0;
	$pub->prepare_validation_efb(0);
	$rows = $call('closed_rows_efb', $form, array_merge($rows, array(array('type' => 'w_link', 'value' => 'x'))), array('id' => 7), array(), null);
	return array(\Emsfb\Payments\Pricing::quote($form, $rows, array())['total_minor'] ?? 0, end($rows)['type']);
};
$ticket = array(array('id_' => 'tic', 'type' => 'payRadio', 'name' => 'Ticket'), $opt('t1', 'tic', 'Adult', array('price' => '25')));
$adult = $row('tic', 'payRadio', 'Adult', 't1');
foreach (array('hidden', 'disabled') as $k) {
	$fee = array(array('id_' => 'fee', 'type' => 'prcfld', 'name' => 'Fee', $k => '1', 'value' => '20'));
	foreach (array('as the page has it' => array($row('fee', 'prcfld', '20')), 'left out' => array(), '0 sent' => array($row('fee', 'prcfld', '0'))) as $n => $r) t("a ticket and a $k fee: $n", $total(array_merge($ticket, $fee), array_merge(array($adult), $r)), array(4500, 'w_link'));
}
$fee[0] = array('hidden' => '1', 'disabled' => '0') + $fee[0];
t('a hidden fee the address fills', $total(array_merge($ticket, array($fee[0] + array('prefill_key' => 'fee'))), array($adult, $row('fee', 'prcfld', '5'))), array(3000, 'w_link'));
t('a hidden fee a look-up fills', $total(array_merge($ticket, $fee), array($adult, $row('fee', 'prcfld', '5')), array('autofill_conditions' => array(array('id_' => 'fee')))), array(3000, 'w_link'));

foreach (array('hidden', 'disabled') as $k) {
	$p = array(array('id_' => 'amt', 'type' => 'prcfld', 'name' => 'Membership', $k => '1', 'value' => '20'));
	t("a $k price: 0 sent", $is($p, array($row('amt', 'prcfld', '0'))), 'pay_needed 2000');
	t("a $k price: as the page has it", $is($p, array($row('amt', 'prcfld', '20'))), 'pay_needed 2000');
	t("a $k price: left out", strpos($is($p, array()), 'free') === false, true);
	t("the owner's own 0 in a $k price", $is(array(array('value' => '0') + $p[0]), array($row('amt', 'prcfld', '0'))), 'free');
	$c = array(array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', $k => '1', 'value' => 'r1'), $opt('r0', 'rad', 'Free', array('price' => '0')), $opt('r1', 'rad', 'Adult', array('price' => '25')));
	t("a $k choice: another one sent", $is($c, array($row('rad', 'payRadio', 'Free', 'r0'))), 'pay_needed 2500');
	$m = array(array('id_' => 'mul', 'type' => 'payMultiselect', 'name' => 'Days', $k => '1', 'value' => array('m1', 'm2')), $opt('m0', 'mul', 'None', array('price' => '0')), $opt('m1', 'mul', 'Mon', array('price' => '4')), $opt('m2', 'mul', 'Tue', array('price' => '5')));
	t("a $k list: another choice sent", $is($m, array($row('mul', 'payMultiselect', 'None@efb!'))), 'pay_needed 900');
}
$x = array(array('id_' => 'amt', 'type' => 'prcfld', 'name' => 'Price', 'hidden' => '1', 'value' => '20'));
t('a hidden price a rule shows is the visitor\'s', $is($x, array($row('amt', 'prcfld', '0')), array(), array('written_fields' => array())), 'free');
t('... and one the rules leave out counts nothing', $is(array_merge($x, array(array('id_' => 'q', 'type' => 'prcfld', 'name' => 'Tip'))), array(), array('amt'), array()), 'free');
t('a disabled price a rule wrote', $is(array(array('hidden' => '0', 'disabled' => '1') + $x[0]), array($row('amt', 'prcfld', '0')), array(), array('written_fields' => array('amt'))), 'free');

if (class_exists('\\Emsfb\\Calc') && \Emsfb\Calc::plan_ok('calc_price')) {
	$cal = static function ($f, $x = array()) { return $x + array('id_' => 'cal', 'type' => 'calc', 'name' => 'Sum', 'calc_as_price' => '1', 'num_decimals' => '3', 'formula' => $f); };
	$n = array('id_' => 'qty', 'type' => 'number', 'name' => 'Nights');
	foreach (array('hidden', 'disabled', 'readonly') as $k) {
		$f = array(array($k => '1', 'value' => '3') + $n, $cal('{qty}*10'));
		t("a calculation from a $k number: 0 sent", $is($f, array($row('qty', 'number', '0'))), 'pay_needed 3000');
		t("a calculation from a $k number: left out", strpos($is($f, array()), 'free') === false, true);
	}
	$s = array(array('id_' => 'sel', 'type' => 'select', 'name' => 'Room', 'hidden' => '1', 'value' => 's5'), $opt('s5', 'sel', 'Big', array('calc' => '5')), $opt('s0', 'sel', 'None', array('calc' => '0')), $cal('{sel}*10'));
	t('a calculation from a hidden choice: another one sent', $is($s, array($row('sel', 'select', 'None', 's0'))), 'pay_needed 5000');
	foreach (array('zero', 'blank') as $e) {
		t("nothing filled in ($e): the number is named", $is(array($n, $cal('{qty}*10', array('calc_empty' => $e))), array()), 'no_amount@qty');
		t("0 filled in ($e): the formula gives 0", $is(array($n, $cal('{qty}*10', array('calc_empty' => $e))), array($row('qty', 'number', '0'))), 'free');
	}
	$rep = static function ($min) { return array(array('id_' => 'rep', 'type' => 'repeater', 'name' => 'People', 'min_rows' => $min), array('id_' => 'n', 'type' => 'number', 'name' => 'Nights', 'group' => 'rep')); };
	$n0 = array('rg' => 'rep', 'ri' => 0) + $row('n', 'number', '0');
	t('nothing filled in in the rows of a repeater', $is(array_merge($rep('1'), array($cal('sum({rep.n})*10'))), array()), 'no_amount@n');
	t('... 0 filled in', $is(array_merge($rep('1'), array($cal('sum({rep.n})*10'))), array($n0)), 'free');
	t('... a repeater without a row', $is(array_merge($rep('0'), array($cal('sum({rep.n})*10'))), array()), 'free');
	t('a result of 0.004 is not 0', $is(array($n, $cal('{qty}/1000')), array($row('qty', 'number', '4'))), 'no_amount@cal');
	t('extras nobody chose may be left out', $is(array(array('id_' => 'ex', 'type' => 'checkbox', 'name' => 'Extras'), $opt('e1', 'ex', 'Towel', array('calc' => '2')), $cal('{ex}*2')), array()), 'free');
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
