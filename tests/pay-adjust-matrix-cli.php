<?php
/**
 * Not a test. The PHP side of tests/test-pay-adjust-matrix.js: reads {"cases":[…]} on stdin and, on the SQLite test db
 * with the mock gateway, answers for each case the server's quote (Pricing::quote with the checked coupon), the
 * payment Service::create() stored, and the amount the mock provider received (its request body, back in minor units).
 * A case: {cur, prices[], fee_fixed, qty, coupon: ''|'PCT10'|'FIX', tax: null|{rate, mode}, fee: bool, idr0: bool}.
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Money;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Pricing;
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
$GLOBALS['opts']['emsfb_pro'] = 1; // Pro (coupons)
$GLOBALS['mx_idr0'] = false;
// A gateway that counts IDR without decimals (BUGS-FOUND 214), as some providers do.
add_filter('efb_currency_exponent', function ($e, $iso, $gw) { return $GLOBALS['mx_idr0'] && $iso === 'IDR' && $gw === 'efbmock' ? 0 : $e; });
Coupons::save(array('code' => 'PCT10', 'percent' => '10', 'active' => '1'));
Coupons::save(array('code' => 'PCT125', 'percent' => '12.5', 'active' => '1'));
Coupons::save(array('code' => 'FIX', 'kind' => 'fixed', 'amounts' => array('EUR' => '5', 'JPY' => '500', 'KWD' => '1.5', 'IDR' => '20000', 'USD' => '5'), 'active' => '1'));

$in = json_decode(stream_get_contents(STDIN), true);
$out = array();
foreach ($in['cases'] as $c) {
	$GLOBALS['mx_idr0'] = !empty($c['idr0']);
	$form0 = array('type' => 'payment', 'getway' => 'efbmock', 'currency' => strtolower($c['cur']), 'trackingCode' => '1', 'email' => 'owner@example.test', 'email_to' => 'em', 'pay_coupon' => '1');
	if (!empty($c['tax'])) { $form0['pay_tax_rate'] = $c['tax']['rate']; $form0['pay_tax_mode'] = $c['tax']['mode']; $form0['pay_tax_label'] = 'VAT'; }
	if (!empty($c['fee'])) { $form0['pay_fee_fixed'] = $c['fee_fixed']; $form0['pay_fee_pct'] = '2.9'; $form0['pay_fee_label'] = 'Service'; }
	$form = array($form0, array('type' => 'step', 'id_' => '1', 'step' => 1), array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'step' => 1),
		array('id_' => 'chk', 'type' => 'payCheckbox', 'name' => 'Items', 'step' => 1));
	foreach ($c['prices'] as $i => $p) $form[] = array('id_' => 'o' . $i, 'parent' => 'chk', 'type' => 'option', 'value' => 'Item ' . $i, 'price' => $p);
	$form[] = array('id_' => 'pf', 'type' => 'efbmock', 'name' => 'Pay', 'step' => 1);
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => 'payer@example.test'));
	for ($i = 0; $i < $c['qty']; $i++) $rows[] = array('id_' => 'chk', 'id_ob' => 'o' . $i, 'type' => 'payCheckbox', 'value' => 'Item ' . $i);
	$coupon = null;
	if ($c['coupon'] !== '') { $ck = Coupons::check($c['coupon'], $form, 0); $coupon = $ck['ok'] ? $ck['coupon'] : array('error' => $ck['error']); }
	$q = Pricing::quote($form, $rows, array('field_id' => 'pf', 'gateway' => 'efbmock', 'coupon' => $coupon, 'server_prices' => false));
	unset($q['hash']);
	$res = array('coupon' => $coupon, 'quote' => $q, 'stored_minor' => null, 'gateway_minor' => null, 'error' => null, 'lines' => null);
	if (!empty($q['ok'])) {
		// The gateway lines (Pricing::lines()): they exist and add up; the flat list (no discount) too.
		$l = Pricing::lines($q, $q['total_minor']);
		$flat = $l && $l['flat'] ? array_sum(array_column($l['flat'], 'total_minor')) : null;
		$res['lines'] = $l === null ? 'none' : ($l['flat'] === null ? ($q['discount_minor'] > 0 ? 'ok' : 'no flat') : ($flat === $q['total_minor'] ? 'ok' : 'flat ' . $flat));
	}
	$fid = $db->add_form($form, 'payment');
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	$r = Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => array_merge($rows, array(array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1))),
		'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'ideal', 'coupon_code' => $c['coupon'], 'expected_minor' => null, 'page_url' => 'https://site.example/p/',
		'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => 'payer@example.test',
		'store_entry' => function ($rows) use ($db, $fid) {
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
	if (empty($r['success'])) {
		$res['error'] = isset($r['error']) ? $r['error'] : (isset($r['code']) ? $r['code'] : 'failed');
	} else {
		$p = Store::find_by_uid($r['pay']['uid']);
		$res['stored_minor'] = (int) $p['amount_minor'];
		$all = Mock_Provider::all();
		$sent = isset($all[$p['gateway_ref']]['amount']) ? $all[$p['gateway_ref']]['amount'] : null;
		if (is_array($sent)) $res['gateway_minor'] = Money::from_decimal((string) $sent['value'], (string) $sent['currency'], 'efbmock');
		$res['gateway_value'] = is_array($sent) ? (string) $sent['value'] : null;
	}
	$out[] = $res;
}
echo json_encode($out);
