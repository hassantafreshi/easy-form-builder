<?php
/**
 * QA r20 U3 (r19 critic, item 7; decision 22): the older Persia Pay field's messages were Persian written into the code
 * (zarinpal.php, persia_pay-efb.js, the builder panel's "زرین پال"), read by visitors and owners in every language.
 *  - Persian page (fa_IR, fa_AF): every message word for word as before (QA r21 P1: but a technical failure reads
 *    "please try again" without cURL's text, ZarinPal's own words are escaped and the minimum is in Persian digits;
 *    tests/test-persiapay-provider-text-r21.php);
 *  - any other page: core's existing phrases ("Payment could not be started. …", "Your payment has not been completed.
 *    …", "The amount must be at least …") with what ZarinPal said in brackets; translated where core's pack has them
 *    (the WordPress.org Arabic pack's words are copied below), English until then. Never a Persian word;
 *  - what counts is unchanged: the answer's code, success and the refusal of a garbled answer, "errors" => "message";
 *  - a new entry's payment method reads "card" there (it was "کارت"); stored entries are never changed.
 * The real add-on code runs with a stand-in for cURL (no network). Needs vendor/persiapay (or EFB_VENDORES_DIR).
 *
 * Run: php tests/test-persiapay-lang-r20.php
 */
namespace Emsfb {
	// zarinpal.php calls these without a namespace: the stand-ins answer, nothing goes out.
	function curl_init( $u = null ) { return 'ch'; }
	function curl_setopt( $c, $o, $v ) { return true; }
	function curl_exec( $c ) { if ( ! empty( $GLOBALS['zp']['throw'] ) ) throw new Exception( 'boom <b>' ); return $GLOBALS['zp']['body']; }
	function curl_error( $c ) { return $GLOBALS['zp']['err']; }
	function curl_close( $c ) {}
	class Exception extends \Exception {}
	class Lang_Public {
		public $id = 0; public $ip = ''; public $value = ''; public $name = ''; public $lanText = array(); public $efbFunction; public $db = 'TRACK1';
		public function __construct() { $this->efbFunction = new class { public function text_efb( $k ) { return array( 'sxnlex' => 'x' ); } public function send_email_noti_sid_plugins_efb() {} }; }
		public function get_ip_address() { return '127.0.0.1'; }
		public function insert_message_db( $a, $b ) { return $this->db; }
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
define( 'EMSFB_PLUGIN_DIRECTORY', $root . '/' );

$GLOBALS['efb_po'] = array( 'fa_IR' => array() );
foreach ( array( 'easy-form-builder' => $root . '/languages/easy-form-builder-fa_IR.po', 'efb-persiapay' => $dir . '/languages/efb-persiapay-fa_IR.po' ) as $dom => $file ) {
	preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', (string) file_get_contents( $file ), $mm, PREG_SET_ORDER );
	foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po']['fa_IR'][ $dom ][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
}
// The WordPress.org Arabic pack of core, as it is (it has no "The amount must be at least %s.").
$AR = array(
	'Payment could not be started. Please try again later.' => 'تعذر بدء الدفع. يرجى المحاولة مرة أخرى لاحقًا.', 'Something went wrong. Please try again.' => 'حدث خطأ ما. يرجى المحاولة مرة أخرى.',
	'Your payment has not been completed. Please pay before sending the form.' => 'لم يكتمل دفعك. يرجى الدفع قبل إرسال النموذج.', 'Error Code' => 'رمز الخطأ', 'Payment Gateway' => 'بوابة الدفع',
	'Please Wait' => 'يُرجى الانتظار', 'Please wait, you will be redirected shortly.' => 'يُرجى الانتظار، سيتم تحويلك قريباً.', 'Success payment' => 'نجح الدفع', 'Transaction Id' => 'رقم المعاملة',
);
$GLOBALS['efb_po']['ar'] = array( 'easy-form-builder' => $AR );
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function __( $t, $d = 'default' ) { $l = $GLOBALS['efb_loc']; return isset( $GLOBALS['efb_po'][ $l ][ $d ][ $t ] ) ? $GLOBALS['efb_po'][ $l ][ $d ][ $t ] : $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function add_filter() {} function add_action() {} function apply_filters( $h, $v ) { return $v; } function has_action( $h ) { return false; }
function get_option( $k, $d = false ) { return $d; }
function sanitize_text_field( $s ) { return is_scalar( $s ) ? trim( strip_tags( (string) $s ) ) : ''; }
function sanitize_url( $s ) { return (string) $s; }
function get_bloginfo() { return 'Site'; }
function wp_mail() { return true; }
function get_setting_Emsfb() { return (object) array( 'payToken' => $GLOBALS['zp']['key'] ); }
function emsfb_is_addon_compatible_efb() { return true; }
class EfbLangStop extends \Exception { public $payload; public function __construct( $p ) { parent::__construct( 'json' ); $this->payload = $p; } }
function wp_send_json_success( $d, $c = 200 ) { throw new EfbLangStop( $d ); }
class EfbLangRequest { private $p; public function __construct( $p ) { $this->p = $p; } public function get_json_params() { return $this->p; } }
class EfbLangDb { public $prefix = 'wp_'; public $form = ''; public function prepare( $q ) { return $q; } public function get_results( $q ) { return array( (object) array( 'form_structer' => $this->form, 'form_type' => 'payment' ) ); } }
$GLOBALS['wpdb'] = new EfbLangDb();
$GLOBALS['zp']   = array( 'body' => '', 'err' => '', 'throw' => false, 'key' => 'merchant-token-123' );
require_once $root . '/includes/json-efb.php';
require_once $root . '/includes/functions.php';
require_once $root . '/includes/class-Emsfb-form-gate.php';
require_once $dir . '/class-Emsfb-persiapay-legacy.php';
require_once $dir . '/zarinpal.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
/** Letters that Persian has and Arabic does not write (پ چ ژ گ ک ی, and the ZWNJ). */
$persian = function ( $s ) { return (bool) preg_match( '/[پچژگکی\x{200c}]/u', (string) $s ); };

$gate = new \Emsfb\zarinPalEFB();
$verify = function ( $body, $err = '', $throw = false ) use ( $gate ) { $GLOBALS['zp'] = array( 'body' => $body, 'err' => $err, 'throw' => $throw ) + $GLOBALS['zp']; return $gate->validate_payment_zarinPal( '{}' ); };
$route = function ( $price, $body, $err = '', $db = 'TRACK1', $key = 'merchant-token-123', $cur = 'irr', $throw = false ) use ( $gate ) {
	$GLOBALS['zp'] = array( 'body' => $body, 'err' => $err, 'throw' => $throw, 'key' => $key );
	$GLOBALS['wpdb']->form = json_encode( array(
		array( 'type' => 'payment', 'formName' => 'Order', 'getway' => 'persiaPay', 'currency' => $cur, 'paymentmethod' => 'charge' ), array( 'type' => 'step', 'id_' => '1', 'step' => 1 ),
		array( 'id_' => 'meal', 'type' => 'payRadio', 'name' => 'Meal', 'step' => 1, 'amount' => 2 ), array( 'id_' => 'm1', 'parent' => 'meal', 'type' => 'option', 'value' => 'Fish', 'price' => (string) $price, 'step' => 1, 'amount' => 2 ),
		array( 'id_' => 'pay', 'type' => 'persiaPay', 'step' => 1, 'amount' => 3 ) ) );
	$pub = new \Emsfb\Lang_Public(); $pub->db = $db;
	try { $gate->pay_persia_sub_Emsfb_api( new EfbLangRequest( array( 'id' => 5, 'sid' => 's', 'value' => json_encode( array( array( 'id_' => 'meal', 'id_ob' => 'm1', 'type' => 'payRadio', 'name' => 'Meal', 'value' => 'Fish', 'price' => (string) $price ) ) ), 'url' => 'https://example.com/pay', 'name' => 'Order' ) ), $pub ); }
	catch ( EfbLangStop $s ) { return $s->payload; }
	return null;
};
$ERR = json_encode( array( 'data' => array(), 'errors' => array( 'code' => -9, 'message' => 'The input params invalid <i>', 'validations' => array() ) ) );
$OK  = json_encode( array( 'data' => array( 'code' => 100, 'authority' => 'A0001' ), 'errors' => array() ) );
/* case => array( run, the text it gives, the Persian before r20 (byte for byte), the phrase elsewhere, its detail ) */
$V = function ( $r ) { return $r['errors']['message']; };
$M = function ( $r ) { return $r['m']; };
// QA r21: a check without a clear answer says that the payment is not confirmed yet (test-pay-unconfirmed-r21.php; core has the sentence).
$UNSURE_FA = 'پرداخت شما هنوز تأیید نشده است. چیزی از دست نرفته و پاسخ‌های شما حفظ شده است. لطفاً دوباره پرداخت نکنید: با دکمهٔ زیر به فرم برگردید و آن را دوباره ارسال کنید.';
$UNSURE = 'Your payment is not confirmed yet. Nothing is lost, please do not pay again. Go back with the button below and send the form again.';
$START = 'Payment could not be started. Please try again later.'; $NOTPAID = 'Your payment has not been completed. Please pay before sending the form.';
$DOWN = 'Payment service is temporarily unavailable. Please try again later or contact the site administrator.';
$cases = array(
	'verify: no answer'                  => array( function () use ( $verify ) { return $verify( false, 'Could not resolve host' ); }, $V, $UNSURE_FA, $UNSURE, '' ),
	'verify: an error code, no message'  => array( function () use ( $verify ) { return $verify( '{"data":[],"errors":{"code":-51}}' ); }, $V, 'زرین پال ، شرح خطا:-51', $NOTPAID, 'Error Code: -51' ),
	'verify: paid, no tracking number'   => array( function () use ( $verify ) { return $verify( '{"data":{"code":100,"ref_id":""},"errors":[]}' ); }, $V, $UNSURE_FA, $UNSURE, '' ),
	'verify: another code'               => array( function () use ( $verify ) { return $verify( '{"data":{"code":-50},"errors":[]}' ); }, $V, ' تراکنش ناموفق بود، شرح خطا: کد -50', $NOTPAID, 'Error Code: -50' ),
	'verify: a program error'            => array( function () use ( $verify ) { return $verify( '', '', true ); }, $V, $UNSURE_FA, $UNSURE, '' ),
	'pay: ZarinPal cannot be reached'    => array( function () use ( $route ) { return $route( 70000, false, 'Could not resolve host' ); }, $M, 'اختلال در ارتباط با زرین پال. این اختلال ممکن است از طرف سرور زرین پال باشد. لطفا دوباره تلاش کنید.', $START, '' ),
	'pay: ZarinPal refuses'              => array( function () use ( $route, $ERR ) { return $route( 70000, $ERR ); }, $M, 'اختلال در ارتباط با زرین پال. این اختلال ممکن است از طرف سرور زرین پال باشد. پیام دریافتی از زرین پال:</br>تراکنش ناموفق بود، شرح خطا: The input params invalid &lt;i&gt;', $START, 'The input params invalid <i>' ),
	'pay: a program error'               => array( function () use ( $route ) { return $route( 70000, '', '', 'TRACK1', 'merchant-token-123', 'irr', true ); }, $M, 'اختلال در ارتباط با زرین پال. این اختلال ممکن است از طرف سرور زرین پال باشد. لطفا دوباره تلاش کنید.', $START, '' ),
	'pay: the entry could not be stored' => array( function () use ( $route, $OK ) { return $route( 70000, $OK, '', null ); }, $M, 'خطا در ارتباط با دیتابیس ، شماره خطا DB-403', $START, 'DB-403' ),
	'pay: no merchant id'                => array( function () use ( $route, $OK ) { return $route( 70000, $OK, '', 'TRACK1', '' ); }, $M, 'persiaPayment->errorکلید 402', $DOWN, '402' ),
);
foreach ( $cases as $name => $c ) {
	list( $run, $say, $fa, $en, $detail ) = $c;
	$GLOBALS['efb_loc'] = 'fa_IR';
	$r = $run();
	// "persiaPayment" and "error" are core phrases too
	$want = 'pay: no merchant id' === $name ? esc_html__( 'persiaPayment', 'easy-form-builder' ) . '->' . esc_html__( 'error', 'easy-form-builder' ) . 'کلید 402' : $fa;
	t( "fa_IR, {$name}: the Persian sentence", is_array( $r ) && $say( $r ) === $want, $r );
	$keep = is_array( $r ) ? array( $r['success'] ?? null, $r['errors']['code'] ?? null ) : null;
	foreach ( array( 'en_US' => array(), 'ar' => $AR, 'de_DE' => array() ) as $loc => $tr ) {
		$GLOBALS['efb_loc'] = $loc;
		$r = $run();
		$m = is_array( $r ) ? (string) $say( $r ) : '';
		$d = str_replace( 'Error Code', isset( $tr['Error Code'] ) ? $tr['Error Code'] : 'Error Code', $detail );
		$ok = 0 === strpos( $m, isset( $tr[ $en ] ) ? $tr[ $en ] : $en ) && ! $persian( $m ) && ( '' === $detail || false !== strpos( $m, esc_html( $d ) ) ) && false === strpos( $m, '<' );
		t( "{$loc}, {$name}: \"" . $m . '"', $ok, $r );
		if ( is_array( $r ) && $keep !== array( $r['success'] ?? null, $r['errors']['code'] ?? null ) ) t( "{$loc}, {$name}: the code and success are as on a Persian page", false, $r );
	}
}
// What ZarinPal says itself is shown as it says it (as before), in every language.
foreach ( array( 'fa_IR', 'en_US' ) as $loc ) { $GLOBALS['efb_loc'] = $loc; $r = $verify( '{"data":[],"errors":{"code":-50,"message":"Session is not valid"}}' ); t( "{$loc}: ZarinPal's own message is kept", 'Session is not valid' === $r['errors']['message'], $r ); }
foreach ( array( 'fa_IR', 'en_US' ) as $loc ) {
	$GLOBALS['efb_loc'] = $loc;
	$r = $verify( '{"data":{"code":100,"ref_id":123,"card_pan":"6037"},"errors":[]}' );
	t( "{$loc}: a paid answer has no error", ! isset( $r['errors']['message'] ), $r );
	$r = $route( 70000, $OK );
	t( "{$loc}: a started payment goes to ZarinPal (" . ( $r['re'] ?? '' ) . ')', true === $r['success'] && 'https://www.zarinpal.com/pg/StartPay/A0001' === $r['url'] && ( 'fa_IR' === $loc ? 'در حال انتقال به درگاه بانک' : 'Please wait, you will be redirected shortly.' ) === $r['re'], $r );
}

// The smallest total.
$GLOBALS['efb_loc'] = 'fa_IR';
t( 'fa_IR: the minimum in Persian, in the page\'s digits (QA r21 P1)', 'مجموع مبلغ پرداختی نباید کمتر از ۴٬۹۹۹ ریال باشد.' === \Emsfb\zarinPalEFB::below_min_message( 'irr' ) && 'مجموع مبلغ پرداختی نباید کمتر از ۴٬۹۹۹ ریال (۴۹۹٫۹ تومان) باشد.' === \Emsfb\zarinPalEFB::below_min_message( 'IRT' ) );
$GLOBALS['efb_loc'] = 'fa_AF';
t( 'fa_AF (Dari): Persian too', 0 === strpos( \Emsfb\zarinPalEFB::below_min_message( 'irr' ), 'مجموع' ) );
$GLOBALS['efb_loc'] = 'en_US';
$r = $route( 1000, $OK );
t( 'en_US: "' . $r['m'] . '", in rials as the pay box says them', 1 === preg_match( '/^The amount must be at least .*IRR.*4,999\.$/u', $r['m'] ) && ! $persian( $r['m'] ) && $r['m'] === $route( 1000, $OK, '', 'TRACK1', 'merchant-token-123', 'irt' )['m'], $r );
$GLOBALS['efb_loc'] = 'ar';
$r = $route( 1000, $OK );
t( 'ar: the amount in the page\'s digits, the rial by its Arabic name ("' . $r['m'] . '")', false !== strpos( $r['m'], '٤٬٩٩٩' ) && false !== strpos( $r['m'], 'ريال إيراني' ) && ! $persian( str_replace( 'ريال إيراني', '', $r['m'] ) ), $r );

// The words of persia_pay-efb.js.
$GLOBALS['efb_loc'] = 'fa_IR';
$fn = method_exists( '\Emsfb\PersiaPay_Legacy_Efb', 'js_texts' );
t( 'fa_IR: the script is told the page is Persian and keeps its own words', $fn && array( 'fa' => 1 ) === \Emsfb\PersiaPay_Legacy_Efb::js_texts() );
$GLOBALS['efb_loc'] = 'ar';
$w = $fn ? \Emsfb\PersiaPay_Legacy_Efb::js_texts() : array();
t( 'ar: core\'s Arabic words are sent, none of them Persian', $w && 0 === $w['fa'] && $w['paid'] === $AR['Success payment'] && $w['notPaid'] === $AR[ $NOTPAID ] && $w['go'] === $AR['Payment Gateway'] . ': ZarinPal' && ! $persian( implode( ' ', $w ) ), $w );
$main = (string) file_get_contents( $dir . '/persiapayefb.php' );
t( 'the add-on hands them to its script (efbPpTextEfb)', false !== strpos( $main, "'window.efbPpTextEfb='" ) );

// No other Persian text is left outside fa: every line with Persian letters is a Persian page's own word or a comment.
foreach ( array( 'zarinpal.php', 'class-Emsfb-persiapay-legacy.php', 'persia_pay-efb.js', 'assets/js/persiapay-builder-efb.js' ) as $f ) {
	$src = (string) file_get_contents( $dir . '/' . $f );
	$src = preg_replace( array( '#/\*.*?\*/#s', '#<!--.*?-->#s', '#(^|\s)//[^\n]*#' ), '', $src );
	$left = array();
	foreach ( explode( "\n", $src ) as $l ) {
		if ( ! preg_match( '/[\x{0600}-\x{06FF}]/u', $l ) ) continue;
		if ( preg_match( '/persian\(\)|self::say\(|persiaPayFaEfb\(\)|\bfa \?|^\s*fa: \{|\$erro\b|\$des\b|return \'مجموع|toLocaleString|number_format/u', $l ) ) continue;
		$left[] = trim( $l );
	}
	t( "{$f}: no Persian text shown on every page", ! $left, $left );
}
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
}
