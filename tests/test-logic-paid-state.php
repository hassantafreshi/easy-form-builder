<?php
/**
 * The payment state Conditional Logic reads ("is paid", the amount) is the saved order's, not the request's
 * (efb_paid_state_rows(), includes/addon-contracts-functions-efb.php), with the add-on's real rule engine:
 *  - rows without an order: nothing was paid, whatever their keys say; every other answer stays as it was sent;
 *  - rows of the final submit (payid): paid, with the amount of the waiting order of that form, also when the request
 *    leaves the payment row out or names another amount;
 *  - an order that is not known: the rows stay (the payment step refuses them);
 *  - the server's prices (Builder_Api::apply_server_prices(), Legacy_Server_Price_V1) read the rules the same way.
 *
 * Run: php tests/test-logic-paid-state.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ABSPATH', __DIR__ . '/');
$GLOBALS['efb_f'] = array();
function add_filter($h, $cb, $p = 10, $n = 1) { $GLOBALS['efb_f'][$h][] = $cb; return true; }
function add_action($h, $cb, $p = 10, $n = 1) { return true; }
function apply_filters($h, $v, ...$a) { foreach ($GLOBALS['efb_f'][$h] ?? array() as $cb) $v = $cb($v, ...$a); return $v; }
function emsfb_json_decode_efb($s, $assoc = false) { return json_decode($s, $assoc); }
class wpdb_paid_state_test {
	public $prefix = 'wp_';
	public $orders = array();
	public function prepare($q, ...$a) { return $a; }
	public function get_row($a) { return isset($this->orders[$a[0] . '|' . $a[1]]) ? (object) array('msg_id' => 5, 'content' => json_encode($this->orders[$a[0] . '|' . $a[1]])) : null; }
}
$wpdb = new wpdb_paid_state_test();
$root = dirname(__DIR__);
$logic = $root . '/vendor/logic/logic/class-Emsfb-logic-validator.php';
if (!is_readable($logic)) $logic = rtrim((string) getenv('EFB_VENDORES_DIR') ?: dirname($root) . '/vendores-efb', '/') . '/logic/logic/class-Emsfb-logic-validator.php';
if (!is_readable($logic)) { echo "[SKIP] the Conditional Logic add-on is not here (EFB_VENDORES_DIR)\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require_once $root . '/includes/addon-contracts-functions-efb.php';
require_once $logic;
require_once $root . '/includes/class-Emsfb-builder-api.php';

$pass = 0; $fail = 0;
function t($n, $got, $want) { global $pass, $fail; if ($got === $want) { $pass++; echo "[PASS] $n\n"; return; } $fail++; echo "[FAIL] $n\n  expected " . json_encode($want) . "\n  got      " . json_encode($got) . "\n"; }

$form = function ($compare, $value = '', $action = array('type' => 'show_field', 'target' => 'fb')) {
	return array(
		array('type' => 'payment', 'logic_rules' => array(array('id' => 'r1', 'enabled' => true, 'priority' => 10, 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'pay1', 'compare' => $compare, 'value' => $value))), 'actions' => array($action)))),
		array('id_' => 'pay1', 'type' => 'stripe', 'name' => 'Card'),
		array('id_' => 'fa', 'type' => 'text', 'name' => 'Note'),
		array('id_' => 'fb', 'type' => 'text', 'name' => 'Extra'),
		array('id_' => 'pr', 'type' => 'prcfld', 'name' => 'Price'),
	);
};
$v = new \Emsfb\Emsfb_Logic_Validator();
$hit = function ($f, $rows, $payid = '', $fid = 7) use ($v) {
	$r = $v->prepare_submission($f, efb_paid_state_rows($rows, $f, $payid, $fid));
	return in_array('r1', $r['logic_result']['matched_rules'], true);
};
$note = array('id_' => 'fa', 'type' => 'text', 'name' => 'Note', 'value' => 'hello', 'state' => 'CA', 'status' => 'mine', 'total' => 3);
$stripe = array('id_' => 'payment', 'type' => 'payment', 'name' => 'Payment', 'amount' => 0, 'value' => '49.99', 'paymentIntent' => 'pi_x', 'paymentGateway' => 'stripe', 'paymentAmount' => 49.99, 'form_id' => 7);

echo "--- nothing was paid yet ---\n";
foreach (array('status' => 'succeeded', 'payment_status' => 'paid', 'state' => 'approved', 'paymentIntent' => 'x', 'transaction_id' => 'x', 'refId' => 'x', 'authority' => 'x') as $k => $x) {
	t("a payment row with \"$k\" is not a payment", array($hit($form('is_paid'), array($note, array('id_' => 'payment', 'type' => 'payment', $k => $x))), $hit($form('is_not_paid'), array($note, array('id_' => 'pay1', 'type' => 'text', $k => $x)))), array(false, true));
}
t('the amounts of such a row are not read', array($hit($form('amount_gt', '10'), array($stripe)), $hit($form('amount_lt', '100'), array($stripe)), $hit($form('amount_gt', '10'), array(array('id_' => 'pay1', 'type' => 'stripe', 'value' => '99', 'price' => 99, 'amount' => 99)))), array(false, false, false));
$plain = array($note, array('id_' => 'fb', 'type' => 'text', 'value' => 'x'), 'odd');
t('every other answer stays as it was sent', efb_paid_state_rows($plain, $form('is_paid')), $plain);
$other = $form('is_paid');
$other[0]['logic_rules'][0]['conditions']['items'][0]['field_id'] = 'fa';
$conf = array(array('type' => 'form', 'confirmation_rules' => array(array('conditions' => array('type' => 'group', 'items' => array(array('type' => 'group', 'items' => array(array('field_id' => 'fa', 'compare' => 'is_not_paid')))))))), $other[2]);
t('a rule that asks another field whether it is paid reads it the same way', array(
	$hit($other, array(array('payment_status' => 'paid', 'paymentIntent' => 'x') + $note)),
	efb_paid_state_rows(array($note), $conf),
), array(false, array(array('id_' => 'fa', 'type' => 'text', 'name' => 'Note', 'value' => 'hello'))));
t('odd input stays as it is', array(efb_paid_state_rows(null, array()), efb_paid_state_rows(array(1), 'x')), array(null, array(1)));

echo "--- the final submit of an order ---\n";
$wpdb->orders['TRACK001|7'] = array(array('id_' => 'pr', 'type' => 'prcfld', 'price' => 49.99), array('id_' => 'payment', 'type' => 'payment', 'paymentGateway' => 'stripe', 'paymentIntent' => 'pi_x', 'paymentAmount' => 49.99, 'status' => 'active'));
$wpdb->orders['TRACK002|7'] = array(array('id_' => 'o1', 'type' => 'option_payment', 'price' => 250000), array('id_' => 'o2', 'type' => 'option_payment', 'price' => '50000'));
t('paid: the rules see it, with the amount of the order', array($hit($form('is_paid'), array($note, $stripe), 'TRACK001'), $hit($form('is_not_paid'), array($note, $stripe), 'TRACK001'), $hit($form('amount_eq', '49.99'), array($stripe), 'TRACK001')), array(true, false, true));
t('... also when the request names another amount or leaves the payment out', array($hit($form('amount_gt', '100'), array(array('paymentAmount' => 500) + $stripe), 'TRACK001'), $hit($form('is_paid'), array($note), 'TRACK001'), $hit($form('amount_eq', '49.99'), array($note), 'TRACK001')), array(false, true, true));
t('the older Persia Pay order (no payment row in it): the sum of its prices', array($hit($form('is_paid'), array($note), 'TRACK002'), $hit($form('amount_eq', '300000'), array($note), 'TRACK002')), array(true, true));
$sub = efb_paid_state_rows(array($stripe + array('subscription_id' => 'I-ABC')), $form('is_paid'), 'TRACK001', 7);
t('the row keeps its own keys (PayPal reads the subscription id from it)', array($sub[0]['subscription_id'], $sub[0]['paymentIntent']), array('I-ABC', 'pi_x'));
t('an order of another form, or none: the rows stay for the payment step, which refuses them', array(efb_paid_state_rows(array($stripe), $form('is_paid'), 'TRACK001', 8), efb_paid_state_rows(array($stripe), $form('is_paid'), 'NOPE0001', 7)), array(array($stripe), array($stripe)));
$nologic = array(array('type' => 'payment'), array('id_' => 'pay1', 'type' => 'stripe'));
t('a form without rules gets no row added', efb_paid_state_rows(array($note), $nologic, 'TRACK001', 7), array($note));

echo "--- the server's prices ---\n";
$price = $form('is_paid', '', array('type' => 'set_value', 'target' => 'pr', 'value' => '1'));
$price[0]['logic_rules'][] = array('id' => 'r2', 'enabled' => true, 'priority' => 20, 'conditions' => array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => 'pay1', 'compare' => 'is_not_paid', 'value' => ''))), 'actions' => array(array('type' => 'set_value', 'target' => 'pr', 'value' => '90')));
list($out) = \Emsfb\Builder_Api::apply_server_prices(array($note, $stripe), $price);
$pr = array_values(array_filter($out, function ($r) { return is_array($r) && ($r['id_'] ?? '') === 'pr'; }));
t('a price a rule writes: the price of an order that is not paid yet', (string) ($pr[0]['value'] ?? ($pr[0]['price'] ?? '')), '90');
foreach (array('stripe', 'paypal') as $gw) {
	$file = dirname((string) realpath($logic), 3) . "/$gw/legacy-price-efb.php";
	if (is_readable($file)) t("$gw: the price step reads the rules through efb_paid_state_rows()", substr_count(file_get_contents($file), 'efb_paid_state_rows($rows, $form)'), 1);
}

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
