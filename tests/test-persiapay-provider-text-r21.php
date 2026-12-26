<?php
/**
 * QA r21 P1 (decisions 22, 23): what the older Persia Pay field shows a visitor when ZarinPal refuses, does not answer
 * or answers something unreadable.
 *  a. ZarinPal's own words (its error message) are shown as text in every language: markup inside them never runs;
 *  b. a technical error ("CURL#Failed to connect …") is not shown to the visitor: the friendly sentence only, the
 *     detail goes to the site's PHP error log for the owner ("[EFB][Persia Pay] …");
 *  c. the Persian minimum line uses the page's digits ("۴٬۹۹۹ ریال");
 *  d. a language whose pack has no "The amount must be at least %s." says it with phrases the pack has
 *     ("Pay amount (Min): …"); with no pack at all the English sentence stays whole;
 *  e. an empty or garbled answer writes no PHP warning, ends in the friendly sentence and never counts as started or
 *     paid (no entry is stored, a waiting entry stays waiting);
 *  f. the description sent to ZarinPal stays Persian (owner decision, round 21);
 *  g. the code of a new order: 12 characters, each one drawn on its own.
 * The real add-on code runs with a stand-in for cURL (no network). Needs vendor/persiapay (or EFB_VENDORES_DIR).
 *
 * Run: php tests/test-persiapay-provider-text-r21.php
 */
namespace Emsfb {
	function curl_init( $u = null ) { return 'ch'; }
	function curl_setopt( $c, $o, $v ) { if ( 10015 === $o ) $GLOBALS['zp']['sent'] = $v; return true; }
	function curl_exec( $c ) { if ( ! empty( $GLOBALS['zp']['throw'] ) ) throw new \RuntimeException( 'boom <b>' ); return $GLOBALS['zp']['body']; }
	function curl_error( $c ) { return $GLOBALS['zp']['err']; }
	function curl_close( $c ) {}
	class P21_Public {
		public $id = 0; public $ip = ''; public $value = ''; public $name = ''; public $lanText = array(); public $efbFunction; public $stored = 0; public $code = '';
		public function __construct() { $this->efbFunction = new class { public function text_efb( $k ) { return array( 'sxnlex' => 'x' ); } public function send_email_noti_sid_plugins_efb() {} }; }
		public function get_ip_address() { return '127.0.0.1'; }
		public function insert_message_db( $a, $b ) { $this->stored++; $this->code = $b; return 'TRACK1'; }
	}
}

namespace {
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
$root = dirname( __DIR__ );
$dir  = '';
foreach ( array( $root . '/vendor/persiapay', ( getenv( 'EFB_VENDORES_DIR' ) ? getenv( 'EFB_VENDORES_DIR' ) . '/persiapay' : '' ) ) as $d ) {
	if ( '' !== $d && is_readable( $d . '/zarinpal.php' ) ) { $dir = $d; break; }
}
if ( '' === $dir ) { echo "[SKIP] the Persia Pay add-on is not here (vendor/persiapay or EFB_VENDORES_DIR)\n\nRESULTS: 0 passed, 0 failed\n"; exit( 0 ); }
// The plugin's folder reached by another path than the add-on's own files (a site whose plugin folder is a link, with an
// opcode cache that still remembers the link's older target): the older field's file is there twice, and loading it a
// second time while a payment starts was a fatal error ("Cannot declare class Emsfb\\zarinPalEFB"), HTTP 500.
$plug = sys_get_temp_dir() . '/efb-p21-' . getmypid();
mkdir( $plug . '/vendor/persiapay', 0777, true );
copy( $dir . '/zarinpal.php', $plug . '/vendor/persiapay/zarinpal.php' );
register_shutdown_function( function () use ( $plug ) { @unlink( $plug . '/vendor/persiapay/zarinpal.php' ); @rmdir( $plug . '/vendor/persiapay' ); @rmdir( $plug . '/vendor' ); @rmdir( $plug ); } );
define( 'EMSFB_PLUGIN_DIRECTORY', $plug . '/' );

// The WordPress.org Arabic pack of core, as it is: no "The amount must be at least %s.", but "Pay amount" and "Min".
$AR = array(
	'Payment could not be started. Please try again later.' => 'تعذر بدء الدفع. يرجى المحاولة مرة أخرى لاحقًا.', 'Something went wrong. Please try again.' => 'حدث خطأ ما. يرجى المحاولة مرة أخرى.',
	'Your payment has not been completed. Please pay before sending the form.' => 'لم يكتمل دفعك. يرجى الدفع قبل إرسال النموذج.', 'Error Code' => 'رمز الخطأ', 'Pay amount' => 'قيمة الدفع', 'Min' => 'الأدنى',
);
$GLOBALS['efb_po']  = array( 'ar' => array( 'easy-form-builder' => $AR ), 'ar_full' => array( 'easy-form-builder' => $AR + array( 'The amount must be at least %s.' => 'يجب ألا يقل المبلغ عن %s.' ) ) );
$GLOBALS['efb_loc'] = 'fa_IR';
$GLOBALS['efb_pack'] = '';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function __( $t, $d = 'default' ) { $l = '' !== $GLOBALS['efb_pack'] ? $GLOBALS['efb_pack'] : $GLOBALS['efb_loc']; return isset( $GLOBALS['efb_po'][ $l ][ $d ][ $t ] ) ? $GLOBALS['efb_po'][ $l ][ $d ][ $t ] : $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function add_filter() {} function add_action() {} function apply_filters( $h, $v ) { return $v; } function has_action( $h ) { return false; }
function get_option( $k, $d = false ) { return $d; }
function sanitize_text_field( $s ) { return is_scalar( $s ) ? trim( strip_tags( (string) $s ) ) : ''; }
function sanitize_url( $s ) { return (string) $s; }
function get_bloginfo() { return 'Site'; }
function wp_mail() { return true; }
function get_setting_Emsfb() { return (object) array( 'payToken' => 'merchant-token-123' ); }
function emsfb_is_addon_compatible_efb() { return true; }
class P21Stop extends \Exception { public $payload; public function __construct( $p ) { parent::__construct( 'json' ); $this->payload = $p; } }
function wp_send_json_success( $d, $c = 200 ) { throw new P21Stop( $d ); }
class P21Request { private $p; public function __construct( $p ) { $this->p = $p; } public function get_json_params() { return $this->p; } }
class P21Db { public $prefix = 'wp_'; public $form = ''; public function prepare( $q ) { return $q; } public function get_results( $q ) { return array( (object) array( 'form_structer' => $this->form, 'form_type' => 'payment' ) ); } }
$GLOBALS['wpdb'] = new P21Db();
$GLOBALS['zp']   = array( 'body' => '', 'err' => '', 'throw' => false, 'sent' => '' );
require_once $root . '/includes/json-efb.php';
require_once $root . '/includes/functions.php';
require_once $root . '/includes/class-Emsfb-form-gate.php';
require_once $root . '/includes/payments/class-Emsfb-payment-money.php';
require_once $dir . '/class-Emsfb-persiapay-legacy.php';
require_once $dir . '/zarinpal.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }

// Every warning or notice PHP raises while the add-on runs, and the site's error log.
$GLOBALS['warn'] = array();
set_error_handler( function ( $no, $str, $file, $line ) { $GLOBALS['warn'][] = $str . ' @' . basename( $file ) . ':' . $line; return true; } );
$logfile = tempnam( sys_get_temp_dir(), 'efbp21' );
ini_set( 'log_errors', '1' );
ini_set( 'error_log', $logfile );
$log = function () use ( $logfile ) { $s = (string) file_get_contents( $logfile ); file_put_contents( $logfile, '' ); return $s; };

$gate   = new \Emsfb\zarinPalEFB();
$verify = function ( $body, $err = '', $throw = false ) use ( $gate ) {
	$GLOBALS['zp'] = array( 'body' => $body, 'err' => $err, 'throw' => $throw, 'sent' => '' );
	try { return $gate->validate_payment_zarinPal( '{}' ); } catch ( \Throwable $e ) { return array( 'died' => get_class( $e ) . ': ' . $e->getMessage() ); }
};
$pub   = null;
$route = function ( $price, $body, $err = '', $cur = 'irr', $throw = false ) use ( $gate, &$pub ) {
	$GLOBALS['zp'] = array( 'body' => $body, 'err' => $err, 'throw' => $throw, 'sent' => '' );
	$GLOBALS['wpdb']->form = json_encode( array(
		array( 'type' => 'payment', 'formName' => 'Order', 'getway' => 'persiaPay', 'currency' => $cur, 'paymentmethod' => 'charge' ), array( 'type' => 'step', 'id_' => '1', 'step' => 1 ),
		array( 'id_' => 'meal', 'type' => 'payRadio', 'name' => 'Meal', 'step' => 1, 'amount' => 2 ), array( 'id_' => 'm1', 'parent' => 'meal', 'type' => 'option', 'value' => 'Fish', 'price' => (string) $price, 'step' => 1, 'amount' => 2 ),
		array( 'id_' => 'pay', 'type' => 'persiaPay', 'step' => 1, 'amount' => 3 ) ) );
	$pub = new \Emsfb\P21_Public();
	try { $gate->pay_persia_sub_Emsfb_api( new P21Request( array( 'id' => 5, 'sid' => 's', 'value' => json_encode( array( array( 'id_' => 'meal', 'id_ob' => 'm1', 'type' => 'payRadio', 'name' => 'Meal', 'value' => 'Fish', 'price' => (string) $price ) ) ), 'url' => 'https://example.com/pay', 'name' => 'Order' ) ), $pub ); }
	catch ( P21Stop $s ) { return $s->payload; }
	catch ( \Throwable $e ) { return array( 'died' => get_class( $e ) . ': ' . $e->getMessage() ); }
	return null;
};
$LOCS  = array( 'fa_IR', 'en_US', 'ar', 'de_DE' );
$EVIL  = 'Merchant <img src=x onerror=alert(1)> is "not" active & <script>x()</script>';
$START = 'Payment could not be started. Please try again later.';
/** No tag may be left in a message but the add-on's own line break. */
$tags = function ( $m ) { return (bool) preg_match( '/<(?!\/?br\s*\/?>)/i', (string) $m ); };

// a. ZarinPal's own words are text.
foreach ( $LOCS as $loc ) {
	$GLOBALS['efb_loc'] = $loc; $GLOBALS['warn'] = array(); $log();
	$r = $route( 70000, json_encode( array( 'data' => array(), 'errors' => array( 'code' => -11, 'message' => $EVIL, 'validations' => array() ) ) ) );
	$m = is_array( $r ) ? (string) ( $r['m'] ?? '' ) : '';
	t( "a {$loc}, ZarinPal refuses to start: its words are shown as text, never as markup", is_array( $r ) && false === $r['success'] && ! $tags( $m ) && false !== strpos( $m, '&lt;img src=x onerror=alert(1)&gt;' ) && false !== strpos( $m, '&lt;script&gt;' ), $r );
	t( "a {$loc}, ZarinPal refuses to start: no entry is stored, no warning", 0 === $pub->stored && array() === $GLOBALS['warn'], array( $pub->stored, $GLOBALS['warn'] ) );
	$GLOBALS['warn'] = array();
	$r = $verify( json_encode( array( 'data' => array(), 'errors' => array( 'code' => -50, 'message' => $EVIL ) ) ) );
	$m = (string) ( $r['errors']['message'] ?? '' );
	t( "a {$loc}, ZarinPal refuses to verify: its words are shown as text, never as markup", '' !== $m && 'ok' !== $m && ! $tags( $m ) && false !== strpos( $m, '&lt;img src=x onerror=alert(1)&gt;' ) && array() === $GLOBALS['warn'], array( $r, $GLOBALS['warn'] ) );
}
foreach ( array( 'fa_IR', 'en_US' ) as $loc ) {
	$GLOBALS['efb_loc'] = $loc;
	$r = $verify( '{"data":[],"errors":{"code":-50,"message":"Session is not valid, amounts values is not the same."}}' );
	t( "a {$loc}: a plain message of ZarinPal reads as it wrote it", 'Session is not valid, amounts values is not the same.' === ( $r['errors']['message'] ?? '' ) && -50 === ( $r['errors']['code'] ?? null ), $r );
}

// b. A technical error is for the owner's log, not for the visitor.
foreach ( $LOCS as $loc ) {
	$GLOBALS['efb_loc'] = $loc; $GLOBALS['warn'] = array(); $log();
	$tech = 'Failed to connect to api.zarinpal.com port 443 after 21 ms: Couldn\'t connect to server';
	$r = $route( 70000, false, $tech );
	$m = is_array( $r ) ? (string) ( $r['m'] ?? '' ) : '';
	$l = $log();
	t( "b {$loc}, cURL cannot connect at Pay: the visitor reads no technical text (\"{$m}\")", is_array( $r ) && false === $r['success'] && '' !== trim( $m ) && ! preg_match( '/curl|failed to connect|port 443|zarinpal\.com/i', $m ) && ! $tags( $m ), $r );
	t( "b {$loc}, cURL cannot connect at Pay: the sentence is the friendly one", 'fa_IR' === $loc ? 0 === strpos( $m, 'اختلال در ارتباط با زرین پال.' ) : 0 === strpos( $m, __( $START, 'easy-form-builder' ) ), $m );
	t( "b {$loc}, cURL cannot connect at Pay: the owner's log has the detail", false !== strpos( $l, '[EFB][Persia Pay]' ) && false !== strpos( $l, 'CURL#Failed to connect to api.zarinpal.com' ), $l );
	t( "b {$loc}, cURL cannot connect at Pay: no entry is stored, no warning", 0 === $pub->stored && array() === $GLOBALS['warn'], array( $pub->stored, $GLOBALS['warn'] ) );
	$r = $verify( false, $tech );
	$m = (string) ( $r['errors']['message'] ?? '' );
	$l = $log();
	t( "b {$loc}, cURL cannot connect at verify: friendly, nothing technical (\"{$m}\")", '' !== trim( $m ) && 'ok' !== $m && ! preg_match( '/curl|failed to connect|port 443|zarinpal\.com/i', $m ) && ( 'fa_IR' === $loc ? 0 === strpos( $m, 'پرداخت شما هنوز تأیید نشده است' ) : 0 === strpos( $m, 'Your payment is not confirmed yet.' ) ), $r );
	t( "b {$loc}, cURL cannot connect at verify: the owner's log has the detail, the payment does not count", false !== strpos( $l, 'CURL#Failed to connect' ) && 500 === ( $r['errors']['code'] ?? null ), array( $l, $r ) );
	// a program error (an exception) is technical too
	$r = $route( 70000, '', '', 'irr', true );
	$m = is_array( $r ) ? (string) ( $r['m'] ?? '' ) : '';
	$l = $log();
	t( "b {$loc}, a program error at Pay: friendly for the visitor, the detail in the log (\"{$m}\")", is_array( $r ) && false === ( $r['success'] ?? null ) && '' !== trim( $m ) && false === stripos( $m, 'boom' ) && false !== strpos( $l, 'boom <b>' ) && 0 === $pub->stored, array( $r, $l ) );
	$r = $verify( '', '', true );
	$m = (string) ( $r['errors']['message'] ?? '' );
	$l = $log();
	t( "b {$loc}, a program error at verify: friendly for the visitor, the detail in the log (\"{$m}\")", '' !== trim( $m ) && 'ok' !== $m && false === stripos( $m, 'boom' ) && false !== strpos( $l, 'boom <b>' ), array( $r, $l ) );
}

// c. The Persian minimum line in the page's digits.
$GLOBALS['efb_loc'] = 'fa_IR';
t( 'c fa_IR: "' . \Emsfb\zarinPalEFB::below_min_message( 'irr' ) . '"', 'مجموع مبلغ پرداختی نباید کمتر از ۴٬۹۹۹ ریال باشد.' === \Emsfb\zarinPalEFB::below_min_message( 'irr' ) );
// The field sends the form's numbers to ZarinPal as rials (its note says so; the pay box: "۴٬۰۰۰ ریال = ۴۰۰ تومان"): "۴٬۹۹۹ تومان" was ten times too high.
t( 'c fa_IR, a Toman form: "' . \Emsfb\zarinPalEFB::below_min_message( 'IRT' ) . '"', 'مجموع مبلغ پرداختی نباید کمتر از ۴٬۹۹۹ ریال (۴۹۹٫۹ تومان) باشد.' === \Emsfb\zarinPalEFB::below_min_message( 'IRT' ) );
$r = $route( 1000, '{}' );
t( 'c fa_IR: the route refuses a total under the minimum with that line, nothing is sent or stored', is_array( $r ) && false === $r['success'] && 'مجموع مبلغ پرداختی نباید کمتر از ۴٬۹۹۹ ریال باشد.' === $r['m'] && 0 === $pub->stored && '' === $GLOBALS['zp']['sent'], $r );
$GLOBALS['efb_loc'] = 'fa_AF';
t( 'c fa_AF (Dari): the same digits', false !== strpos( \Emsfb\zarinPalEFB::below_min_message( 'irr' ), '۴٬۹۹۹' ) );

// d. A pack without the sentence says it with phrases it has; with no pack the English sentence stays whole.
$GLOBALS['efb_loc'] = 'ar';
$m = \Emsfb\zarinPalEFB::below_min_message( 'irr' );
t( 'd ar, the pack has no "The amount must be at least": "' . $m . '"', 'قيمة الدفع (الأدنى): ٤٬٩٩٩ ريال إيراني' === trim( preg_replace( '/[\x{200e}\x{200f}\x{2066}-\x{2069}]/u', '', $m ) ) && ! preg_match( '/[A-Za-z]/', $m ), $m );
$GLOBALS['efb_pack'] = 'ar_full';
$m = \Emsfb\zarinPalEFB::below_min_message( 'irr' );
t( 'd ar, a pack that has the sentence: it is used ("' . $m . '")', 0 === strpos( $m, 'يجب ألا يقل المبلغ عن ' ) && false !== strpos( $m, '٤٬٩٩٩' ), $m );
$GLOBALS['efb_pack'] = 'none';
$m = \Emsfb\zarinPalEFB::below_min_message( 'irr' );
t( 'd ar, no pack: the English sentence whole ("' . $m . '")', 1 === preg_match( '/^The amount must be at least .*٤٬٩٩٩.*\.$/u', $m ), $m );
$GLOBALS['efb_pack'] = '';
$GLOBALS['efb_loc']  = 'en_US';
$m = \Emsfb\zarinPalEFB::below_min_message( 'irr' );
t( 'd en_US: unchanged ("' . $m . '")', 1 === preg_match( '/^The amount must be at least .*IRR.*4,999\.$/u', $m ), $m );

// e. An empty or garbled answer: no warning, the friendly sentence, nothing started or paid.
$garbled = array(
	'nothing' => '', 'false' => false, 'null' => 'null', 'a number' => '123', 'a text' => '"busy"', 'an HTML page' => '<html><body><h1>502 Bad Gateway</h1></body></html>', 'cut JSON' => '{"data":{"code":100,"auth',
	'an empty list' => '[]', 'an empty object' => '{}', 'no code' => '{"data":[],"errors":[]}', 'data as text' => '{"data":"x","errors":[]}', 'errors as text' => '{"data":[],"errors":"bad <b>"}',
	'errors as a list' => '{"data":[],"errors":[{"x":1}]}', 'a message that is a list' => '{"data":[],"errors":{"code":{"a":1},"message":["<i>"]}}', 'code 100, no authority or ref' => '{"data":{"code":100},"errors":[]}',
	'code as a list' => '{"data":{"code":[100],"authority":["A"],"ref_id":["1"]},"errors":[]}',
);
foreach ( array( 'fa_IR', 'en_US', 'ar' ) as $loc ) {
	$GLOBALS['efb_loc'] = $loc;
	foreach ( $garbled as $what => $body ) {
		$GLOBALS['warn'] = array(); $log();
		$r = $route( 70000, $body );
		$m = is_array( $r ) ? (string) ( $r['m'] ?? '' ) : '';
		$ok = is_array( $r ) && ! isset( $r['died'] ) && false === ( $r['success'] ?? null ) && '' !== trim( strip_tags( $m ) ) && ! $tags( $m ) && ! isset( $r['url'] ) && 0 === $pub->stored;
		$friendly = 'fa_IR' === $loc ? 0 === strpos( $m, 'اختلال در ارتباط با زرین پال.' ) : 0 === strpos( $m, __( $START, 'easy-form-builder' ) );
		t( "e {$loc}, Pay, ZarinPal answers {$what}: no warning, friendly, nothing started", $ok && $friendly && array() === $GLOBALS['warn'], array( $r, $GLOBALS['warn'] ) );
		$GLOBALS['warn'] = array();
		$r = $verify( $body );
		$m = isset( $r['errors']['message'] ) && is_string( $r['errors']['message'] ) ? $r['errors']['message'] : '';
		t( "e {$loc}, verify, ZarinPal answers {$what}: no warning, friendly, not paid", ! isset( $r['died'] ) && '' !== trim( $m ) && 'ok' !== $m && ! $tags( $m ) && array() === $GLOBALS['warn'], array( $r, $GLOBALS['warn'] ) );
	}
}
// A real answer still starts and verifies a payment.
foreach ( array( 'fa_IR', 'en_US' ) as $loc ) {
	$GLOBALS['efb_loc'] = $loc; $GLOBALS['warn'] = array();
	$r = $route( 70000, json_encode( array( 'data' => array( 'code' => 100, 'authority' => 'A0001' ), 'errors' => array() ) ) );
	t( "e {$loc}: a real answer starts the payment and stores the waiting entry", is_array( $r ) && true === ( $r['success'] ?? null ) && 'https://www.zarinpal.com/pg/StartPay/A0001' === ( $r['url'] ?? '' ) && 'TRACK1' === ( $r['id'] ?? '' ) && 1 === $pub->stored && array() === $GLOBALS['warn'], array( $r, $GLOBALS['warn'] ) );
	$sent = json_decode( (string) $GLOBALS['zp']['sent'], true );
	// f. the description stays Persian in every language
	t( "f {$loc}: the description sent to ZarinPal is the Persian one (\"" . ( $sent['description'] ?? '' ) . '")', is_array( $sent ) && ':پرداختی فرمOrder' === $sent['description'] && 70000 === $sent['amount'], $sent );
	foreach ( array( 100, 101 ) as $code ) {
		$r = $verify( '{"data":{"code":' . $code . ',"ref_id":123,"card_pan":"6037"},"errors":[]}' );
		t( "e {$loc}: a paid answer ({$code}) has no error", ! isset( $r['errors']['message'] ) && 123 === ( $r['data']['ref_id'] ?? null ) && array() === $GLOBALS['warn'], array( $r, $GLOBALS['warn'] ) );
	}
}
$codes = array(); $twice = 0;
for ( $i = 0; $i < 60; $i++ ) {
	$route( 70000, json_encode( array( 'data' => array( 'code' => 100, 'authority' => 'A0001' ), 'errors' => array() ) ) );
	$codes[ $pub->code ] = 1;
	if ( count( array_unique( str_split( $pub->code ) ) ) < 12 ) $twice++;
}
t( 'g the code of an order: 12 capital letters and digits, 60 different ones, a character may come twice', 60 === count( preg_grep( '/^[0-9A-Z]{12}$/', array_map( 'strval', array_keys( $codes ) ) ) ) && $twice > 0, array( array_slice( array_keys( $codes ), 0, 3 ), $twice ) );
@unlink( $logfile );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
}
