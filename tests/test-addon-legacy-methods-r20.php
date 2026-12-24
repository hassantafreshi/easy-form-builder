<?php
/**
 * QA r20 M1 (found by a real submit): the older PayPal field's final submit ended in a fatal error after the money was
 * captured. The add-on's order check asked core for stripe_pay_table_exists_efb(), which moved out of core into the
 * Stripe add-on, so the paid entry stayed "waiting for payment" and nobody got a mail.
 *
 *  1. every method the Stripe, PayPal and Persia Pay bridge classes call on themselves is their own or core's _Public's
 *     (their __call passes the rest on to it);
 *  2. PayPal's order state from the add-on's payments table: completed = paid, refunded = unpaid, and a site without
 *     that table asks PayPal instead of failing.
 *
 * Run: php tests/test-addon-legacy-methods-r20.php (EFB_VENDORES_DIR = the add-ons repository; default vendor/)
 */
$passed = 0;
$failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++;
	echo "[FAIL] {$name}: got " . json_encode($got) . ', want ' . json_encode($want) . "\n";
}
$core = dirname(__DIR__);
$repo = rtrim(getenv('EFB_VENDORES_DIR') ?: $core . '/vendor', '/');
$files = array('stripe' => 'class-Emsfb-stripe-legacy.php', 'paypal' => 'class-Emsfb-paypal-legacy.php', 'persiapay' => 'class-Emsfb-persiapay-legacy.php');
foreach ($files as $dir => $f) if (!is_file("$repo/$dir/$f")) { echo "[SKIP] the $dir add-on is not in $repo\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$defined = static function ($src) { preg_match_all('/function\s+&?([A-Za-z_]\w*)\s*\(/', $src, $m); return array_map('strtolower', $m[1]); };
$public = $defined(file_get_contents($core . '/includes/class-Emsfb-public.php'));
foreach ($files as $dir => $f) {
	$code = '';
	foreach (token_get_all(file_get_contents("$repo/$dir/$f")) as $tok) if (!is_array($tok) || !in_array($tok[0], array(T_COMMENT, T_DOC_COMMENT), true)) $code .= is_array($tok) ? $tok[1] : $tok;
	preg_match_all('/\$this\s*->\s*([A-Za-z_]\w*)\s*\(/', $code, $m);
	$missing = array_values(array_diff(array_unique(array_map('strtolower', $m[1])), $defined($code), $public));
	t("1 $dir: every method it calls exists (its own or core's)", $missing, array());
}

/* 2 */
define('ABSPATH', $core . '/');
class EfbR20Db {
	public $prefix = 'wp_';
	public $table = true;
	public $row = null;
	public $updates = array();
	public function esc_like($s) { return addcslashes($s, '_%\\'); }
	public function prepare($q, ...$a) { return vsprintf(str_replace('%s', "'%s'", $q), $a); }
	public function get_var($q) { return $this->table && stripos($q, 'SHOW TABLES') === 0 ? 'wp_emsfb_pay_' : null; }
	public function get_row($q) { return $this->row; }
	public function update($t, $d, $w) { $this->updates[] = $d; return 1; }
}
function wp_date($f) { return date($f); }
require "$repo/paypal/class-Emsfb-paypal-legacy.php";
class EfbR20Pub { public $asked = 0; }
class EfbR20Paypal extends \Emsfb\Paypal_Legacy_Efb {
	public $says = '';
	public function paypal_order_status_efb($id) { $this->pub->asked++; return $this->says; }
}
$rows = array(array('type' => 'payment', 'paymentGateway' => 'paypal', 'paymentmethod' => 'charge', 'paymentIntent' => 'ORDER12345'));
$state = static function ($table, $status, $says) use ($rows) {
	global $wpdb;
	$wpdb = new EfbR20Db();
	$wpdb->table = $table;
	$wpdb->row = $status === null ? null : (object) array('id' => 7, 'status' => $status);
	$p = new EfbR20Paypal(new EfbR20Pub());
	$p->says = $says;
	try { $s = $p->paypal_order_payment_state_efb($rows); } catch (\Throwable $e) { return 'fatal: ' . get_class($e); }
	return $s . ($p->pub->asked ? ' (PayPal asked)' : '');
};
t('2 a captured order (completed in the payments table) is paid', $state(true, 'completed', ''), 'paid');
t('2 a refunded order is not paid', $state(true, 'refunded', 'COMPLETED'), 'unpaid');
t('2 a waiting row: PayPal decides (completed)', $state(true, 'pending', 'COMPLETED'), 'paid (PayPal asked)');
t('2 a waiting row and an order that was not captured: not paid', $state(true, 'pending', 'CREATED'), 'unpaid (PayPal asked)');
t('2 a site without the payments table: PayPal decides', $state(false, null, 'COMPLETED'), 'paid (PayPal asked)');
t('2 PayPal cannot be asked: unverified, never paid', $state(false, null, ''), 'unverified (PayPal asked)');

echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
