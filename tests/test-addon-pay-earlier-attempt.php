<?php
/**
 * "Try again" with the gateways of the add-ons: what each one does with the attempt before (test-pay-earlier-attempt.php
 * has the rule itself, with the mock gateway).
 *  1 Stripe: the Checkout Session is expired, so its tab cannot pay any more; one that is paid or confirming is not;
 *  2 PayPal: money moves only with EFB's capture: an attempt that was closed here, or whose entry another one has paid,
 *    is not captured any more; every other approved order is;
 *  3 ZarinPal: nothing can close an attempt (the second step); one that is paid beside a finished entry is not verified,
 *    ZarinPal gives that money back by itself;
 *  4 Omise: the PromptPay charge is expired;
 *  5 Mollie, Payplug, PayTabs: which answers mean that the payer has done his part;
 *  6 "Try again" in two tabs at once, and with an answer that was lost: Stripe, PayPal, ZarinPal.
 *
 * Run: php tests/test-addon-pay-earlier-attempt.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require_once __DIR__ . '/addon-omise-test-lib.php';
require_once __DIR__ . '/payout-fake-providers.php';
if (!defined('EMSFB_PLUGIN_URL')) define('EMSFB_PLUGIN_URL', 'https://site.example/wp-content/plugins/easy-form-builder/');
use Emsfb\Payments\Payment;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
$t = 'efb_pay_t';
$F = 'Efb_Test_Payout_Fake';
$V = getenv('EFB_ADDONS_REPO') ?: __DIR__ . '/../vendor';
foreach (array('stripe', 'paypal', 'persiapay', 'omise', 'mollie', 'payplug', 'paytabs') as $a) if (!is_file("$V/$a/routes-efb.php")) { echo "SKIP: the add-on $a is not here\n"; exit(0); }
$db = efb_omise_env();
foreach (array('stripe', 'paypal', 'persiapay', 'mollie', 'payplug', 'paytabs') as $a) require "$V/$a/routes-efb.php";
Registry::reset();
Registry::all();
$F::reset();
add_filter('pre_http_request', array($F, 'http'), 11, 3);
$keys = array('stripecheckout' => array('secret_key__test' => $F::stripe_key()), 'paypalcheckout' => array('client_id__test' => $F::paypal_id(), 'secret__test' => $F::paypal_secret()), 'zarinpalgate' => array('merchant_id__test' => $F::zarinpal_merchant()));
foreach ($keys as $slug => $k) Settings::load($slug)->apply(Registry::get($slug)->settings_schema(), $k, 'test');

$n = 0;
function ae_key() { global $n; return sprintf('66666666-3333-4444-8555-%012d', ++$n); }
function ae_new($slug, $cur, $price) {
	global $db;
	$form = array(
		array('type' => 'payment', 'getway' => $slug, 'currency' => $cur, 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em', 'formName' => 'Workshop'),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1),
		array('id_' => 'ro1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => $price),
		array('id_' => 'pf', 'type' => $slug, 'name' => 'Pay', 'step' => 1),
	);
	$GLOBALS['efb_transients'] = array();
	$fid = $db->add_form($form, 'payment');
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => array(array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'x')),
		'field_id' => 'pf', 'attempt_key' => ae_key(), 'method' => '', 'expected_minor' => null, 'page_url' => 'https://site.example/pay/', 'locale' => 'en_US', 'ip' => '203.0.113.7', 'payer_email' => 'payer@example.test', 'description' => '',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'EFB' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	if (empty($r['pay']['uid'])) { echo json_encode($r), "\n"; return array(); }
	return Store::find_by_uid($r['pay']['uid']);
}
function ae_retry($p, $sure = 0) { $GLOBALS['efb_transients'] = array(); return Service::retry(array('uid' => $p['uid'], 'sig' => Service::sign($p['uid'], $p['gateway']), 'attempt_key' => ae_key(), 'sure' => $sure)); }
function ae_ask($p) { Service::refresh(Store::get($p['id']), 'api'); return Store::get($p['id'])['status']; }
function ae_st($p) { return Store::get($p['id'])['status']; }

/* ---- 1. Stripe ---- */
$p = ae_new('stripecheckout', 'eur', '25');
$r = ae_retry($p);
$t('1: Stripe: the open session is expired there and the new one starts at once', array($r['success'], ae_st($p), $F::get('stripe', $p['gateway_ref'])['status']), array(true, 'canceled', 'expired'));
$p = ae_new('stripecheckout', 'eur', '25');
$F::update('stripe', $p['gateway_ref'], array('status' => 'complete', 'payment_status' => 'unpaid', 'pi_status' => 'processing'));
$r = ae_retry($p, 1);
$t('1: Stripe: a payment that is being confirmed: wait, no second one', array($r['success'], $r['code'], $r['sure'], $F::count('stripe', 'POST', $p['gateway_ref'] . '/expire')), array(false, 'pay_wait', false, 0));
$p = ae_new('stripecheckout', 'eur', '25');
$F::stripe_pay($p['gateway_ref']);
$r = ae_retry($p);
$t('1: Stripe: paid in the meantime: the result', array($r['code'], $r['state']['state'] ?? ''), array('pay_paid', 'paid'));
$g = Registry::get('stripecheckout');
$t('1: Stripe: a session that is not open cannot be closed', $g->cancel(new Payment($p), Settings::load('stripecheckout'))->ok, false);

/* ---- 2. PayPal ---- */
$p = ae_new('paypalcheckout', 'eur', '25');
$r = ae_retry($p);
$t('2: PayPal: an order nobody approved is given up and the new one starts at once', array($r['success'], ae_st($p)), array(true, 'canceled'));
$F::update('paypal', $p['gateway_ref'], array('status' => 'APPROVED'));
$t('2: PayPal: approved after that in the old tab: not captured, nothing is charged twice', array(ae_ask($p), $F::get('paypal', $p['gateway_ref'])['status']), array('canceled', 'APPROVED'));
$new = Store::find_by_uid($r['pay']['uid']);
$F::update('paypal', $new['gateway_ref'], array('status' => 'APPROVED'));
$t('2: PayPal: the new one is captured', ae_ask($new), 'paid');
$p = ae_new('paypalcheckout', 'eur', '25');
$F::update('paypal', $p['gateway_ref'], array('status' => 'APPROVED'));
$r = ae_retry($p);
$t('2: PayPal: approved before Try again: that payment is taken', array($r['code'], ae_st($p)), array('pay_paid', 'paid'));
$p = ae_new('paypalcheckout', 'eur', '25');
Store::transition($p['id'], 'expired');
$t('2: PayPal: ...the order has run out here', ae_st($p), 'expired');
$F::update('paypal', $p['gateway_ref'], array('status' => 'APPROVED'));
$t('2: PayPal: an order that ran out here and is approved late is still taken', ae_ask($p), 'paid');
$g = Registry::get('paypalcheckout');
$p = ae_new('paypalcheckout', 'eur', '25');
$F::update('paypal', $p['gateway_ref'], array('status' => 'APPROVED'));
$t('2: PayPal: an approved order cannot be given up', $g->cancel(new Payment($p), Settings::load('paypalcheckout'))->ok, false);
$F::update('paypal', $p['gateway_ref'], array('status' => 'COMPLETED', 'capture' => 'PENDING', 'capture_id' => 'EFBFAKECAPTURE001'));
$r = ae_retry($p, 1);
$t('2: PayPal: a capture PayPal still looks at: wait', array($r['code'] ?? '', $r['sure'] ?? null), array('pay_wait', false));

/* ---- 3. ZarinPal ---- */
$p = ae_new('zarinpalgate', 'irr', '4500000');
$r = ae_retry($p);
$t('3: ZarinPal: an open attempt cannot be closed: the second step', array($r['success'], $r['code'], $r['sure']), array(false, 'pay_wait', true));
$r = ae_retry($p, 1);
$new = Store::find_by_uid($r['pay']['uid']);
$F::update('zarinpal', $new['gateway_ref'], array('status' => 'PAID'));
$t('3: ZarinPal: the new one is paid', ae_ask($new), 'paid');
$F::update('zarinpal', $p['gateway_ref'], array('status' => 'PAID'));
ae_ask($p);
$t('3: ZarinPal: the old one is paid as well: not verified, so ZarinPal gives it back', array(ae_st($p), $F::get('zarinpal', $p['gateway_ref'])['verified']), array('canceled', 0));
$p = ae_new('zarinpalgate', 'irr', '4500000');
$F::update('zarinpal', $p['gateway_ref'], array('status' => 'PAID'));
$t('3: ZarinPal: a paid one is verified as always', array(ae_ask($p), ae_ask($p), $F::get('zarinpal', $p['gateway_ref'])['verified']), array('paid', 'paid', 1));

/* ---- 4. Omise ---- */
$p = ae_new('omise', 'thb', '4000');
$r = ae_retry($p);
$t('4: Omise: the old QR code is expired there and the new one starts at once', array($r['success'], ae_st($p), $GLOBALS['omise']['charges'][$p['gateway_ref']]['status']), array(true, 'canceled', 'expired'));
$p = ae_new('omise', 'thb', '4000');
efb_omise_set($p['gateway_ref'], 'charge-successful.json');
$r = ae_retry($p);
$t('4: Omise: the old QR code was paid: the result', array($r['code'], $r['state']['state'] ?? ''), array('pay_paid', 'paid'));

/* ---- 6. two tabs, a lost answer ---- */
$hook = null; $in = false;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$hook, &$in) { // another request while the provider opens an order
	if ($hook && !$in && ($args['method'] ?? '') === 'POST' && preg_match('#(/checkout/sessions|/checkout/orders|payment/request\.json)$#', $url)) { $in = true; $f = $hook; $hook = null; $f(); $in = false; }
	return $pre;
}, 1, 3);
foreach (array('stripecheckout' => array('eur', '25', 'stripe'), 'paypalcheckout' => array('eur', '25', 'paypal'), 'zarinpalgate' => array('irr', '4500000', 'zarinpal')) as $slug => $c) {
	$p = ae_new($slug, $c[0], $c[1]); Store::transition($p['id'], 'failed');
	$b = null; $hook = function () use ($p, &$b) { $b = ae_retry($p); };
	$a = ae_retry($p); $x = Store::find_by_uid($a['pay']['uid'] ?? '');
	$t("6: $slug: two tabs: one goes to the provider, the other one waits for it", array($a['success'], $x['status'], $x['gateway_ref'] !== '', $b['code'] ?? '', $b['ref']['uid'] ?? ''), array(true, 'pending', true, 'pay_wait', $x['uid']));
	if ($slug === 'stripecheckout') $F::stripe_pay($x['gateway_ref']); else $F::update($c[2], $x['gateway_ref'], array('status' => $slug === 'zarinpalgate' ? 'PAID' : 'APPROVED'));
	$t("6: $slug: ...paid there: paid here", ae_ask($x), 'paid');
	$p = ae_new($slug, $c[0], $c[1]); Store::transition($p['id'], 'failed'); ae_retry($p); // its answer was lost
	$r = ae_retry($p);
	if (!$r['success']) { $s = Store::find_by_uid($r['ref']['uid'] ?? ''); $t("6: $slug: lost answer: the page is told about the open one", array($r['sure'], $r['state']['state'], $s['id'] > $p['id']), array(true, 'pending', true)); $r = ae_retry($s ?: $p, 1); }
	$t("6: $slug: lost answer: the visitor goes on", $r['success'], true);
}

/* ---- 5. "the payer has done his part" ---- */
$answer = null;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$answer) { return $answer ? array('response' => array('code' => 200, 'message' => ''), 'body' => json_encode($answer), 'headers' => array('content-type' => 'application/json'), 'cookies' => array(), 'filename' => null) : $pre; }, 99, 3);
$K = str_repeat('EfbFake', 5);
$fetch = function ($slug, $keys, $ref) {
	Settings::load($slug)->apply(Registry::get($slug)->settings_schema(), $keys, 'test');
	$s = Registry::get($slug)->fetch(new Payment(array('id' => 0, 'uid' => 'EFBUID', 'gateway' => $slug, 'mode' => 'test', 'status' => 'pending', 'gateway_ref' => $ref, 'amount_minor' => 2500, 'currency' => 'EUR')), Settings::load($slug));
	return $s->ok ? array($s->status, $s->processing) : $s->error;
};
foreach (array('open' => false, 'pending' => true) as $st => $is) {
	$answer = array('id' => 'tr_EfbFake01', 'mode' => 'test', 'status' => $st, 'metadata' => array('efb_uid' => 'EFBUID'), 'amount' => array('value' => '25.00', 'currency' => 'EUR'));
	$t("5: Mollie: $st", $fetch('mollie', array('test_api_key' => 'test' . '_' . $K), 'tr_EfbFake01'), array('pending', $is));
}
foreach (array(false, true) as $is) {
	$answer = array('id' => 'pay_EfbFake01EfbFake01', 'object' => 'payment', 'is_live' => false, 'is_paid' => false, 'amount' => 2500, 'currency' => 'EUR', 'metadata' => array('efb_uid' => 'EFBUID'), 'payment_method' => array('type' => 'oney_x3_with_fees', 'is_pending' => $is));
	$t('5: Payplug: ' . ($is ? 'under review' : 'open'), $fetch('payplug', array('api_key__test' => 'sk_' . 'test_' . $K), 'pay_EfbFake01EfbFake01'), array('pending', $is));
}
$cls = get_class(Registry::get('paytabs'));
foreach (array('H' => true, 'P' => false, 'A' => false) as $rs => $is) {
	$s = $cls::state_of(array('tran_ref' => 'TST1', 'tran_type' => 'Sale', 'cart_currency' => 'SAR', 'cart_amount' => '25.00', 'payment_result' => array('response_status' => $rs)));
	$t("5: PayTabs: $rs", $s->processing, $is);
}
echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
