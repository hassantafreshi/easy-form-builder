<?php
/**
 * Older Stripe, PayPal and Persia Pay field: payment attempts are counted per visitor and per form, on the counters core's
 * own payment fields use.
 *
 *  1. an attempt over the visitor's limit is answered at once with a readable sentence and a code, before the form is read;
 *     one over the form's limit is answered the same way before a provider is asked;
 *  2. the form's limit counts only an attempt that is about to reach the provider: one that is refused before (no such
 *     form, nothing to pay) or by the visitor's own limit does not use it up; both limits have a filter;
 *  3. on a core without these counters the add-on works as before;
 *  4. PayPal: asking about a subscription, and taking an approved order, are counted per visitor, and so is Stripe's
 *     check after a charge; over it the page may ask again (429), nothing changes; an older core counts none.
 *
 * Run: php tests/test-addon-legacy-payment-attempts.php
 */
namespace {
$gw = $argv[1] ?? '';
if ($gw === '') {
	$p = 0; $f = 0; $code = 0;
	foreach (array('stripe', 'paypal', 'persiapay') as $g) foreach (array('', 'old') as $core) {
		$out = array(); exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " {$g} {$core} 2>&1", $out, $c);
		echo implode("\n", preg_grep('/^RESULTS/', $out, PREG_GREP_INVERT)) . "\n"; $code = $code ?: $c;
		if (preg_match('/^RESULTS: (\d+) passed, (\d+) failed/m', implode("\n", $out), $m)) { $p += $m[1]; $f += $m[2]; } else { $f++; $code = 1; }
	}
	echo "RESULTS: {$p} passed, {$f} failed\n";
	exit($f ? 1 : $code);
}
$old = ($argv[2] ?? '') === 'old';
}

namespace Emsfb\Payments {
if (!$old) {
	/** Core's counters, kept in memory. */
	class Service {
		public static $calls = array(); public static $ip = true; public static $form = true;
		public static function rate_ok($bucket, $limit) { self::$calls[] = "ip {$bucket} {$limit}"; return self::$ip; }
		public static function form_rate_ok($form_id, $limit) { self::$calls[] = "form {$form_id} {$limit}"; return self::$form; }
	}
}
}

namespace {
if ($gw !== 'persiapay') require __DIR__ . "/{$gw}-legacy-lib.php";
else {
	$passed = 0; $failed = 0;
	function t($name, $actual, $expected) { global $passed, $failed; if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; } echo "[FAIL] {$name}: expected " . json_encode($expected) . ', got ' . json_encode($actual) . "\n"; $failed++; }
	function t_end() { global $passed, $failed; echo "RESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0); }
	$dir = null;
	foreach (array(getenv('EFB_PERSIAPAY_DIR') ?: '', __DIR__ . '/../vendor/persiapay', (getenv('EFB_VENDORES_DIR') ? getenv('EFB_VENDORES_DIR') . '/persiapay' : '')) as $d) if ($d !== '' && is_readable($d . '/zarinpal.php')) { $dir = realpath($d); break; }
	if (!$dir) { echo "[SKIP] the Persia Pay add-on source was not found\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
	define('ABSPATH', __DIR__ . '/');
	class EfbJsonResponse extends \Exception { public $data; public function __construct($d) { parent::__construct('json'); $this->data = $d; } }
	class WP_REST_Request { private $p; public function __construct($p) { $this->p = $p; } public function get_json_params() { return $this->p; } }
	function esc_html__($s, $d = null) { return $s; }
	function sanitize_text_field($s) { return trim((string) $s); }
	function sanitize_url($s) { return (string) $s; }
	function add_filter() {} function add_action() {} function apply_filters($h, $v) { return $v; }
	function get_option($k, $d = false) { return $d; }
	function get_setting_Emsfb() { return (object) array('payToken' => 'merchant-token-123'); }
	function wp_send_json_success($d, $c = 200) { throw new EfbJsonResponse($d); }
	function emsfb_json_normalize_efb($s) { return (string) $s; }
	require $dir . '/zarinpal.php';
}
if (!function_exists('wp_get_current_user')) { function wp_get_current_user() { return new class { public $user_nicename = ''; public function exists() { return false; } }; } }
if (!function_exists('get_bloginfo')) { function get_bloginfo() { return 'Site'; } }
if (!function_exists('absint')) { function absint($v) { return abs((int) $v); } }
/** Reads of the stored form are counted; without $form there is no such form. */
class EfbLaDb { public $form = array(); public $prefix = 'wp_'; public $last_error = ''; public $reads = 0; public function prepare($q) { return $q; } public function esc_like($s) { return $s; } public function get_results($q) { $this->reads++; return $this->form ? array((object) array('form_structer' => json_encode($this->form), 'form_type' => 'payment')) : array(); } public function get_var($q) { return null; } public function get_row($q) { return null; } }
class EfbLaPub { public $id = 0; public $ip = ''; public $value = ''; public $name = ''; public $lanText = array(); public $setting; public $db; public $efbFunction; public function __construct() { $this->db = $GLOBALS['wpdb']; $this->setting = get_setting_Emsfb(); $this->efbFunction = new class { public function text_efb() { return array('sxnlex' => 'x'); } }; } public function get_ip_address() { return '203.0.113.7'; } public function insert_message_db() { return 'TRACK1'; } }
if ($gw === 'paypal') { class_alias('EfbLaPub', 'Emsfb\_Public'); $pp_db = $GLOBALS['wpdb']; }

if ($gw === 'persiapay') eval('namespace Emsfb; class EfbLaZarin extends zarinPalEFB { public function create_bill_zarinPal($j, $c) { $GLOBALS["pp_calls"][] = "bill"; return array("success" => false, "re" => ""); } }');
$paid = array(array('type' => 'payment', 'formName' => 'Form', 'paymentmethod' => 'charge', 'currency' => $gw === 'persiapay' ? 'IRR' : 'USD'), array('type' => 'payRadio', 'id_' => 'rad1', 'name' => 'Ticket'), array('type' => 'option', 'id_' => 'opt1', 'parent' => 'rad1', 'value' => 'Adult', 'price' => '70000'));
$ticket = array(array('id_' => 'rad1', 'id_ob' => 'opt1', 'name' => 'Ticket', 'type' => 'payRadio', 'value' => 'Adult', 'price' => '70000', 'form_id' => 7));
$asked = false; // the last attempt reached the provider
/** One payment attempt: [the form was read, code, sentence length > 20, limits asked]. */
$try = function ($ip = true, $form = true, $stored = array(), $rows = array()) use ($gw, $old, &$asked) {
	$db = $GLOBALS['wpdb'] = new EfbLaDb(); $GLOBALS['pp_calls'] = array(); $db->form = $stored;
	if ($gw === 'stripe') $GLOBALS['sl_http']->calls = array();
	if (!$old) { \Emsfb\Payments\Service::$calls = array(); \Emsfb\Payments\Service::$ip = $ip; \Emsfb\Payments\Service::$form = $form; }
	$req = new WP_REST_Request(array('id' => 7, 'sid' => 's', 'name' => 'Form', 'token' => 'tok_visa', 'url' => 'https://site.example/', 'paymentType' => 'one-time', 'value' => json_encode($rows)));
	$pub = new EfbLaPub(); $a = array();
	try {
		if ($gw === 'stripe') \Emsfb\Stripe_Legacy_Efb::instance($pub)->pay_stripe_sub_Emsfb_api($req);
		elseif ($gw === 'paypal') (new \Emsfb\PaypalHandler((object) array('paypalPKey' => 'CLIENT-ID-PLACEHOLDER', 'paypalSKey' => 'SECRET-PLACEHOLDER')))->handle_create_payment($req, $pub);
		else (new \Emsfb\EfbLaZarin())->pay_persia_sub_Emsfb_api($req, $pub);
	} catch (EfbJsonResponse $r) { $a = (array) $r->data; }
	$asked = count($gw === 'stripe' ? $GLOBALS['sl_http']->calls : $GLOBALS['pp_calls']) > 0;
	return array($db->reads > 0, $a['success'] ?? null, $a['code'] ?? '', strpos($a['m'] ?? '', 'wait a minute') !== false, $old ? array() : \Emsfb\Payments\Service::$calls);
};
if ($old) {
	t("{$gw}: a core without the counters: the attempt goes on", $try(), array(true, false, '', false, array()));
	t_end();
}
t("{$gw}: an attempt at a form that is not there does not use the form's limit", $try(), array(true, false, '', false, array('ip pc 10')));
t("{$gw}: one with nothing to pay does not use it either", array($try(true, true, $paid, array()), $asked), array(array(true, false, '', false, array('ip pc 10')), false));
$r = $try(true, true, $paid, $ticket);
t("{$gw}: a payment within both limits reaches the provider and counts on both", array($r[4], $asked), array(array('ip pc 10', 'form 7 60'), true));
t("{$gw}: over the visitor's limit: answered at once, the form's counter is not used", $try(false), array(false, false, 'efb_rate_limited', true, array('ip pc 10')));
t("{$gw}: over the form's limit: a payment is answered before the provider is asked", array($try(true, false, $paid, $ticket), $asked), array(array(true, false, 'efb_rate_limited', true, array('ip pc 10', 'form 7 60')), false));
if ($gw === 'stripe') {
	$confirm = function ($ip) { \Emsfb\Payments\Service::$calls = array(); \Emsfb\Payments\Service::$ip = $ip; $GLOBALS['wpdb'] = new EfbLaDb(); $GLOBALS['sl_http']->calls = array(); try { \Emsfb\Stripe_Legacy_Efb::instance(new EfbLaPub())->pay_stripe_confirm_Emsfb_api(new WP_REST_Request(array('paymentIntentId' => 'pi_1', 'trackid' => 'T1'))); } catch (EfbJsonResponse $r) { return array($r->code_http, $r->data['code'] ?? '', $GLOBALS['sl_http']->calls, \Emsfb\Payments\Service::$calls); } };
	t('the check after a charge over the limit: 429, Stripe is not asked', $confirm(false), array(429, 'efb_rate_limited', array(), array('ip sc 30')));
	t('… within it the record is read', $confirm(true)[0], 409);
	$GLOBALS['sl_filters'] = array('efb_payment_create_per_minute' => function () { return 3; }, 'efb_payment_form_per_minute' => function ($v, $id) { return $v + $id; });
	t('both limits have a filter', $try(true, true, $paid, $ticket)[4], array('ip pc 3', 'form 7 67'));
}
if ($gw === 'paypal') {
	$db = $GLOBALS['wpdb'] = $pp_db;
	$db->pay = array(pp_row(array('payment_type' => 'subscription', 'plan_id' => 'P-PLANONE0001')));
	$db->msg = array(pp_msg('EFBTEST1', array('paymentmethod' => 'subscription', 'paymentIntent' => 'P-PLANONE0001', 'plan_id' => 'P-PLANONE0001', 'status' => 'pending', 'name' => 'Payment')));
	$GLOBALS['pp_routes'] = array('GET v1/billing/subscriptions/I-SUBONE0001' => array('code' => 200, 'body' => json_encode(array('id' => 'I-SUBONE0001', 'status' => 'ACTIVE', 'plan_id' => 'P-PLANONE0001'))));
	$body = array('subscriptionID' => 'I-SUBONE0001', 'trackid' => 'EFBTEST1');
	\Emsfb\Payments\Service::$ip = false;
	$r = pp_call('handle_subscription_activate', $body);
	t('a subscription over the limit: PayPal is not asked, nothing changes', array($r['success'] ?? null, $r['code'] ?? '', pp_api(), $db->row(1)['status']), array(false, 'efb_rate_limited', array(), 'pending'));
	\Emsfb\Payments\Service::$ip = true;
	$r = pp_call('handle_subscription_activate', $body);
	t('… and asked again it is active', array($r['success'] ?? null, $db->row(1)['status']), array(true, 'active'));
	$db->pay = array(pp_row(array('transaction_id' => 'ORDERONE00001')));
	$GLOBALS['pp_routes'] = array('POST v2/checkout/orders/ORDERONE00001/capture' => pp_order('ORDERONE00001', 'COMPLETED', 'CAPTUREONE001'));
	\Emsfb\Payments\Service::$ip = false; \Emsfb\Payments\Service::$calls = array();
	$r = pp_call('handle_capture', array('orderID' => 'ORDERONE00001'));
	t('an approved order over the limit: PayPal is not asked, nothing changes', array($r['success'] ?? null, $r['code'] ?? '', $GLOBALS['pp_calls'], $db->row(1)['status'], \Emsfb\Payments\Service::$calls), array(false, 'efb_rate_limited', array(), 'pending', array('ip pq 30')));
	\Emsfb\Payments\Service::$ip = true;
	$r = pp_call('handle_capture', array('orderID' => 'ORDERONE00001'));
	t('… and asked again it is taken', array($r['success'] ?? null, $db->row(1)['status']), array(true, 'completed'));
}
t_end();
}
