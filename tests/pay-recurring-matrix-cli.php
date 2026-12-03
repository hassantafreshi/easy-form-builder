<?php
/**
 * Not a test. The PHP side of tests/test-pay-recurring-matrix.js: reads {"cases":[…]} on stdin and, on the SQLite test
 * db with the mock gateway (native subscriptions), answers for each case the server's quote (Pricing::quote with the
 * checked code), the payment Service::create() stored (amount, kind, the stored quote's renewal) and what the mock
 * provider received (the first payment, and the subscription's first and renewal amounts), in minor units.
 * A case: {cur, price, interval, count, trial, setup, coupon: ''|'PCT10'|'FIX', every: bool, tax: bool, fee: bool}.
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Money;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Pricing;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
$GLOBALS['opts']['emsfb_pro'] = 1; // Pro (subscriptions, coupons)
if (!function_exists('get_efbFunction')) {
	class EfbRmxFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new() { return true; } }
	function get_efbFunction() { return new EfbRmxFn(); }
}
Coupons::register();
Coupons::save(array('code' => 'PCT10', 'percent' => '10', 'active' => '1'));
Coupons::save(array('code' => 'FIX', 'kind' => 'fixed', 'amounts' => array('EUR' => '5', 'JPY' => '500', 'KWD' => '1.5'), 'active' => '1'));

$in = json_decode(stream_get_contents(STDIN), true);
$out = array();
$supports = Registry::get('efbmock')->supports();
foreach ($in['cases'] as $c) {
	$form0 = array('type' => 'payment', 'getway' => 'efbmock', 'currency' => strtolower($c['cur']), 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em',
		'paymentmethod' => $c['interval'], 'pay_coupon' => '1');
	if ($c['count']) $form0['pay_recur_count'] = (string) $c['count'];
	if ($c['trial']) $form0['pay_trial_days'] = (string) $c['trial'];
	if ($c['setup'] !== '') $form0['pay_setup_fee'] = $c['setup'];
	if ($c['every']) $form0['pay_recur_coupon'] = 'all';
	if ($c['tax']) { $form0['pay_tax_rate'] = '9'; $form0['pay_tax_label'] = 'VAT'; }
	if ($c['fee']) { $form0['pay_fee_fixed'] = $c['fee_fixed']; $form0['pay_fee_pct'] = '2.9'; $form0['pay_fee_label'] = 'Service'; }
	$form = array($form0, array('type' => 'step', 'id_' => '1', 'step' => 1), array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Plan', 'step' => 1), array('id_' => 'o1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Plan A', 'price' => $c['price']),
		array('id_' => 'pf', 'type' => 'efbmock', 'name' => 'Pay', 'step' => 1));
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => 'rad', 'id_ob' => 'o1', 'type' => 'payRadio', 'value' => 'Plan A'));
	$coupon = null;
	if ($c['coupon'] !== '') { $ck = Coupons::check($c['coupon'], $form, 0); $coupon = $ck['ok'] ? $ck['coupon'] : array('error' => $ck['error']); }
	$q = Pricing::quote($form, $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'coupon' => $coupon, 'server_prices' => false, 'supports' => $supports));
	unset($q['hash']);
	$res = array('coupon' => $coupon, 'quote' => $q, 'stored' => null, 'gateway' => null, 'error' => null);
	$fid = $db->add_form($form, 'payment');
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => array_merge($rows, array(array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1))),
		'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'card', 'coupon_code' => $c['coupon'], 'expected_minor' => null, 'page_url' => 'https://site.example/p/',
		'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	if (empty($r['success'])) {
		$res['error'] = isset($r['error']) ? $r['error'] : (isset($r['code']) ? $r['code'] : 'failed');
	} else {
		$p = Store::find_by_uid($r['pay']['uid']);
		$sq = json_decode((string) $p['quote'], true);
		$res['stored'] = array('amount_minor' => (int) $p['amount_minor'], 'kind' => $p['kind'], 'renewal_minor' => isset($sq['recurring']['renewal_minor']) ? (int) $sq['recurring']['renewal_minor'] : null,
			'interval' => $sq['recurring']['interval'] ?? null, 'count' => isset($sq['recurring']['count']) ? (int) $sq['recurring']['count'] : null, 'trial_days' => isset($sq['recurring']['trial_days']) ? (int) $sq['recurring']['trial_days'] : null);
		$all = Mock_Provider::all();
		$subs = Mock_Provider::subs();
		$pay = $all[$p['gateway_ref']] ?? null;
		$sb = $p['gateway_sub_ref'] !== '' && isset($subs[$p['gateway_sub_ref']]) ? $subs[$p['gateway_sub_ref']] : null;
		$m = function ($a) { return is_array($a) ? Money::from_decimal((string) $a['value'], (string) $a['currency'], 'efbmock') : null; };
		$res['gateway'] = array('payment_minor' => $pay ? $m($pay['amount'] ?? null) : null, 'first_minor' => $sb ? $m($sb['first']) : null, 'renewal_minor' => $sb ? $m($sb['renewal']) : null,
			'interval' => $sb['interval'] ?? null, 'count' => isset($sb['count']) ? (int) $sb['count'] : null, 'trial_days' => isset($sb['trial_days']) ? (int) $sb['trial_days'] : null);
	}
	$out[] = $res;
}
echo json_encode($out);
