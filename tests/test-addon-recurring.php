<?php
/**
 * P2-PAY-B (PAY00 §26): native recurring payments of the Stripe, PayPal and Mollie add-ons, through core's real
 * Service, Store (SQLite) and Subscriptions against the fake providers (tests/payout-fake-providers.php,
 * tests/mollie-fake-provider.php: no network, no real key). For each gateway:
 *
 *  1  supports() recurring = native; recurring_options();
 *  2  the provider is asked for exactly the server's amounts (browser = server = gateway): today's payment and every
 *     renewal, for the matrix interval × trial × setup fee × coupon (first / every payment) × tax and fee × currency
 *     (EUR, JPY without decimals); what the provider would charge first is today's quote;
 *  3  the first payment is paid → the subscription starts (Mollie: on the mandate), active or trialing, next date;
 *  4  renewal webhooks: paid (a renewal row), the same event again (nothing new), failed (past due), out of order;
 *  5  cancel (owner: at once; payer: at the end of the period where the provider can), cancel at the provider (event);
 *  6  "count" payments (Stripe: EFB stops it; PayPal and Mollie: the provider stops, completed);
 *  7  Stripe's customer portal (on / not set up).
 *
 * Run: php tests/test-addon-recurring.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require_once __DIR__ . '/pay-test-db.php';
require_once __DIR__ . '/payout-fake-providers.php';
require_once __DIR__ . '/mollie-fake-provider.php';
if (!function_exists('get_transient')) { function get_transient($k) { return isset($GLOBALS['efb_transients'][$k]) ? $GLOBALS['efb_transients'][$k] : false; } }
if (!function_exists('set_transient')) { function set_transient($k, $v, $t = 0) { $GLOBALS['efb_transients'][$k] = $v; return true; } }
if (!function_exists('delete_transient')) { function delete_transient($k) { unset($GLOBALS['efb_transients'][$k]); return true; } }
if (!function_exists('get_bloginfo')) { function get_bloginfo($k = '') { return 'Site'; } }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } }
if (!function_exists('esc_html__')) { function esc_html__($s, $d = null) { return $s; } }
if (!defined('HOUR_IN_SECONDS')) define('HOUR_IN_SECONDS', 3600);
if (!function_exists('get_efbFunction')) {
	class EfbArFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new($to, $sub, $cont, $pro, $state, $link, $st) { $GLOBALS['efb_sent'][] = compact('to', 'sub', 'state'); return true; } }
	function get_efbFunction() { return new EfbArFn(); }
}
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Receipt;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
use Emsfb\Payments\Subscriptions;
$t = 'efb_pay_t';
$F = 'Efb_Test_Payout_Fake';
$M = 'Efb_Test_Mollie_Fake';
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) @readlink(__DIR__ . '/../vendor/stripe'));
if (!is_readable($addons . '/stripe/routes-efb.php')) { fwrite(STDERR, "Add-ons not found (EFB_ADDONS_REPO or vendor/stripe)\n"); exit(2); }

$db = efb_pay_env();
$GLOBALS['opts']['emsfb_pro'] = 1;
$GLOBALS['opts']['date_format'] = 'Y-m-d';
$GLOBALS['opts']['time_format'] = 'H:i';
$GLOBALS['efb_sent'] = array();
$F::reset();
$M::reset();
add_filter('pre_http_request', array($F, 'http'), 10, 3);
add_filter('pre_http_request', array($M, 'http'), 10, 3);
foreach (array('stripe', 'paypal', 'mollie') as $a) require $addons . '/' . $a . '/routes-efb.php';
Registry::boot();
Coupons::register();
Receipt::register();
Subscriptions::register();
Coupons::save(array('code' => 'TEN', 'percent' => '10', 'active' => '1'));
$KEYS = array(
	'stripecheckout' => array('secret_key__test' => $F::stripe_key('test')),
	'paypalcheckout' => array('client_id__test' => $F::paypal_id(), 'secret__test' => $F::paypal_secret()),
	'mollie'         => array('test_api_key' => 'test_' . str_repeat('EfbFake', 4)),
);
foreach ($KEYS as $slug => $k) Settings::load($slug)->apply(Registry::get($slug)->settings_schema(), $k, 'test');

function ar_form($slug, array $extra = array(), $cur = 'eur', $prices = array('25', '12.5')) {
	return array(
		array_merge(array('type' => 'payment', 'getway' => $slug, 'currency' => $cur, 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em', 'formName' => 'Gym',
			'paymentmethod' => 'month', 'pay_receipt' => '1', 'pay_coupon' => '1'), $extra),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Plan', 'step' => 1),
		array('id_' => 'ro1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => $prices[0]),
		array('id_' => 'ro2', 'parent' => 'rad', 'type' => 'option', 'value' => 'Child', 'price' => $prices[1]),
		array('id_' => 'pf', 'type' => $slug, 'name' => 'Pay', 'step' => 1),
	);
}
function ar_create($db, $form, $code = '') {
	$fid = $db->add_form($form, 'payment');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult', 'price' => '0.01'));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => '', 'coupon_code' => $code,
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test', 'description' => '',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	return !empty($r['success']) ? Store::find_by_uid($r['pay']['uid']) : $r;
}
/** The payer pays at the provider's page; the visitor comes back (the payment is read again). */
function ar_pay($p) {
	if ($p['gateway'] === 'stripecheckout') Efb_Test_Payout_Fake::stripe_pay($p['gateway_ref']);
	elseif ($p['gateway'] === 'paypalcheckout') Efb_Test_Payout_Fake::paypal_sub_pay($p['gateway_ref']);
	else Efb_Test_Mollie_Fake::update($p['gateway_ref'], array('status' => 'paid', 'method' => 'creditcard'));
	Service::refresh($p, 'return');
	return Store::get($p['id']);
}
/** What the provider was asked: today's amount and each renewal (minor units), plus the request. */
function ar_asked($p) {
	$cur = $p['currency'];
	$dec = function ($v) use ($cur) { return (int) \Emsfb\Payments\Money::from_decimal((string) $v, $cur); };
	if ($p['gateway'] === 'stripecheckout') {
		$c = Efb_Test_Payout_Fake::get('stripe', $p['gateway_ref']);
		return array('first' => $c['amount'], 'renewal' => $c['renewal'], 'req' => $c['request']);
	}
	if ($p['gateway'] === 'paypalcheckout') {
		$c = Efb_Test_Payout_Fake::get('paypal', $p['gateway_ref']);
		$cy = $c['plan']['billing_cycles'];
		return array('first' => $dec($c['amount']['value']), 'renewal' => $dec(end($cy)['pricing_scheme']['fixed_price']['value']), 'req' => $c['plan']);
	}
	$c = Efb_Test_Mollie_Fake::payment($p['gateway_ref']);
	return array('first' => $dec($c['amount']['value']), 'renewal' => null, 'req' => $c['request']);
}
function ar_sub($sp) { return Subscriptions::data(Store::get($sp['id'])); }
function ar_mollie_sub($sp) { $r = \Emsfb\Payments\Mollie_Gateway::split_ref($sp['gateway_sub_ref']); return $r ? Efb_Test_Mollie_Fake::sub($r[1]) : null; }
function ar_unlimit() { $GLOBALS['efb_transients'] = array_filter((array) $GLOBALS['efb_transients'], function ($k) { return strpos($k, 'efb_pmt_rl_') !== 0; }, ARRAY_FILTER_USE_KEY); }
/** A renewal at the provider ($status paid|failed) and its webhook; returns array(charge ref, webhook status). */
function ar_renew($sp, $status = 'paid', $deliver = true) {
	$g = $sp['gateway'];
	if ($g === 'stripecheckout') {
		$ref = Efb_Test_Payout_Fake::stripe_renew($sp['gateway_sub_ref'], $status);
		$body = json_encode(array('id' => 'evt_' . substr(md5($ref . $status), 0, 16), 'object' => 'event', 'type' => $status === 'paid' ? 'invoice.paid' : 'invoice.payment_failed', 'livemode' => false,
			'data' => array('object' => array('id' => $ref, 'object' => 'invoice', 'subscription' => $sp['gateway_sub_ref']))));
	} elseif ($g === 'paypalcheckout') {
		$ref = Efb_Test_Payout_Fake::paypal_renew($sp['gateway_sub_ref'], $status);
		$body = json_encode(array('id' => 'WH-' . strtoupper(substr(md5($ref), 0, 12)), 'event_type' => $status === 'paid' ? 'PAYMENT.SALE.COMPLETED' : 'BILLING.SUBSCRIPTION.PAYMENT.FAILED',
			'resource' => $status === 'paid' ? array('id' => $ref, 'billing_agreement_id' => $sp['gateway_sub_ref'], 'state' => 'completed') : array('id' => $sp['gateway_sub_ref'], 'status' => 'ACTIVE')));
	} else {
		$sid = \Emsfb\Payments\Mollie_Gateway::split_ref($sp['gateway_sub_ref'])[1];
		$ref = Efb_Test_Mollie_Fake::renew($sid, $status);
		$body = 'id=' . $ref;
	}
	return array($ref, $deliver ? ar_hook($sp, $body) : $body);
}
function ar_hook($sp, $body) {
	ar_unlimit();
	$r = new WP_REST_Request('POST');
	$r->set_param('gateway', $sp['gateway']);
	$r->set_body($body);
	if ($sp['gateway'] === 'mollie') {
		parse_str($body, $q);
		$r->set_param('id', $q['id']);
		$r->set_param('p', $sp['uid']);
		$r->set_param('t', \Emsfb\Payments\Mollie_Gateway::webhook_token($sp['uid']));
	}
	return Service::handle_webhook($r)->get_status();
}
function ar_rows($sp) { return array_map(function ($r) { return array($r['status'], (int) $r['amount_minor']); }, array_reverse(Subscriptions::renewals($sp['id']))); }

$G = array('stripecheckout' => 'Stripe', 'paypalcheckout' => 'PayPal', 'mollie' => 'Mollie');

/* 1 ------------------------------------------------------------------------- */
foreach ($G as $slug => $name) {
	$g = Registry::get($slug);
	$o = Subscriptions::options($g, Settings::load($slug));
	$t("$name 1 recurring native; day/week/month/year, trial, setup fee, every-payment coupon, a first payment of 0",
		array($g->supports()['recurring'], $o['intervals'], $o['trial'], $o['setup_fee'], $o['coupon_every'], $o['zero_first']), array('native', array('day', 'week', 'month', 'year'), true, true, true, true));
	$t("$name 1 count: " . ($slug === 'stripecheckout' ? 'Stripe ends it on a date EFB sets (cancel_at)' : 'the provider stops it') . '; portal ' . ($slug === 'stripecheckout' ? 'yes' : 'no'), array($o['count'], $o['portal']), array($slug === 'stripecheckout' ? 'end_after' : 'native', $slug === 'stripecheckout'));
}

/* 2 matrix: browser = server = gateway --------------------------------------- */
// [label, row-0 keys, coupon, currency, prices, today (minor), renewal (minor)]
$MX = array(
	array('month, no extras', array(), '', 'eur', array('25', '12.5'), 2500, 2500),
	array('week + setup fee 5', array('paymentmethod' => 'week', 'pay_setup_fee' => '5'), '', 'eur', array('25', '12.5'), 3000, 2500),
	array('year + trial 14 + setup fee 5', array('paymentmethod' => 'year', 'pay_trial_days' => '14', 'pay_setup_fee' => '5'), '', 'eur', array('25', '12.5'), 500, 2500),
	array('day + free trial 7', array('paymentmethod' => 'day', 'pay_trial_days' => '7'), '', 'eur', array('25', '12.5'), 0, 2500),
	array('month + coupon on the first payment', array(), 'TEN', 'eur', array('25', '12.5'), 2250, 2500),
	array('month + coupon on every payment', array('pay_recur_coupon' => 'all'), 'TEN', 'eur', array('25', '12.5'), 2250, 2250),
	array('month + setup 10 + tax 10 % + fee 1', array('pay_setup_fee' => '10', 'pay_tax_rate' => '10', 'pay_fee_fixed' => '1'), '', 'eur', array('25', '12.5'), 3950, 2750),
	array('month + trial 7 + setup 10 + coupon first + tax 10 %', array('pay_trial_days' => '7', 'pay_setup_fee' => '10', 'pay_tax_rate' => '10'), 'TEN', 'eur', array('25', '12.5'), 990, 2750),
	array('month, JPY (no decimals)', array(), '', 'jpy', array('2500', '1250'), 2500, 2500),
);
foreach ($G as $slug => $name) {
	foreach ($MX as $m) {
		list($label, $extra, $code, $cur, $prices, $today, $renew) = $m;
		$p = ar_create($db, ar_form($slug, $extra, $cur, $prices), $code);
		if (!isset($p['id'])) { $t("$name 2 [$label] created", $p, 'ok'); continue; }
		$q = json_decode($p['quote'], true);
		$a = ar_asked($p);
		$t("$name 2 [$label] server: today " . $today . ', renewal ' . $renew, array((int) $p['amount_minor'], (int) $q['recurring']['renewal_minor'], $p['kind']), array($today, $renew, 'subscription'));
		$t("$name 2 [$label] the provider is asked for the same (today" . ($slug !== 'mollie' ? ', renewal' : '') . ')', array($a['first'], $a['renewal']), array($today, $slug === 'mollie' ? null : $renew));
		if ($slug === 'mollie') {
			$paid = ar_pay($p);
			$ms = $paid['gateway_sub_ref'] !== '' ? ar_mollie_sub($paid) : null;
			$exp_start = gmdate('Y-m-d', !empty($extra['pay_trial_days']) ? time() + (int) $extra['pay_trial_days'] * 86400 : strtotime('+' . (($extra['paymentmethod'] ?? 'month') === 'year' ? '12 months' : '1 ' . ($extra['paymentmethod'] ?? 'month'))));
			$t("$name 2 [$label] first payment (sequenceType first) paid → subscription of each renewal from the right date",
				array($a['req']['sequenceType'] ?? '', isset($a['req']['lines']), $paid['status'], $ms ? (int) \Emsfb\Payments\Money::from_decimal($ms['amount']['value'], strtoupper($cur)) : null, $ms['startDate'] ?? null, $ms['interval'] ?? null),
				array('first', false, 'paid', $renew, $exp_start, array('day' => '1 day', 'week' => '1 week', 'month' => '1 month', 'year' => '12 months')[$extra['paymentmethod'] ?? 'month']));
		}
	}
}
// The shapes each provider is sent for the trickier rows.
$p = ar_create($db, ar_form('stripecheckout', array('pay_trial_days' => '14', 'pay_setup_fee' => '5')));
$rq = ar_asked($p)['req'];
$t('Stripe 2 trial + setup: mode subscription, a recurring line (month) and a one-time line, trial_period_days, no payment_intent_data',
	array($rq['mode'], $rq['line_items'][0]['price_data']['recurring']['interval'], $rq['line_items'][0]['price_data']['unit_amount'], isset($rq['line_items'][1]['price_data']['recurring']), $rq['line_items'][1]['price_data']['unit_amount'], $rq['subscription_data']['trial_period_days'], isset($rq['payment_intent_data']), $rq['subscription_data']['metadata']['efb_uid'] === $p['uid']),
	array('subscription', 'month', '2500', false, '500', '14', false, true));
$p = ar_create($db, ar_form('stripecheckout'), 'TEN');
$rq = ar_asked($p)['req'];
$cp = Efb_Test_Payout_Fake::state()['stripe_cpn'][$rq['discounts'][0]['coupon']] ?? null;
$t('Stripe 2 a first payment lower than a renewal: a once-only coupon of the difference (250), one line', array(count($rq['line_items']), $cp['amount_off'] ?? null, $cp['duration'] ?? null, $cp['max_redemptions'] ?? null), array(1, 250, 'once', 1));
$p = ar_create($db, ar_form('paypalcheckout', array('pay_trial_days' => '14', 'pay_setup_fee' => '5', 'pay_recur_count' => '6')));
$pl = ar_asked($p)['req'];
$t('PayPal 2 trial + setup + 6 payments: a free TRIAL of 14 DAYs, REGULAR monthly 25.00 × 6, setup_fee 5.00',
	array($pl['billing_cycles'][0]['tenure_type'], $pl['billing_cycles'][0]['frequency'], isset($pl['billing_cycles'][0]['pricing_scheme']), $pl['billing_cycles'][1]['tenure_type'], $pl['billing_cycles'][1]['frequency']['interval_unit'], $pl['billing_cycles'][1]['total_cycles'], $pl['payment_preferences']['setup_fee']['value']),
	array('TRIAL', array('interval_unit' => 'DAY', 'interval_count' => 14), false, 'REGULAR', 'MONTH', 6, '5.00'));
$p = ar_create($db, ar_form('paypalcheckout', array('pay_recur_count' => '6')), 'TEN');
$pl = ar_asked($p)['req'];
$t('PayPal 2 coupon on the first payment, 6 payments: one TRIAL month at 22.50, then 5 REGULAR at 25.00, no setup fee',
	array($pl['billing_cycles'][0]['tenure_type'], $pl['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'], $pl['billing_cycles'][1]['total_cycles'], $pl['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'], isset($pl['payment_preferences']['setup_fee'])),
	array('TRIAL', '22.50', 5, '25.00', false));
$plans = function () { return count(array_filter(array_keys(Efb_Test_Payout_Fake::state()['pp_obj']), function ($k) { return strpos($k, 'P-') === 0; })); };
$before = $plans();
$p2 = ar_create($db, ar_form('paypalcheckout', array('pay_recur_count' => '6')), 'TEN');
$t('PayPal 2 the same amounts again: the same plan (no second plan at PayPal)', array(ar_asked($p2)['req']['id'] === $pl['id'], $plans() - $before), array(true, 0));
$p = ar_create($db, ar_form('mollie', array('paymentmethod' => 'day', 'pay_trial_days' => '7')));
$t('Mollie 2 a free trial: a first payment of 0.00 only on card or PayPal (the mandate)', array(ar_asked($p)['first'], ar_asked($p)['req']['method'], ar_asked($p)['req']['sequenceType']), array(0, array('creditcard', 'paypal'), 'first'));
$t('Mollie 2 a one-time form is unchanged (no customer, no sequenceType)', (function () use ($db) { $p = ar_create($db, ar_form('mollie', array('paymentmethod' => 'charge'))); $r = ar_asked($p)['req']; return array($p['kind'], isset($r['sequenceType']), isset($r['customerId'])); })(), array('one_time', false, false));
$t('Stripe 2 a one-time form is unchanged (mode payment, payment_intent_data)', (function () use ($db) { $p = ar_create($db, ar_form('stripecheckout', array('paymentmethod' => 'charge'))); $r = ar_asked($p)['req']; return array($r['mode'], isset($r['payment_intent_data'])); })(), array('payment', true));

/* 3–6 lifecycle per gateway --------------------------------------------------- */
foreach ($G as $slug => $name) {
	$GLOBALS['efb_sent'] = array();
	$p = ar_create($db, ar_form($slug));
	$t("$name 3 before paying: pending, no subscription yet", array($p['status'], ar_sub($p)['status']), array('pending', 'pending'));
	$sp = ar_pay($p);
	$d = ar_sub($sp);
	$ref_ok = array('stripecheckout' => '/^sub_/', 'paypalcheckout' => '/^I-/', 'mollie' => '/^cst_\w+:sub_\w+$/')[$slug];
	$t("$name 3 paid → the subscription is active with the next date in about a month; the first payment is not a renewal",
		array($sp['status'], (bool) preg_match($ref_ok, $sp['gateway_sub_ref']), $d['status'], $d['next_at'] > time() + 27 * 86400 && $d['next_at'] < time() + 32 * 86400, ar_rows($sp)), array('paid', true, 'active', true, array()));
	list($c1, $code) = ar_renew($sp, 'paid');
	$t("$name 4 renewal paid (webhook): 200, one renewal row paid 25.00", array($code, ar_rows($sp), ar_sub($sp)['status']), array(200, array(array('paid', 2500)), 'active'));
	list($c1b, $body) = array($c1, null);
	// The same event again (a provider retries): nothing new.
	$again = $slug === 'mollie' ? 'id=' . $c1 : ($slug === 'stripecheckout'
		? json_encode(array('id' => 'evt_' . substr(md5($c1 . 'paid'), 0, 16), 'object' => 'event', 'type' => 'invoice.paid', 'livemode' => false, 'data' => array('object' => array('id' => $c1, 'object' => 'invoice', 'subscription' => $sp['gateway_sub_ref']))))
		: json_encode(array('id' => 'WH-' . strtoupper(substr(md5($c1), 0, 12)), 'event_type' => 'PAYMENT.SALE.COMPLETED', 'resource' => array('id' => $c1, 'billing_agreement_id' => $sp['gateway_sub_ref']))));
	$t("$name 4 the same event again: 200, still one renewal", array(ar_hook($sp, $again), count(ar_rows($sp))), array(200, 1));
	list($c2, $code) = ar_renew($sp, 'failed');
	$t("$name 4 renewal failed: past due, a failed row, the payer told once", array($code, ar_sub($sp)['status'], ar_rows($sp)[1] ?? null, count(array_filter(Store::events($sp['id']), function ($e) { return $e['type'] === 'sub_mail_renewal_failed' && strpos((string) $e['note'], 'sent') !== false; }))),
		array(200, 'past_due', array('failed', 2500), 1));
	list($c3, $code) = ar_renew($sp, 'paid');
	$t("$name 4 the next renewal paid: active again", array(ar_sub($sp)['status'], count(ar_rows($sp)), ar_rows($sp)[2] ?? null), array('active', 3, array('paid', 2500)));
	// Out of order: the first renewal's event arrives again late (after the later ones): nothing changes.
	$t("$name 4 a late event of an older renewal: nothing changes", array(ar_hook($sp, str_replace(array('evt_', 'WH-'), array('evt_late', 'WH-LATE'), $again)), ar_sub($sp)['status'], count(ar_rows($sp))), array(200, 'active', 3));
	if ($slug === 'stripecheckout') {
		// A failed invoice that Stripe collects later (Smart Retries): the failed row becomes paid.
		$inv = Efb_Test_Payout_Fake::state()['stripe_inv'][$c2];
		Efb_Test_Payout_Fake::stripe_set('invoice', $c2, array('status' => 'paid', 'amount_paid' => $inv['amount_due'], 'paid_at' => time()));
		$t('Stripe 4 a failed invoice paid on a later retry: its row moves to paid (never back)', array(ar_hook($sp, json_encode(array('id' => 'evt_retry_' . $c2, 'object' => 'event', 'type' => 'invoice.paid', 'livemode' => false, 'data' => array('object' => array('id' => $c2, 'subscription' => $sp['gateway_sub_ref']))))), ar_rows($sp)[1]),
			array(200, array('paid', 2500)));
		$GLOBALS['opts']['emsfb_pgw_stripecheckout_portal'] = 1;
		$g = Registry::get($slug);
		$t('Stripe 7 the customer portal: a billing.stripe.com session for the subscription\'s customer', (bool) preg_match('#^https://billing\.stripe\.com/p/session/#', $g->manage_url(new \Emsfb\Payments\Payment(Store::get($sp['id'])), Settings::load($slug), 'https://site.example/back')), true);
		$st = Efb_Test_Payout_Fake::state(); $st['no_portal'] = 1; Efb_Test_Payout_Fake::save($st);
		$t('Stripe 7 the portal not set up in Stripe: "" (core shows its own page)', $g->manage_url(new \Emsfb\Payments\Payment(Store::get($sp['id'])), Settings::load($slug), 'https://site.example/back'), '');
		$st = Efb_Test_Payout_Fake::state(); $st['no_portal'] = 0; Efb_Test_Payout_Fake::save($st);
	}
	// Renewals are read only through the subscription: a refund at the provider shows on the row.
	$r = Subscriptions::cancel(Store::get($sp['id']), 'payer');
	$d = ar_sub($sp);
	if ($slug === 'stripecheckout') {
		$fs = Efb_Test_Payout_Fake::state()['stripe_sub'][$sp['gateway_sub_ref']];
		$t('Stripe 5 the payer cancels: at the end of the period (cancel_at_period_end), still active until then', array($r['ok'], $fs['cancel_at_period_end'], $fs['status'], $d['status'], $d['ending']), array(true, true, 'active', 'active', 'cancel'));
		Efb_Test_Payout_Fake::stripe_set('sub', $sp['gateway_sub_ref'], array('status' => 'canceled', 'ended_at' => time(), 'canceled_at' => time()));
		$code = ar_hook($sp, json_encode(array('id' => 'evt_del_' . $sp['id'], 'object' => 'event', 'type' => 'customer.subscription.deleted', 'livemode' => false, 'data' => array('object' => array('id' => $sp['gateway_sub_ref'], 'object' => 'subscription')))));
		$t('Stripe 5 the period ends: customer.subscription.deleted → canceled, no next date', array($code, ar_sub($sp)['status'], ar_sub($sp)['next_at']), array(200, 'canceled', null));
	} else {
		$t("$name 5 the payer cancels: the provider stops at once (it has no \"end of the period\"); canceled", array($r['ok'], $d['status'], $d['by']), array(true, 'canceled', 'payer'));
	}
	$t("$name 5 after the cancel no renewal is taken by the provider", ar_renew(Store::get($sp['id']), 'paid', false)[0], '');

	// The owner cancels another one at once.
	$sp2 = ar_pay(ar_create($db, ar_form($slug)));
	$r = Subscriptions::cancel(Store::get($sp2['id']), 'admin', 1);
	$t("$name 5 the owner cancels: at once at the provider, canceled", array($r['ok'], ar_sub($sp2)['status'], ar_sub($sp2)['by']), array(true, 'canceled', 'admin'));
	// Canceled at the provider (its dashboard): the event.
	$sp3 = ar_pay(ar_create($db, ar_form($slug)));
	if ($slug === 'stripecheckout') {
		Efb_Test_Payout_Fake::stripe_set('sub', $sp3['gateway_sub_ref'], array('status' => 'canceled', 'ended_at' => time()));
		$body = json_encode(array('id' => 'evt_dash_' . $sp3['id'], 'object' => 'event', 'type' => 'customer.subscription.deleted', 'livemode' => false, 'data' => array('object' => array('id' => $sp3['gateway_sub_ref']))));
	} elseif ($slug === 'paypalcheckout') {
		$st = Efb_Test_Payout_Fake::state(); $st['paypal'][$sp3['gateway_sub_ref']]['status'] = 'CANCELLED'; Efb_Test_Payout_Fake::save($st);
		$body = json_encode(array('id' => 'WH-DASH' . $sp3['id'] . 'X', 'event_type' => 'BILLING.SUBSCRIPTION.CANCELLED', 'resource' => array('id' => $sp3['gateway_sub_ref'], 'status' => 'CANCELLED')));
	} else {
		$M::set_sub(\Emsfb\Payments\Mollie_Gateway::split_ref($sp3['gateway_sub_ref'])[1], array('status' => 'canceled', 'canceledAt' => gmdate('c')));
		$body = null;
	}
	if ($body !== null) $t("$name 5 canceled in the provider's dashboard: the event → canceled, by the provider", array(ar_hook($sp3, $body), ar_sub($sp3)['status'], ar_sub($sp3)['by']), array(200, 'canceled', 'provider'));
	else { Subscriptions::sync(Store::get($sp3['id']), 'cron'); $t('Mollie 5 canceled in Mollie\'s dashboard (no event for that): the daily check → canceled, by the provider', array(ar_sub($sp3)['status'], ar_sub($sp3)['by']), array('canceled', 'provider')); }

	/* 6 count */
	$sp4 = ar_pay(ar_create($db, ar_form($slug, array('pay_recur_count' => '3'))));
	ar_renew($sp4, 'paid');
	$after2 = ar_sub($sp4);
	ar_renew(Store::get($sp4['id']), 'paid');
	$d = ar_sub($sp4);
	if ($slug === 'stripecheckout') {
		$fs = Efb_Test_Payout_Fake::state()['stripe_sub'][$sp4['gateway_sub_ref']];
		$t('Stripe 6 3 payments: after the 3rd EFB asks Stripe to stop at the end of the period (ending count)', array($after2['ending'], $d['ending'], $fs['cancel_at_period_end'], $d['paid']), array('', 'count', true, 2));
	} else {
		$t("$name 6 3 payments: the provider stops after the 3rd (completed)", array($after2['status'], $d['status'], count(ar_rows($sp4))), array('active', 'completed', 2));
	}
}

/* trial lifecycle ------------------------------------------------------------- */
foreach ($G as $slug => $name) {
	$sp = ar_pay(ar_create($db, ar_form($slug, array('pay_trial_days' => '7'))));
	$d = ar_sub($sp);
	$t("$name 3 a free trial: paid 0, trialing, the next charge after 7 days", array($sp['status'], (int) $sp['amount_minor'], $d['status'], abs($d['next_at'] - (time() + 7 * 86400)) <= 2 * 86400 + 60), array('paid', 0, 'trialing', true));
}

/* webhooks that are not ours / forged ------------------------------------------ */
ar_unlimit();
$r = new WP_REST_Request('POST'); $r->set_param('gateway', 'stripecheckout');
$r->set_body(json_encode(array('id' => 'evt_unknown00001', 'object' => 'event', 'type' => 'invoice.paid', 'livemode' => false, 'data' => array('object' => array('id' => 'in_EfbUnknown0001', 'subscription' => 'sub_EfbUnknown0001')))));
$t('Stripe an invoice of a subscription EFB does not know: 200, nothing read', array(Service::handle_webhook($r)->get_status(), Efb_Test_Payout_Fake::count('stripe', 'GET', 'sub_EfbUnknown0001')), array(200, 0));
Settings::load('stripecheckout')->apply(Registry::get('stripecheckout')->settings_schema(), array('webhook_secret__test' => 'whsec_' . str_repeat('EfbFake', 4)));
ar_unlimit();
$r->set_header('Stripe-Signature', 't=' . time() . ',v1=' . str_repeat('0', 64));
$t('Stripe a forged signature on an invoice event: 401', Service::handle_webhook($r)->get_status(), 401);
ar_unlimit();
$r = new WP_REST_Request('POST'); $r->set_param('gateway', 'mollie'); $r->set_param('id', 'tr_EfbForged1'); $r->set_param('p', str_repeat('a', 22)); $r->set_param('t', 'x');
$t('Mollie a renewal webhook with a forged token: 401', Service::handle_webhook($r)->get_status(), 401);
ar_unlimit();
$n = count(Efb_Test_Mollie_Fake::state()['log']);
$r = new WP_REST_Request('POST'); $r->set_param('gateway', 'mollie'); $r->set_param('id', 'tr_EfbUnsigned1');
$t('Mollie an unsigned renewal id EFB does not know: 200, no request to Mollie', array(Service::handle_webhook($r)->get_status(), count(Efb_Test_Mollie_Fake::state()['log']) - $n), array(200, 0));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
