<?php
/**
 * P2 review (wave 1, payments; BUGS-FOUND "P2 review"), on the SQLite test db with the mock gateway:
 *  R0  a tax, a fee or a percent discount made a fraction of a currency the gateway takes in whole units only
 *      (PayPal HUF / TWD, Xendit IDR): now rounded to the gateway's chargeable step (Currency::step(), filter
 *      efb_currency_charge_exponent from the add-ons) in Pricing::adjust() and its JS twin, so browser = server =
 *      a chargeable amount; PayPal refuses a fractional HUF total before anything is stored (amount_problem);
 *  R1/R4  a code that was used or holds open payments cannot be renamed, nor deleted while it holds any;
 *  R2  two payments sent at once by one e-mail with a per-e-mail limit of 1: only the first keeps the code;
 *  R3  Try again whose new row cannot be stored gives back the hold it took over.
 * R5 (the CSV link) needs WordPress: tests/test-pay-csv-link-site.php. R100: tests/test-pay2-legacy-choice-price.php
 * and tests/test-addon-persiapay-server-price.php.
 *
 * Add-ons: EFB_ADDONS_REPO, else the folder vendor/stripe links to.
 * Run: php tests/test-p2-review-payments.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
use Emsfb\Payments\Coupons;
use Emsfb\Payments\Currency;
use Emsfb\Payments\Mock_Provider;
use Emsfb\Payments\Pricing;
use Emsfb\Payments\Service;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
$t = 'efb_pay_t';
$GLOBALS['opts']['emsfb_pro'] = 1;
Coupons::register();
if (!function_exists('get_efbFunction')) {
	class EfbRvFn { public function is_efb_pro($x) { return 1; } public function send_email_state_new() { return true; } }
	function get_efbFunction() { return new EfbRvFn(); }
}
$addons = getenv('EFB_ADDONS_REPO') ?: dirname((string) @readlink(__DIR__ . '/../vendor/stripe'));

/* ---- R0 -------------------------------------------------------------------- */
if (!is_readable($addons . '/paypal/routes-efb.php') || !is_readable($addons . '/xendit/routes-efb.php')) {
	echo "[SKIP] R0: the PayPal / Xendit add-on source was not found\n";
} else {
	require_once $addons . '/paypal/routes-efb.php';
	require_once $addons . '/xendit/routes-efb.php';
	$t('R0: the chargeable step: PayPal HUF / TWD and Xendit IDR whole units (100), PayPal EUR and the mock gateway every minor unit', array(Currency::step('HUF', 'paypalcheckout'), Currency::step('TWD', 'paypalcheckout'), Currency::step('IDR', 'xendit'), Currency::step('EUR', 'paypalcheckout'), Currency::step('HUF', 'efbmock'), Currency::step('JPY', 'paypalcheckout')), array(100, 100, 100, 1, 1, 1));
	$form = function ($gw, $cur, $price, $extra) {
		return array(array_merge(array('type' => 'payment', 'getway' => $gw, 'currency' => strtolower($cur), 'pay_coupon' => '1'), $extra), array('type' => 'step', 'id_' => '1', 'step' => 1),
			array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Item', 'step' => 1), array('id_' => 'o1', 'parent' => 'rad', 'type' => 'option', 'value' => 'A', 'price' => $price), array('id_' => 'pf', 'type' => $gw, 'name' => 'Pay', 'step' => 1));
	};
	$rows = array(array('id_' => 'rad', 'id_ob' => 'o1', 'type' => 'payRadio', 'value' => 'A'));
	$cases = array(
		// [gateway, currency, price, row-0 extra, coupon, want total, want parts]
		array('xendit', 'IDR', '99999', array('pay_tax_rate' => '11'), null, 11099900, 'tax 1100000 (was 1099989 = 110,998.89 IDR)'),
		array('paypalcheckout', 'HUF', '999', array('pay_tax_rate' => '27'), null, 126900, 'tax 27000 (was 26973 = 1,268.73 HUF)'),
		array('paypalcheckout', 'HUF', '999', array(), array('code' => 'X', 'kind' => 'percent', 'pct' => 1250), 87400, 'discount 12500 (was 12488 = 874.12 HUF)'),
		array('paypalcheckout', 'TWD', '499', array('pay_fee_fixed' => '10', 'pay_fee_pct' => '2.9'), null, 52300, 'fee 2400 (was 2447 = 24.47 TWD)'),
		array('paypalcheckout', 'EUR', '9.99', array('pay_tax_rate' => '27'), null, 1269, 'EUR unchanged: 12.69'),
	);
	$js = array();
	foreach ($cases as $i => $c) {
		$f = $form($c[0], $c[1], $c[2], $c[3]);
		$q = Pricing::quote($f, $rows, array('field_id' => 'pf', 'gateway' => $c[0], 'coupon' => $c[4], 'server_prices' => false));
		$t("R0: {$c[0]} {$c[1]} {$c[2]}: total {$c[5]}, a chargeable amount ({$c[6]})", array($q['ok'] ?? false, $q['total_minor'] ?? null, ($q['total_minor'] ?? 1) % Currency::step($c[1], $c[0])), array(true, $c[5], 0));
		$steps = Currency::step($c[1], $c[0]) > 1 ? array($c[1] => Currency::step($c[1], $c[0])) : array();
		$js[] = array('form' => $f, 'rows' => $rows, 'ctx' => array('field_id' => 'pf', 'coupon' => $c[4], 'steps' => (object) $steps), 'want' => $q['total_minor'] ?? null);
	}
	$core = json_encode(realpath(__DIR__ . '/../public/assets/js/payment-core-efb.js'));
	$tmp = tempnam(sys_get_temp_dir(), 'efbrv');
	file_put_contents($tmp, json_encode($js));
	$out = shell_exec('node -e ' . escapeshellarg('const c=require(' . $core . ');const j=JSON.parse(require("fs").readFileSync(process.argv[1],"utf8"));process.stdout.write(JSON.stringify(j.map(x=>{const q=c.quote(x.form,x.rows,x.ctx);return q.ok===false?q.error:q.total_minor;})))') . ' ' . escapeshellarg($tmp) . ' 2>&1');
	@unlink($tmp);
	$t('R0: the browser (payment-core-efb.js with the gateway\'s steps) gives the same totals', json_decode((string) $out, true), array_column($js, 'want'));
	// Registry info carries the steps to the page (efb_pay_vars.gateways[slug].steps).
	require_once $addons . '/paypal/class-Emsfb-paypal-checkout-gateway.php';
	$pp = new \Emsfb\Payments\Paypal_Checkout_Gateway();
	$bad = $pp->amount_problem(99950, 'HUF', Settings::load('paypalcheckout'));
	$t('R0: PayPal refuses a HUF total with a fraction (an owner price of 999.50) before anything is stored, with an owner alert; a whole one passes', array($bad ? $bad->error : null, $pp->amount_problem(126900, 'HUF', Settings::load('paypalcheckout')), $pp->amount_problem(1269, 'EUR', Settings::load('paypalcheckout'))), array('amount_not_whole', null, null));
}

/* ---- R1 / R4 ---------------------------------------------------------------- */
function rv_create($db, $code, $email = 'payer@example.test', $form_id = null, $store = null) {
	$form = efb_pay_form();
	$form[0]['pay_coupon'] = '1';
	$fid = $form_id ?: $db->add_form($form, 'payment');
	$rows = array(array('id_' => 'em', 'type' => 'email', 'value' => $email), array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'value' => 'Adult'), array('type' => 'w_link', 'value' => 'https://site.example/p/', 'amount' => -1));
	$attempt = sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand());
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => $rows, 'field_id' => 'pf', 'attempt_key' => $attempt, 'method' => 'ideal', 'coupon_code' => $code,
		'expected_minor' => null, 'page_url' => 'https://site.example/p/', 'locale' => 'en_US', 'ip' => '203.0.113.9', 'payer_email' => $email,
		'store_entry' => function ($rows) use ($db, $fid, $store) {
			if ($store) $store();
			$id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2, 'track' => 'TRK' . mt_rand(10000, 99999)));
			return array('track' => $db->get_var('SELECT track FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $id), 'msg_id' => $id);
		}));
}
Coupons::save(array('code' => 'SPRNG', 'percent' => '10', 'active' => '1', 'max_uses' => '1'));
$c = Coupons::find('SPRNG');
$t('R1/R4: a code nobody used yet can still be renamed (a typo)', Coupons::save(array('code' => 'SPRNG2', 'percent' => '10', 'active' => '1', 'max_uses' => '1'), $c['id'])['ok'], true);
Coupons::save(array('code' => 'SPRNG', 'percent' => '10', 'active' => '1', 'max_uses' => '1'), $c['id']);
$r = rv_create($db, 'SPRNG');
$p = $r['success'] ? Store::find_by_uid($r['pay']['uid']) : null;
$t('R1/R4: a payment with the code is open (one use held)', array((bool) $p, Coupons::find('SPRNG')['held']), array(true, 1));
$re = Coupons::save(array('code' => 'SPRING', 'percent' => '10', 'active' => '1', 'max_uses' => '1'), $c['id']);
$t('R1/R4: renaming it while the payment is open is refused (code_used); other settings can still change', array($re['ok'], $re['error'] ?? '', Coupons::save(array('code' => 'SPRNG', 'percent' => '15', 'active' => '1', 'max_uses' => '1'), $c['id'])['ok']), array(false, 'code_used', true));
$t('R4: deleting it while the payment is open is refused', array(Coupons::delete($c['id']), (bool) Coupons::find('SPRNG')), array(false, true));
if ($p) { Mock_Provider::set_status($p['gateway_ref'], 'expired'); Service::refresh($p, 'cron'); }
$t('R1/R4: the payment expires: the hold is given back to the same code (not stuck at 1)', Coupons::find('SPRNG')['held'], 0);
$t('R4: with nothing open it can be deleted', Coupons::delete($c['id']), true);

/* ---- R2 -------------------------------------------------------------------- */
Coupons::save(array('code' => 'ONEPER', 'percent' => '10', 'active' => '1', 'per_email' => '1'));
$inner = null;
$outer = rv_create($db, 'ONEPER', 'same@example.test', null, function () use ($db, &$inner) {
	// The second request runs while the first has checked the code but not stored its row yet.
	if ($inner === null) { $inner = false; $inner = rv_create($db, 'ONEPER', 'same@example.test'); }
});
$kept = count(array_filter(array($outer, $inner), function ($x) { return !empty($x['success']); }));
$t('R2: two payments sent at once by one e-mail (limit 1 per e-mail): only one keeps the code; the other is refused (coupon_email_used)', array($kept, empty($outer['success']) ? ($outer['code'] ?? $outer['error'] ?? '') : 'ok'), array(1, 'coupon_email_used'));
$t('R2: and its hold is given back', Coupons::find('ONEPER')['held'], 1);

/* ---- R3 -------------------------------------------------------------------- */
Coupons::save(array('code' => 'RETRY', 'percent' => '10', 'active' => '1'));
$r = rv_create($db, 'RETRY');
$p = Store::find_by_uid($r['pay']['uid']);
$t('R3: one use held by the open payment', Coupons::find('RETRY')['held'], 1);
$key = '22222222-3333-4444-8555-666666666666';
$wpdb->query("CREATE TRIGGER efb_rv_fail BEFORE INSERT ON wp_emsfb_pmt_ WHEN NEW.attempt_key = '{$key}' BEGIN SELECT RAISE(ABORT, 'disk full'); END");
$re = Service::retry(array('uid' => $p['uid'], 'sig' => Service::sign($p['uid'], $p['gateway']), 'attempt_key' => $key, 'method' => 'ideal', 'locale' => 'en_US'));
$wpdb->query('DROP TRIGGER efb_rv_fail');
$t('R3: Try again cannot store its row (a database error): it fails', array($re['success'] ?? null, $re['code'] ?? ''), array(false, 'gateway_error'));
Mock_Provider::set_status($p['gateway_ref'], 'expired'); Service::refresh($p, 'cron');
$t('R3: the open payment then expires: no use is left held (was 1 for ever)', Coupons::find('RETRY')['held'], 0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
