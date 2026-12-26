<?php
/**
 * QA r19 U2 (r18 critic, item 4; decision 22): the older Persia Pay field's pay box
 *  - said "پرداخت توسط زرین پال" (Persian written into the code) in every language: an English or Arabic visitor read
 *    Persian. It is now said with existing phrases in the page's language: core's "Payment Gateway" and the add-on's
 *    "ZarinPal" ("درگاه پرداخت: زرین‌پال" in Persian, "Payment Gateway: ZarinPal" in English), in the visitor's box
 *    and in the builder's preview (persia_pay-efb.js, which gets the same words from the server);
 *  - showed the Toman amount as "۴۵۰٬۰۰۰ Toman" on a Persian page ("%s Toman" is newer than the pack): it reads
 *    "مبلغ (تومان): ۴۵۰٬۰۰۰" (core's "Amount in Toman"), with no brackets inside brackets.
 * en: as before but for the gateway line; ar (no translation yet): English. The real fa_IR translations are used.
 * Needs the Persia Pay add-on (vendor/persiapay or EFB_VENDORES_DIR/persiapay); skipped without it.
 *
 * Run: php tests/test-persiapay-box-r19.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
$dir = '';
foreach ( array( dirname( __DIR__ ) . '/vendor/persiapay', ( getenv( 'EFB_VENDORES_DIR' ) ? getenv( 'EFB_VENDORES_DIR' ) . '/persiapay' : '' ) ) as $d ) {
	if ( '' !== $d && is_readable( $d . '/class-Emsfb-persiapay-legacy.php' ) && is_readable( $d . '/languages/efb-persiapay-fa_IR.po' ) ) { $dir = $d; break; }
}
if ( '' === $dir ) { echo "[SKIP] the Persia Pay add-on is not here (vendor/persiapay or EFB_VENDORES_DIR)\n\nRESULTS: 0 passed, 0 failed\n"; exit( 0 ); }

$GLOBALS['efb_po'] = array();
foreach ( array( 'easy-form-builder' => dirname( __DIR__ ) . '/languages/easy-form-builder-fa_IR.po', 'efb-persiapay' => $dir . '/languages/efb-persiapay-fa_IR.po' ) as $dom => $file ) {
	preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', file_get_contents( $file ), $mm, PREG_SET_ORDER );
	foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po'][ $dom ][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
}
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function __( $t, $d = 'default' ) { return 'fa_IR' === $GLOBALS['efb_loc'] && isset( $GLOBALS['efb_po'][ $d ][ $t ] ) ? $GLOBALS['efb_po'][ $d ][ $t ] : $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function has_action( $h ) { return false; }
function number_format_i18n( $n ) { return (string) $n; }
require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-form-gate.php';
require_once $dir . '/class-Emsfb-persiapay-legacy.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$ctx = array( 'rndm' => 'pp1', 'form_id' => '9', 'texts' => array( 'payAmount' => 'Amount', 'onetime' => 'One time', 'payment' => 'Pay' ), 'currency' => 'IRT' );
$box = function ( $loc, $cur = 'IRT' ) use ( $ctx ) {
	$GLOBALS['efb_loc'] = $loc;
	$ctx['currency'] = $cur;
	$h = \Emsfb\PersiaPay_Legacy_Efb::render( null, 'persiaPay', array(), $ctx );
	$by = preg_match( '/<i class="efb mx-1 bi-shield-check"><\/i>(.*?)<\/div>/s', $h, $m ) ? trim( html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ) : null;
	$toman = preg_match( '/data-toman="([^"]*)"/', $h, $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : null;
	return array( 'by' => $by, 'toman' => $toman, 'span' => false !== strpos( $h, 'id="efbPayBy"' ) );
};
$fa = $GLOBALS['efb_po'];
$r = $box( 'fa_IR' );
$want = $fa['easy-form-builder']['Payment Gateway'] . ': ' . $fa['efb-persiapay']['ZarinPal'];
t( 'fa: the gateway line reads "' . $want . '"', $r['by'] === $want && $r['span'], $r );
t( 'fa: the Toman amount reads "' . $fa['easy-form-builder']['Amount in Toman'] . ': %s"', $r['toman'] === $fa['easy-form-builder']['Amount in Toman'] . ': %s', $r );
$r = $box( 'en_US' );
t( 'en: the gateway line is English ("Payment Gateway: ZarinPal"), no Persian', $r['by'] === 'Payment Gateway: ZarinPal' && ! preg_match( '/[\x{0600}-\x{06FF}]/u', (string) $r['by'] ), $r );
t( 'en: the Toman amount as before ("%s Toman")', $r['toman'] === '%s Toman', $r );
$r = $box( 'ar' );
t( 'ar: no Persian in the gateway line', null !== $r['by'] && ! preg_match( '/[\x{0600}-\x{06FF}]/u', (string) $r['by'] ), $r );
$r = $box( 'fa_IR', 'IRR' );
t( 'a rial (IRR) form: the same gateway line', $r['by'] === $want, $r );
$js = (string) file_get_contents( $dir . '/persia_pay-efb.js' );
t( 'builder preview (persia_pay-efb.js): no Persian written into the code for the gateway line', false === strpos( $js, 'پرداخت توسط' ), '' );
t( 'builder preview: the gateway line comes from the server (efbPpPayByEfb)', false !== strpos( $js, 'efbPpPayByEfb' ) );
$main = (string) file_get_contents( $dir . '/persiapayefb.php' );
t( 'the add-on hands that line to its script (wp_add_inline_script efbPpPayByEfb)', false !== strpos( $main, 'efbPpPayByEfb' ) && false !== strpos( $main, 'wp_add_inline_script' ) );
t( 'pay box: a Toman phrase that has its own brackets is not put in brackets again', (bool) preg_match( '/\/\[\(\)\]\/\.test\(irt\)/', $js ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
