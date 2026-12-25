<?php
/**
 * Older Stripe and PayPal field: the amount is made only of the price fields and choices of the stored form.
 *
 *  1. an amount typed for a field the form does not have is refused (a priced choice already was), in both add-ons;
 *  2. the answers of another form on the same page (its form_id) are left out; rows without a form_id are priced as before;
 *  3. both add-ons ship the same file.
 *
 * Run: php tests/test-addon-legacy-price-own-fields.php
 */
define('ABSPATH', __DIR__ . '/');
class EfbLpStop extends Exception { public $data; public function __construct($d) { parent::__construct('json'); $this->data = $d; } }
$GLOBALS['mails'] = 0;
function apply_filters($h, $v) { return $v; }
function esc_html__($s, $d = '') { return $s; }
function __($s, $d = '') { return $s; }
function esc_html($s) { return $s; }
function sanitize_text_field($s) { return $s; }
function wp_unslash($s) { return $s; }
function get_bloginfo() { return 'Site'; }
function get_option() { return 'owner@site.example'; }
function wp_mail() { $GLOBALS['mails']++; return true; }
function wp_send_json_success($d) { throw new EfbLpStop($d); }
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n"; $failed++;
}
$files = array();
foreach (array('stripe', 'paypal') as $a) {
	foreach (array(__DIR__ . '/../vendor', getenv('EFB_VENDORES_DIR') ?: '') as $d) if (!isset($files[$a]) && $d !== '' && is_readable("$d/$a/legacy-price-efb.php")) $files[$a] = "$d/$a/legacy-price-efb.php";
}
if (count($files) < 2) { echo "[SKIP] the Stripe and PayPal add-ons were not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
require $files['stripe'];

$form = array(
	array('type' => 'payment', 'currency' => 'usd', 'paymentmethod' => 'charge', 'formName' => 'Shop'),
	array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket'),
	array('id_' => 'r1', 'parent' => 'rad', 'type' => 'option', 'value' => 'Adult', 'price' => '25'),
	array('id_' => 'tip', 'type' => 'prcfld', 'name' => 'Tip', 'milen' => '1', 'mlen' => '100'),
);
$ticket = array('id_' => 'rad', 'type' => 'payRadio', 'name' => 'Ticket', 'id_ob' => 'r1', 'value' => 'Adult', 'price' => '25');
$tip = array('id_' => 'tip', 'type' => 'prcfld', 'name' => 'Tip', 'value' => '5', 'price' => '5');
$price = function ($rows, $id = 7) use ($form) {
	$GLOBALS['mails'] = 0;
	try { return (float) \Emsfb\Legacy_Server_Price_V1::price($rows, $form, null, $id ? array('form_id' => $id) : array())['price_total']; } catch (EfbLpStop $s) { return $s->data['success'] === false && strlen($s->data['m']) > 20 ? 'refused' : 'odd'; }
};
/* 1. */
t('the form\'s own fields are priced', array($price(array($ticket, $tip)), $GLOBALS['mails']), array(30.0, 0));
t('an amount for a field the form does not have is refused', $price(array($ticket, array('id_' => 'other') + $tip)), 'refused');
t('… alone too', $price(array(array('id_' => 'other') + $tip)), 'refused');
$no = $tip; unset($no['id_']);
t('… and one without a field', $price(array($ticket, $no)), 'refused');
t('… and one that names a choice field', $price(array(array('id_' => 'rad') + $tip)), 'refused');
/* 2. */
$own = function ($r, $f) { return array('form_id' => $f) + $r; };
t('rows of this form (number or text id) are priced', array($price(array($own($ticket, 7), $own($tip, '7'))), $GLOBALS['mails']), array(30.0, 0));
t('rows of another form of the page are left out, nobody is warned', array($price(array($own($ticket, 7), $own(array('id_' => 'don', 'price' => '40', 'value' => '40') + $tip, 8))), $GLOBALS['mails']), array(25.0, 0));
t('a form_id of 0 or none is read as this form\'s', $price(array($own($ticket, 0), $tip)), 30.0);
t('without a known form nothing is left out', $price(array($own($ticket, 8)), 0), 25.0);
/* 3. */
t('Stripe and PayPal ship the same file', md5_file($files['stripe']) === md5_file($files['paypal']), true);
echo "RESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
