<?php
/**
 * PayPal add-on, older checkout: a capture is made only for an order this site opened, and every id that stands in a
 * PayPal address (order, capture, subscription) has PayPal's own form.
 *
 *  1. capture: an id of another form, or an order this site has no open payment for, is answered without asking PayPal;
 *  2. capture: the site's own open order is captured, its row becomes completed with the capture id and the payer, and
 *     asking again answers the same success;
 *  3. capture / final submit: an amount or a currency other than the site's own is not a completed payment;
 *  4. payments screen: refund, cancel, pause, resume and details read the row's ids only in PayPal's form.
 *
 * Run: php tests/test-addon-paypal-order-ids.php
 */
namespace {
require __DIR__ . '/paypal-legacy-lib.php';
$db = $GLOBALS['wpdb'];

/* 1. */
foreach (array('../../v1/x', 'ORDER1AAAA/x', 'ORDER1AAAA?x=1', "ORDER1AAAA\n", 'order1aaaa', '', array('ORDER1AAAA'), 12345) as $bad) {
	$db->pay = array(pp_row(array('transaction_id' => is_array($bad) ? 'x' : trim((string) $bad))));
	$r = pp_call('handle_capture', array('orderID' => $bad));
	t('capture: ' . json_encode($bad) . ' is refused and PayPal is not asked', array($r['success'] ?? null, $GLOBALS['pp_calls']), array(false, array()));
}
$db->pay = array(pp_row(array('transaction_id' => 'ORDER1AAAA')));
$GLOBALS['pp_routes'] = array('POST v2/checkout/orders/ORDER9ZZZZ/capture' => pp_order('ORDER9ZZZZ', 'COMPLETED', 'CAPTURE9ZZZZ'));
$r = pp_call('handle_capture', array('orderID' => 'ORDER9ZZZZ'));
t('capture: an order this site did not open is refused before PayPal is asked', array($r['success'] ?? null, $GLOBALS['pp_calls']), array(false, array()));

/* 2. */
$GLOBALS['pp_routes'] = array('POST v2/checkout/orders/ORDER1AAAA/capture' => pp_order('ORDER1AAAA', 'COMPLETED', 'CAPTURE1BBBB'));
$r = pp_call('handle_capture', array('orderID' => 'ORDER1AAAA'));
t('capture: the open order is captured', array($r['success'] ?? null, $r['status'] ?? null, $r['captureID'] ?? null, $r['orderID'] ?? null), array(true, 'COMPLETED', 'CAPTURE1BBBB', 'ORDER1AAAA'));
t('capture: its row is completed with the capture id', array($db->row(1)['status'], $db->row(1)['capture_id']), array('completed', 'CAPTURE1BBBB'));
$r = pp_call('handle_capture', array('orderID' => 'ORDER1AAAA'));
t('capture: asked again, the same success without a second capture', array($r['success'] ?? null, $r['captureID'] ?? null, $GLOBALS['pp_calls']), array(true, 'CAPTURE1BBBB', array()));
$db->pay = array(pp_row(array('transaction_id' => 'ORDER1AAAA', 'status' => 'refunded')));
$r = pp_call('handle_capture', array('orderID' => 'ORDER1AAAA'));
t('capture: a refunded order is not captured again', array($r['success'] ?? null, $GLOBALS['pp_calls']), array(false, array()));
// A payments table that could not take the row: the waiting entry still names the order.
$db->pay = array();
$db->msg = array(pp_msg('EFBTEST1', array('paymentIntent' => 'ORDER1AAAA', 'paymentmethod' => 'paypal', 'paymentAmount' => '25.00', 'paymentcurrency' => 'USD')));
$r = pp_call('handle_capture', array('orderID' => 'ORDER1AAAA'));
t('capture: without a payments row, the waiting entry of the order is enough', $r['success'] ?? null, true);
$db->msg = array();

/* 3. */
foreach (array(array('24.99', 'USD'), array('25.00', 'JPY')) as $c) {
	$db->pay = array(pp_row(array('transaction_id' => 'ORDER1AAAA')));
	$GLOBALS['pp_routes'] = array('POST v2/checkout/orders/ORDER1AAAA/capture' => pp_order('ORDER1AAAA', 'COMPLETED', 'CAPTURE1BBBB', $c[0], $c[1]),
		'GET v2/checkout/orders/ORDER1AAAA' => pp_order('ORDER1AAAA', 'COMPLETED', 'CAPTURE1BBBB', $c[0], $c[1]));
	$r = pp_call('handle_capture', array('orderID' => 'ORDER1AAAA'));
	t("capture of {$c[0]} {$c[1]} for 25.00 USD: not a completed payment, the capture id is kept for the owner", array($r['success'] ?? null, $db->row(1)['status'], $db->row(1)['capture_id']), array(false, 'pending', 'CAPTURE1BBBB'));
	t("final submit after {$c[0]} {$c[1]}: kept for the owner to check (unverified), never paid", array(pp_state(array('paymentIntent' => 'ORDER1AAAA', 'paymentmethod' => 'paypal')), $db->row(1)['status']), array('unverified', 'pending'));
}
$db->pay = array(pp_row(array('transaction_id' => 'ORDER1AAAA')));
$GLOBALS['pp_routes'] = array('GET v2/checkout/orders/ORDER1AAAA' => pp_order('ORDER1AAAA', 'COMPLETED', 'CAPTURE1BBBB'));
t('final submit of a captured order with the full amount: paid, the row is completed', array(pp_state(array('paymentIntent' => 'ORDER1AAAA', 'paymentmethod' => 'paypal')), $db->row(1)['status']), array('paid', 'completed'));
$db->pay = array(pp_row(array('transaction_id' => 'ORDER1AAAA')));
$GLOBALS['pp_down'] = true;
t('final submit while PayPal cannot be reached: unverified', pp_state(array('paymentIntent' => 'ORDER1AAAA', 'paymentmethod' => 'paypal')), 'unverified');
$GLOBALS['pp_down'] = false;

/* 4. */
$acts = array('ajax_cancel_subscription' => array('POST', '/cancel'), 'ajax_suspend_subscription' => array('POST', '/suspend'), 'ajax_reactivate_subscription' => array('POST', '/activate'), 'ajax_get_subscription_detail' => array('GET', ''));
foreach ($acts as $m => $a) {
	$st = $m === 'ajax_reactivate_subscription' ? 'suspended' : 'active';
	$db->pay = array(pp_row(array('payment_type' => 'subscription', 'status' => $st, 'subscription_id' => 'I-SUBONE0001')));
	$GLOBALS['pp_routes'] = array("{$a[0]} v1/billing/subscriptions/I-SUBONE0001{$a[1]}" => array('code' => $a[0] === 'POST' ? 204 : 200, 'body' => $a[0] === 'POST' ? '' : json_encode(array('id' => 'I-SUBONE0001', 'status' => 'ACTIVE'))));
	$r = pp_admin($m, 1);
	t("{$m}: a real subscription id works", array($r ? $r->ok : null, pp_api()), array(true, array("{$a[0]} v1/billing/subscriptions/I-SUBONE0001{$a[1]}")));
	foreach (array('../../v1/x', 'I-SUBONE0001/x', 'I-SUBONE0001?x', 'whatever') as $bad) {
		$db->pay = array(pp_row(array('payment_type' => 'subscription', 'status' => $st, 'subscription_id' => $bad)));
		$r = pp_admin($m, 1);
		t("{$m}: " . json_encode($bad) . ' is answered with an error, PayPal is not asked', array($r ? $r->ok : null, pp_api()), array(false, array()));
	}
}
$db->pay = array(pp_row(array('capture_id' => 'CAPTURE1BBBB', 'status' => 'completed')));
$GLOBALS['pp_routes'] = array('POST v2/payments/captures/CAPTURE1BBBB/refund' => array('code' => 201, 'body' => json_encode(array('id' => 'REFUND1CCCC', 'status' => 'COMPLETED'))));
$r = pp_admin('ajax_refund_payment', 1);
t('refund: a real capture id works', array($r ? $r->ok : null, pp_api()), array(true, array('POST v2/payments/captures/CAPTURE1BBBB/refund')));
foreach (array('../x', 'CAPTURE1BBBB/x') as $bad) {
	$db->pay = array(pp_row(array('capture_id' => $bad, 'status' => 'completed')));
	$r = pp_admin('ajax_refund_payment', 1);
	t('refund: ' . json_encode($bad) . ' is answered with an error, PayPal is not asked', array($r ? $r->ok : null, pp_api()), array(false, array()));
}
$db->pay = array(pp_row(array('payment_type' => 'subscription', 'status' => 'active', 'subscription_id' => '../x', 'capture_id' => 'CAPTURE1BBBB')));
$r = pp_admin('ajax_refund_payment', 1);
t('refund of a row with another subscription id: refunded, no subscription address is called', array($r ? $r->ok : null, pp_api()), array(true, array('POST v2/payments/captures/CAPTURE1BBBB/refund')));
t_end();
}
