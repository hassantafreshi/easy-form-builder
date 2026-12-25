<?php
/**
 * Shared stubs for the guards of the PayPal add-on's older checkout (test-addon-paypal-order-ids.php,
 * test-addon-paypal-subscription-state.php). Plain PHP: no WordPress, no network; PayPal is answered from
 * $GLOBALS['pp_routes'] ("METHOD path" → [code, body]) and every call is recorded in $GLOBALS['pp_calls'].
 * Add-on source: EFB_PAYPAL_DIR, vendor/paypal (git-ignored symlink), or EFB_VENDORES_DIR/paypal.
 */
namespace Emsfb {
/** The add-on's own keys: always set here. */
class Paypal_Keys_Efb { public static function own() { return true; } public static function legacy($k) { return 'KEY-PLACEHOLDER'; } public static function fill($s) { return $s; } }
/** The add-on's short waits are counted, not waited; $GLOBALS['pp_wait'] may change PayPal's answers meanwhile. */
function sleep($s) { $GLOBALS['pp_sleeps'] = ($GLOBALS['pp_sleeps'] ?? 0) + 1; if (!empty($GLOBALS['pp_wait'])) call_user_func($GLOBALS['pp_wait']); return 0; }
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
foreach (array(getenv('EFB_PAYPAL_DIR') ?: '', __DIR__ . '/../vendor/paypal', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/paypal' : '')) as $d) {
	if ($d !== '' && is_readable($d . '/class-Emsfb-paypal-payment.php')) { $dir = realpath($d); break; }
}
if (!$dir) { echo "[SKIP] the PayPal add-on source was not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

$root = sys_get_temp_dir() . '/efb-paypal-legacy-' . getmypid();
@mkdir($root . '/vendor', 0777, true);
symlink($dir, $root . '/vendor/paypal');
register_shutdown_function(function () use ($root) { @unlink($root . '/vendor/paypal'); @rmdir($root . '/vendor'); @rmdir($root); });
define('ABSPATH', $root . '/');
define('EMSFB_PLUGIN_DIRECTORY', $root);
define('EMSFB_PLUGIN_URL', 'https://site.example/wp-content/plugins/easy-form-builder/');

class EfbJsonResponse extends \Exception { public $ok; public $data; public function __construct($ok, $data) { parent::__construct('json'); $this->ok = $ok; $this->data = $data; } }
class WP_Error { public $m; public function __construct($c = '', $m = '') { $this->m = $m; } public function get_error_message() { return $this->m; } }
class WP_REST_Request { private $p; public function __construct($p) { $this->p = $p; } public function get_json_params() { return $this->p; } }

function __($s, $d = null) { return $s; }
function esc_html__($s, $d = null) { return $s; }
function sanitize_text_field($s) { return trim((string) $s); }
function wp_date($f) { return gmdate($f); }
function wp_json_encode($v, $o = 0) { return json_encode($v, $o); }
function wp_parse_args($a, $d) { return array_merge($d, $a); }
function add_action() {}
function add_filter() {}
function apply_filters($h, $v) { return $v; }
function current_user_can($c) { return true; }
function check_ajax_referer() { return true; }
function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_send_json_success($d = null, $code = null) { throw new EfbJsonResponse(true, $d); }
function wp_send_json_error($d = null, $code = null) { throw new EfbJsonResponse(false, $d); }
function emsfb_json_normalize_efb($s) { return str_replace('\\"', '"', (string) $s); }
function emsfb_json_decode_efb($s, $a = false) { return json_decode(str_replace('\\"', '"', (string) $s), $a); }
function get_setting_Emsfb($as = 'raw') {
	$s = array('paypalPKey' => 'CLIENT-ID-PLACEHOLDER', 'paypalSKey' => 'SECRET-PLACEHOLDER');
	return $as === 'decoded' ? (object) $s : json_encode($s);
}

$GLOBALS['pp_calls'] = array(); $GLOBALS['pp_routes'] = array(); $GLOBALS['pp_down'] = false;
function efb_pp_answer($method, $url) {
	$path = preg_replace('#^https://api-m(\.sandbox)?\.paypal\.com/#', '', $url);
	$GLOBALS['pp_calls'][] = $method . ' ' . $path;
	if ($GLOBALS['pp_down']) return new WP_Error('http_request_failed', 'timed out');
	if ($path === 'v1/oauth2/token') return array('code' => 200, 'body' => json_encode(array('access_token' => 'TOKEN-PLACEHOLDER')));
	return $GLOBALS['pp_routes'][$method . ' ' . $path] ?? array('code' => 404, 'body' => json_encode(array('name' => 'RESOURCE_NOT_FOUND')));
}
function wp_remote_get($url, $args = array()) { return efb_pp_answer('GET', $url); }
function wp_remote_post($url, $args = array()) { return efb_pp_answer('POST', $url); }
function wp_remote_request($url, $args = array()) { return efb_pp_answer($args['method'] ?? 'GET', $url); }
function wp_remote_retrieve_response_code($r) { return is_array($r) ? (int) $r['code'] : 0; }
function wp_remote_retrieve_body($r) { return is_array($r) ? (string) $r['body'] : ''; }

/** The two tables these flows use: emsfb_pay_ ($pay) and emsfb_msg_ ($msg). */
class EfbFakeWpdb {
	public $prefix = 'wp_';
	public $pay = array();
	public $msg = array();
	public function esc_like($s) { return addcslashes($s, '_%\\'); }
	public function prepare($sql, ...$args) {
		if (count($args) === 1 && is_array($args[0])) $args = $args[0];
		foreach ($args as $a) $sql = preg_replace_callback('/%[ds]/', function () use ($a) { return is_int($a) ? (string) $a : "'" . $a . "'"; }, $sql, 1);
		return $sql;
	}
	public function get_row($sql) {
		if (strpos($sql, 'emsfb_pay_') === false) return $this->find_msg($sql);
		foreach (array_reverse($this->pay) as $r) {
			foreach (array('id', 'track', 'transaction_id', 'subscription_id') as $k) {
				if (preg_match('/\b' . $k . "\s*=\s*'?([^'\s]*)'?/", $sql, $m) && (string) $r[$k] !== $m[1]) continue 2;
			}
			if (preg_match("/payment_type\s*=\s*'([^']*)'/", $sql, $m) && $r['payment_type'] !== $m[1]) continue;
			return (object) $r;
		}
		return null;
	}
	private function find_msg($sql) {
		foreach (array_reverse($this->msg) as $r) {
			if (strpos($sql, 'read_') !== false && (int) $r['read_'] !== 2) continue;
			if (preg_match("/track\s*=\s*'([^']*)'/", $sql, $m) && $r['track'] !== $m[1]) continue;
			if (preg_match("/LIKE\s*'%([^']*)%'/", $sql, $m) && strpos($r['content'], stripslashes($m[1])) === false) continue;
			return (object) $r;
		}
		return null;
	}
	public function get_var($sql) {
		if (strpos($sql, 'SHOW TABLES') === 0) return 'wp_emsfb_pay_';
		$r = $this->find_msg($sql);
		return $r ? $r->content : null;
	}
	public function update($table, $data, $where) {
		$n = 0;
		$rows = strpos($table, 'emsfb_pay_') !== false ? 'pay' : 'msg';
		foreach ($this->$rows as $i => $r) {
			foreach ($where as $k => $v) if ((string) ($r[$k] ?? '') !== (string) $v) continue 2;
			$this->{$rows}[$i] = array_merge($r, $data); $n++;
		}
		return $n;
	}
	public function row($id) { foreach ($this->pay as $r) if ((int) $r['id'] === (int) $id) return $r; return null; }
}
$GLOBALS['wpdb'] = new EfbFakeWpdb();

function pp_row($over) {
	return array_merge(array(
		'id' => 1, 'form_id' => 7, 'track' => 'EFBTEST1', 'gateway' => 'paypal', 'payment_type' => 'one-time',
		'transaction_id' => '', 'subscription_id' => '', 'plan_id' => '', 'product_id' => '', 'capture_id' => '',
		'amount' => '25.000', 'currency' => 'USD', 'status' => 'pending', 'meta' => '', 'payer_email' => '', 'payer_name' => '',
	), $over);
}
function pp_msg($track, $pay) {
	return array('msg_id' => 5, 'read_' => 2, 'track' => $track, 'content' => str_replace('"', '\\"', json_encode(array(array('type' => 'payment', 'paymentGateway' => 'paypal') + $pay))));
}
function pp_msg_pay() { $r = emsfb_json_decode_efb($GLOBALS['wpdb']->msg[0]['content'], true); return $r[0]; }
function pp_order($id, $status, $capture = null, $value = '25.00', $cur = 'USD') {
	$o = array('id' => $id, 'status' => $status, 'purchase_units' => array(array('payments' => array())));
	if ($capture !== null) $o['purchase_units'][0]['payments']['captures'] = array(array('id' => $capture, 'status' => 'COMPLETED', 'amount' => array('value' => $value, 'currency_code' => $cur)));
	return array('code' => 200, 'body' => json_encode($o));
}
/** Runs one handler method; returns the answer's data. */
function pp_call($method, $body) {
	$GLOBALS['pp_calls'] = array();
	$h = new \Emsfb\PaypalHandler((object) array('paypalPKey' => 'CLIENT-ID-PLACEHOLDER', 'paypalSKey' => 'SECRET-PLACEHOLDER'));
	try { $h->$method(new WP_REST_Request($body)); } catch (EfbJsonResponse $r) { return $r->data; }
	return null;
}
/** Runs one action of the older PayPal payments screen on row $id. */
function pp_admin($method, $id) {
	$rc = new \ReflectionClass('Emsfb\PaypalPayment');
	$o = $rc->newInstanceWithoutConstructor();
	foreach (array('db' => $GLOBALS['wpdb'], 'table_name' => 'wp_emsfb_pay_') as $k => $v) { $p = $rc->getProperty($k); $p->setAccessible(true); $p->setValue($o, $v); }
	$_POST = array('id' => $id, 'nonce' => 'x');
	$GLOBALS['pp_calls'] = array();
	try { $o->$method(); } catch (EfbJsonResponse $r) { return $r; }
	return null;
}
/** The PayPal calls of the last action, without the OAuth one. */
function pp_api() { return array_values(array_filter($GLOBALS['pp_calls'], function ($c) { return strpos($c, 'oauth2') === false; })); }

class_alias('WP_Error', 'Emsfb\WP_Error');
class_alias('WP_REST_Request', 'Emsfb\WP_REST_Request');
require_once $dir . '/class-Emsfb-paypal.php';
require_once $dir . '/class-Emsfb-paypal-payment.php';
require_once $dir . '/class-Emsfb-paypal-handler.php';
require_once $dir . '/class-Emsfb-paypal-legacy.php';
class EfbPpPub {}
function pp_state($pay, $ctx = null) {
	\Emsfb\Paypal_Legacy_Efb::instance(new EfbPpPub());
	$GLOBALS['pp_calls'] = array();
	return \Emsfb\Paypal_Legacy_Efb::payment_state(null, array(array('type' => 'payment', 'paymentGateway' => 'paypal') + $pay), 'paypal', $ctx);
}

}
