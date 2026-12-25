<?php
/**
 * Shared stubs for the guards of the Stripe add-on's older card/add (test-addon-stripe-subscription-state.php). Plain
 * PHP: no WordPress, no network; Stripe's SDK is answered by EfbSlStripe ($mode) and every call is kept in $calls.
 * Add-on source: EFB_STRIPE_DIR, vendor/stripe (git-ignored symlink), or EFB_VENDORES_DIR/stripe.
 */
namespace Emsfb {
class Stripe_Keys_Efb { public static function own() { return true; } public static function legacy($k) { return 'sk_test_placeholder'; } public static function core_version() { return 2.1; } }
class Request_Health { public static function record() {} }
class Privacy { public static function store_ip($ip, $id = 0) { return $ip; } }
class StripePayment { public static $rows = array(); public static function insert_payment($d) { self::$rows[] = $d; return count(self::$rows); } }
}

namespace {

$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n"; $failed++;
}
function t_end() { global $passed, $failed; echo "RESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }

$dir = null;
foreach (array(getenv('EFB_STRIPE_DIR') ?: '', __DIR__ . '/../vendor/stripe', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/stripe' : '')) as $d) {
	if ($d !== '' && is_readable($d . '/class-Emsfb-stripe-legacy.php') && is_readable($d . '/stripe-php/init.php')) { $dir = realpath($d); break; }
}
if (!$dir) { echo "[SKIP] the Stripe add-on source was not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$root = sys_get_temp_dir() . '/efb-stripe-legacy-' . getmypid();
@mkdir($root . '/vendor', 0777, true);
symlink($dir, $root . '/vendor/stripe');
register_shutdown_function(function () use ($root) { @unlink($root . '/vendor/stripe'); @rmdir($root . '/vendor'); @rmdir($root); });
define('ABSPATH', $root . '/');
define('EMSFB_PLUGIN_DIRECTORY', $root . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);

class EfbJsonResponse extends \Exception { public $data; public $code_http; public function __construct($data, $code) { parent::__construct('json'); $this->data = $data; $this->code_http = $code; } }
class WP_REST_Request { private $p; public function __construct($p) { $this->p = $p; } public function get_json_params() { return $this->p; } }
class_alias('WP_REST_Request', 'Emsfb\WP_REST_Request');
function __($s, $d = null) { return $GLOBALS['sl_texts'][$s] ?? $s; }
function esc_html__($s, $d = null) { return $s; }
function esc_html($s) { return $s; }
function sanitize_text_field($s) { return trim((string) $s); }
function wp_unslash($s) { return $s; }
function get_bloginfo() { return 'Site'; }
function get_option($k, $d = false) { return $k === 'admin_email' ? 'owner@site.example' : $d; }
function wp_date($f) { return gmdate($f); }
function add_action() {}
function add_filter() {}
function apply_filters($h, $v) { return isset($GLOBALS['sl_filters'][$h]) ? call_user_func_array($GLOBALS['sl_filters'][$h], array_slice(func_get_args(), 1)) : $v; }
function wp_mail($to, $s, $m) { $GLOBALS['sl_mails'][] = $s; return true; }
function wp_next_scheduled() { return true; }
function wp_schedule_single_event() { return true; }
function wp_get_current_user() { return new class { public $user_nicename = ''; public function exists() { return false; } }; }
function wp_send_json_success($d = null, $code = 200) { throw new EfbJsonResponse($d, $code); }
function wp_send_json_error($d = null, $code = 200) { throw new EfbJsonResponse($d, $code); }
function emsfb_is_addon_compatible_efb() { return true; }
function efb_gate_prepare() {}
function get_efbFunction() { return new stdClass(); }
function emsfb_json_normalize_efb($s) { return str_replace('\\"', '"', (string) $s); }
function emsfb_json_decode_efb($s, $a = false) { return json_decode(str_replace('\\"', '"', (string) $s), $a); }
function get_setting_Emsfb() { return (object) array('trackCodeStyle' => 'date_en_mix'); }

class EfbSlDb {
	public $prefix = 'wp_'; public $last_error = ''; public $form = array(); public $row = null;
	public function prepare($sql, ...$a) { return vsprintf(str_replace('%s', "'%s'", $sql), $a); }
	public function esc_like($s) { return $s; }
	public function get_results($sql) { return array((object) array('form_structer' => str_replace('"', '\\"', json_encode($this->form)), 'form_type' => 'payment')); }
	public function get_row($sql) { return $this->row ? (object) $this->row : null; }
	public function get_var($sql) { return strpos($sql, 'SHOW TABLES') === 0 ? 'wp_emsfb_pay_' : null; }
}
$GLOBALS['wpdb'] = new EfbSlDb();
#[\AllowDynamicProperties]
class EfbSlPub {
	public $id = 0; public $setting; public $db; public $efbFunction; public $value = ''; public $name = ''; public $ip = '203.0.113.7'; public $stubs = array();
	public function __construct() { $this->setting = get_setting_Emsfb(); $this->db = $GLOBALS['wpdb']; $this->efbFunction = get_efbFunction(); }
	public function get_ip_address() { return '203.0.113.7'; }
	public function insert_message_db($read, $uniq, $style = '') { $this->stubs[] = emsfb_json_decode_efb($this->value, true); return 'TRACK' . count($this->stubs); }
}

require_once $dir . '/stripe-php/init.php';
class EfbSlStripe implements \Stripe\HttpClient\ClientInterface {
	public $mode = 'active'; public $calls = array(); public $params = array();
	public function request($method, $url, $headers, $p, $hasFile, $apiMode = 'v1') {
		$path = (string) parse_url($url, PHP_URL_PATH); $m = strtoupper($method); $this->calls[] = $m . ' ' . $path; $this->params[$m . ' ' . $path] = $p;
		if ($this->mode === 'lost' && ($path === '/v1/subscriptions' || $path === '/v1/payment_intents')) throw new \Stripe\Exception\ApiConnectionException('lost');
		if ($this->mode === 'http_500' && $path === '/v1/subscriptions') return array(json_encode(array('error' => array('type' => 'api_error', 'message' => 'x'))), 500, array());
		if ($this->mode === 'card_error_3ds' && $path === '/v1/subscriptions') return array(json_encode(array('error' => array('type' => 'card_error', 'code' => 'authentication_required', 'message' => 'x'))), 402, array());
		if ($path === '/v1/products') $o = array('id' => 'prod_1', 'object' => 'product');
		elseif ($path === '/v1/prices') $o = array('id' => 'price_1', 'object' => 'price', 'unit_amount' => (int) $p['unit_amount'], 'currency' => $p['currency']);
		elseif ($path === '/v1/customers') $o = array('id' => 'cus_1', 'object' => 'customer');
		elseif ($path === '/v1/payment_intents') $o = array('id' => 'pi_1', 'object' => 'payment_intent', 'amount' => (int) $p['amount'], 'currency' => $p['currency'], 'client_secret' => 'pi_1_secret', 'created' => 1);
		elseif ($path === '/v1/subscriptions') {
			if ($this->mode === 'card_error' && ($p['payment_behavior'] ?? '') === 'error_if_incomplete') return array(json_encode(array('error' => array('type' => 'card_error', 'code' => 'card_declined', 'message' => 'declined'))), 402, array());
			$o = array('id' => 'sub_1', 'object' => 'subscription', 'status' => $this->mode === 'card_error' ? 'incomplete' : $this->mode, 'created' => 1, 'currency' => 'usd', 'current_period_end' => 2, 'plan' => array('amount' => 2500, 'interval' => 'month'));
		} else $o = array('id' => 'sub_1', 'object' => 'subscription', 'status' => 'canceled');
		return array(json_encode($o), 200, array());
	}
}
$GLOBALS['sl_http'] = new EfbSlStripe();
\Stripe\ApiRequestor::setHttpClient($GLOBALS['sl_http']);
require_once $dir . '/legacy-price-efb.php';
require_once $dir . '/class-Emsfb-stripe-legacy.php';

/** One card/add of $rows on $form: [answer, pub, http]. */
function sl_add(array $form, array $rows, $mode = 'active', $more = array()) {
	$GLOBALS['wpdb']->form = $form; $GLOBALS['sl_mails'] = array(); \Emsfb\StripePayment::$rows = array();
	$h = $GLOBALS['sl_http']; $h->mode = $mode; $h->calls = array(); $h->params = array();
	$pub = new EfbSlPub();
	try { \Emsfb\Stripe_Legacy_Efb::instance($pub)->pay_stripe_sub_Emsfb_api(new WP_REST_Request(array('id' => 7, 'name' => 'Form', 'token' => 'tok_visa', 'value' => json_encode($rows)) + $more)); $a = null; } catch (EfbJsonResponse $r) { $a = $r->data; }
	return array($a, $pub, $h);
}
function sl_form($method = 'month') {
	return array(
		array('type' => 'payment', 'formName' => 'Form', 'paymentmethod' => $method, 'currency' => 'usd'),
		array('type' => 'payRadio', 'id_' => 'rad1', 'name' => 'Ticket'),
		array('type' => 'option', 'id_' => 'opt1', 'parent' => 'rad1', 'value' => 'Adult', 'price' => '25'),
		array('type' => 'prcfld', 'id_' => 'don1', 'name' => 'Donation', 'milen' => '5', 'mlen' => '500'),
	);
}
function sl_ticket() { return array('id_' => 'rad1', 'id_ob' => 'opt1', 'name' => 'Ticket', 'type' => 'payRadio', 'value' => 'Adult', 'price' => '25', 'form_id' => 7); }

}
