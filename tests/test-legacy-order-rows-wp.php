<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * efb_legacy_order_rows(): what an order of the older Stripe, PayPal or Persia Pay field is priced from (a real WordPress,
 * nothing is written). A field the visitor cannot change counts with the owner's value, a required price without an answer is
 * named, and the rows of an honest order are priced as they were sent.
 *
 * Run: php tests/test-legacy-order-rows-wp.php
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
if (!function_exists('efb_legacy_order_rows')) { t('the function is there', false, true); echo "\nRESULTS: 0 passed, 1 failed\n"; exit(1); }
if (!\Emsfb\_Public::$instance_efb) new \Emsfb\_Public();
$plan = static function () { return 1; };
add_filter('pre_option_emsfb_pro', $plan);
$opt = static function ($id, $of, $v, $p) { return array('id_' => $id, 'parent' => $of, 'type' => 'option', 'value' => $v, 'price' => $p); };
$ticket = array('id_' => 'tic', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1);
$form = static function ($fields, $row0 = array()) use ($opt, $ticket) { return array_merge(array($row0 + array('type' => 'payment', 'currency' => 'eur', 'steps' => 2), array('id_' => '1', 'type' => 'step', 'step' => 1), $ticket, $opt('t1', 'tic', 'Adult', '25')), $fields, array(array('id_' => 'pay', 'type' => 'stripe', 'step' => 1))); };
$adult = array('id_' => 'tic', 'type' => 'payRadio', 'id_ob' => 't1', 'value' => 'Adult', 'price' => '25', 'form_id' => 7);
/** The price of the rows, or the field and the sentence of the refusal. */
$is = static function ($form, $rows, $request = array()) use ($adult) {
	list($rows, $no) = efb_legacy_order_rows(array_merge(array($adult), $rows), $form, $request + array('id' => 7, 'url' => home_url('/')));
	if ($no) return $no['field_id'] . ' ' . html_entity_decode($no['m']);
	$n = 0.0;
	foreach ($rows as $r) {
		if (($r['type'] ?? '') !== 'payMultiselect') { $n += (float) ($r['price'] ?? 0); continue; }
		foreach ($form as $o) if (in_array($o['id_'] ?? '', explode(',', $r['ids'] ?? ''), true)) $n += $o['price'];
	}
	return $n;
};
$fee = array('id_' => 'fee', 'type' => 'prcfld', 'name' => 'Fee', 'value' => '20', 'step' => 1);
$paid = static function ($v, $x = array()) { return $x + array('id_' => 'fee', 'id_ob' => 'fee_', 'type' => 'prcfld', 'value' => $v, 'price' => $v); };
foreach (array('disabled', 'hidden') as $k) {
	$f = $form(array(array($k => '1') + $fee));
	foreach (array('as the page has it' => array($paid('20')), 'left out' => array(), '0 sent' => array($paid('0')), 'without its price' => array(array('id_' => 'fee', 'type' => 'prcfld', 'value' => '20')), 'under another type' => array($paid('20', array('type' => 'text'))), 'next to a row nobody knows' => array(array('id_' => 'tic', 'type' => 'zz', 'value' => array('a')))) as $n => $r) t("a $k fee: $n", $is($f, $r), 45.0);
	t("a $k fee on a later step", $is($form(array(array($k => '1', 'step' => 2) + $fee)), array()), 45.0);
	foreach (array('payRadio', 'paySelect', 'payCheckbox', 'payMultiselect') as $type) {
		$c = $form(array(array($k => '1', 'id_' => 'cho', 'type' => $type, 'name' => 'Booking', 'value' => array('o1'), 'step' => 1), $opt('o1', 'cho', 'Standard', '20'), $opt('o2', 'cho', 'None', '0')));
		$own = array('id_' => 'cho', 'type' => $type, 'price' => '20', 'form_id' => 7) + ($type === 'payMultiselect' ? array('ids' => 'o1', 'value' => 'Standard@efb!') : array('id_ob' => 'o1', 'value' => 'Standard'));
		t("a $k $type as the page has it: its rows stay", efb_legacy_order_rows(array($adult, $own), $c, array('id' => 7)), array(array($adult, $own), null));
		t("a $k $type: left out", $is($c, array()), 45.0);
		t("a $k $type: another choice", $is($c, array(array('id_' => 'cho', 'type' => $type, 'id_ob' => 'o2', 'ids' => 'o2', 'value' => 'None', 'price' => '0'))), 45.0);
	}
}
t('an open price with a default is the visitor\'s', $is($form(array($fee)), array()), 25.0);
t('a hidden fee the address fills', $is($form(array(array('hidden' => '1', 'prefill_key' => 'fee') + $fee)), array($paid('5')), array('url' => home_url('/?fee=5'))), 30.0);
t('a hidden fee a look-up fills', $is($form(array(array('hidden' => '1') + $fee), array('autofill_conditions' => array(array('id_' => 'fee')), 'autofill_id' => 3)), array($paid('5'))), 30.0);
t('a fee that only members see, a page from a cache', $is($form(array(array('disabled' => '1', 'vis_mode' => 'in') + $fee)), array()), 25.0);
/* required */
$need = __('This field is required.', 'easy-form-builder');
$req = array('required' => '1', 'value' => '', 'name' => 'Donation') + $fee;
t('a required price: left out', $is($form(array($req)), array()), "fee Donation: $need");
t('a required price: empty', $is($form(array($req)), array($paid(''))), "fee Donation: $need");
t('a required price: 0 is an answer', $is($form(array($req)), array($paid('0'))), 25.0);
t('a required price: filled in', $is($form(array($req)), array($paid('8'))), 33.0);
t('a required price with a message of its own', $is($form(array(array('customRequiredMsg' => 'Please choose %s') + $req)), array()), 'fee Please choose <b>Donation</b>');
t('a required price on a step after the payment', $is($form(array(array('step' => 2) + $req)), array()), 25.0);
foreach (array('payRadio', 'paySelect', 'payCheckbox', 'payMultiselect') as $type) foreach (array('left out' => array(), 'empty' => array(array('id_' => 'cho', 'type' => $type, 'id_ob' => 'cho_', 'value' => ''))) as $n => $r) t("a required $type: $n", $is($form(array(array('id_' => 'cho', 'type' => $type, 'required' => '1', 'name' => 'Is it a room?', 'step' => 1), $opt('o1', 'cho', 'Big', '20'))), $r), "cho Is it a room? $need");
remove_filter('pre_option_emsfb_pro', $plan); $free = static function () { return 2; }; add_filter('pre_option_emsfb_pro', $free);
t('the free plan has no price field on the page: not asked for', $is($form(array($req)), array()), 25.0);
t('... and not in the price', $is($form(array(array('disabled' => '1') + $fee)), array()), 25.0);
remove_filter('pre_option_emsfb_pro', $free); add_filter('pre_option_emsfb_pro', $plan);
/* rules */
if (has_filter('efb_logic_prepare_submission')) {
	$rule = static function ($do) { return array('logic_rules' => array(array('id' => 'r', 'enabled' => true, 'priority' => 1, 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'tic', 'compare' => 'is', 'value' => 't1'))), 'actions' => array($do)))); };
	$txt = array('id_' => 'txt', 'type' => 'text', 'name' => 'Note', 'step' => 1);
	t('a rule about something else: the closed fee counts', $is($form(array(array('disabled' => '1') + $fee, $txt), $rule(array('type' => 'show_field', 'target' => 'txt'))), array()), 45.0);
	t('a rule hides the closed fee: it does not', $is($form(array(array('disabled' => '1') + $fee, $txt), $rule(array('type' => 'hide_field', 'target' => 'fee'))), array()), 25.0);
	t('a rule hides a required price: not asked for', $is($form(array($req), $rule(array('type' => 'hide_field', 'target' => 'fee'))), array()), 25.0);
	t('a rule makes a price optional', $is($form(array($req), $rule(array('type' => 'set_optional', 'target' => 'fee'))), array()), 25.0);
	t('a rule makes a price required', $is($form(array(array('required' => '0') + $req), $rule(array('type' => 'set_required', 'target' => 'fee'))), array()), "fee Donation: $need");
	$qty = array('id_' => 'qty', 'type' => 'number', 'name' => 'Guests', 'step' => 1, 'required' => '1');
	$by = array('logic_rules' => array(array('id' => 'r', 'enabled' => true, 'priority' => 1, 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'qty', 'compare' => 'gt', 'value' => '0'))), 'actions' => array(array('type' => 'calculate', 'target' => 'fee', 'value' => '{qty}*5')))));
	t('a rule prices an open field from a required number: the number left out is asked for', $is($form(array($fee, $qty), $by), array($paid('1'))), "qty Guests: $need");
	$ask = static function ($f, $sent) use ($adult) { $n = 0; foreach (\Emsfb\Builder_Api::apply_server_prices(efb_legacy_order_rows(array($adult, $sent), $f, array('id' => 7, 'url' => home_url('/')))[0], $f)[0] as $r) $n += (float) ($r['price'] ?? 0); return $n; }; // as the add-ons do
	t('... it does not apply: a closed field has the owner\'s value, an open one the visitor\'s', array($ask($form(array(array('disabled' => '1') + $fee, array('required' => '0') + $qty), $by), $paid('1')), $ask($form(array($fee, array('required' => '0') + $qty), $by), $paid('8'))), array(45.0, 33.0));
} else echo "[SKIP] Conditional Logic is off\n";
/* a calculation that is a price */
if (class_exists('\\Emsfb\\Calc') && \Emsfb\Calc::plan_ok('calc_price')) {
	$cal = array('id_' => 'cal', 'type' => 'calc', 'name' => 'Nights total', 'calc_as_price' => '1', 'formula' => '{qty}*10', 'step' => 1);
	$qty = array('id_' => 'qty', 'type' => 'number', 'name' => 'Nights', 'value' => '3', 'step' => 1);
	foreach (array('disabled', 'hidden', 'readonly') as $k) t("a calculation from a $k number: both left out", $is($form(array(array($k => '1') + $qty, $cal)), array()), 55.0);
	t('a calculation from a required number: the number is named', $is($form(array(array('required' => '1', 'value' => '') + $qty, $cal)), array()), "qty Nights: $need");
} else echo "[SKIP] Calculation is off\n";
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
