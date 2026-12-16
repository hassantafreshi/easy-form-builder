<?php
/**
 * QA r6 G1-7: the owner's "visitors cannot pay" alert and the failed payment's record.
 *  1  a problem of one form (its total cannot be sent: amount_problem) is that form's alert: a payment that starts
 *     on another form does not clear it; a payment on the same form does; the settings card names the form;
 *  2  a refusal of the keys / account (create(), reason config) is the gateway's alert (this mode): any payment that
 *     starts in that mode clears it;
 *  3  an alert stored by an earlier version (no form) is read and cleared as the gateway's;
 *  4  the failed payment's record says what the visitor was told (code and sentence) next to the provider's error,
 *     and the payment's page shows it.
 *
 * Run: php tests/test-pay-owner-alert-scope.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/pay-test-db.php';
$db = efb_pay_env();
require_once __DIR__ . '/../includes/payments/class-Emsfb-payment-admin.php';
use Emsfb\Payments\Service;
use Emsfb\Payments\Registry;
use Emsfb\Payments\Settings;
use Emsfb\Payments\Store;
use Emsfb\Payments\Result;
use Emsfb\Payments\Create_Result;
use Emsfb\Payments\Admin;
$t = function ($name, $actual, $expected = true) { efb_pay_t($name, $actual, $expected); };
if (!function_exists('get_user_locale')) { function get_user_locale() { return 'en_US'; } }
if (!function_exists('esc_attr__')) { function esc_attr__($s, $d = null) { return htmlspecialchars($s, ENT_QUOTES); } }
if (!function_exists('esc_html__')) { function esc_html__($s, $d = null) { return htmlspecialchars($s, ENT_QUOTES); } }
if (!function_exists('_x')) { function _x($s, $c, $d = null) { return $s; } }
if (!function_exists('_n')) { function _n($a, $b, $n, $d = null) { return $n == 1 ? $a : $b; } }
if (!function_exists('current_user_can')) { function current_user_can($c) { return true; } }
if (!function_exists('admin_url')) { function admin_url($p = '') { return 'https://site.example/wp-admin/' . $p; } }
if (!function_exists('wp_die')) { function wp_die($m = '') { throw new Exception('wp_die'); } }
if (!function_exists('selected')) { function selected($a, $b, $e = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($a) { return 'nonce'; } }
if (!function_exists('wp_print_inline_script_tag')) { function wp_print_inline_script_tag($js) { echo '<script>' . $js . '</script>'; } }
if (!function_exists('number_format_i18n')) { function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); } }
if (!function_exists('absint')) { function absint($n) { return abs((int) $n); } }
if (!function_exists('wp_unslash')) { function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; } }
if (!function_exists('get_current_screen')) { function get_current_screen() { return null; } }

class Scope_Gateway extends \Emsfb\Payments\Mock_Gateway {
	public static $create = null;
	public function slug() { return 'efbscope'; }
	public function label() { return 'ScopePay'; }
	public function supports() { return array_merge(parent::supports(), array('currencies' => array('EUR'))); }
	/** Whole euros only (like ZarinPal's whole rials). */
	public function amount_problem($minor, $currency, Settings $s) {
		if ((int) $minor % 100 === 0) return null;
		return Result::fail('amount_fraction', 'ScopePay takes whole euros only. Remove the cents from the prices.')->because('config');
	}
	public function create(\Emsfb\Payments\Payment $p, Settings $s, \Emsfb\Payments\Checkout_Context $ctx) {
		return self::$create ? self::$create : parent::create($p, $s, $ctx);
	}
}
add_action('efb_register_payment_gateways', function ($reg) { $reg->register(new Scope_Gateway()); });
Registry::reset();
Settings::load('efbscope')->apply((new Scope_Gateway())->settings_schema(), array('api_key__test' => 'mock_test_ABCDEF123', 'webhook_secret__test' => 'whs_unit_test_secret'), 'test');

function sc_form($name, $price) {
	return array(
		array('type' => 'payment', 'getway' => 'efbscope', 'currency' => 'EUR', 'email_to' => '', 'formName' => $name),
		array('type' => 'step', 'id_' => '1', 'step' => 1),
		array('id_' => 'em', 'type' => 'email', 'name' => 'Email'),
		array('id_' => 'pf', 'type' => 'efbscope', 'name' => 'Pay', 'pf_fixed' => $price),
	);
}
function sc_create($db, $fid, $form) {
	return Service::create(array('form_id' => $fid, 'form' => $form, 'rows' => array(array('id_' => 'em', 'type' => 'email', 'name' => 'Email', 'value' => 'ana@example.test')), 'field_id' => 'pf', 'method' => '', 'locale' => 'en_US',
		'attempt_key' => sprintf('%08x-%04x-4%03x-8%03x-%012x', mt_rand(), mt_rand(0, 65535), mt_rand(0, 4095), mt_rand(0, 4095), mt_rand()), 'page_url' => '',
		'store_entry' => function ($rows) use ($db, $fid) { $id = $db->add_entry($fid, $rows, gmdate('Y-m-d H:i:s'), array('read_' => 2)); return array('track' => 'T' . $id, 'msg_id' => $id); }));
}
$notes = function () { return array_values(array_filter(Admin::core_notices(Registry::get('efbscope'), Settings::load('efbscope')), function ($n) { return $n['code'] === 'pay_config_failed'; })); };
$alert = function () { return get_option('emsfb_pmt_alert_efbscope'); };

/* 1 */
$fa = sc_form('Workshop A', '12.50'); $ida = $db->add_form($fa, 'payment');
$fb = sc_form('Workshop B', '20');    $idb = $db->add_form($fb, 'payment');
$r = sc_create($db, $ida, $fa);
$t('1 form A (12.50 EUR, cents) is refused before anything is stored; the owner is alerted', array($r['success'], $r['code'], is_array($alert())), array(false, 'pay_unavailable', true));
$n = $notes();
$t('1 the settings card names the form', array(count($n), $n ? strpos($n[0]['m'], 'Workshop A') !== false : false), array(1, true), $n);
$r = sc_create($db, $idb, $fb);
$t('1 form B pays (20 EUR)', $r['success'] ?? null, true);
$n = $notes();
$t('1 form A\'s alert is still there after form B\'s payment (it is about form A)', array(is_array($alert()), count($n), $n ? strpos($n[0]['m'], 'Workshop A') !== false : false), array(true, 1, true), $alert());
$fa2 = sc_form('Workshop A', '12'); $db->update('wp_emsfb_form', array('form_structer' => json_encode($fa2)), array('form_id' => $ida));
$r = sc_create($db, $ida, $fa2);
$t('1 the owner fixes form A (12 EUR) and it pays: its alert is cleared', array($r['success'] ?? null, $alert(), count($notes())), array(true, false, 0));

/* 2 */
Scope_Gateway::$create = Create_Result::fail('http_401', 'Invalid API key');
$r = sc_create($db, $ida, $fa2);
$t('2 the keys are refused on form A: the gateway\'s alert (no form named)', array($r['code'], is_array($alert()), count($notes()), $notes() ? strpos($notes()[0]['m'], 'Workshop') === false : null), array('pay_unavailable', true, 1, true));
Scope_Gateway::$create = null;
$r = sc_create($db, $idb, $fb);
$t('2 any payment that starts in this mode (form B) clears the gateway\'s alert', array($r['success'] ?? null, $alert(), count($notes())), array(true, false, 0));

/* 1 + 2 together */
sc_create($db, $ida, $fa);
Scope_Gateway::$create = Create_Result::fail('http_401', 'Invalid API key');
sc_create($db, $idb, $fb);
$t('1+2 both open: two notes (form A\'s and the gateway\'s)', count($notes()), 2);
Scope_Gateway::$create = null;
sc_create($db, $idb, $fb);
$t('1+2 form B pays: the gateway\'s alert is cleared, form A\'s stays', array(count($notes()), $notes() ? strpos($notes()[0]['m'], 'Workshop A') !== false : false), array(1, true));
delete_option('emsfb_pmt_alert_efbscope');

/* 3 */
update_option('emsfb_pmt_alert_efbscope', array('at' => Store::time(), 'mode' => 'test', 'error' => 'http_401', 'm' => '', 'own' => 0), false);
$t('3 an alert stored by an earlier version is shown', count($notes()), 1);
sc_create($db, $idb, $fb);
$t('3 ...and cleared by a payment that starts (the gateway\'s, as before)', $alert(), false);

/* 4 */
Scope_Gateway::$create = Create_Result::fail('http_401', 'Invalid API key');
$r = sc_create($db, $idb, $fb);
Scope_Gateway::$create = null;
$pid = (int) $db->get_var('SELECT id FROM wp_emsfb_pmt_ ORDER BY id DESC LIMIT 1');
$ev = array_values(array_filter(Store::events($pid), function ($e) { return $e['type'] === 'create_failed'; }));
$pl = $ev ? json_decode((string) $ev[0]['payload'], true) : null;
$t('4 the failed payment\'s record: the provider\'s error and what the visitor was told (code, sentence)', array(Store::get($pid)['status'], $ev ? strpos($ev[0]['note'], 'http_401') === 0 : false, $pl['visitor_code'] ?? null, $pl['visitor'] ?? null), array('failed', true, $r['code'], $r['m']), $ev);
$_GET = array('page' => 'Emsfb_payments', 'payment' => (string) $pid);
ob_start(); try { Admin::page(); } catch (Exception $e) { echo 'DIED'; } $html = ob_get_clean();
$t('4 the payment\'s page shows the visitor\'s sentence and its code', array(strpos($html, 'data-code="pay_visitor_told"') !== false, strpos($html, htmlspecialchars($r['m'], ENT_QUOTES)) !== false, strpos($html, '(' . $r['code'] . ')') !== false), array(true, true, true));

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
