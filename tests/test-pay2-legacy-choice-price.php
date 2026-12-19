<?php
/**
 * PAY-2 (BUGS-FOUND row 141): the legacy pricing of the Stripe and PayPal add-ons (Legacy_Server_Price_V1, which was
 * core's fun_validation_pay_elements_efb(); still reached by forms with the old stripe / paypal field, through the
 * add-ons' own routes and core's deprecated shim) priced a row only when it had a `price` key. A request that left
 * out the `price` of a payRadio / paySelect / payCheckbox / payMultiselect row got that option for nothing. Now the
 * option is priced from the stored form whatever the request says, and the owner gets the "invalid value" warning.
 *
 * The add-on's file is loaded on its own with small stubs (no WordPress). Add-on source: EFB_STRIPE_DIR,
 * vendor/stripe (git-ignored symlink), or /home/user/vendores-efb/stripe; the PayPal copy must be the same file.
 * The Persia Pay copy (zarinpal.php) is checked in tests/test-addon-persiapay-server-price.php.
 *
 * Run: php tests/test-pay2-legacy-choice-price.php
 */
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
$GLOBALS['mails'] = array();
function esc_html__($t, $d = '') { return $t; }
function __($t, $d = '') { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function apply_filters($h, $v) { return $v; }
function get_bloginfo() { return 'Site'; }
function get_option($k, $d = false) { return $k === 'admin_email' ? 'owner@example.test' : $d; }
function sanitize_text_field($s) { return is_scalar($s) ? trim(strip_tags((string) $s)) : ''; }
function wp_unslash($s) { return $s; }
function wp_mail($to, $s, $m) { $GLOBALS['mails'][] = $s; return true; }
class EfbLpStop extends \Exception { public $payload; public function __construct($p) { parent::__construct('json'); $this->payload = $p; } }
function wp_send_json_success($d, $c = 200) { throw new EfbLpStop($d); }

$dir = null;
foreach (array(getenv('EFB_STRIPE_DIR') ?: '', __DIR__ . '/../vendor/stripe', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/stripe' : dirname(__DIR__) . '/vendor/stripe')) as $d) {
	if ($d !== '' && is_readable($d . '/legacy-price-efb.php')) { $dir = realpath($d); break; }
}
if (!$dir) { echo "[SKIP] the Stripe add-on source was not found\n"; exit(0); }
require $dir . '/legacy-price-efb.php';

$passed = 0; $failed = 0;
function t($name, $got, $want) {
	global $passed, $failed;
	if ($got === $want) { $passed++; echo "[PASS] {$name}\n"; return; }
	$failed++;
	echo "[FAIL] {$name}\n  got:  " . var_export($got, true) . "\n  want: " . var_export($want, true) . "\n";
}
$pp = dirname($dir) . '/paypal/legacy-price-efb.php';
if (is_readable($pp)) t('the PayPal add-on ships the same file', md5_file($pp), md5_file($dir . '/legacy-price-efb.php'));

$form = array(
	array('type' => 'payment', 'getway' => 'stripe', 'currency' => 'usd', 'paymentmethod' => 'charge'),
	array('type' => 'step', 'id_' => '1', 'step' => 1),
	array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', 'step' => 1),
	array('id_' => 'ro1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => '25'),
	array('id_' => 'sel', 'type' => 'paySelect', 'name' => 'Meal', 'step' => 1),
	array('id_' => 'so1', 'parent' => 'sel', 'type' => 'option', 'value' => 'Fish', 'price' => '12'),
	array('id_' => 'chk', 'type' => 'payCheckbox', 'name' => 'Extras', 'step' => 1),
	array('id_' => 'co1', 'parent' => 'chk', 'type' => 'option', 'value' => 'Parking', 'price' => '5'),
	array('id_' => 'mul', 'type' => 'payMultiselect', 'name' => 'Gifts', 'step' => 1),
	array('id_' => 'mo1', 'parent' => 'mul', 'type' => 'option', 'value' => 'Mug', 'price' => '3'),
	array('id_' => 'mo2', 'parent' => 'mul', 'type' => 'option', 'value' => 'Pen', 'price' => '2'),
	array('id_' => 'stripe', 'type' => 'stripe', 'step' => 1),
);
$price = function ($rows) use ($form) {
	$GLOBALS['mails'] = array();
	try { $r = \Emsfb\Legacy_Server_Price_V1::price($rows, $form, null, array('form_id' => 7)); }
	catch (EfbLpStop $s) { return 'refused'; }
	return (float) $r['price_total'];
};
$adult = array('id_' => 'rad', 'id_ob' => 'ro1', 'type' => 'payRadio', 'name' => 'Ticket', 'value' => 'Adult');
$fish = array('id_' => 'sel', 'id_ob' => 'so1', 'type' => 'paySelect', 'name' => 'Meal', 'value' => 'Fish');
$park = array('id_' => 'chk', 'id_ob' => 'co1', 'type' => 'payCheckbox', 'name' => 'Extras', 'value' => 'Parking');
$gifts = array('id_' => 'mul', 'type' => 'payMultiselect', 'name' => 'Gifts', 'value' => 'Mug,Pen', 'ids' => 'mo1,mo2');

t('with prices (unchanged): 25 + 12 + 5 + 3 + 2 = 47, no warning', array($price(array($adult + array('price' => '25'), $fish + array('price' => '12'), $park + array('price' => '5'), $gifts + array('price' => '5'))), count($GLOBALS['mails'])), array(47.0, 0));
t('payRadio without price: still 25 (was 0), the owner is warned', array($price(array($adult)), count($GLOBALS['mails'])), array(25.0, 1));
t('paySelect without price: still 12 (was 0)', $price(array($fish)), 12.0);
t('payCheckbox without price: still 5 (was 0)', $price(array($park)), 5.0);
t('payMultiselect without price: still 3 + 2 = 5 (was 0)', $price(array($gifts)), 5.0);
t('a lowered price is charged the stored one (unchanged): 25', $price(array($adult + array('price' => '0.01'))), 25.0);
t('an option that is not on the form, without price: refused (was free)', $price(array(array('id_' => 'rad', 'id_ob' => 'zz', 'type' => 'payRadio', 'name' => 'Ticket', 'value' => 'VIP'))), 'refused');

// P2 review R100: a payMultiselect row without `ids` (and without price) was not priced and nobody was warned.
$gifts_noid = array('id_' => 'mul', 'type' => 'payMultiselect', 'name' => 'Gifts', 'value' => 'Mug,Pen');
t('R100: payMultiselect without ids and price: priced by its texts, 3 + 2 = 5 (was 0), the owner is warned', array($price(array($gifts_noid)), count($GLOBALS['mails'])), array(5.0, 1));
t('R100: the same with the @efb! separator: 5', $price(array(array('value' => 'Mug@efb!Pen') + $gifts_noid)), 5.0);
t('R100: a text that is no option of this field: refused', $price(array(array('value' => 'Mug,Gold') + $gifts_noid)), 'refused');
t('R100: an id of another field\'s option (the 25 ticket) is not charged under Gifts', $price(array($adult + array('price' => '25'), array('ids' => 'ro1') + $gifts)), 25.0);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
